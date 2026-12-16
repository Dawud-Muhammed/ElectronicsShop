<?php

namespace App\Actions\Orders;

use App\Services\DeviceRegistry;
use App\Services\Sales;
use App\Services\Stock;
use Illuminate\Support\Facades\DB;

/** Called inside the order transaction, after branch and permission checks. */
final class HandOverOrder
{
    public static function run(array $fields, object $o, string $name, string $type, ?string $notes, ?int $packages = null): void
    {
        Sales::ensure($o->status === 'ready' && ! $o->cancellation && $o->paid === $o->total && ! Sales::pending($o->id), 'Complete preparation and settle the balance before collection.');
        foreach (DB::table('order_lines')->where('order_id', $o->id)->orderBy('variant_id')->get() as $line) {
            DeviceRegistry::issue($o, $line, $fields);
            Stock::issue($o->branch_id, $line->variant_id, $line->quantity, $o->number);
        }
        Sales::record($o, $type === 'runner' ? 'Handed to the delivery representative. Contact the branch about delivery.' : 'Collected at the shop.', [
            'status' => 'completed', 'pickup_code' => null, 'completed_at' => now(), 'handover' => json_encode(['name' => $name, 'type' => $type, 'staff_id' => auth()->id(), 'notes' => $notes, 'packages' => $packages]),
        ]);
    }
}
