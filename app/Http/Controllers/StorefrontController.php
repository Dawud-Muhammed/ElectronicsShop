<?php

namespace App\Http\Controllers;

use App\Services\StoreMetadata;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class StorefrontController extends Controller
{
    private function published()
    {
        return DB::table('products')->where('status', 'published')
            ->whereIn('id', DB::table('variants')->select('product_id')->where('active', true));
    }

    public function store(Request $r, StoreMetadata $metadata, ?string $slug = null)
    {
        $branches = DB::table('branches')->where('active', true)->orderBy('id')
            ->get(['id', 'name', 'phone', 'address', 'opens_at', 'closes_at', 'closed_days', 'delivery', 'pickup', 'delivery_fee']);
        $products = $this->published()->orderBy('id')->get();
        $ids = $products->pluck('id');
        $variants = DB::table('variants')->whereIn('product_id', $ids)->where('active', true)->orderBy('id')
            ->get(['id', 'product_id', 'sku', 'size', 'price']);
        $stock = DB::table('inventory')->whereIn('branch_id', $branches->pluck('id'))->where('enabled', true)
            ->whereIn('variant_id', $variants->pluck('id'))->selectRaw('variant_id, branch_id, physical - reserved - unavailable AS qty')
            ->get()->groupBy('variant_id');
        foreach ($variants as $v) {
            $v->stock = $stock->get($v->id, collect())->pluck('qty', 'branch_id');
        }
        $variants = $variants->groupBy('product_id');
        $gallery = DB::table('product_media')->whereIn('product_id', $ids)->orderBy('position')->get()->groupBy('product_id');
        foreach ($products as $p) {
            $p->variants = $variants->get($p->id, collect())->values();
            $p->gallery = $gallery->get($p->id, collect())->values();
            $p->attributes = json_decode($p->attributes, true);
            $p->price = $p->variants->min('price');
        }
        $product = $slug ? $products->firstWhere('slug', $slug) : null;
        abort_if($slug !== null && ! $product, 404);
        $view = $slug ? 'product' : ($r->is('/') ? 'home' : $r->path());

        return Inertia::render('Store', ['products' => $products, 'locations' => $branches, 'slug' => $slug, 'view' => $view,
            'category' => is_string($r->query('category')) ? mb_substr($r->query('category'), 0, 60) : '',
            'query' => is_string($r->query('q')) ? mb_substr($r->query('q'), 0, 160) : '',
            'meta' => $metadata->forPage($view, $product, $branches)]);
    }

    public function location(Request $r)
    {
        $r->validate(['id' => 'required|integer|exists:branches,id,active,true']);
        $r->session()->put('store_branch', $r->integer('id'));

        return back();
    }

    public function sitemap()
    {
        $urls = collect(['/', '/collection', '/stores', '/support', '/contact', '/new', '/deals', '/policies'])
            ->merge($this->published()->pluck('slug')->map(fn ($slug) => '/product/'.rawurlencode($slug)));
        $entries = $urls->map(fn ($url) => '<url><loc>'.htmlspecialchars(url($url), ENT_XML1, 'UTF-8').'</loc></url>')->implode('');

        return response('<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$entries.'</urlset>')
            ->header('Content-Type', 'application/xml');
    }
}
