<?php

namespace App\Http\Controllers;

use App\Actions\Orders\OrderWorkflow;
use App\Actions\Orders\PlaceOrder;
use App\Http\Requests\CheckoutRequest;
use App\Services\Desk;
use App\Services\Sales;
use App\Services\Settlement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Inertia;

class SalesController extends Controller
{
    private function staff(Request $r): bool
    {
        if ($r->is('desk/*')) {
            return true;
        }
        abort_unless($r->user()->kind === 'customer', 403);

        return false;
    }

    private function scope(Request $r)
    {
        if ($this->staff($r)) {
            Desk::check('orders.view');

            return DB::table('orders')->where('branch_id', Desk::branch());
        }

        return DB::table('orders')->where('user_id', $r->user()->id);
    }

    /** The same token from a repeated submit returns the original response. */
    private function once(Request $r, string $action, callable $work): int
    {
        $r->validate(['token' => 'required|uuid']);

        return DB::transaction(function () use ($r, $action, $work) {
            $key = ['actor_id' => auth()->id(), 'token' => $r->token];
            if (! DB::table('sale_requests')->insertOrIgnore($key + ['operation' => $action])) {
                $previous = DB::table('sale_requests')->where($key)->first();
                Sales::ensure($previous && $previous->operation === $action, 'Reload and try again.');

                return (int) $previous->order_id;
            }
            $id = $work();
            DB::table('sale_requests')->where($key)->update(['order_id' => $id]);

            return $id;
        }, 3);
    }

