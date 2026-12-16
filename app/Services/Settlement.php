<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class Settlement
{
    public static function amount(Request $r, string $field = 'amount', bool $zero = false): int
    {
        $r->validate([$field => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/D']]);
        $n = (int) round((float) $r->input($field) * 100);
        Sales::ensure($zero || $n > 0, 'Enter a positive amount.');

        return $n;
    }

    private static function upload(Request $r): array
    {
        $r->validate(['proof' => 'required|file|image|mimes:png,jpg,jpeg,webp|max:5120']);
        $file = $r->file('proof');
        $path = 'transfers/'.Str::uuid();
        $bytes = $file->get();
        Sales::ensure(Storage::disk('local')->put($path, Crypt::encryptString($bytes)), 'Upload failed. Try again.');

        return ['evidence' => $path, 'mime' => $file->getMimeType(), 'fingerprint' => hash('sha256', $bytes)];
    }

    public static function accountRows(object $o)
    {
        $accounts = collect(json_decode($o->accounts));
        $active = DB::table('payment_accounts')->where('active', true)->where('branch_id', $o->branch_id)->pluck('id');

        return $accounts->filter(fn ($a) => $active->contains($a->id))->values();
    }

    public static function submit(Request $r, object $o): void
    {
        Sales::ensure(Sales::accountOpen($o) && ! Sales::pending($o->id), 'The payment window is closed or a transfer already needs review.');
        $fields = $r->validate(['account_id' => 'required|integer', 'reference' => 'required|string|max:120', 'paid_on' => 'required|date_format:Y-m-d|before_or_equal:'.now(Sales::timezone())->toDateString(), 'note' => 'nullable|string|max:500']);
        $account = self::accountRows($o)->firstWhere('id', $fields['account_id']);
        Sales::ensure((bool) $account, 'Choose an active payment destination.');
        $amount = self::amount($r);
        self::validKey($account->provider, $account->account, $r->reference);
        $upload = self::upload($r);
        DB::table('payments')->insert($upload + [
            'order_id' => $o->id, 'branch_id' => $o->branch_id, 'submitted_by' => auth()->id(),
            'amount' => $amount, 'reference' => $r->reference, 'account' => $account->account, 'provider' => $account->provider,
            'note' => $r->note, 'paid_on' => $r->paid_on, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Sales::record($o, 'Payment evidence submitted. Please wait for verification before paying again.', ['expires_at' => null], 'payments.approve');
    }

    private static function validKey(string $provider, string $account, string $reference): string
    {
        $normalize = fn ($v) => strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', $v));
        Sales::ensure(strlen($normalize($reference)) >= 3, 'Use the full transaction reference.');
        $key = hash('sha256', implode('/', array_map($normalize, [$provider, $account, $reference])));
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [$key]);
        Sales::ensure(! DB::table('payments')->where('verified_key', $key)->exists(), 'This transfer was already verified. Contact the branch for reconciliation.');

        return $key;
    }

    public static function review(Request $r, object $o, string $action): void
    {
        Desk::check('proofs.view');
        $r->validate(['payment_id' => 'required|integer', 'review' => 'nullable|string|max:500']);
        $p = DB::table('payments')->where('order_id', $o->id)->whereIn('status', ['submitted', 'review'])->lockForUpdate()->find($r->payment_id);
        Sales::ensure((bool) $p && in_array($o->status, Sales::WAITING, true));
        Sales::ensure($p->submitted_by !== auth()->id(), 'Another reviewer must check your submission.');
        $changes = ['review' => $r->review, 'verified_by' => auth()->id(), 'updated_at' => now()];
        if ($action === 'review') {
            Sales::ensure($p->status === 'submitted');
            DB::table('payments')->where('id', $p->id)->update($changes + ['status' => 'review']);
            Sales::record($o, 'A reviewer is checking this transfer.');
        } elseif (in_array($action, ['rejectProof', 'correctProof'], true)) {
            $r->validate(['review' => 'required|string|max:500']);
            DB::table('payments')->where('id', $p->id)->update($changes + ['status' => $action === 'correctProof' ? 'correction' : 'rejected']);
            Sales::record($o, ($action === 'correctProof' ? 'Please upload corrected evidence. Do not pay again. ' : 'Transfer could not be confirmed. ').$r->review, ['expires_at' => self::deadline($o)]);
        } else {
            $r->validate(['verified' => 'accepted']);
            $amount = self::amount($r);
            $key = self::validKey($p->provider, $p->account, $p->reference);
            $remaining = $o->total - $o->paid;
            if ($amount !== $p->amount || $amount > $remaining) {
                Desk::check('payments.reconcile');
                $r->validate(['review' => 'required|string|max:500']);
            }
            $credit = min($amount, $remaining);
            Sales::ensure($credit > 0);
            DB::table('payments')->where('id', $p->id)->update($changes + ['status' => 'verified', 'verified_amount' => $credit, 'excess' => $amount - $credit, 'receipt' => self::receipt(), 'verified_key' => $key, 'verified_at' => now()]);
            self::credit($o, $credit);
            if ($amount > $remaining) {
                Desk::alert($o->branch_id, 'payments.reconcile', $o->number, 'An excess transfer needs reconciliation.', '/desk/orders/'.$o->id);
            }
        }
        Desk::audit('payment.'.$action, 'payment', $p->id, [], $o->branch_id);
    }

    public static function deadline(object $o)
    {
        return in_array($o->kind, ['retail', 'counter'], true) && ! $o->paid && ! $o->cancellation ? now()->addMinutes(max(1, (int) (Desk::brand()['hold_minutes'] ?? 60))) : null;
    }

    private static function receipt(): string
    {
        return 'RC-'.strtoupper(Str::random(12));
    }

    public static function cash(object $o, int $amount): void
    {
        Sales::ensure(Sales::accountOpen($o) && ! Sales::pending($o->id) && $amount > 0 && $amount <= $o->total - $o->paid, 'Check the amount, order and any transfers awaiting review.');
        $shift = DB::table('shifts')->where('user_id', auth()->id())->where('branch_id', $o->branch_id)->whereNull('closed_at')->lockForUpdate()->first();
        $receipt = self::receipt();
        DB::table('payments')->insert([
            'branch_id' => $o->branch_id, 'order_id' => $o->id, 'submitted_by' => auth()->id(), 'verified_by' => auth()->id(), 'shift_id' => $shift?->id,
            'status' => 'verified', 'amount' => $amount, 'verified_amount' => $amount, 'reference' => $receipt, 'receipt' => $receipt,
            'provider' => 'Cash', 'paid_on' => now(Sales::timezone())->toDateString(), 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        self::credit($o, $amount);
    }

    private static function credit(object $o, int $amount): void
    {
        $paid = $o->paid + $amount;
        $status = $o->status;
        if ($o->status === 'accepted' && $paid >= $o->total) {
            $status = 'confirmed';
        }
        $message = 'Payment verified. '.Money::format($amount, Sales::currency($o)).' received.';
        if ($paid < $o->total) {
            $message .= ' Remaining balance '.Money::format($o->total - $paid, Sales::currency($o)).'.';
        }
        Sales::record($o, $message, ['paid' => $paid, 'status' => $status, 'expires_at' => null], $status === 'confirmed' ? ($o->kind === 'repair' ? 'devices.manage' : 'orders.prepare') : 'payments.view_balance');
    }

    public static function refund(Request $r, object $o, string $action): void
    {
        Sales::ensure(in_array($o->status, ['completed', 'cancelled'], true), 'Request cancellation before a refund on an open order.');
        if ($action === 'requestRefund') {
            $r->validate(['reason' => 'required|string|max:500']);
            Sales::refund($o, self::amount($r), $r->reason);
            Sales::record($o, 'Refund requested.');

            return;
        }
        $r->validate(['refund_id' => 'required|integer']);
        $refund = DB::table('refunds')->where('order_id', $o->id)->lockForUpdate()->find($r->refund_id);
        Sales::ensure($refund && $refund->status === ($action === 'payRefund' ? 'approved' : 'requested'));
        $changes = [];
        if ($action === 'payRefund') {
            $r->validate(['reference' => 'required|string|max:120', 'verified' => 'accepted']);
            Sales::ensure($refund->amount <= $o->paid - $o->refunded);
            $ref = strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', $r->reference));
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [$ref]);
            Sales::ensure(strlen($ref) >= 3 && ! DB::table('refunds')->where('reference', $ref)->exists(), 'Enter a unique payout reference.');
            $data = self::upload($r);
            unset($data['fingerprint']);
            $data += ['status' => 'refunded', 'reference' => $ref, 'refunded_at' => now(), 'paid_by' => auth()->id()];
            $changes = ['refunded' => $o->refunded + $refund->amount];
            $message = 'Refund verified. '.Money::format($refund->amount, Sales::currency($o)).' returned.';
        } else {
            $r->validate(['reason' => 'required|string|max:500']);
            $data = ['status' => $action === 'approveRefund' ? 'approved' : 'declined', 'decision' => $r->reason, 'approved_by' => auth()->id()];
            $message = 'Refund '.$data['status'].'. '.$r->reason;
        }
        DB::table('refunds')->where('id', $refund->id)->update($data + ['updated_at' => now()]);
        Desk::audit('refund.'.$data['status'], 'refund', $refund->id, ['amount' => $refund->amount], $o->branch_id);
        Sales::record($o, $message, $changes, $action === 'approveRefund' ? 'refunds.record_payout' : null);
    }
}
