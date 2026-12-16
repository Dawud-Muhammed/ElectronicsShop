<?php

namespace App\Http\Controllers;

use App\Services\Desk;
use App\Services\Sales;
use App\Services\Settlement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class PaymentDeskController extends Controller
{
    public function accounts()
    {
        Desk::check('payment_accounts.manage');

        return Inertia::render('PaymentDesk', ['accounts' => DB::table('payment_accounts')->where('branch_id', Desk::branch())->orderBy('id')->get()]);
    }

    public function save(Request $r)
    {
        Desk::check('payment_accounts.manage');
        $branch = Desk::branch();
        DB::transaction(function () use ($r, $branch) {
            if ($r->filled('id')) {
                $r->validate(['id' => 'integer']);
                $account = DB::table('payment_accounts')->where('branch_id', $branch)->lockForUpdate()->find($r->id);
                abort_unless($account, 404);
                DB::table('payment_accounts')->where('id', $account->id)->update(['active' => ! $account->active, 'updated_at' => now()]);
                $id = $account->id;
                if ($account->active) {
                    DB::table('orders')->where('branch_id', $branch)->whereIn('status', Sales::WAITING)->whereColumn('paid', '<', 'total')
                        ->whereJsonContains('accounts', [['id' => $id]])->chunkById(40, function ($orders) {
                            foreach ($orders as $o) {
                                Sales::record($o, 'A payment destination has been retired. Contact the branch if you already sent a transfer.', [], 'payments.reconcile');
                            }
                        });
                }
            } else {
                $data = $r->validate(['provider' => 'required|string|max:80|regex:/[a-zA-Z0-9]/', 'account' => 'required|string|max:90', 'holder' => 'required|string|max:100', 'instructions' => 'nullable|string|max:700', 'qr' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:1024']);
                $data['account'] = strtoupper(preg_replace('/\s+/', '', $data['account']));
                $data['provider'] = preg_replace('/\s+/', ' ', $data['provider']);
                Sales::ensure(strtolower($data['provider']) !== 'cash', 'Cash is reserved for payments recorded at the counter.');
                DB::table('branches')->where('id', $branch)->lockForUpdate()->first();
                Sales::ensure(! DB::table('payment_accounts')->where(['branch_id' => $branch, 'account' => $data['account']])->whereRaw('lower(provider) = lower(?)', [$data['provider']])->exists(), 'This account already exists. Reactivate the original instead.');
                if ($r->hasFile('qr')) {
                    $data['qr'] = '/storage/'.$r->file('qr')->store('qr', 'public');
                }
                $id = DB::table('payment_accounts')->insertGetId($data + ['branch_id' => $branch, 'created_at' => now(), 'updated_at' => now()]);
            }
            Desk::audit('payment_accounts.manage', 'payment_account', $id, [], $branch);
        });

        return back()->with('success', 'Payment destination saved.');
    }

    public function shifts()
    {
        Desk::check('shifts.open');
        $b = Desk::branch();
        $permitted = Desk::can('shifts.approve_difference');
        $rows = DB::table('shifts as s')->join('users as u', 'u.id', '=', 's.user_id')->where('s.branch_id', $b)
            ->when(! $permitted, fn ($q) => $q->where('s.user_id', auth()->id()))->select('s.*', 'u.name')->selectRaw('(select coalesce(sum(verified_amount),0) from payments where shift_id=s.id) as collected')
            ->orderByRaw('s.closed_at desc nulls first')->limit(80)->get();

        return Inertia::render('PaymentDesk', ['shifts' => $rows]);
    }

    public function shift(Request $r)
    {
        $r->validate(['action' => 'required|in:open,close,approve', 'note' => 'nullable|string|max:600', 'id' => 'nullable|integer']);
        $b = Desk::branch();
        DB::transaction(function () use ($r, $b) {
            $filters = ['branch_id' => $b, 'user_id' => auth()->id()];
            DB::table('users')->where('id', auth()->id())->lockForUpdate()->first();
            $open = DB::table('shifts')->where($filters)->whereNull('closed_at')->lockForUpdate()->first();
            switch ($r->action) {
                case 'open':
                    Desk::check('shifts.open');
                    DB::select('SELECT pg_advisory_xact_lock_shared(9810271)');
                    Sales::ensure(! $open, 'Your shift is already open.');
                    $id = DB::table('shifts')->insertGetId($filters + ['opening' => Settlement::amount($r, 'amount', true), 'created_at' => now(), 'updated_at' => now()]);
                    break;
                case 'close':
                    Desk::check('shifts.close');
                    Sales::ensure($open && $open->id === $r->integer('id'));
                    $id = $open->id;
                    $expected = $open->opening + DB::table('payments')->where('shift_id', $id)->sum('verified_amount');
                    $counted = Settlement::amount($r, 'amount', true);
                    if ($counted !== $expected) {
                        $r->validate(['note' => 'required|string|max:600']);
                    }
                    DB::table('shifts')->where('id', $id)->update(compact('expected', 'counted') + ['closed_at' => now(), 'note' => $r->note, 'updated_at' => now()]);
                    break;
                case 'approve':
                    Desk::check('shifts.approve_difference');
                    $id = $r->integer('id');
                    Sales::ensure(DB::table('shifts')->where(['branch_id' => $b, 'id' => $id])->whereNull('reviewer_id')->whereNotNull('closed_at')->where('user_id', '!=', auth()->id())->update(['reviewer_id' => auth()->id(), 'updated_at' => now()]) === 1, 'A different manager must check this shift.');
            }
            Desk::audit('shifts.'.$r->action, 'shift', $id, [], $b);
        });

        return back()->with('success', 'Cash register updated.');
    }
}
