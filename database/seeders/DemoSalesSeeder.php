<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\DeviceDirectory;
use App\Services\DeviceRegistry;
use App\Services\RepairWorkflow;
use App\Services\Sales;
use App\Services\Stock;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Backdated example transactions for an empty demo shop. Never reset a live ledger. */
final class DemoSalesSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'demo') || ! config('identity.sample_sales') || DB::table('orders')->exists()) {
            return;
        }

        DB::transaction(function () {
            $branch = DB::table('branches')->where('code', 'BDR')->value('id');
            $cashier = User::whereEmail('cashier@electronics.test')->firstOrFail();
            $customer = User::whereEmail('customer@electronics.test')->firstOrFail();
            $prior = Auth::user();
            try {
                Auth::setUser($cashier);
                foreach ([6 => 'PW46', 5 => 'NX-PRO-256', 4 => 'H1-TI', 3 => 'AB14-512', 2 => 'AB-PRO-W', 1 => 'NX-PRO-512', 0 => 'PW46'] as $ago => $sku) {
                    $at = now(Sales::timezone())->subDays($ago)->utc();
                    Carbon::withTestNow($at, function () use ($ago, $sku, $customer, $branch, $cashier) {
                        $variant = DB::table('variants')->where('sku', $sku)->value('id');
                        $line = Sales::items($variant.':1')->first();
                        $buyer = in_array($ago, [4, 5], true) ? $customer : null;
                        $name = $buyer?->name ?? 'Counter customer';
                        $order = Sales::open($branch, $buyer?->id, $buyer ? 'retail' : 'counter', [
                            'number' => 'ES-DEMO-'.(107 - $ago), 'name' => $name, 'phone' => $buyer?->phone,
                            'status' => 'completed', 'paid' => $line->price, 'total' => $line->price, 'completed_at' => now(), 'pickup_code' => null,
                            'handover' => json_encode(['name' => $name, 'type' => 'customer', 'staff_id' => $cashier->id, 'notes' => 'Demo transaction', 'packages' => null]),
                        ]);
                        $line->id = DB::table('order_lines')->insertGetId((array) $line + ['order_id' => $order->id]);
                        Stock::reserve($branch, $variant, 1, $order->number);
                        Stock::issue($branch, $variant, 1, $order->number);
                        DeviceRegistry::issue($order, $line, ['serials_'.$variant => 'ES-DEMO-'.$sku.'-'.$ago]);
                        $receipt = 'RC-'.$order->number;
                        DB::table('payments')->insert([
                            'order_id' => $order->id, 'branch_id' => $branch, 'submitted_by' => $cashier->id, 'verified_by' => $cashier->id,
                            'amount' => $line->price, 'verified_amount' => $line->price, 'provider' => 'Cash', 'status' => 'verified',
                            'reference' => $receipt, 'receipt' => $receipt, 'verified_at' => now(), 'paid_on' => now(Sales::timezone())->toDateString(),
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                        DB::table('order_events')->insert(['order_id' => $order->id, 'actor_id' => $cashier->id, 'status' => 'completed',
                            'message' => 'Demo order paid and collected at the shop.', 'total' => $line->price, 'created_at' => now()]);
                    });
                }
                Auth::setUser($customer);
                $variant = DB::table('variants')->where('sku', 'HUB-6')->value('id');
                $line = Sales::items($variant.':1')->first();
                $request = Sales::open($branch, $customer->id, 'retail', [
                    'number' => 'ES-DEMO-108', 'name' => $customer->name, 'phone' => $customer->phone, 'total' => $line->price,
                ]);
                Stock::reserve($branch, $variant, 1, $request->number);
                DB::table('order_lines')->insert((array) $line + ['order_id' => $request->id]);
                Sales::record($request, 'Order requested. Wait for branch acceptance before paying.', [], 'orders.accept');

                $unit = DeviceDirectory::scope(false)->where('l.sku', 'H1-TI')->value('s.id');
                RepairWorkflow::open(DeviceDirectory::lock($unit, false), 'The left earcup cuts out when I move. Please check the connection.');
            } finally {
                $prior ? Auth::setUser($prior) : Auth::forgetUser();
            }
        });
    }
}
