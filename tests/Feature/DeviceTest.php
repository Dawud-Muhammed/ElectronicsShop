<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\CommerceSeeder;
use Database\Seeders\IdentitySeeder;
use Database\Seeders\StockSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DeviceTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private User $owner;

    private object $variant;

    private int $branch;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->seed([IdentitySeeder::class, StockSeeder::class, CommerceSeeder::class]);
        $this->customer = User::firstWhere('email', 'customer@electronics.test');
        $this->owner = User::firstWhere('email', 'owner@electronics.test');
        $this->branch = DB::table('branches')->where('code', 'BDR')->value('id');
        $this->variant = DB::table('variants')->where('sku', 'NX-PRO-256')->first();
        $this->key = 'serials_'.$this->variant->id;
        $this->withSession(['branch_id' => $this->branch]);
    }

    private function purchasePayload(int $qty = 1): array
    {
        return [
            'token' => (string) Str::uuid(), 'branch_id' => $this->branch, 'items' => $this->variant->id.':'.$qty,
            'name' => 'Shop buyer', 'phone' => '+251900000123', 'total' => $this->variant->price * $qty, 'method' => 'pickup',
        ];
    }

    private function counter(string $serial, int $qty = 1)
    {
        return $this->actingAs($this->owner)->post('/desk/counter', $this->purchasePayload($qty) + ['cashNow' => 1, 'releaseNow' => 1, $this->key => $serial]);
    }

    private function staffSale(int $id, string $action, array $data = [])
    {
        return $this->actingAs($this->owner)->post("/desk/orders/$id/$action", $data + ['token' => (string) Str::uuid()]);
    }

    private function online(): int
    {
        $this->actingAs($this->customer)->post('/checkout', $this->purchasePayload())->assertSessionHasNoErrors();
        $order = DB::table('orders')->first();
        $this->staffSale($order->id, 'accept')->assertSessionHasNoErrors();
        $this->staffSale($order->id, 'cash', ['verified' => 1, 'amount' => $this->variant->price / 100])->assertSessionHasNoErrors();
        $this->staffSale($order->id, 'prepare')->assertSessionHasNoErrors();
        $this->staffSale($order->id, 'ready')->assertSessionHasNoErrors();
        $this->staffSale($order->id, 'handover', ['verified' => 1, 'collector' => 'Shop buyer', 'type' => 'customer', 'code' => decrypt($order->pickup_code), $this->key => 'ES-UNIT-446'])->assertSessionHasNoErrors();

        return DB::table('device_sales')->value('id');
    }

    private function returnUnit(string $serial, string $condition = 'resellable')
    {
        $line = DB::table('order_lines')->orderBy('id')->first();

        return $this->staffSale($line->order_id, 'return', [
            'line_id' => $line->id, 'quantity' => 1, 'condition' => $condition, 'reason' => 'Changed mind', 'received' => 1, $this->key => $serial,
        ]);
    }

    private function openTicket(int $sale): string
    {
        $this->actingAs($this->customer)->post("/devices/$sale/requests", ['fault' => 'No display'])->assertSessionHasNoErrors();

        return "/devices/$sale/repairs/".DB::table('repair_cases')->value('id');
    }

    private function updateTicket(string $url, string $action, array $data = [], bool $staff = true)
    {
        return $this->actingAs($staff ? $this->owner : $this->customer)->post(($staff ? '/desk' : '').$url, $data + ['action' => $action, 'note' => 'Service update']);
    }

    public function test_dual_imei_is_one_unit_and_invalid_batches_roll_back(): void
    {
        $this->counter('')->assertSessionHasErrors('serials');
        $this->counter('SN1,1234')->assertSessionHasErrors('serials');
        $this->counter("sn1\nSN1", 2)->assertSessionHasErrors('serials');
        $this->counter('SN1', 2)->assertSessionHasErrors('serials');
        $this->assertDatabaseCount('devices', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('orders', 0);

        $this->counter("SN1,123456789012345,123456789012346\nSN2", 2)->assertSessionHasNoErrors();
        $this->counter('sn1,123456789012345,123456789012346')->assertSessionHasErrors('serials');
        $this->counter('OTHER,123456789012346')->assertSessionHasErrors('serials');
        $this->assertDatabaseCount('devices', 2);
        $this->assertDatabaseCount('device_identifiers', 2);
        $this->assertDatabaseCount('device_sales', 2);
        $this->assertDatabaseCount('orders', 1);
        $this->get('/desk/devices?q=123456789012346')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('units.total', 1)->where('units.data.0.serial', 'SN1')->where('units.data.0.imeis.1', '•••• 2346'));
        $this->returnUnit('WRONG')->assertSessionHasErrors('serials');
        $this->assertDatabaseCount('order_returns', 0);
        $this->returnUnit('sn1')->assertSessionHasNoErrors();
        $this->counter('SN1')->assertSessionHasErrors('serials');
        $this->counter('SN1,123456789012345,123456789012346')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('devices', 2);
        $this->assertDatabaseCount('device_sales', 3);
    }

    public function test_only_customer_and_local_service_team_can_see_history_and_warranty_freezes_at_request(): void
    {
        $sale = $this->online();
        $this->actingAs($this->customer)->get('/devices')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('units.data.0.covered', true));
        $other = User::factory()->create(['kind' => 'customer', 'active' => true]);
        $this->actingAs($other)->get('/devices')->assertOk()->assertDontSee('ES-UNIT-446');
        $this->post("/devices/$sale/requests", ['fault' => 'No response'])->assertNotFound();
        $this->actingAs($this->owner)->withSession(['branch_id' => DB::table('branches')->where('code', 'ADD')->value('id')])->post("/desk/devices/$sale/requests", ['fault' => 'No response'])->assertNotFound();
        $this->withSession(['branch_id' => $this->branch]);
        $url = $this->openTicket($sale);
        $this->post("/devices/$sale/requests", ['fault' => 'Duplicate'])->assertSessionHasErrors('order');
        $this->returnUnit('ES-UNIT-446')->assertSessionHasErrors('serials');
        $this->updateTicket($url, 'receive', ['verified' => 1], false)->assertForbidden();
        $this->updateTicket($url, 'receive')->assertSessionHasErrors('verified');
        $this->travel(13)->months();
        $this->updateTicket($url, 'receive', ['verified' => 1])->assertSessionHasNoErrors();
        $this->updateTicket($url, 'warranty')->assertSessionHasNoErrors();
        $this->updateTicket($url, 'finish')->assertSessionHasNoErrors();
        $this->updateTicket($url, 'collect')->assertSessionHasErrors('verified');
        $this->updateTicket($url, 'collect', ['verified' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('repair_updates', 5);
        $this->assertDatabaseCount('orders', 1);
        $this->returnUnit('ES-UNIT-446')->assertSessionHasNoErrors();
        $this->actingAs($this->customer)->post("/devices/$sale/requests", ['fault' => 'No display'])->assertSessionHasErrors('order');
    }

    public function test_out_of_warranty_estimate_needs_buyer_and_payment_and_does_not_issue_additional_stock(): void
    {
        $sale = $this->online();
        $this->travel(13)->months();
        $url = $this->openTicket($sale);
        $this->updateTicket($url, 'receive', ['verified' => 1])->assertSessionHasNoErrors();
        $this->updateTicket($url, 'warranty')->assertSessionHasErrors('order');
        $this->updateTicket($url, 'quote', ['amount' => '199.50'])->assertSessionHasNoErrors();
        $this->updateTicket($url, 'accept', ['approved_quote' => 19950, 'verified' => 1])->assertForbidden();
        $this->updateTicket($url, 'accept', ['approved_quote' => 1], false)->assertSessionHasErrors('order');
        $this->updateTicket($url, 'accept', ['approved_quote' => 19950], false)->assertSessionHasNoErrors();
        $this->updateTicket($url, 'accept', ['approved_quote' => 19950], false)->assertSessionHasErrors('order');
        $o = DB::table('orders')->where('kind', 'repair')->first();
        $this->assertSame(19950, $o->total);
        $this->get('/devices?open=1&q='.$o->number)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('units.total', 1)->where('units.data.0.tickets.0.invoice', $o->number));
        $this->updateTicket($url, 'finish')->assertSessionHasErrors('order');
        $this->staffSale($o->id, 'cash', ['verified' => 1, 'amount' => '199.50'])->assertSessionHasNoErrors();
        $this->staffSale($o->id, 'prepare')->assertSessionHasErrors('order');
        $this->updateTicket($url, 'finish')->assertSessionHasNoErrors();
        $this->updateTicket($url, 'collect', ['verified' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['id' => $o->id, 'status' => 'completed', 'paid' => 19950]);
        $this->assertDatabaseCount('orders', 2);
        $this->assertDatabaseCount('device_sales', 1);
        $this->assertDatabaseHas('inventory', ['branch_id' => $this->branch, 'variant_id' => $this->variant->id, 'physical' => 7]);
    }

    public function test_serialized_quarantine_cannot_be_cleared_as_an_untracked_quantity(): void
    {
        $this->counter("SERIAL1\nSERIAL2", 2)->assertSessionHasNoErrors();
        $this->returnUnit('SERIAL1', 'quarantine')->assertSessionHasNoErrors();
        $this->returnUnit('SERIAL2', 'quarantine')->assertSessionHasNoErrors();
        $this->counter('SERIAL1')->assertSessionHasErrors('serials');
        $resolve = fn (string $which, string $serial = '') => $this->post('/desk/stock', [
            'action' => $which, 'quantity' => 1, 'variant' => $this->variant->id, 'branch' => $this->branch, 'token' => (string) Str::uuid(),
            'reason' => 'Inspected', 'return_serials' => $serial,
        ]);
        $resolve('restore')->assertSessionHasErrors('stock');
        $resolve('restore', 'WRONG')->assertSessionHasErrors('stock');
        $resolve('restore', 'serial1')->assertSessionHasNoErrors();
        $resolve('discard', 'SERIAL2')->assertSessionHasNoErrors();
        $this->counter('SERIAL1')->assertSessionHasNoErrors();
        $this->counter('SERIAL2')->assertSessionHasErrors('serials');
        $this->assertDatabaseHas('inventory', ['branch_id' => $this->branch, 'variant_id' => $this->variant->id, 'physical' => 6, 'unavailable' => 0]);
    }

    public function test_technician_can_check_in_and_quote_but_read_only_staff_cannot_change_tickets(): void
    {
        $this->counter('BR-991')->assertSessionHasNoErrors();
        $sale = DB::table('device_sales')->value('id');
        $url = "/desk/devices/$sale/";
        $this->actingAs(User::firstWhere('email', 'sales@electronics.test'))->get('/desk/devices')->assertOk();
        $this->post($url.'requests', ['fault' => 'Power interruption'])->assertForbidden();
        $this->actingAs(User::firstWhere('email', 'technician@electronics.test'))->post($url.'requests', ['fault' => 'Power interruption'])->assertSessionHasNoErrors();
        $ticket = $url.'repairs/'.DB::table('repair_cases')->value('id');
        $this->post($ticket, ['action' => 'receive', 'verified' => 1, 'note' => 'Phone only'])->assertSessionHasNoErrors();
        $this->post($ticket, ['action' => 'quote', 'note' => 'Charger damage', 'amount' => '15'])->assertSessionHasNoErrors();
        $this->post($ticket, ['action' => 'decline'])->assertSessionHasErrors('order');
        $this->post($ticket, ['action' => 'decline', 'verified' => 1])->assertSessionHasNoErrors();
        $this->post($ticket, ['action' => 'collect', 'verified' => 1, 'note' => 'Checked receipt'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_non_serialized_warranties_use_independent_receipt_references(): void
    {
        DB::table('products')->where('id', $this->variant->product_id)->update(['serialized' => false, 'warranty_months' => 6]);
        $this->counter('', 2)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('devices', 2);
        $this->assertDatabaseCount('device_identifiers', 0);
        $this->assertDatabaseCount('device_sales', 2);
        $this->returnUnit('')->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('device_sales')->whereNull('return_id')->count());
    }
}
