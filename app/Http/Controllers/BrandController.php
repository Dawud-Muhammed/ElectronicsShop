<?php

namespace App\Http\Controllers;

use App\Http\Requests\BrandDraft;
use App\Services\Desk;
use App\Services\ShopRevisions;
use DateTimeZone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class BrandController extends Controller
{
    public function index()
    {
        Desk::check('brand.manage');
        $versions = DB::table('brand_versions as b')->join('users as u', 'u.id', '=', 'b.user_id')
            ->orderByDesc('b.id')->select(['b.*', 'u.name as author'])->simplePaginate(20)
            ->through(function ($row) {
                $row->data = json_decode($row->data, true, flags: JSON_THROW_ON_ERROR);

                return $row;
            });
        $products = DB::table('products')->where('status', 'published')->whereIn('id', DB::table('variants')->select('product_id')->where('active', true))->orderBy('name')->get(['name', 'slug', 'image']);

        return Inertia::render('Settings', [
            'versions' => $versions, 'products' => $products, 'timezones' => DateTimeZone::listIdentifiers(),
            'currencies' => explode(' ', BrandDraft::CURRENCIES), 'currencyLocked' => ShopRevisions::trading(),
            'revision' => ShopRevisions::currentId(), 'savedDraft' => session('saved_draft'), 'countries' => explode(' ', BrandDraft::COUNTRIES),
        ]);
    }

    public function save(BrandDraft $request, ShopRevisions $revisions)
    {
        $id = $revisions->draft($request);

        return redirect('/desk/settings')->with('saved_draft', $id)->with('success', 'Draft saved. Review the preview before publishing.');
    }

    public function publish(Request $request, int $id, ShopRevisions $revisions)
    {
        Desk::check('brand.manage');
        Desk::check('business.publish');
        $request->validate(['base_version' => 'required|integer|min:0', 'confirm_currency' => 'sometimes|boolean']);
        $revisions->publish($id, $request->user()->id, $request->integer('base_version'), $request->boolean('confirm_currency'));

        return redirect('/desk/settings')->with('success', 'Published across the shop.');
    }
}
