<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A report has one scoped source for the grid, summaries and export.
 * All SQL identifiers and aggregate expressions below are application constants.
 */
final class ReportData
{
    // Permission, menu section, title, local date filter, explanation.
    public const CATALOGUE = [
        'sales' => ['reports.branch_sales', 'Sales', 'Completed sales', 'Handover', 'Each collected order counts once at the agreed total. Payments and refunds have separate ledgers.'],
        'orders' => ['reports.branch_sales', 'Sales', 'Order book', 'Order', 'Current state of orders opened in this period. Requested and quoted amounts are still provisional.'],
        'branches' => ['reports.branch_sales', 'Sales', 'Branch performance', 'Handover', 'Completed orders and gross sales by branch and sales channel, including delivery and price adjustments.'],
        'products' => ['reports.branch_sales', 'Sales', 'Product performance', 'Handover', 'Original item prices before order adjustments and delivery. Returns show all units returned to date against those sales.'],
        'payments' => ['reports.cash', 'Money', 'Verified payments', 'Verification', 'Only verified receipts are included. Excess is money received above the balance and is separate from the amount applied.'],
        'outstanding' => ['reports.cash', 'Money', 'Outstanding balances', null, 'Accepted orders with money still due. Proof under review does not reduce the balance until verified.'],
        'refunds' => ['reports.cash', 'Money', 'Refunds', 'Payout', 'Only completed payouts affect the amount returned. Pending decisions are listed separately under Refund requests.'],
        'refund-requests' => ['reports.cash', 'Money', 'Refund requests', 'Request', 'Review active and resolved claims by request date. Approved amounts still await payment.'],
        'shifts' => ['reports.cash', 'Money', 'Cash shifts', 'Opening', 'Cash is counted against the expected amount at close. A negative difference indicates a shortage.'],
        'inventory' => ['reports.inventory', 'Stock', 'Inventory valuation', null, 'Physical units at current prices. Retail value includes reserved and unavailable stock. Cost requires separate permission.'],
        'low-stock' => ['reports.inventory', 'Stock', 'Low stock', null, 'Enabled variants at or below the branch threshold. Available stock excludes holds and unavailable units.'],
        'movements' => ['reports.inventory', 'Stock', 'Stock movements', 'Movement', 'The quantity belongs to the operation shown. Physical, held and unavailable counts are the balances after that operation.'],
        'returns' => ['reports.branch_sales', 'Sales', 'Returns by model', 'Return', 'Units received back in this period, at their original item prices. For actual money paid back use the refunds ledger.'],
        'repairs' => ['reports.branch_sales', 'Operations', 'Service by model', 'Request', 'Requests opened in this period by model and branch. Warranty eligibility reflects coverage on the request date.'],
        'activity' => ['reports.branch_sales', 'Operations', 'Staff activity', 'Activity', 'Staff actions grouped by actor and record type. Only the audit viewer shows individual changes.'],
        'audit' => ['audit.view_branch', 'Operations', 'Audit history', 'Activity', 'Recorded actions and selected changes. Private evidence, credentials and device identifiers are excluded.'],
    ];

    private const MONEY = [
        'total', 'delivery', 'adjustment', 'gross', 'paid', 'due', 'received', 'applied', 'excess',
        'amount', 'opening', 'expected', 'counted', 'difference', 'retail', 'cost', 'payout',
    ];

    private readonly Builder $query;

    public readonly array $columns;

    public readonly ?string $facet;

    private array $metrics;

    private array $sort;

    public function __construct(
        private readonly string $name,
        private readonly array $branches,
        private readonly array $filters,
        private readonly bool $showCost,
        private readonly bool $includeGlobal,
        private readonly string $timezone,
    ) {
        [$query, $labels, $this->metrics, $this->facet, $this->sort] = match ($name) {
            'sales', 'orders', 'branches', 'products', 'outstanding' => $this->orders(),
            'payments' => $this->payments(),
            'refunds', 'refund-requests' => $this->refunds(),
            'shifts' => $this->shifts(),
            'inventory', 'low-stock', 'movements' => $this->inventory(),
            'returns' => $this->returns(),
            'repairs' => $this->repairs(),
            'activity', 'audit' => $this->history(),
        };
        $this->columns = array_map(fn ($key, $label) => [
            'key' => $key, 'label' => $label, 'type' => match (true) {
                in_array($key, self::MONEY, true) => 'money',
                str_ends_with($key, '_at') => 'datetime',
                $key === 'status' => 'status',
                default => 'text',
            },
        ], array_keys($labels), array_values($labels));

        $this->query = DB::query()->fromSub($query, 'report_rows');
        if ($filters['q'] !== '') {
            $needle = '%'.addcslashes($filters['q'], '\\%_').'%';
            $this->query->where(function (Builder $q) use ($labels, $needle) {
                foreach (array_keys($labels) as $key) {
                    if (in_array($key, ['details', 'ip'], true)) {
                        continue;
                    }
                    $q->orWhereRaw('CAST("'.$key.'" AS text) ILIKE ?', [$needle]);
                }
            });
        }
    }

