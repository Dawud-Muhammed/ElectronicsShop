<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Prepare the workspace from the active branch and the current operator's grants. */
final class BranchOverview
{
    private readonly int $branch;

    private readonly CarbonImmutable $day;

    public function __construct()
    {
        $this->branch = Desk::branch();
        $this->day = CarbonImmutable::now(Desk::brand()['timezone'])->startOfDay();
    }

    public function summary(): array
    {
        return [
            'cards' => $this->queues(),
            'day' => $this->day->format('l, j F Y'),
            'sales' => Desk::can('reports.branch_sales') ? $this->sales() : null,
            'stock' => Desk::can('stock.view') ? $this->stock() : null,
            'updates' => Desk::notices()->latest('id')->limit(5)->get(['id', 'title', 'body', 'url', 'read_at', 'created_at']),
        ];
    }

    public static function openRepairs(): Builder
    {
        return DB::table('repair_cases as c')
            ->join('device_sales as s', 's.id', '=', 'c.sale_id')
            ->join('order_lines as l', 'l.id', '=', 's.line_id')
            ->join('orders as o', 'o.id', '=', 'l.order_id')
            ->whereNull('c.closed_at');
    }

    private function queues(): array
    {
        $cards = [];
        $add = function ($name, $value, $href, $hint) use (&$cards) {
            $cards[] = compact('name', 'value', 'href', 'hint');
        };

        if (Desk::can('orders.view')) {
            $orders = DB::table('orders')->where('branch_id', $this->branch);
            if (Desk::can('payments.approve')) {
                $pending = DB::table('payments')->where('branch_id', $this->branch)->whereIn('status', ['submitted', 'review'])->select('order_id');
                $count = (clone $orders)->where(fn ($q) => $q->whereNotNull('payment_help')->orWhereIn('id', $pending))->count();
                $add('Transfer reviews', $count, '/desk/orders?review=1', 'Payments');
            }
            $counts = (clone $orders)->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');
            foreach ([
                'requested' => ['orders.accept', 'Review requests'],
                'ready' => ['orders.handover', 'Ready for handover'],
                'accepted' => ['payments.record_cash', 'Awaiting payment'],
                'confirmed' => ['orders.prepare', 'Confirmed orders'],
                'preparing' => ['orders.mark_ready', 'In preparation'],
            ] as $state => [$permission,$label]) {
                if (Desk::can($permission)) {
                    $add($label, $counts[$state] ?? 0, '/desk/orders?status='.$state, 'Orders');
                }
            }
            if (Desk::can('refunds.approve') || Desk::can('refunds.record_payout')) {
                $refunds = DB::table('refunds')->where('branch_id', $this->branch)->whereIn('status', ['requested', 'approved'])->distinct()->count('order_id');
                $add('Orders with refunds pending', $refunds, '/desk/orders?refund=1', 'Aftercare');
            }
            if (Desk::can('orders.cancel')) {
                $add('Cancellation requests', $orders->whereNotNull('cancellation')->count(), '/desk/orders?cancel=1', 'Aftercare');
            }
        }

        if (Desk::can('devices.view')) {
            $add('Open repairs', self::openRepairs()->where('o.branch_id', $this->branch)->count(), '/desk/devices?open=1', 'Service');
        }

        if (Desk::can('stock.view')) {
            $stock = DB::table('inventory as i')->where('i.branch_id', $this->branch);
            $low = (clone $stock)->join('variants as v', 'v.id', '=', 'i.variant_id')->join('products as p', 'p.id', '=', 'v.product_id')
                ->where('i.enabled', true)->where('v.active', true)->where('p.status', '!=', 'archived')
                ->whereRaw('i.physical - i.reserved - i.unavailable <= i.threshold')->count();
            $add('Low stock variants', $low, '/desk/stock?filter=low', 'Inventory');
            $add('Reserved units', $stock->sum('i.reserved'), '/desk/stock?filter=reserved', 'Inventory');
        }
        if (Desk::can('reports.cash')) {
            $date = $this->day->toDateString();
            $paid = DB::table('payments')->where('branch_id', $this->branch)->where('status', 'verified')
                ->where('verified_at', '>=', $this->day->utc())->where('verified_at', '<', $this->day->addDay()->utc())->sum('verified_amount');
            $add('Applied today', (int) $paid, "/desk/reports?report=payments&from=$date&to=$date", 'Receipts');
        }

        return $cards;
    }

    /** Aggregate at local midnight using the same completed orders and totals as the sales report. */
    private function sales(): array
    {
        $first = $this->day->subDays(29);
        $sales = DB::table('orders')->where('branch_id', $this->branch)->where('status', 'completed')
            ->where('completed_at', '>=', $first->utc())->where('completed_at', '<', $this->day->addDay()->utc())
            ->selectRaw("(completed_at AT TIME ZONE 'UTC' AT TIME ZONE ?)::date as day, SUM(total) gross, COUNT(*) orders", [$this->day->timezoneName])
            ->groupBy('day')->get()->keyBy('day');

        // Explicit zero days keep quiet periods visible and the chart scale honest.
        $points = [];
        for ($i = 0; $i < 30; $i++) {
            $date = $first->addDays($i)->toDateString();
            $points[] = ['date' => $date, 'gross' => (int) ($sales[$date]->gross ?? 0), 'orders' => $sales[$date]->orders ?? 0];
        }

        return $points;
    }

    private function stock(): object
    {
        return DB::table('inventory')->where('branch_id', $this->branch)
            ->selectRaw('COALESCE(SUM(physical),0) physical, COALESCE(SUM(reserved),0) reserved, COALESCE(SUM(unavailable),0) unavailable')->first();
    }
}
