<?php

namespace App\Actions\Orders;

use App\Services\Desk;
use App\Services\Sales;
use App\Services\Settlement;
use Illuminate\Http\Request;

/** Called inside the order transaction, after branch and permission checks. */
final class OrderWorkflow
{
    public static function run(Request $r, object $o, string $action, bool $staff): void
    {
        if ($o->kind === 'repair') {
            Sales::ensure(! in_array($action, ['prepare', 'ready', 'handover'], true), 'Use the service ticket for repair handover.');
        }
        if ($o->cancellation) {
            Sales::ensure(in_array($action, ['review', 'approve', 'rejectProof', 'correctProof', 'resolveTransfer', 'cancel', 'denyCancel'], true), 'Resolve the cancellation request first.');
        }
        if (in_array($action, ['requestCancel', 'cancel', 'denyCancel', 'reject', 'declineQuote', 'quote'], true)) {
            $r->validate(['reason' => 'required|string|max:500']);
        }
        switch ($action) {
            case 'reportTransfer':
                $r->validate(['reason' => 'required|string|max:500']);
                Sales::ensure((in_array($o->status, Sales::WAITING, true) || $o->status === 'expired') && $o->paid < $o->total && ! Sales::pending($o->id));
                Sales::record($o, 'A transfer needs investigation. Wait for the branch before sending more money.', [
                    'payment_help' => $r->reason, 'expires_at' => null,
                ], 'payments.reconcile');
                break;
            case 'resolveTransfer':
                $r->validate(['reason' => 'required|string|max:500', 'verified' => 'accepted']);
                Sales::ensure($o->payment_help !== null);
                Desk::audit('payment.investigated', 'order', $o->id, ['report' => $o->payment_help], $o->branch_id);
                Sales::record($o, 'Transfer investigation closed. '.$r->reason, [
                    'payment_help' => null, 'expires_at' => $o->status === 'accepted' ? Settlement::deadline($o) : null,
                ]);
                break;
            case 'accept':
            case 'acceptQuote':
                Sales::ensure($o->status === ($staff ? 'requested' : 'quoted'));
                if (! $staff) {
                    Sales::ensure($r->integer('total') === $o->total, 'The quote changed. Please refresh.');
                }
                Sales::record($o, 'Order accepted. Submit payment before the reservation expires.', [
                    'status' => 'accepted', 'accounts' => Sales::accounts($o->branch_id), 'expires_at' => Settlement::deadline($o),
                ], 'orders.view');
                break;
            case 'quote':
                Sales::ensure($o->status === 'requested');
                $new = Settlement::amount($r);
                if ($new < $o->total) {
                    Desk::check('orders.discount');
                }
                Sales::record($o, 'Revised quote. '.$r->reason, ['total' => $new, 'adjustment' => $new - $o->total, 'quote_note' => $r->reason, 'status' => 'quoted']);
                break;
            case 'reject':
            case 'declineQuote':
                Sales::ensure($o->status === ($staff ? 'requested' : 'quoted'));
                Sales::close($o, $staff ? 'rejected' : 'cancelled', $r->reason);
                break;
            case 'requestCancel':
                Sales::ensure(! in_array($o->status, Sales::TERMINAL, true));
                Sales::record($o, 'Cancellation requested. '.$r->reason, ['cancellation' => $r->reason, 'expires_at' => null], 'orders.cancel');
                break;
            case 'cancel':
                Sales::close($o, 'cancelled', $r->reason);
                break;
            case 'denyCancel':
                Sales::ensure((bool) $o->cancellation);
                $o->cancellation = null;
                Sales::record($o, 'Cancellation declined. '.$r->reason, ['cancellation' => null, 'expires_at' => $o->status === 'accepted' && ! Sales::pending($o->id) ? Settlement::deadline($o) : null]);
                break;
            case 'prepare':
                Sales::ensure($o->status === 'confirmed' && $o->paid === $o->total);
                Sales::record($o, 'The branch is preparing your order.', ['status' => 'preparing', 'prepared_by' => auth()->id()]);
                break;
            case 'ready':
                Sales::ensure($o->status === 'preparing');
                $r->validate(['shelf' => 'nullable|string|max:100']);
                Sales::record($o, $o->method === 'delivery' ? 'Ready for the shop’s delivery representative.' : 'Ready for pickup.', ['status' => 'ready', 'ready_at' => now(), 'shelf' => $r->shelf], 'orders.handover');
                break;
            case 'handover':
                $r->validate(['collector' => 'required|string|max:120', 'type' => 'required|in:customer,proxy,runner', 'notes' => 'nullable|string|max:500', 'verified' => 'accepted']);
                Sales::ensure(($o->method === 'delivery') === ($r->type === 'runner'), 'Check the collection method.');
                if ($r->type === 'runner') {
                    Desk::check('delivery.dispatch');
                    $r->validate(['packages' => 'required|integer|min:1|max:500']);
                }
                Sales::ensure($o->status === 'ready' && $o->pickup_code);
                if ($o->user_id && $r->type !== 'runner') {
                    Sales::ensure(hash_equals(decrypt($o->pickup_code), strtoupper((string) $r->input('code'))), 'Invalid pickup code.');
                } else {
                    $r->validate(['notes' => 'required|string|max:500']);
                }
                HandOverOrder::run($r->all(), $o, $r->collector, $r->type, $r->notes, $r->type === 'runner' ? $r->integer('packages') : null);
                break;
            case 'refreshAccounts':
                Sales::ensure(in_array($o->status, Sales::WAITING, true) && ! Sales::pending($o->id));
                Desk::audit('payment_accounts.replace', 'order', $o->id, ['previous_ids' => collect(json_decode($o->accounts))->pluck('id')], $o->branch_id);
                Sales::record($o, 'Payment instructions updated. Contact the branch if a previous transfer was made.', ['accounts' => Sales::accounts($o->branch_id)]);
                break;
            case 'proof': Settlement::submit($r, $o);
                break;
            case 'correctProof': case 'review': case 'approve': case 'rejectProof': Settlement::review($r, $o, $action);
                break;
            case 'cash': $r->validate(['verified' => 'accepted']);
                Settlement::cash($o, Settlement::amount($r));
                break;
            case 'return': InspectReturn::run($r, $o);
                break;
            case 'requestRefund': case 'approveRefund': case 'declineRefund': case 'payRefund': Settlement::refund($r, $o, $action);
                break;
            default: abort(404);
        }
    }
}
