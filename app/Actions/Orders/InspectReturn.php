<?php

namespace App\Actions\Orders;

use App\Services\Desk;
use App\Services\DeviceRegistry;
use App\Services\Sales;
use App\Services\Stock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Called inside the order transaction, after branch and permission checks. */
final class InspectReturn
{
    public static function run(Request $r, object $o): void
    {
        Desk::check('returns.open');
        $r->validate(['line_id' => 'required|integer', 'quantity' => 'required|integer|min:1', 'condition' => 'required|in:resellable,quarantine', 'reason' => 'required|string|max:300', 'received' => 'accepted']);
        $line = DB::table('order_lines')->where('order_id', $o->id)->find($r->line_id);
        $n = $r->integer('quantity');
        Sales::ensure($o->status === 'completed' && $line && $line->returned + $n <= $line->quantity, 'Check the quantity already returned.');
        $id = DB::table('order_returns')->insertGetId(['order_id' => $o->id, 'line_id' => $line->id, 'quantity' => $n, 'condition' => $r->condition, 'reason' => $r->reason, 'staff_id' => auth()->id(), 'created_at' => now()]);
        DeviceRegistry::returned($o, $line, $id, $n, $r->all());
        DB::table('order_lines')->where('id', $line->id)->increment('returned', $n);
        Stock::restock($o->branch_id, $line->variant_id, $n, 'RETURN-'.$id);
        if ($r->condition === 'quarantine') {
            Stock::move($o->branch_id, $line->variant_id, 'quarantine', $n, 'RETURN-'.$id, $r->reason);
        }
        Sales::record($o, "Returned {$n} × {$line->sku} after inspection.");
    }
}
