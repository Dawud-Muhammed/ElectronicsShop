<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Stock;
use Database\Seeders\IdentitySeeder;
use Database\Seeders\StockSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class StockTest extends TestCase
{
    use RefreshDatabase;

    private int $from;

    private int $to;

    private int $variant;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->seed([IdentitySeeder::class, StockSeeder::class]);
        [$this->from,$this->to] = DB::table('branches')->orderBy('id')->pluck('id')->all();
        $this->variant = DB::table('variants')->where('sku', 'NX-PRO-256')->value('id');
        $this->actingAs(User::where('kind', 'owner')->firstOrFail())->withSession(['branch_id' => $this->from]);
    }

    private function act(string $action, array $fields = [], ?int $branch = null)
    {
        $b = $branch ?? $this->from;

        return $this->withSession(['branch_id' => $b])->from('/desk/stock')->post('/desk/stock', $fields + [
            'action' => $action, 'branch' => $b, 'variant' => $this->variant, 'token' => (string) Str::uuid(), 'reason' => 'Counted on arrival',
        ]);
    }

    private function balance(int $branch, int $physical, int $reserved = 0, int $unavailable = 0): void
    {
        $this->assertDatabaseHas('inventory', ['branch_id' => $branch, 'variant_id' => $this->variant] + compact('physical', 'reserved', 'unavailable'));
    }

    public function test_last_unit_goes_to_one_order_and_handoff_is_idempotent(): void
    {
        Stock::reserve($this->from, $this->variant, 8, 'A');
        Stock::reserve($this->from, $this->variant, 8, 'A');
        $this->balance($this->from, 8, 8);
        try {
            Stock::reserve($this->from, $this->variant, 1, 'B');
            $this->fail('Oversold');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('stock', $e->errors());
        }
        Stock::issue($this->from, $this->variant, 8, 'A');
        Stock::issue($this->from, $this->variant, 8, 'A');
        $this->balance($this->from, 0);
        $this->balance($this->to, 8);
        $this->expectException(ValidationException::class);
        Stock::release($this->from, $this->variant, 8, 'A');
    }

    public function test_partial_branch_transfer_moves_only_accepted_stock_and_tracks_recovery(): void
    {
        $this->get('/desk/stock')->assertOk();
        $this->act('request', ['quantity' => 3, 'destination' => $this->to])->assertSessionHasNoErrors();
        $data = ['id' => DB::table('stock_transfers')->value('id')];
        $this->act('authorize', $data)->assertSessionHasNoErrors();
        $this->balance($this->from, 8, 3);
        $this->act('dispatch', $data)->assertSessionHasNoErrors();
        $this->balance($this->from, 5);
        $this->act('receive_transfer', $data + ['quantity' => 3])->assertNotFound();
        $this->act('receive_transfer', $data + ['quantity' => 2], $this->to)->assertSessionHasNoErrors();
        $this->balance($this->to, 10);
        $this->act('receive_transfer', $data + ['quantity' => 2], $this->to)->assertSessionHasErrors('stock');
        $this->act('resolve', $data + ['resolution' => 'recovered'])->assertSessionHasNoErrors();
        $this->balance($this->from, 6);
        $this->assertDatabaseHas('stock_transfers', $data + ['status' => 'resolved']);
    }

    public function test_duplicate_receipt_and_stale_count_do_not_adjust_stock(): void
    {
        $this->act('count', ['quantity' => 7])->assertSessionHasNoErrors();
        $id = DB::table('stock_adjustments')->value('id');
        $receipt = ['quantity' => 2, 'reference' => 'Invoice 201'];
        $this->act('receive', $receipt)->assertSessionHasNoErrors();
        $this->act('receive', $receipt)->assertSessionHasErrors('stock');
        $this->act('approve', compact('id'))->assertSessionHasErrors('stock');
        $this->act('decline', compact('id'))->assertSessionHasNoErrors();
        $this->balance($this->from, 10);
        $this->act('damage', ['quantity' => 4])->assertSessionHasNoErrors();
        $this->balance($this->from, 10, 0, 4);
        $this->act('restore', ['quantity' => 5])->assertSessionHasErrors('stock');
        $this->act('restore', ['quantity' => 1])->assertSessionHasNoErrors();
        $this->balance($this->from, 10, 0, 3);
    }

    public function test_stockkeeper_cannot_approve_or_publish_and_customers_cannot_read_ledger(): void
    {
        $this->actingAs(User::where('email', 'stock@electronics.test')->firstOrFail());
        $this->act('count', ['quantity' => 7])->assertSessionHasNoErrors();
        $id = DB::table('stock_adjustments')->value('id');
        $this->act('approve', compact('id'))->assertForbidden();
        $this->post('/desk/products/1/state', ['status' => 'published'])->assertForbidden();
        $this->actingAs(User::where('kind', 'customer')->firstOrFail())->get('/desk/stock')->assertForbidden();
    }

    public function test_draft_needs_photograph_to_publish_and_archiving_preserves_variants(): void
    {
        $this->get('/desk/products')->assertOk();
        $this->post('/desk/products/save', [
            'name' => 'Core Keyboard', 'slug' => 'core-keyboard', 'description' => 'Compact wireless keyboard', 'category' => 'accessories', 'price' => 450000,
            'attributes' => ['Model' => 'CORE-K1'], 'serialized' => false, 'warranty_months' => 0, 'variants' => [['sku' => 'KEY-K1', 'size' => 'Wireless', 'active' => true, 'price' => 450000]],
        ])->assertSessionHasNoErrors();
        $id = DB::table('products')->where('slug', 'core-keyboard')->value('id');
        $path = '/desk/products/'.$id.'/state';
        $this->post($path, ['status' => 'published'])->assertSessionHasErrors('stock');
        Storage::fake('public');
        $this->post('/desk/products/'.$id.'/media', ['gallery' => [
            ['alt' => 'Core Keyboard', 'photo' => UploadedFile::fake()->image('new.png', 275, 420)],
        ]])->assertSessionHasNoErrors();
        $added = DB::table('product_media')->where('product_id', $id)->first();
        Storage::disk('public')->assertExists(str_replace('/storage/', '', $added->url));
        $this->post('/desk/products/'.$id.'/media', ['gallery' => [
            ['alt' => 'Keyboard from above', 'id' => $added->id],
        ]])->assertSessionHasNoErrors();
        $this->post($path, ['status' => 'published'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('products', ['id' => $id, 'status' => 'published']);
        $this->post($path, ['status' => 'archived'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('variants', ['product_id' => $id, 'sku' => 'KEY-K1']);
    }

    public function test_receiving_damaged_stock_never_makes_it_sellable(): void
    {
        $receipt = ['quantity' => 9, 'reference' => 'Invoice 991', 'unit_cost' => 390000, 'damaged' => 3, 'token' => (string) Str::uuid()];
        $this->act('receive', $receipt)->assertSessionHasNoErrors();
        $this->act('receive', $receipt)->assertSessionHasNoErrors();
        $this->balance($this->from, 17, 0, 3);
        $this->assertDatabaseHas('stock_movements', ['type' => 'receive', 'unit_cost' => 390000, 'reference' => 'Invoice 991']);
        $this->expectException(ValidationException::class);
        Stock::reserve($this->from, $this->variant, 15, 'C');
    }

    public function test_seed_preserves_stock_and_exact_compatibility_codes(): void
    {
        Stock::reserve($this->from, $this->variant, 1, 'DEMO');
        $this->seed(StockSeeder::class);
        $this->balance($this->from, 8, 1);
        $this->assertDatabaseCount('products', 18);
        $models = DB::table('products')->pluck('attributes')
            ->map(fn ($json) => json_decode($json, true))->keyBy('Model');
        $this->assertCount(18, $models);
        foreach ($models as $specs) {
            if (isset($specs['Compatible with'])) {
                foreach (explode(', ', $specs['Compatible with']) as $code) {
                    $this->assertTrue($models->has($code));
                }
            }
        }
        $matches = explode(', ', $models['HUB-6']['Compatible with']);
        $this->assertContains('AB14', $matches);
        $this->assertNotContains('AB1', $matches);
    }

    public function test_product_model_codes_are_unique_and_variant_prices_drive_cards(): void
    {
        $payload = [
            'name' => 'Flash Drive', 'slug' => 'flash-drive', 'description' => 'Slim solid-state drive', 'category' => 'storage',
            'serialized' => false, 'warranty_months' => 0, 'price' => 1000,
            'variants' => [
                ['sku' => 'FD-1', 'size' => '256 GB', 'price' => 99900, 'active' => true],
                ['sku' => 'FD-2', 'size' => '128 GB', 'price' => 55900, 'active' => true],
                ['sku' => 'FD-3', 'size' => '32 GB', 'price' => 35900, 'active' => false],
            ],
        ];
        $path = '/desk/products/save';
        $this->post($path, $payload + ['attributes' => ['Model' => 'nx-pro']])->assertSessionHasErrors('stock');
        $this->post($path, $payload + ['attributes' => ['Model' => 'fd', 'Compatible with' => 'fd']])->assertSessionHasErrors('stock');
        $this->post($path, $payload + ['attributes' => ['Model' => 'fd', 'Compatible with' => 'ab14, AB14, nx']])->assertSessionHasNoErrors();
        $drive = DB::table('products')->where('slug', 'flash-drive')->first();
        $this->assertSame('AB14, NX', json_decode($drive->attributes, true)['Compatible with']);
        $this->assertSame(55900, $drive->price);
        $this->assertDatabaseHas('inventory', ['variant_id' => DB::table('variants')->where('sku', 'FD-2')->value('id'), 'branch_id' => $this->from, 'physical' => 0]);
    }

    public function test_switching_branches_during_receipt_or_entering_cost_without_permission_is_rejected(): void
    {
        $this->actingAs(User::where('email', 'stock@electronics.test')->firstOrFail());
        $fields = ['quantity' => 1, 'reference' => 'PO-101'];
        $this->act('receive', $fields + ['branch' => $this->to])->assertStatus(409);
        $this->act('receive', $fields + ['unit_cost' => 9900])->assertForbidden();
        $this->balance($this->from, 8);
        $this->balance($this->to, 8);
        $this->act('receive', $fields)->assertSessionHasNoErrors();
        $this->balance($this->from, 9);
        $this->get('/desk/stock')->assertInertia(fn ($page) => $page
            ->missing('rows.0.cost')
            ->missing('movements.data.0.unit_cost'));
    }

    public function test_stocked_skus_and_linked_models_cannot_be_reassigned(): void
    {
        $phone = DB::table('products')->where('slug', 'nova-x-pro')->first();
        $fields = (array) $phone;
        $fields['attributes'] = json_decode($phone->attributes, true);
        $path = '/desk/products/save';
        $this->post($path, $fields + ['variants' => [
            ['id' => $this->variant, 'sku' => 'OTHER-256', 'size' => '256 GB · Graphite', 'price' => 7490000, 'active' => true],
        ]])->assertSessionHasErrors('stock');
        $this->assertDatabaseHas('variants', ['id' => $this->variant, 'sku' => 'NX-PRO-256']);
        $fields['attributes']['Model'] = 'OTHER';
        $this->post($path, $fields)->assertSessionHasErrors('stock');
        $this->assertSame('NX-PRO', DB::table('products')->where('id', $phone->id)->value('attributes->Model'));
    }

    public function test_product_edits_protect_serial_tracking_and_historic_warranties(): void
    {
        $phone = DB::table('products')->where('slug', 'nova-x-pro')->first();
        $fields = (array) $phone;
        $fields['attributes'] = json_decode($phone->attributes, true);
        $path = '/desk/products/save';
        $order = DB::table('orders')->insertGetId([
            'number' => 'E-100', 'branch_id' => $this->from, 'kind' => 'online', 'name' => 'Customer',
            'total' => 7490000, 'receipt_header' => '{}',
        ]);
        DB::table('order_lines')->insert([
            'order_id' => $order, 'variant_id' => $this->variant, 'quantity' => 1, 'price' => 7490000,
            'serialized' => true, 'warranty_months' => 12,
        ]);
        $fields['serialized'] = false;
        $this->post($path, $fields)->assertSessionHasErrors('stock');
        $fields['serialized'] = true;
        $fields['warranty_months'] = 18;
        $this->post($path, $fields)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('products', ['id' => $phone->id, 'warranty_months' => 18]);
        $this->assertDatabaseHas('order_lines', ['order_id' => $order, 'serialized' => true, 'warranty_months' => 12]);
        $fields['warranty_months'] = 24;
        $this->post($path, $fields)->assertSessionHasErrors('stock');
    }
}
