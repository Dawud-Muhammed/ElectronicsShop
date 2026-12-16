<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Sales;
use Database\Seeders\CommerceSeeder;
use Database\Seeders\IdentitySeeder;
use Database\Seeders\StockSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class CommerceTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private User $owner;

    private int $branch;

    private int $variant;

    private int $price;

    private array $cart;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Storage::fake('local');
        $this->seed([IdentitySeeder::class, StockSeeder::class, CommerceSeeder::class]);
        $this->customer = User::firstWhere('email', 'customer@electronics.test');
        $this->owner = User::firstWhere('email', 'owner@electronics.test');
        $this->branch = DB::table('branches')->where('code', 'BDR')->value('id');
        $variant = DB::table('variants')->where('sku', 'HUB-6')->first();
        $this->variant = $variant->id;
        $this->price = $variant->price;
        $this->cart = ['branch_id' => $this->branch, 'items' => $this->variant.':1', 'method' => 'pickup', 'name' => 'Guest buyer', 'phone' => '+251912345678', 'total' => $this->price, 'token' => (string) Str::uuid()];
        $this->withSession(['branch_id' => $this->branch]);
    }

    private function checkout(): object
    {
        $this->actingAs($this->customer)->post('/checkout', $this->cart)->assertSessionHasNoErrors()->assertRedirect();

        return DB::table('orders')->latest('id')->first();
    }

    private function action(int $id, string $action, array $data = [], bool $staff = true)
    {
        return $this->actingAs($staff ? $this->owner : $this->customer)
            ->post(($staff ? '/desk' : '').'/orders/'.$id.'/'.$action, $data + ['token' => (string) Str::uuid()]);
    }

    private function screenshot(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('sample.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aNxoAAAAASUVORK5CYII='));
    }

    private function proof(): array
    {
        return [
            'account_id' => DB::table('payment_accounts')->where('branch_id', $this->branch)->value('id'),
            'amount' => $this->price / 100, 'proof' => $this->screenshot(), 'reference' => 'TXN-001', 'paid_on' => now()->toDateString(),
        ];
    }

    public function test_transfer_is_private_reviewed_and_credited_exactly_once_and_pickup_code_is_single_use(): void
    {
        $o = $this->checkout();
        $this->checkout();
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseHas('inventory', ['branch_id' => $this->branch, 'variant_id' => $this->variant, 'reserved' => 1]);
        $this->action($o->id, 'proof', $this->proof(), false)->assertSessionHasErrors('order');
        $this->action($o->id, 'accept')->assertSessionHasNoErrors();
        $this->action($o->id, 'proof', $this->proof(), false)->assertSessionHasNoErrors();
        $this->action($o->id, 'proof', $this->proof(), false)->assertSessionHasErrors('order');
        $this->assertDatabaseCount('payments', 1);
        $p = DB::table('payments')->first();
        $this->assertNotSame($this->screenshot()->get(), Storage::disk('local')->get($p->evidence));
        $this->get('/orders/'.$o->id.'/payment/'.$p->id)->assertOk()->assertHeader('content-type', 'image/png');
        $this->actingAs(User::factory()->create(['kind' => 'customer', 'active' => true]))->get('/orders/'.$o->id.'/payment/'.$p->id)->assertNotFound();
        $verify = ['payment_id' => $p->id, 'verified' => 1, 'amount' => $this->price / 100];
        $this->action($o->id, 'approve', $verify, false)->assertForbidden();
        $this->action($o->id, 'approve', $verify)->assertSessionHasNoErrors();
        $this->action($o->id, 'approve', $verify)->assertSessionHasErrors('order');
        $this->assertDatabaseHas('orders', ['id' => $o->id, 'paid' => $this->price, 'status' => 'confirmed']);
        $this->action($o->id, 'prepare')->assertSessionHasNoErrors();
        $this->action($o->id, 'ready')->assertSessionHasNoErrors();
        $take = ['collector' => 'Brother', 'type' => 'proxy', 'verified' => '1'];
        $this->action($o->id, 'handover', $take + ['code' => 'wrong'])->assertSessionHasErrors('order');
        $this->action($o->id, 'handover', $take + ['code' => decrypt($o->pickup_code)])->assertSessionHasNoErrors();
        $this->action($o->id, 'handover', $take + ['code' => decrypt($o->pickup_code)])->assertSessionHasErrors('order');
        $this->assertDatabaseHas('orders', ['status' => 'completed', 'pickup_code' => null]);
        $this->assertDatabaseHas('inventory', ['branch_id' => $this->branch, 'variant_id' => $this->variant, 'physical' => 7, 'reserved' => 0]);
        $this->cart['token'] = (string) Str::uuid();
        $second = $this->checkout();
        $this->action($second->id, 'accept')->assertSessionHasNoErrors();
        $this->action($second->id, 'proof', $this->proof(), false)->assertSessionHasErrors('order');
    }

    public function test_expiry_releases_unpaid_quote_but_preserves_pending_transfer(): void
    {
        $o = $this->checkout();
        $this->action($o->id, 'quote', ['reason' => 'Offer', 'amount' => '10.75'])->assertSessionHasNoErrors();
        $this->action($o->id, 'acceptQuote', ['total' => 1050], false)->assertSessionHasErrors('order');
        $this->action($o->id, 'acceptQuote', ['total' => 1075], false)->assertSessionHasNoErrors();
        $this->action($o->id, 'proof', $this->proof(), false)->assertSessionHasNoErrors();
        $this->travel(2)->hours();
        Sales::expire();
        $this->assertDatabaseHas('orders', ['id' => $o->id, 'status' => 'accepted']);
        $this->action($o->id, 'rejectProof', ['payment_id' => DB::table('payments')->value('id'), 'review' => 'Unreadable'])->assertSessionHasNoErrors();
        $this->travel(2)->hours();
        Sales::expire();
        $this->assertDatabaseHas('orders', ['id' => $o->id, 'status' => 'expired']);
        $this->assertDatabaseHas('inventory', ['branch_id' => $this->branch, 'variant_id' => $this->variant, 'reserved' => 0]);
    }

    public function test_counter_cash_and_quarantined_return_then_refund_do_not_duplicate(): void
    {
        $this->actingAs($this->owner)->post('/desk/shifts', ['action' => 'open', 'amount' => 100])->assertSessionHasNoErrors();
        $this->post('/desk/counter', $this->cart + ['cashNow' => 1, 'releaseNow' => 1])->assertSessionHasNoErrors();
        $o = DB::table('orders')->first();
        $this->assertSame('completed', $o->status);
        $this->assertDatabaseHas('payments', ['shift_id' => DB::table('shifts')->value('id'), 'verified_amount' => $this->price]);
        $ret = ['line_id' => DB::table('order_lines')->value('id'), 'reason' => 'Damaged', 'condition' => 'quarantine', 'received' => '1', 'quantity' => 1];
        $this->action($o->id, 'return', $ret)->assertSessionHasNoErrors();
        $this->action($o->id, 'return', $ret)->assertSessionHasErrors('order');
        $this->assertDatabaseHas('inventory', ['branch_id' => $this->branch, 'variant_id' => $this->variant, 'physical' => 8, 'unavailable' => 1]);
        $refund = ['reason' => 'Return', 'amount' => $this->price / 100];
        $this->action($o->id, 'requestRefund', $refund)->assertSessionHasNoErrors();
        $this->action($o->id, 'requestRefund', $refund)->assertSessionHasErrors('order');
        $refund['refund_id'] = DB::table('refunds')->value('id');
        $this->action($o->id, 'approveRefund', $refund)->assertSessionHasNoErrors();
        $this->action($o->id, 'payRefund', $refund + ['verified' => 1, 'reference' => 'REFUND1', 'proof' => $this->screenshot()])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['id' => $o->id, 'refunded' => $this->price]);
    }

    public function test_partial_receipts_are_not_enough_to_release_an_order(): void
    {
        $order = $this->checkout();
        $id = $order->id;
        $this->action($id, 'accept')->assertSessionHasNoErrors();
        $this->action($id, 'cash', ['amount' => 20, 'verified' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['id' => $id, 'status' => 'accepted', 'expires_at' => null]);
        $this->action($id, 'prepare')->assertSessionHasErrors('order');
        $this->action($id, 'cash', ['amount' => $this->price / 100, 'verified' => 1])->assertSessionHasErrors('order');
        $this->action($id, 'cash', ['amount' => $this->price / 100 - 20, 'verified' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['id' => $id, 'status' => 'confirmed', 'paid' => $this->price]);
    }

    public function test_checkout_snapshots_country_settings_and_lookup_by_sku(): void
    {
        DB::table('brand_versions')->insert(['user_id' => $this->owner->id, 'data' => json_encode(['name' => 'Lighthouse', 'tax_id' => 'TX-1234', 'currency' => 'GBP', 'timezone' => 'Europe/London']), 'created_at' => now(), 'published_at' => now()]);
        $o = $this->checkout();
        $header = json_decode($o->receipt_header);
        $this->assertSame('GBP', Sales::currency($o));
        $this->assertSame('TX-1234', $header->tax_id);
        $this->assertSame('Lighthouse', $header->name);
        $this->get('/orders?q=HUB-6')->assertOk()->assertSee($o->number);
        $this->get('/orders?q=UNRELATED')->assertOk()->assertDontSee($o->number);
    }

    public function test_destination_allows_custom_providers_and_retired_accounts_reject_payment(): void
    {
        $this->actingAs($this->owner)->post('/desk/payments', ['provider' => 'Lighthouse Bank', 'holder' => 'Main store', 'account' => '555 001'])->assertSessionHasNoErrors();
        $id = DB::table('payment_accounts')->where('account', '555001')->value('id');
        $this->assertNotNull($id);
        $o = $this->checkout();
        $this->action($o->id, 'accept')->assertSessionHasNoErrors();
        $this->post('/desk/payments', ['id' => $id])->assertSessionHasNoErrors();
        $this->action($o->id, 'proof', ['account_id' => $id] + $this->proof(), false)->assertSessionHasErrors('order');
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_interrupted_transfer_pauses_expiry_until_report_is_resolved_and_other_branches_cannot_access(): void
    {
        $o = $this->checkout();
        $this->get('/orders')->assertOk();
        $this->get('/orders/'.$o->id)->assertOk();
        $this->action($o->id, 'accept')->assertSessionHasNoErrors();
        $this->action($o->id, 'reportTransfer', ['reason' => 'Lost reference'], false)->assertSessionHasNoErrors();
        $this->travel(3)->hours();
        Sales::expire();
        $this->assertDatabaseHas('orders', ['id' => $o->id, 'status' => 'accepted', 'expires_at' => null]);
        $this->action($o->id, 'cash', ['amount' => 10, 'verified' => 1])->assertSessionHasErrors('order');
        $this->get('/desk/orders?review=1')->assertOk();
        $this->get('/desk/orders/'.$o->id)->assertOk();
        $this->action($o->id, 'resolveTransfer', ['reason' => 'Reference recovered. Submit proof.', 'verified' => 1])->assertSessionHasNoErrors();
        $this->action($o->id, 'proof', $this->proof(), false)->assertSessionHasNoErrors();
        $other = DB::table('branches')->where('id', '!=', $this->branch)->value('id');
        $this->actingAs($this->owner)->withSession(['branch_id' => $other])->get('/desk/orders/'.$o->id)->assertNotFound();
    }

    public function test_stale_price_and_insufficient_stock_roll_back_and_walk_in_tracking_is_signed(): void
    {
        $this->actingAs($this->customer)->post('/checkout', ['total' => 1] + $this->cart)->assertSessionHasErrors('order');
        $this->post('/checkout', ['items' => $this->variant.':99', 'total' => 99 * $this->price] + $this->cart)->assertSessionHasErrors('stock');
        $this->assertDatabaseCount('orders', 0);
        $this->actingAs($this->owner)->post('/desk/counter', $this->cart)->assertSessionHasNoErrors();
        $o = DB::table('orders')->first();
        $this->get('/desk/orders/'.$o->id)->assertOk();
        $url = URL::temporarySignedRoute('order.track', now()->addHour(), ['order' => $o->id]);
        $this->get($url)->assertOk()->assertDontSee($o->phone);
        $this->get('/track/'.$o->id)->assertForbidden();
    }

    public function test_checkout_redirects_back_to_original_lines_and_branch_after_sign_in(): void
    {
        $path = '/checkout?items='.$this->variant.':1&branch='.$this->branch;
        $this->get($path)->assertRedirect('/login')->assertSessionHas('url.intended');
        $this->get('/login')->assertOk();
        $response = $this->post('/login', ['email' => $this->customer->email, 'password' => config('identity.demo_password')])->assertSessionHasNoErrors()->assertRedirect();
        $url = $response->headers->get('Location');
        $this->assertSame('/checkout', parse_url($url, PHP_URL_PATH));
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame($this->variant.':1', $query['items']);
        $this->assertSame((string) $this->branch, $query['branch']);
        $this->get($url)->assertOk();
    }

    public function test_published_payment_window_applies_to_acceptance_quote_counter_and_correction(): void
    {
        $this->freezeTime();
        DB::table('brand_versions')->insert(['user_id' => $this->owner->id, 'data' => json_encode(['hold_minutes' => 27]), 'created_at' => now(), 'published_at' => now()]);
        $expected = now()->addMinutes(27)->toDateTimeString();
        $o = $this->checkout();
        $this->action($o->id, 'accept')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['id' => $o->id, 'expires_at' => $expected]);
        $this->action($o->id, 'proof', $this->proof(), false)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['id' => $o->id, 'expires_at' => null]);
        $this->action($o->id, 'correctProof', ['payment_id' => DB::table('payments')->value('id'), 'review' => 'Unreadable'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['id' => $o->id, 'expires_at' => $expected]);
        $this->cart['token'] = (string) Str::uuid();
        $quoted = $this->checkout();
        $this->action($quoted->id, 'quote', ['reason' => 'Offer', 'amount' => '10.75'])->assertSessionHasNoErrors();
        $this->action($quoted->id, 'acceptQuote', ['total' => 1075], false)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['id' => $quoted->id, 'expires_at' => $expected]);
        $this->actingAs($this->owner)->post('/desk/counter', $this->cart)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['kind' => 'counter', 'expires_at' => $expected]);
    }

    public function test_shipping_requires_a_delivery_address_and_dispatch_record(): void
    {
        $fee = DB::table('branches')->find($this->branch)->delivery_fee;
        $this->cart['method'] = 'delivery';
        $this->cart['total'] += $fee;
        $this->actingAs($this->customer)->post('/checkout', $this->cart)->assertSessionHasErrors('address');
        $this->cart['address'] = 'Demo delivery address';
        $o = $this->checkout();
        $this->assertSame($fee, $o->delivery_fee);
        $this->action($o->id, 'accept')->assertSessionHasNoErrors();
        $this->action($o->id, 'cash', ['amount' => $o->total / 100, 'verified' => 1])->assertSessionHasNoErrors();
        $this->action($o->id, 'prepare')->assertSessionHasNoErrors();
        $this->action($o->id, 'ready')->assertSessionHasNoErrors();
        $this->actingAs($this->customer)->get('/orders/'.$o->id)->assertOk()->assertDontSee(decrypt($o->pickup_code));
        $record = ['collector' => 'Branch courier', 'type' => 'runner', 'verified' => '1'];
        $this->action($o->id, 'handover', ['type' => 'customer'] + $record)->assertSessionHasErrors('order');
        $this->action($o->id, 'handover', $record)->assertSessionHasErrors('packages');
        $this->action($o->id, 'handover', $record + ['packages' => 1, 'notes' => 'Recipient confirmed'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['id' => $o->id, 'status' => 'completed', 'pickup_code' => null]);
        $this->actingAs($this->customer)->get('/orders/'.$o->id)->assertOk()->assertDontSee('Recipient confirmed');
    }

    public function test_direct_checkout_preserves_bag_and_rejects_stale_currency(): void
    {
        $this->actingAs($this->customer)->post('/checkout', $this->cart + ['currency' => 'USD'])->assertSessionHasErrors('order');
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('sale_requests', 0);
        $this->post('/checkout', $this->cart + ['currency' => 'ETB', 'direct' => 1])
            ->assertSessionHasNoErrors()->assertSessionMissing('clearBasket')->assertSessionHas('store_branch', $this->branch);
    }

    public function test_pending_cancellation_blocks_fulfillment_and_automatically_requests_refund(): void
    {
        $o = $this->checkout();
        $this->action($o->id, 'accept')->assertSessionHasNoErrors();
        $this->action($o->id, 'cash', ['amount' => $this->price / 100, 'verified' => 1])->assertSessionHasNoErrors();
        $this->action($o->id, 'requestCancel', ['reason' => 'Ordered the wrong adapter'], false)->assertSessionHasNoErrors();
        $this->action($o->id, 'prepare')->assertSessionHasErrors('order');
        $this->action($o->id, 'cancel', ['reason' => 'Cancelled by customer'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['id' => $o->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('refunds', ['order_id' => $o->id, 'amount' => $this->price, 'status' => 'requested']);
        $this->assertDatabaseHas('inventory', ['branch_id' => $this->branch, 'variant_id' => $this->variant, 'reserved' => 0, 'physical' => 8]);
        $this->action($o->id, 'cancel', ['reason' => 'Duplicate'])->assertSessionHasErrors('order');
        $this->assertDatabaseCount('refunds', 1);
    }
}