    public function options(): array
    {
        if (! $this->facet) {
            return [];
        }

        return (clone $this->query)->whereNotNull($this->facet)
            ->distinct()->orderBy($this->facet)->pluck($this->facet)->all();
    }

    public function rows(): Builder
    {
        $rows = clone $this->query;
        if ($this->facet && $this->filters['value'] !== '') {
            $rows->where($this->facet, $this->filters['value']);
        }
        foreach ($this->sort as $key => $direction) {
            $rows->orderBy($key, $direction);
        }

        return $rows->orderByDesc('row_id');
    }

    public function totals(): array
    {
        $q = $this->rows()->reorder();
        foreach ($this->metrics as $index => [, $expression]) {
            $q->selectRaw("$expression AS m$index");
        }
        $row = (array) $q->first();
        $result = [];
        foreach ($this->metrics as $index => $metric) {
            $result[] = ['label' => $metric[0], 'value' => $row['m'.$index] ?? (($metric[2] ?? null) === 'rate' ? null : 0), 'type' => $metric[2] ?? 'number'];
        }

        return $result;
    }

    // Restrict the driving table before aggregation. Date bounds are inclusive in the shop's calendar.
    private function source(string $table, string $branch, ?string $date = null): Builder
    {
        $q = DB::table($table)->leftJoin('branches as b', 'b.id', '=', $branch)
            ->where(function (Builder $q) use ($branch) {
                $q->whereIn($branch, $this->branches);
                if ($this->includeGlobal && $this->name === 'audit') {
                    $q->orWhereNull($branch);
                }
            });
        if ($date) {
            foreach (['from', 'to'] as $bound) {
                if (! $this->filters[$bound]) {
                    continue;
                }
                $at = CarbonImmutable::parse($this->filters[$bound], $this->timezone)->startOfDay();
                if ($bound === 'to') {
                    $at = $at->addDay();
                }
                $q->where($date, $bound === 'from' ? '>=' : '<',
                    $at->utc());
            }
        }

        return $q;
    }

