<?php

namespace App\Http\Controllers;

use App\Services\Desk;
use App\Services\Stock;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class CatalogController extends Controller
{
    private const PHOTO = 'image|mimes:jpg,jpeg,png,webp|max:8192|dimensions:min_width=180,min_height=180,max_width=6000,max_height=6000';

    public function index()
    {
        Desk::check('catalog.view');
        $list = DB::table('products')->orderByDesc('id')->get();
        $fields = ['id', 'sku', 'size', 'barcode', 'active', 'price', 'product_id'];
        if (Desk::can('stock.see_cost')) {
            $fields[] = 'cost';
        }
        $variants = DB::table('variants')->orderBy('id')->get($fields)->groupBy('product_id');
        $media = DB::table('product_media')->orderBy('position')->get()->groupBy('product_id');
        foreach ($list as $p) {
            $p->variants = $variants[$p->id] ?? [];
            $p->media = $media[$p->id] ?? [];
            $p->attributes = json_decode($p->attributes);
        }

        return Inertia::render('Products', ['products' => $list, 'terms' => DB::table('product_terms')->orderBy('kind')->orderBy('name')->get()]);
    }

    public function save(Request $r)
    {
        $id = $r->integer('id') ?: null;
        Desk::check($id ? 'catalog.edit' : 'catalog.create');
        $data = $r->validate([
            'name' => 'required|string|max:150', 'slug' => ['required', 'alpha_dash:ascii', 'max:150', Rule::unique('products')->ignore($id)],
            'category' => 'required|string|max:60|regex:/^[a-z][a-z0-9-]*$/D', 'description' => 'required|string|max:4000',
            'serialized' => 'required|boolean', 'warranty_months' => 'required|integer|between:0,120', 'color' => 'nullable|string|max:80',
            'brand' => 'nullable|string|max:120', 'collection' => 'nullable|string|max:120', 'included' => 'nullable|string|max:400',
            'care' => 'nullable|string|max:600', 'price' => 'required|integer|min:0|max:10000000000',
        ]);
        $r->validate(['attributes' => 'nullable|array|max:30', 'attributes.*' => 'required|string|max:500', 'attributes.Model' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9][A-Za-z0-9 ._+\/-]*$/D'],
            'variants' => 'nullable|array|list|max:100', 'variants.*.id' => 'nullable|integer|distinct', 'variants.*.sku' => 'required|string|max:80|distinct:ignore_case',
            'variants.*.barcode' => 'nullable|string|max:80|distinct', 'variants.*.size' => 'required|string|max:40|distinct:ignore_case',
            'variants.*.price' => 'required|integer|min:1|max:10000000000', 'variants.*.active' => 'required|boolean',
            'variants.*.cost' => 'sometimes|integer|min:0|max:10000000000',
        ]);
        $data['attributes'] = $this->specifications($r->input('attributes'));
        $model = json_decode($data['attributes'], true)['Model'];
        $duplicate = DB::table('products')->whereRaw("upper(attributes->>'Model') = ?", [$model])->when($id, fn ($q) => $q->where('id', '<>', $id))->exists();
        Stock::ensure(! $duplicate, 'This model code already exists. Add a new variant to its listing.');
        try {
            $new = DB::transaction(function () use ($id, $data, $r) {
                $editing = $id !== null;
                $data['updated_at'] = now()->format('Y-m-d H:i:s.u');
                if ($editing) {
                    $old = DB::table('products')->lockForUpdate()->find($id);
                    abort_unless($old, 404);
                    $oldModel = json_decode($old->attributes, true)['Model'] ?? null;
                    $newModel = json_decode($data['attributes'], true)['Model'];
                    if ($oldModel !== $newModel || $old->serialized !== (bool) $data['serialized']) {
                        $hasOrders = DB::table('order_lines as l')->join('variants as v', 'v.id', '=', 'l.variant_id')->where('v.product_id', $id)->exists();
                        Stock::ensure(! $hasOrders, 'Model codes and serial tracking are locked once an order exists. Create a separate product for a different model.');
                    }
                    if ($oldModel && $oldModel !== $newModel) {
                        $linked = DB::table('products')
                            ->whereRaw("? = ANY (string_to_array(attributes->>'Compatible with', ', '))", [$oldModel])
                            ->value('name');
                        Stock::ensure($linked === null, "Remove the existing compatibility link on $linked before changing this model code.");
                    }
                    Stock::ensure($old->updated_at === $r->input('updated_at'), 'This product changed. Reopen it before saving.');
                    if ($old->status === 'published') {
                        Desk::check('catalog.publish');
                    }
                    DB::table('products')->where('id', $id)->update($data);
                } else {
                    $id = DB::table('products')->insertGetId($data);
                }
                $this->saveVariants($id, $r->input('variants') ?? []);
                if ($editing && $old->status === 'published') {
                    $this->publishable($id);
                }

                Desk::audit($editing ? 'catalog.edit' : 'catalog.create', 'product', $id, ['name' => $data['name']]);

                return $id;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['stock' => 'That product code, slug, option or barcode has already been used. Please refresh and check the entry.']);
        }

        return redirect('/desk/products?item='.$new)->with('success', 'Listing saved.');
    }

    private function specifications(array $attributes): string
    {
        $keys = [];
        foreach ($attributes as $label => $value) {
            Stock::ensure(is_string($label) && preg_match('/^[A-Za-z][A-Za-z0-9 _()\/+.-]{0,44}$/D', $label) && trim($label) === $label, 'Use a clear specification label of up to 45 characters, starting with a letter.');
            Stock::ensure(! isset($keys[strtolower($label)]), "Duplicate specification name $label.");
            $keys[strtolower($label)] = true;
        }
        $attributes['Model'] = strtoupper($attributes['Model']);
        if (isset($attributes['Compatible with'])) {
            $models = array_map('trim', explode(',', strtoupper($attributes['Compatible with'])));
            foreach ($models as $model) {
                Stock::ensure((bool) preg_match('/^[A-Z0-9][A-Z0-9 ._+\/-]{0,79}$/D', $model) && $model !== $attributes['Model'], 'Use a comma-separated list of other model codes for compatibility.');
            }
            $attributes['Compatible with'] = implode(', ', array_unique($models));
        }

        return json_encode((object) $attributes, JSON_THROW_ON_ERROR);
    }

    private function saveVariants(int $id, array $variants): void
    {
        foreach ($variants as $line) {
            $vid = ! empty($line['id']) ? (int) $line['id'] : null;
            $changes = ['product_id' => $id, 'size' => $line['size'], 'sku' => strtoupper($line['sku']), 'active' => $line['active'], 'price' => $line['price'], 'barcode' => $line['barcode'] ?? null, 'updated_at' => now()->format('Y-m-d H:i:s.u')];
            if (Desk::can('stock.see_cost') && isset($line['cost'])) {
                $changes['cost'] = $line['cost'];
            }
            foreach (['size', 'sku', 'barcode'] as $key) {
                if (is_null($changes[$key])) {
                    continue;
                }
                $dup = DB::table('variants')->where($key, $changes[$key])->when($key === 'size', fn ($q) => $q->where('product_id', $id))->when($vid, fn ($q) => $q->where('id', '<>', $vid))->exists();
                $label = $key === 'size' ? 'configuration' : $key;
                Stock::ensure(! $dup, "This $label is already in use. Choose a different value.");
            }
            if ($vid) {
                $variant = DB::table('variants')->where('product_id', $id)->lockForUpdate()->find($vid);
                abort_unless($variant, 404);
                if ($variant->size !== $changes['size'] || $variant->sku !== $changes['sku']) {
                    Stock::ensure(! DB::table('stock_movements')->where('variant_id', $vid)->exists(), 'A stocked SKU must keep its option and code. Retire that variant and create a new one.');
                }
                DB::table('variants')->where('id', $vid)->update($changes);
            } else {
                $vid = DB::table('variants')->insertGetId($changes);
                foreach (DB::table('branches')->pluck('id') as $branch) {
                    DB::table('inventory')->insert(['branch_id' => $branch, 'variant_id' => $vid]);
                }
            }
        }

        // Card prices always reflect a purchasable option, even after retiring a cheaper SKU.
        $minimum = DB::table('variants')->where('product_id', $id)->where('active', true)->min('price');
        if ($minimum !== null) {
            DB::table('products')->where('id', $id)->update(['price' => $minimum]);
        }
    }

    private function publishable(int $id): void
    {
        $p = DB::table('products')->find($id);
        Stock::ensure((bool) $p->image, 'Choose a cover photograph before publishing.');
        $valid = DB::table('variants as v')->join('inventory as i', 'v.id', '=', 'i.variant_id')->join('branches as b', 'i.branch_id', '=', 'b.id')
            ->where(['v.product_id' => $id, 'v.active' => true, 'i.enabled' => true, 'b.active' => true])->exists();
        Stock::ensure($valid && $p->price > 0, 'Add an active variant with a price and enable it at an open branch before publishing.');
    }

    public function state(Request $r, int $product)
    {
        $state = $r->validate(['status' => 'required|in:published,archived,draft'])['status'];
        Desk::check($state === 'published' ? 'catalog.publish' : 'catalog.archive');
        DB::transaction(function () use ($r, $product, $state) {
            $p = DB::table('products')->lockForUpdate()->find($product);
            abort_unless($p, 404);
            if ($r->filled('updated_at')) {
                Stock::ensure($p->updated_at === $r->input('updated_at'), 'This product changed. Reopen it before updating publication.');
            }
            if ($state === 'published') {
                $this->publishable($product);
            }
            DB::table('products')->where('id', $product)->update(['status' => $state, 'updated_at' => now()->format('Y-m-d H:i:s.u')]);
            Desk::audit('catalog.state', 'product', $product, ['previous' => $p->status, 'status' => $state]);
        });

        return back()->with('success', 'Publication updated.');
    }

    public function media(Request $r, int $product)
    {
        Desk::check('catalog.media');
        $r->validate(['gallery' => 'required|array|list|min:1|max:12', 'gallery.*.alt' => 'required|string|max:150', 'gallery.*.photo' => 'nullable|'.self::PHOTO, 'gallery.*.id' => 'nullable|integer']);
        DB::transaction(function () use ($r, $product) {
            $p = DB::table('products')->lockForUpdate()->find($product);
            abort_unless($p, 404);
            if ($p->status === 'published') {
                Desk::check('catalog.publish');
            }
            if ($r->filled('updated_at')) {
                Stock::ensure($p->updated_at === $r->input('updated_at'), 'This product changed. Reopen its gallery before saving.');
            }
            $old = DB::table('product_media')->where('product_id', $product)->get()->keyBy('id');
            $fresh = [];
            foreach (array_values($r->input('gallery')) as $i => $entry) {
                $url = $old->get($entry['id'] ?? 0)?->url;
                $photo = $r->file("gallery.$i.photo");
                if ($photo) {
                    $path = $photo->store('catalog', 'public');
                    Stock::ensure((bool) $path, 'Could not save the file.');
                    $url = '/storage/'.$path;
                }
                Stock::ensure((bool) $url, 'Select a valid photograph for each gallery entry.');
                $fresh[] = ['alt' => $entry['alt'], 'url' => $url, 'position' => $i, 'product_id' => $product];
            }
            DB::table('product_media')->where('product_id', $product)->delete();
            DB::table('product_media')->insert($fresh);
            DB::table('products')->where('id', $product)->update(['image' => $fresh[0]['url'], 'updated_at' => now()->format('Y-m-d H:i:s.u')]);
            Desk::audit('catalog.media', 'product', $product, ['images' => count($fresh)]);
        });

        return back()->with('success', 'Gallery saved. The first photo is the cover.');
    }

    public function term(Request $r)
    {
        Desk::check('catalog.edit');
        $id = $r->integer('id');
        $d = $r->validate(['kind' => 'required|string|max:45|regex:/^[A-Za-z][A-Za-z0-9 _-]*$/D', 'name' => ['required', 'string', 'max:80', Rule::unique('product_terms')->where('kind', $r->string('kind')->toString())->ignore($id)], 'active' => 'required|boolean']);
        if ($id) {
            abort_unless(DB::table('product_terms')->where('id', $id)->update($d), 404);
        } else {
            $id = DB::table('product_terms')->insertGetId($d);
        }
        Desk::audit('catalog.term', 'product_term', $id, $d);

        return back()->with('success', 'Option saved. Existing product values are preserved.');
    }
}