    public function checkout(Request $r)
    {
        $staff = $this->staff($r);
        if ($staff) {
            Desk::check('orders.counter_sale');
        }
        $places = DB::table('branches')->where('active', true)->when($staff, fn ($q) => $q->where('id', Desk::branch()))->get(['id', 'name', 'address', 'pickup', 'delivery', 'delivery_fee', 'phone']);
        if ($staff) {
            $lines = DB::table('variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
                ->where('v.active', true)->where('p.status', 'published')
                ->orderBy('p.name')->get(['v.id as variant_id', 'v.sku', 'v.size', 'v.price', 'p.name', 'p.image', 'p.serialized', 'p.warranty_months', 'v.barcode']);
        } else {
            $r->validate(['items' => 'required|string|max:1000']);
            $lines = Sales::items($r->items);
        }
        $inventory = DB::table('inventory')->where('enabled', true)->whereIn('variant_id', $lines->pluck('variant_id'))->whereIn('branch_id', $places->pluck('id'))->get(['branch_id', 'variant_id', DB::raw('physical - reserved - unavailable as available')]);

        return Inertia::render('Checkout', ['lines' => $lines, 'inventory' => $inventory, 'locations' => $places, 'preferred' => $r->integer('branch') ?: (int) session('store_branch'), 'counter' => $staff, 'direct' => $r->boolean('direct'), 'token' => (string) Str::uuid()]);
    }

    public function create(CheckoutRequest $r)
    {
        $staff = $this->staff($r);
        $id = $this->once($r, 'checkout', fn () => PlaceOrder::run($r, $staff));
        if (! $staff) {
            session(['store_branch' => $r->integer('branch_id')]);
            if (! $r->boolean('direct')) {
                session()->flash('clearBasket', $id);
            }
        }

        return redirect(($staff ? '/desk' : '').'/orders/'.$id)->with('success', 'Order saved.');
    }

    public function index(Request $r)
    {
        $q = $this->scope($r);
        $staff = $this->staff($r);
        $locations = DB::table('branches')->whereIn('id', (clone $q)->select('branch_id'))->get(['id', 'name']);
        if (! $staff && $r->integer('branch')) {
            $q->where('branch_id', $r->integer('branch'));
        }
        if ($r->filled('status')) {
            $q->where('status', (string) $r->string('status'));
        }
        if ($r->boolean('review')) {
            $q->where(fn ($q) => $q->whereNotNull('payment_help')->orWhereIn('id', DB::table('payments')->select('order_id')->whereIn('status', ['submitted', 'review'])));
        }
        if ($r->boolean('refund')) {
            $q->whereIn('id', DB::table('refunds')->select('order_id')->whereIn('status', ['requested', 'approved']));
        }
        if ($r->boolean('cancel')) {
            $q->whereNotNull('cancellation');
        }
        if ($r->filled('q')) {
            $term = '%'.substr((string) $r->string('q'), 0, 120).'%';
            $q->where(fn ($s) => $s->where('number', 'ilike', $term)->orWhere('name', 'ilike', $term)->orWhere('phone', 'ilike', $term)->orWhereExists(fn ($lines) => $lines->selectRaw('1')->from('order_lines')->whereColumn('order_id', 'orders.id')->where(fn ($search) => $search->where('sku', 'ilike', $term)->orWhere('name', 'ilike', $term))));
        }
        $rows = $q->select('id', 'branch_id', 'number', 'name', 'kind', 'total', 'paid', 'refunded', 'status', 'created_at', 'cancellation')->selectRaw("receipt_header->>'currency' AS currency")
            ->selectRaw("(payment_help is not null or exists(select 1 from payments where order_id=orders.id and status in ('submitted','review'))) as needs_review")
            ->selectRaw("exists(select 1 from refunds where order_id=orders.id and status in ('requested','approved')) as needs_refund")
            ->orderByDesc('updated_at')->paginate(20)->withQueryString();

        return Inertia::render('Orders', ['staff' => $staff, 'locations' => $locations, 'rows' => $rows, 'filters' => $r->only('q', 'status', 'review', 'refund', 'cancel', 'branch')]);
    }

    // This link is for customers without accounts. It never exposes recipients, private files or collection codes.
    public function track(int $order)
    {
        $o = DB::table('orders')->whereNull('user_id')->where('id', $order)->select('number', 'branch_id', 'total', 'paid', 'refunded', 'status', 'kind', 'method')->selectRaw("receipt_header->>'currency' AS currency")->first();
        abort_unless($o, 404);
        $branch = DB::table('branches')->where('id', $o->branch_id)->first(['name', 'phone', 'address']);

        return Inertia::render('TrackOrder', ['order' => $o, 'branch' => $branch]);
    }

    public function show(Request $r, int $order)
    {
        $staff = $this->staff($r);
        $o = $this->scope($r)->find($order);
        abort_unless($o, 404);
        if (! $staff) {
            unset($o->shelf, $o->prepared_by);
        }
        if ($staff && ! $o->user_id) {
            $o->track = URL::temporarySignedRoute('order.track', now()->addDays(90), ['order' => $o->id]);
        }
        $o->receipt_header = json_decode($o->receipt_header);
        $o->handover = json_decode($o->handover);
        if (! $staff && $o->handover) {
            unset($o->handover->notes,$o->handover->staff_id);
        }
        $canPay = Sales::accountOpen($o) && ! Sales::pending($o->id);
        $o->accounts = $canPay && (! $staff || Desk::can('payment_accounts.view')) ? Settlement::accountRows($o) : [];
        $o->pickup_code = ! $staff && ! $o->cancellation && $o->method === 'pickup' && $o->status === 'ready' && $o->paid === $o->total && $o->pickup_code ? decrypt($o->pickup_code) : null;
        $where = ['order_id' => $o->id];
        $evidence = ! $staff || Desk::can('proofs.view');
        if (! $evidence && $o->payment_help !== null) {
            $o->payment_help = 'Payment report logged. Contact a payment reviewer.';
        }
        $payments = DB::table('payments')->where($where)->orderByDesc('id')
            ->select('id', 'status', 'amount', 'verified_amount', 'excess', 'provider', 'receipt', 'paid_on', 'created_at', 'verified_at', 'review')
            ->when($evidence, fn ($q) => $q->addSelect('reference', 'note', 'account', 'submitted_by'))
            ->when($staff && $evidence, fn ($q) => $q->selectRaw('exists(select 1 from payments other_payment where other_payment.fingerprint=payments.fingerprint and other_payment.id<>payments.id) as duplicate_image'))
            ->get();
        $refunds = DB::table('refunds')->where($where)->orderByDesc('id')->get(['id', 'amount', 'reason', 'status', 'decision', 'refunded_at', 'created_at']);

        $lines = DB::table('order_lines')->where($where)->orderBy('id')->get();
        if ($o->status === 'completed' && (! $staff || Desk::can('devices.view'))) {
            $devices = DB::table('device_sales AS s')->join('devices AS d', 'd.id', '=', 's.device_id')
                ->whereIn('s.line_id', $lines->pluck('id'))->orderBy('s.id')
                ->get(['s.line_id', 'd.serial', 's.warranty_until', 's.returned_at'])->groupBy('line_id');
            foreach ($lines as $line) {
                $line->units = $devices->get($line->id, []);
            }
        }

        return Inertia::render('Sale', [
            'order' => $o, 'staff' => $staff, 'payments' => $payments, 'refunds' => $refunds,
            'lines' => $lines,
            'events' => DB::table('order_events')->where($where)->orderByDesc('id')->get(['message', 'status', 'total', 'created_at']),
            'clearBasket' => session('clearBasket') === $o->id, 'token' => (string) Str::uuid(), 'canPay' => $canPay,
        ]);
    }

    public function evidence(Request $r, int $order, string $kind, int $entry)
    {
        abort_unless($this->scope($r)->where('id', $order)->exists(), 404);
        if ($this->staff($r)) {
            Desk::check('proofs.view');
        }
        $record = DB::table($kind === 'refund' ? 'refunds' : 'payments')->where('order_id', $order)->find($entry);
        abort_unless($record && $record->evidence, 404);
        Desk::audit('proofs.view', $kind, $entry, [], $record->branch_id);

        return response(Crypt::decryptString(Storage::disk('local')->get($record->evidence)), 200, [
            'Content-Type' => $record->mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Disposition' => 'inline',
        ]);
    }

    public function action(Request $r, int $order, string $action)
    {
        $staff = $this->staff($r);
        $permissions = [
            'reportTransfer' => 'proofs.submit_for_customer', 'resolveTransfer' => 'payments.reconcile', 'correctProof' => 'proofs.request_correction',
            'accept' => 'orders.accept', 'quote' => 'orders.revise_quote', 'reject' => 'orders.reject', 'cancel' => 'orders.cancel', 'denyCancel' => 'orders.cancel',
            'prepare' => 'orders.prepare', 'ready' => 'orders.mark_ready', 'handover' => 'orders.handover', 'refreshAccounts' => 'payment_accounts.manage',
            'proof' => 'proofs.submit_for_customer', 'review' => 'payments.match', 'approve' => 'payments.approve', 'rejectProof' => 'proofs.reject',
            'requestCancel' => 'orders.request_cancel', 'cash' => 'payments.record_cash', 'return' => 'returns.inspect',
            'requestRefund' => 'refunds.request', 'approveRefund' => 'refunds.approve', 'declineRefund' => 'refunds.decline', 'payRefund' => 'refunds.record_payout',
        ];
        if ($staff) {
            abort_unless(isset($permissions[$action]), 403);
            Desk::check($permissions[$action]);
        } else {
            abort_unless(in_array($action, ['reportTransfer', 'proof', 'acceptQuote', 'declineQuote', 'requestCancel', 'requestRefund'], true), 403);
        }
        $this->once($r, $action.'/'.$order, function () use ($r, $order, $action, $staff) {
            $o = $this->scope($r)->lockForUpdate()->find($order);
            abort_unless($o, 404);
            OrderWorkflow::run($r, $o, $action, $staff);

            return $order;
        });

        return redirect(($staff ? '/desk' : '').'/orders/'.$order)->with('success', 'Order updated.');
    }
}
