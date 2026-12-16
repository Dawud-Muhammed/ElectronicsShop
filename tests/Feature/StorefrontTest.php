<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class StorefrontTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_public_urls_render_and_only_live_products_enter_search_and_sitemap(): void
    {
        DB::table('products')->where('slug', 'airbook-14')->update(['status' => 'draft']);
        DB::table('variants')->where('sku', 'HUB-6')->update(['active' => false]);
        $this->get('/')->assertOk()->assertSee('ElectronicsShop')->assertSee('/product/nova-x-pro', false)
            ->assertDontSee('AB14-512')->assertDontSee('/product/link-hub-6', false);
        $this->get('/product/airbook-14')->assertNotFound();
        $this->get('/product/link-hub-6')->assertNotFound();
        $this->get('/sitemap.xml')->assertOk()->assertSee('/product/aero-h1', false)
            ->assertDontSee('link-hub-6')->assertDontSee('airbook-14')->assertDontSee('desk')->assertDontSee('bag');
        $this->get('/bag')->assertOk()->assertSee('noindex, nofollow');
        $this->get('/collection?q=H1')->assertOk()->assertSee('noindex, nofollow');
    }

    public function test_offers_have_real_inventory_and_costs_are_private(): void
    {
        $id = DB::table('variants')->where('sku', 'H1-TI')->value('id');
        DB::table('inventory')->where('variant_id', $id)->update(['reserved' => 8]);
        $this->get('/product/aero-h1')->assertOk()->assertSee('application/ld+json')
            ->assertInertia(fn (Assert $page) => $page->component('Store', false)
                ->where('meta.schema.@type', 'Product')
                ->where('meta.schema.offers.0.priceCurrency', 'ETB')
                ->where('meta.schema.offers.0.availability', 'https://schema.org/OutOfStock')
                ->where('meta.schema.offers.1.availability', 'https://schema.org/InStock')
                ->where('meta.schema.offers.0.price', '12900.00')
                ->missing('products.0.variants.0.cost')->missing('products.0.variants.0.barcode')
                ->missing('locations.0.manager_id')->missing('shops.0.manager_id'));
    }

    public function test_shopping_location_cannot_elevate_access_or_select_inactive_branches(): void
    {
        $id = DB::table('branches')->where('code', 'ADD')->value('id');
        $this->from('/')->post('/location', ['id' => $id])->assertRedirect('/')->assertSessionHas('store_branch', $id)->assertSessionMissing('branch_id');
        $this->get('/desk')->assertRedirect('/staff/login');
        DB::table('branches')->where('id', $id)->update(['active' => false]);
        $this->post('/location', ['id' => $id])->assertSessionHasErrors('id');
        $this->get('/')->assertInertia(fn (Assert $page) => $page->has('shops', 1)->has('locations',1));
    }
}
