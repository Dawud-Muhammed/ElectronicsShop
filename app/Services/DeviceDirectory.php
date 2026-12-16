<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class DeviceDirectory
{
    // The same physical unit can be resold. Access follows the individual sale.
    public static function scope(bool $staff): Builder
    {
        if ($staff) {
            Desk::check('devices.view');
        } else {
            abort_unless(auth()->user()?->kind === 'customer', 403);
        }

        return DB::table('device_sales as s')
            ->join('devices as d', 's.device_id', '=', 'd.id')
            ->join('order_lines as l', 's.line_id', '=', 'l.id')
            ->join('orders as o', 'l.order_id', '=', 'o.id')
            ->join('branches as b', 'b.id', '=', 'o.branch_id')
            ->where($staff ? 'o.branch_id' : 'o.user_id', $staff ? Desk::branch() : auth()->id())
            ->where('o.status', 'completed');
    }

    public static function lock(int $sale, bool $staff): object
    {
        if ($staff) {
            Desk::check('devices.manage');
        }
        $row = self::scope($staff)->where('s.id', $sale)->lock('FOR UPDATE OF s')->first([
            's.*', 'l.name as product', 'd.serial', 'o.branch_id', 'o.name', 'o.phone', 'o.user_id',
        ]);
        abort_unless($row, 404);
        Sales::ensure(! $row->returned_at, 'This unit has been returned.');
        Sales::ensure((bool) DB::table('branches')->where('id', $row->branch_id)->sharedLock()->value('active'), 'This branch is closed. Please contact the store directly.');

        return $row;
    }

    public static function listing(bool $staff, string $q, bool $open): LengthAwarePaginator
    {
        $units = self::scope($staff)
            ->leftJoin('repair_cases as active', fn ($j) => $j->on('active.sale_id', '=', 's.id')->whereNull('active.closed_at'))
            ->when($open, fn ($q) => $q->whereNotNull('active.id'))
            ->select(['s.id', 's.device_id', 's.issued_at', 's.warranty_until', 's.returned_at', 'b.name as branch', 'b.active', 'b.phone as branch_phone', 'b.address',
                'd.serial', 'l.serialized', 'l.warranty_months', 'l.name', 'l.size', 'l.sku', 'l.image', 'o.number', 'o.id as order_id'])
            ->selectRaw('o.user_id IS NULL AS counter')
            ->when($staff, fn ($q) => $q->leftJoin('device_holds as h', 'h.sale_id', '=', 's.id')
                ->addSelect('o.name as buyer', 'o.phone as contact')->selectRaw("CASE WHEN h.id IS NOT NULL THEN coalesce(h.resolution,'held') END AS disposition"))
            ->when($q !== '', function ($query) use ($q, $staff) {
                $term = '%'.addcslashes($q, '\\%_').'%';
                $query->where(function ($b) use ($q, $term, $staff) {
                    foreach (['d.serial', 'l.sku', 'l.name', 'o.number'] as $key) {
                        $b->orWhere($key, 'ilike', $term);
                    }
                    if ($staff) {
                        $b->orWhere('o.name', 'ilike', $term)->orWhere('o.phone', 'ilike', $term);
                    }
                    $b->orWhereExists(fn ($im) => $im->selectRaw('1')->from('device_identifiers')->whereColumn('device_id', 'd.id')->where('imei', $q))
                        ->orWhereExists(fn ($rc) => $rc->selectRaw('1')->from('repair_cases as rc')->leftJoin('orders as so', 'rc.service_order_id', '=', 'so.id')->whereColumn('rc.sale_id', 's.id')
                            ->where(fn ($t) => $t->where('rc.reference', 'ilike', $term)->orWhere('so.number', 'ilike', $term)));
                });
            })
            ->orderByRaw('active.updated_at DESC NULLS LAST')->orderByDesc('s.id')
            ->paginate(12)->withQueryString();

        $page = $units->getCollection();
        $identifiers = DB::table('device_identifiers')->whereIn('device_id', $page->pluck('device_id'))->orderBy('slot')
            ->get(['device_id', 'imei'])->groupBy('device_id');
        $cases = DB::table('repair_cases as c')->leftJoin('orders as so', 'c.service_order_id', '=', 'so.id')->whereIn('c.sale_id', $page->pluck('id'))
            ->orderByDesc('c.id')->get(['c.*', 'so.number as invoice', 'so.status as payment', 'so.cancellation as pending_cancel']);
        $updates = DB::table('repair_updates')->whereIn('case_id', $cases->pluck('id'))->orderByDesc('id')->get(['case_id', 'message', 'created_at', 'status'])->groupBy('case_id');
        foreach ($cases as $case) {
            $case->pending_cancel = (bool) $case->pending_cancel;
            $case->timeline = $updates->get($case->id, []);
        }
        $tickets = $cases->groupBy('sale_id');
        $page->each(function ($sale) use ($tickets, $identifiers) {
            $sale->imeis = $identifiers->get($sale->device_id, collect())->map(fn ($i) => '•••• '.substr($i->imei, -4))->all();
            $sale->covered = ! $sale->returned_at && $sale->warranty_until && now()->lt($sale->warranty_until);
            $sale->tickets = $tickets->get($sale->id, []);
            foreach ($sale->tickets as $ticket) {
                $ticket->eligible = $sale->warranty_until && $ticket->created_at < $sale->warranty_until;
            }
            unset($sale->device_id);
        });

        return $units;
    }
}
