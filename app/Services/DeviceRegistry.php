<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Called in the order transaction. Stock stays quantity-based until handover.
 * A return retires a sale, never the underlying unit or its service history.
 */
final class DeviceRegistry
{
    public static function issue(object $order, object $line, array $fields): void
    {
        if (! $line->serialized && ! $line->warranty_months) {
            return;
        }
        $units = $line->serialized
            ? self::parse($line, $fields, $line->quantity)
            : array_map(fn () => ['#'.Str::upper(Str::random(15))], range(1, $line->quantity));

        $issued = now();
        $ends = $line->warranty_months ? $issued->copy()->addMonthsNoOverflow($line->warranty_months) : null;
        foreach ($units as $unit) {
            $serial = array_shift($unit);
            $first = DB::table('devices')->insertOrIgnore([
                'variant_id' => $line->variant_id, 'serial' => $serial, 'created_at' => $issued,
            ]);
            $device = DB::table('devices')->where('serial', $serial)->lockForUpdate()->first();
            if (! $device || $device->variant_id !== $line->variant_id) {
                self::invalid('Check the serial number. That identifier belongs to another model.');
            }
            if ($first) {
                foreach ($unit as $i => $imei) {
                    if (! DB::table('device_identifiers')->insertOrIgnore(['device_id' => $device->id, 'imei' => $imei, 'slot' => $i + 1])) {
                        self::invalid('That IMEI is already registered. Check both slots and the device serial.');
                    }
                }
            } elseif ($unit !== DB::table('device_identifiers')->where('device_id', $device->id)->orderBy('slot')->pluck('imei')->all()) {
                self::invalid('The IMEIs differ from the earlier registration for this serial.');
            }

            if (! $first) {
                // Serialize against a concurrent return before checking its disposition.
                DB::table('device_sales')->where('device_id', $device->id)->orderByDesc('id')->lockForUpdate()->first();
                $blocked = DB::table('device_holds as h')->join('device_sales as s', 's.id', '=', 'h.sale_id')
                    ->where('s.device_id', $device->id)
                    ->where(fn ($q) => $q->whereNull('h.resolution')->orWhere('h.resolution', 'discard'))->exists();
                if ($blocked) {
                    self::invalid('That serial is quarantined or written off. Choose a different unit.');
                }
            }

            if (! DB::table('device_sales')->insertOrIgnore([
                'device_id' => $device->id, 'line_id' => $line->id, 'issued_at' => $issued, 'warranty_until' => $ends,
            ])) {
                self::invalid('That unit has already been issued. Check for duplicate serials.');
            }
            Desk::audit('device.issued', 'device', $device->id, ['order' => $order->id], $order->branch_id);
        }
    }

    public static function returned(object $order, object $line, int $returnId, int $quantity, array $fields): void
    {
        if (! $line->serialized && ! $line->warranty_months) {
            return;
        }
        $query = DB::table('device_sales as s')->join('devices as d', 's.device_id', '=', 'd.id')
            ->where('s.line_id', $line->id)->whereNull('s.returned_at')->orderBy('s.id')->lock('FOR UPDATE OF s');
        if ($line->serialized) {
            $serials = array_column(self::parse($line, $fields, $quantity, true), 0);
            $query->whereIn('d.serial', $serials);
        } else {
            $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from('repair_cases')->whereColumn('sale_id', 's.id')->whereNull('closed_at'));
        }
        $records = $query->limit($quantity)->get(['s.id', 's.device_id']);
        if ($records->count() !== $quantity) {
            self::invalid('Match each returned unit to an available unit on this order.');
        }
        if (DB::table('repair_cases')->whereIn('sale_id', $records->pluck('id'))->whereNull('closed_at')->exists()) {
            self::invalid('Close the open service ticket before accepting this return.');
        }
        DB::table('device_sales')->whereIn('id', $records->pluck('id'))->update(['returned_at' => now(), 'return_id' => $returnId]);
        if ($line->serialized && DB::table('order_returns')->where('id', $returnId)->value('condition') === 'quarantine') {
            DB::table('device_holds')->insert($records->map(fn ($row) => ['sale_id' => $row->id, 'created_at' => now()])->all());
        }
        foreach ($records as $row) {
            Desk::audit('device.returned', 'device', $row->device_id, ['order' => $order->id, 'return' => $returnId], $order->branch_id);
        }
    }

    /** The caller holds the branch inventory row and applies the quantity change in this transaction. */
    public static function resolveQuarantine(int $branchId, int $variantId, string $action, int $quantity, mixed $serialInput = null): void
    {
        Stock::ensure(in_array($action, ['restore', 'discard'], true), 'Select a quarantine action.');
        Stock::ensure($serialInput === null || (is_string($serialInput) && strlen($serialInput) <= 16000), 'Enter serial numbers one per line.');
        $serials = filled($serialInput) ? array_map('trim', preg_split('/\R/', trim(strtoupper($serialInput)))) : [];
        $held = DB::table('device_holds as h')->join('device_sales as s', 'h.sale_id', '=', 's.id')
            ->join('devices as d', 's.device_id', '=', 'd.id')->join('order_lines as l', 's.line_id', '=', 'l.id')
            ->join('orders as o', 'l.order_id', '=', 'o.id')
            ->where('o.branch_id', $branchId)->where('d.variant_id', $variantId)->whereNull('h.resolution');
        $inventory = Stock::locked($branchId, $variantId);
        $unassigned = $inventory->unavailable - (clone $held)->count();
        Stock::ensure($quantity >= count($serials) && $quantity - count($serials) <= $unassigned, 'Include one serial per quarantined return. The remaining quantity cannot exceed the untracked quarantine balance.');
        if (! $serials) {
            return;
        }
        $rows = $held->whereIn('d.serial', $serials)->lock('FOR UPDATE OF h')->get(['h.id']);
        Stock::ensure($rows->count() === count($serials), 'Match each serial to a distinct quarantined return at this branch.');
        DB::table('device_holds')->whereIn('id', $rows->pluck('id'))->update([
            'resolution' => $action, 'resolved_by' => auth()->id(), 'resolved_at' => now(),
        ]);
        foreach ($rows as $hold) {
            Desk::audit('device.'.$action, 'device_hold', $hold->id, [], $branchId);
        }
    }

    private static function parse(object $line, array $fields, int $quantity, bool $returning = false): array
    {
        $raw = $fields['serials_'.$line->variant_id] ?? null;
        if (! is_string($raw) || strlen($raw) > 16000) {
            self::invalid('Enter the serial numbers for '.$line->sku.'.');
        }
        $rows = preg_split('/\R/', trim($raw));
        if (count($rows) !== $quantity) {
            self::invalid('Enter one serial per line for '.$line->sku.' ('.$quantity.' required).');
        }
        $units = [];
        foreach ($rows as $rawUnit) {
            $values = array_map('trim', explode(',', strtoupper($rawUnit)));
            if (! preg_match('/^[A-Z0-9][A-Z0-9._\/-]{1,79}$/D', $values[0]) || count($values) > ($returning ? 1 : 3)) {
                self::invalid('Use 2–80 letters, digits, periods, slashes, dashes or underscores per serial. Include IMEIs only at handover.');
            }
            foreach (array_slice($values, 1) as $imei) {
                if (! preg_match('/^\d{15}$/D', $imei)) {
                    self::invalid('Each optional IMEI must contain 15 digits.');
                }
            }
            $units[] = $values;
        }

        return $units;
    }

    private static function invalid(string $message): never
    {
        throw ValidationException::withMessages(['serials' => $message]);
    }
}
