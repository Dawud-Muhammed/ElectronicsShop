<?php

namespace App\Actions\Orders;

use App\Http\Requests\CheckoutRequest;
use App\Services\Desk;
use App\Services\Sales;
use App\Services\Settlement;
use App\Services\Stock;
use Illuminate\Support\Facades\DB;

/** Called inside the order transaction, after branch and permission checks. */
final class PlaceOrder
{
    public static function run(CheckoutRequest $r, bool $staff): int
    {
        $branch = $r->integer('branch_id');
        if ($staff) {
            abort_unless(Desk::branch() === $branch, 403);
        }
        $b = DB::table('branches')->sharedLock()->find($branch);
        $delivery = $r->input('method') === 'delivery';
        Sales::ensure($b && $b->active && ($delivery ? $b->delivery : ($staff || $b->pickup)), 'This collection option is unavailable at this branch.');
        $lines = Sales::items($r->items);
        $fee = $delivery ? $b->delivery_fee : 0;
        $total = $lines->sum(fn ($line) => $line->price * $line->quantity) + $fee;
        Sales::ensure($total === $r->integer('total'), 'Prices have changed. Refresh and check the new total before ordering.');
        $o = Sales::open($branch, $staff ? null : auth()->id(), $staff ? 'counter' : 'retail', [
            'name' => $r->name, 'phone' => $r->phone, 'method' => $r->input('method'), 'address' => $delivery ? $r->address : null,
            'total' => $total, 'delivery_fee' => $fee, 'status' => $staff ? 'accepted' : 'requested',
        ]);
        Sales::ensure(! $r->filled('currency') || Sales::currency($o) === $r->currency,
            'The shop currency has changed. Refresh the order before confirming.');
        foreach ($lines as $line) {
            Stock::reserve($branch, $line->variant_id, $line->quantity, $o->number);
            DB::table('order_lines')->insert((array) $line + ['order_id' => $o->id]);
        }
        Sales::record($o, $staff ? 'Counter sale opened.' : 'Order requested. Please wait for branch acceptance before paying.', $staff ? ['expires_at' => Settlement::deadline($o)] : [], $staff ? null : 'orders.accept');
        if ($staff && $r->boolean('cashNow')) {
            Desk::check('payments.record_cash');
            Settlement::cash($o, $total);
            if (! $delivery && $r->boolean('releaseNow')) {
                Desk::check('orders.handover');
                Sales::record($o, 'Prepared at the counter.', ['status' => 'ready']);
                HandOverOrder::run($r->all(), $o, $r->name, 'customer', 'Cash counter handover');
            }
        }

        return $o->id;
    }
}