    private function orders(): array
    {
        $date = match ($this->name) {
            'orders' => 'o.created_at',
            'outstanding' => null,
            default => 'o.completed_at',
        };
        $q = $this->source('orders as o', 'o.branch_id', $date);
        $base = ['number' => 'Order', 'branch' => 'Branch', 'channel' => 'Channel'];
        if ($this->name === 'orders') {
            return [
                $q->selectRaw('o.id row_id, o.created_at, o.number, b.name branch, o.kind channel, o.status, o.method, o.total, o.completed_at'),
                ['created_at' => 'Opened'] + $base + ['status' => 'Status', 'method' => 'Handover', 'total' => 'Order amount', 'completed_at' => 'Completed'],
                [['Orders', 'COUNT(*)'], ['Completed', "COUNT(*) FILTER (WHERE status = 'completed')"],
                    ['Cancelled', "COUNT(*) FILTER (WHERE status = 'cancelled')"], ['Awaiting acceptance', "COUNT(*) FILTER (WHERE status IN ('requested','quoted'))"]],
                'status', ['created_at' => 'desc'],
            ];
        }
        if ($this->name === 'outstanding') {
            return [
                $q->whereIn('o.status', Sales::WAITING)->whereColumn('o.paid', '<', 'o.total')
                    ->selectRaw('o.id row_id, o.number, b.name branch, o.kind channel, o.status, o.total, o.paid, o.total-o.paid due, o.created_at'),
                $base + ['status' => 'Status', 'total' => 'Agreed', 'paid' => 'Applied', 'due' => 'Due', 'created_at' => 'Opened'],
                [['Orders', 'COUNT(*)'], ['Agreed', 'SUM(total)', 'money'], ['Applied', 'SUM(paid)', 'money'], ['Still due', 'SUM(due)', 'money']],
                'status', ['due' => 'desc'],
            ];
        }
        $q->where('o.status', 'completed')->whereNotNull('o.completed_at');
        if ($this->name === 'branches') {
            return [
                $q->selectRaw('MAX(o.id) row_id, b.name branch, b.code, o.kind channel, COUNT(*) orders, SUM(o.total) gross, SUM(o.delivery_fee) delivery, SUM(o.adjustment) adjustment')
                    ->groupBy('b.id', 'o.kind'),
                ['branch' => 'Branch', 'code' => 'Code', 'channel' => 'Channel', 'orders' => 'Orders', 'gross' => 'Gross sales', 'delivery' => 'Delivery', 'adjustment' => 'Adjustments'],
                [['Branches', 'COUNT(DISTINCT code)'], ['Orders', 'SUM(orders)'], ['Gross sales', 'SUM(gross)', 'money'], ['Delivery', 'SUM(delivery)', 'money']],
                'channel', ['gross' => 'desc'],
            ];
        }
        if ($this->name === 'products') {
            return [
                $q->join('order_lines as l', 'l.order_id', '=', 'o.id')
                    ->selectRaw('MAX(l.id) row_id, b.name branch, l.sku, l.name product, l.size, SUM(l.quantity) units, SUM(l.returned) returned, SUM(l.quantity*l.price) gross')
                    ->groupBy('b.id', 'l.variant_id', 'l.sku', 'l.name', 'l.size'),
                ['product' => 'Product', 'sku' => 'SKU', 'size' => 'Variant', 'branch' => 'Branch', 'units' => 'Sold', 'returned' => 'Returned', 'gross' => 'Item sales'],
                [['Units sold', 'SUM(units)'], ['Returned', 'SUM(returned)'], ['Kept', 'SUM(units-returned)'], ['Item sales', 'SUM(gross)', 'money']],
                'size', ['units' => 'desc', 'gross' => 'desc'],
            ];
        }

        return [
            $q->selectRaw('o.id row_id, o.completed_at, o.number, b.name branch, o.kind channel, o.method, o.delivery_fee delivery, o.adjustment, o.total'),
            ['completed_at' => 'Completed'] + $base + ['method' => 'Handover', 'delivery' => 'Delivery', 'adjustment' => 'Adjustment', 'total' => 'Gross sales'],
            [['Gross sales', 'SUM(total)', 'money'], ['Completed orders', 'COUNT(*)'], ['Delivery', 'SUM(delivery)', 'money'], ['Adjustments', 'SUM(adjustment)', 'money']],
            'channel', ['completed_at' => 'desc'],
        ];
    }

    private function payments(): array
    {
        $q = $this->source('payments as p', 'p.branch_id', 'p.verified_at')
            ->join('orders as o', 'o.id', '=', 'p.order_id')->whereColumn('p.branch_id', 'o.branch_id')
            ->where('p.status', 'verified')->whereNotNull('p.verified_at')
            ->leftJoin('users as u', 'u.id', '=', 'p.verified_by');

        return [
            $q->selectRaw('p.id row_id, p.verified_at, p.receipt, o.number, b.name branch, p.provider, u.name verifier,
                p.verified_amount+p.excess received, p.verified_amount applied, p.excess'),
            ['verified_at' => 'Verified', 'receipt' => 'Receipt', 'number' => 'Order', 'branch' => 'Branch', 'provider' => 'Provider', 'verifier' => 'Verified by', 'received' => 'Received', 'applied' => 'Applied', 'excess' => 'Excess'],
            [['Received', 'SUM(received)', 'money'], ['Applied', 'SUM(applied)', 'money'], ['Excess', 'SUM(excess)', 'money'], ['Receipts', 'COUNT(*)']],
            'provider', ['verified_at' => 'desc'],
        ];
    }

    private function refunds(): array
    {
        $settled = $this->name === 'refunds';
        $date = $settled ? 'r.refunded_at' : 'r.created_at';
        $q = $this->source('refunds as r', 'r.branch_id', $date)
            ->join('orders as o', 'o.id', '=', 'r.order_id')->whereColumn('r.branch_id', 'o.branch_id')
            ->leftJoin('users as u', 'u.id', '=', 'r.paid_by')
            ->when($settled, fn ($q) => $q->where('r.status', 'refunded')->whereNotNull('r.refunded_at'));

        return [
            $q->selectRaw("r.id row_id, $date event_at, o.number, b.name branch, r.status, r.amount, u.name cashier,
                CASE WHEN r.status = 'refunded' THEN r.amount ELSE 0 END payout"),
            ['event_at' => $settled ? 'Paid' : 'Requested', 'number' => 'Order', 'branch' => 'Branch', 'status' => 'Status', 'amount' => 'Amount', 'cashier' => 'Paid by'],
            $settled ? [['Paid out', 'SUM(payout)', 'money'], ['Refunds', 'COUNT(*)'], ['Orders', 'COUNT(DISTINCT number)']]
                : [['Requests', 'COUNT(*)'], ['In review', "SUM(amount) FILTER (WHERE status='requested')", 'money'],
                    ['Awaiting payout', "SUM(amount) FILTER (WHERE status='approved')", 'money'], ['Paid out', 'SUM(payout)', 'money']],
            $settled ? null : 'status', ['event_at' => 'desc'],
        ];
    }

    private function shifts(): array
    {
        $q = $this->source('shifts as s', 's.branch_id', 's.created_at')
            ->join('users as u', 'u.id', '=', 's.user_id');

        return [
            $q->selectRaw("s.id row_id, s.created_at, s.closed_at, b.name branch, u.name cashier, s.opening, s.expected, s.counted, s.counted-s.expected difference,
                CASE WHEN s.closed_at IS NULL THEN 'open' WHEN s.reviewer_id IS NOT NULL THEN 'reviewed'
                WHEN s.counted<>s.expected THEN 'discrepancy' ELSE 'balanced' END status"),
            ['created_at' => 'Opened', 'cashier' => 'Cashier', 'branch' => 'Branch', 'status' => 'Status', 'opening' => 'Opening', 'expected' => 'Expected', 'counted' => 'Counted', 'difference' => 'Difference', 'closed_at' => 'Closed'],
            [['Shifts', 'COUNT(*)'], ['Open', "COUNT(*) FILTER (WHERE status='open')"], ['Need review', "COUNT(*) FILTER (WHERE status='discrepancy')"], ['Net difference', 'SUM(difference)', 'money']],
            'status', ['created_at' => 'desc'],
        ];
    }

    private function inventory(): array
    {
        $base = ['sku' => 'SKU', 'product' => 'Product', 'size' => 'Variant', 'branch' => 'Branch'];
        $counts = ['physical' => 'Physical', 'reserved' => 'Held', 'unavailable' => 'Unavailable'];
        $history = $this->name === 'movements';
        $q = $this->source($history ? 'stock_movements as i' : 'inventory as i', 'i.branch_id', $history ? 'i.created_at' : null)
            ->join('variants as v', 'v.id', '=', 'i.variant_id')->join('products as p', 'p.id', '=', 'v.product_id')
            ->selectRaw('i.id row_id, b.name branch, v.sku, v.size, p.name product, i.physical, i.reserved, i.unavailable');

        if ($history) {
            return [
                $q->leftJoin('users as u', 'u.id', '=', 'i.user_id')
                    ->selectRaw('i.created_at, i.type operation, i.quantity, i.reference, u.name actor'),
                ['created_at' => 'Recorded', 'operation' => 'Operation', 'quantity' => 'Quantity'] + $base + $counts + ['reference' => 'Reference', 'actor' => 'Actor'],
                [['Entries', 'COUNT(*)'], ['SKUs', 'COUNT(DISTINCT sku)'], ['Received', "SUM(quantity) FILTER (WHERE operation='receive')"], ['Issued', "SUM(quantity) FILTER (WHERE operation='issue')"]],
                'operation', ['created_at' => 'desc'],
            ];
        }
        $q->selectRaw('p.category, i.physical-i.reserved-i.unavailable available, i.threshold');
        $labels = $base + ['category' => 'Category', 'available' => 'Available'] + $counts + ['threshold' => 'Threshold'];
        if ($this->name === 'low-stock') {
            return [
                $q->where('i.enabled', true)->where('v.active', true)->where('p.status', '!=', 'archived')
                    ->whereRaw('i.physical-i.reserved-i.unavailable <= i.threshold'),
                $labels,
                [['Stock lines', 'COUNT(*)'], ['Out of stock', 'COUNT(*) FILTER (WHERE available=0)'], ['Held units', 'SUM(reserved)'], ['Unavailable', 'SUM(unavailable)']],
                'category', ['available' => 'asc', 'sku' => 'asc'],
            ];
        }
        $metrics = [['Physical units', 'SUM(physical)'], ['Available', 'SUM(available)'], ['Retail value', 'SUM(retail)', 'money']];
        $q->selectRaw('i.physical * v.price retail');
        $labels['retail'] = 'Retail value';
        if ($this->showCost) {
            $q->selectRaw('i.physical * v.cost cost');
            $labels['cost'] = 'Cost value';
            $metrics[] = ['Cost value', 'SUM(cost)', 'money'];
        }

        return [$q, $labels, $metrics, 'category', ['retail' => 'desc']];
    }

    private function returns(): array
    {
        $q = $this->source('orders as o', 'o.branch_id', 'r.created_at')
            ->join('order_returns as r', 'o.id', '=', 'r.order_id')
            ->join('order_lines as l', 'l.id', '=', 'r.line_id')->whereColumn('l.order_id', 'o.id');

        return [
            $q->selectRaw('MAX(r.id) row_id, b.name branch, l.sku, l.name product, l.size, r.condition, SUM(r.quantity) units,
                MAX(r.created_at) latest_at, SUM(r.quantity*l.price) gross, COUNT(DISTINCT r.order_id) orders')
                ->groupBy('b.id', 'l.variant_id', 'l.sku', 'l.name', 'l.size', 'r.condition'),
            ['product' => 'Product', 'sku' => 'SKU', 'size' => 'Variant', 'branch' => 'Branch', 'condition' => 'Condition',
                'units' => 'Returned units', 'orders' => 'Orders', 'gross' => 'Item value', 'latest_at' => 'Latest return'],
            [['Units returned', 'SUM(units)'], ['SKUs', 'COUNT(DISTINCT sku)'], ['Item value', 'SUM(gross)', 'money']],
            'condition', ['units' => 'desc', 'latest_at' => 'desc'],
        ];
    }

    private function repairs(): array
    {
        $q = $this->source('orders as o', 'o.branch_id', 'c.created_at')
            ->join('order_lines as l', 'l.order_id', '=', 'o.id')
            ->join('device_sales as s', 's.line_id', '=', 'l.id')
            ->join('repair_cases as c', 'c.sale_id', '=', 's.id');

        return [
            $q->selectRaw("MAX(c.id) row_id, b.name branch, l.sku, l.name product, l.size, COUNT(*) requests,
                COUNT(*) FILTER (WHERE c.closed_at IS NULL) pending,
                COUNT(*) FILTER (WHERE c.status='ready') ready,
                COUNT(*) FILTER (WHERE s.warranty_until > c.created_at) eligible,
                COUNT(*) FILTER (WHERE c.status='collected') collected, MAX(c.created_at) latest_at")
                ->groupBy('b.id', 'l.variant_id', 'l.sku', 'l.name', 'l.size'),
            ['product' => 'Product', 'sku' => 'SKU', 'size' => 'Variant', 'branch' => 'Branch', 'requests' => 'Requests', 'eligible' => 'In warranty',
                'pending' => 'Open', 'ready' => 'Ready', 'collected' => 'Collected', 'latest_at' => 'Last request'],
            [['Requests', 'SUM(requests)'], ['Open tickets', 'SUM(pending)'], ['Ready for pickup', 'SUM(ready)'], ['In warranty', 'SUM(eligible)']],
            'product', ['pending' => 'desc', 'requests' => 'desc', 'latest_at' => 'desc'],
        ];
    }

    private function history(): array
    {
        $q = $this->source('audit_entries as a', 'a.branch_id', 'a.created_at')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            // Freeze the upper bound before recording this download, including grouped activity.
            ->where('a.id', '<=', DB::table('audit_entries')->max('id') ?? 0);
        if ($this->name === 'activity') {
            return [
                $q->whereIn('u.kind', ['staff', 'owner'])
                    ->selectRaw('MAX(a.id) row_id, u.id, u.name actor, b.name branch, a.subject, COUNT(*) actions, MAX(a.created_at) last_at')
                    ->groupBy('u.id', 'b.id', 'a.subject'),
                ['actor' => 'Staff', 'id' => 'Staff ID', 'branch' => 'Branch', 'subject' => 'Record type', 'actions' => 'Actions', 'last_at' => 'Most recent'],
                [['Staff', 'COUNT(DISTINCT id)'], ['Record types', 'COUNT(DISTINCT subject)'], ['Actions', 'SUM(actions)']],
                'subject', ['actions' => 'desc'],
            ];
        }

        return [
            $q->selectRaw("a.id row_id, a.id, a.created_at, a.user_id, COALESCE(u.name,'System') actor,
                COALESCE(b.name,'Business') branch, a.action, a.subject, a.reference, a.details, a.ip"),
            ['created_at' => 'Recorded', 'actor' => 'Actor', 'branch' => 'Branch', 'action' => 'Action', 'subject' => 'Record type', 'reference' => 'Record', 'details' => 'Changes', 'ip' => 'Client IP', 'id' => 'Entry', 'user_id' => 'User ID'],
            [['Events', 'COUNT(*)'], ['People', 'COUNT(DISTINCT user_id)'], ['Record types', 'COUNT(DISTINCT subject)'], ['Exports', "COUNT(*) FILTER (WHERE action IN ('reports.export','audit.export'))"]],
            'subject', ['created_at' => 'desc'],
        ];
    }
}
