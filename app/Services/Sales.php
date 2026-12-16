<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class Sales
{
    public const TERMINAL = ['cancelled', 'rejected', 'expired', 'completed'];

    public const WAITING = ['accepted', 'confirmed', 'ready'];

    public static function timezone(): string
    {
        return Desk::brand()['timezone'];
    }

    public static function currency(object $order): string
    {
        $header = is_string($order->receipt_header) ? json_decode($order->receipt_header) : $order->receipt_header;

        return $header->currency ?? Desk::brand()['currency'];
    }

    public static function ensure(bool $ok, string $message = 'This order has changed. Refresh and check the current status.'): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['order' => $message]);
        }
    }

    public static function code(): string
    {
        return encrypt(strtoupper(Str::random(10)));
    }

    public static function accounts(int $branch): string
    {
        return DB::table('payment_accounts')->where('branch_id', $branch)->where('active', true)->orderBy('id')->get()->toJson();
    }

    public static function open(int $branch, ?int $customer, string $kind, array $info): object
    {
        // Serialize first use of a currency with changes to the shop's published settings.
        DB::select('SELECT pg_advisory_xact_lock_shared(9810271)');
        $shop = Desk::brand();
        $place = DB::table('branches')->where('id', $branch)->first();
        self::ensure($place && $place->active, 'This branch is closed.');
        $id = DB::table('orders')->insertGetId($info + [
            'branch_id' => $branch, 'kind' => $kind, 'user_id' => $customer, 'number' => 'ES-'.strtoupper(Str::random(10)),
            'pickup_code' => self::code(), 'accounts' => self::accounts($branch),
            'receipt_header' => json_encode(['tax_id' => $shop['tax_id'] ?? null, 'currency' => $shop['currency'], 'timezone' => $shop['timezone'], 'name' => $shop['name'] ?? 'ElectronicsShop', 'logo' => $shop['logo'] ?? null, 'branch' => $place->name, 'address' => $place->address, 'phone' => $place->phone, 'policies' => $shop['policies'] ?? '', 'footer' => $shop['footer'] ?? '']),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('orders')->find($id);
    }

    public static function pending(int $order): bool
    {
        return DB::table('orders')->where('id', $order)->whereNotNull('payment_help')->exists() || DB::table('payments')->where('order_id', $order)->whereIn('status', ['submitted', 'review'])->exists();
    }

    // Mutations take an order row lock first. Customer-facing status history is distinct from the private audit log.
    public static function record(object $o, string $message, array $changes = [], ?string $alert = null): void
    {
        $changes['updated_at'] = now();
        DB::table('orders')->where('id', $o->id)->update($changes);
        foreach ($changes as $k => $v) {
            $o->$k = $v;
        }
        DB::table('order_events')->insert(['order_id' => $o->id, 'actor_id' => auth()->id(), 'status' => $o->status, 'total' => $o->total, 'message' => $message, 'created_at' => now()]);
        Desk::audit('order.'.$o->status, 'order', $o->id, ['total' => $o->total, 'paid' => $o->paid, 'status' => $o->status], $o->branch_id);
        if ($o->user_id && $o->user_id !== auth()->id()) {
            Desk::notify($o->user_id, $o->number, $message, '/orders/'.$o->id);
        }
        if ($alert) {
            $url = $alert === 'devices.manage' && $o->kind === 'repair'
                ? '/desk/devices?q='.rawurlencode($o->number)
                : '/desk/orders/'.$o->id;
            Desk::alert($o->branch_id, $alert, $o->number, $message, $url);
        }
    }

    public static function items(string $items)
    {
        self::ensure((bool) preg_match('/^\d{1,15}:\d{1,2}(,\d{1,15}:\d{1,2}){0,39}$/D', $items), 'Choose items and quantities first.');
        $qty = [];
        foreach (explode(',', $items) as $line) {
            [$id,$n] = array_map('intval', explode(':', $line));
            self::ensure(! isset($qty[$id]) && $n > 0, 'Choose positive quantities and one row per configuration.');
            $qty[$id] = $n;
        }
        $q = DB::table('variants as v')->join('products as p', 'v.product_id', '=', 'p.id')->whereIn('v.id', array_keys($qty))
            ->where('p.status', 'published')->where('v.active', true)->orderBy('v.id');
        if (DB::transactionLevel()) {
            $q->lock('for share of v, p');
        }
        $lines = $q->get(['v.id as variant_id', 'v.sku', 'v.size', 'v.price', 'p.name', 'p.image', 'p.serialized', 'p.warranty_months']);
        self::ensure(count($qty) === $lines->count(), 'An item is no longer for sale. Update your bag before checkout.');

        return $lines->each(function ($item) use ($qty) {
            $item->quantity = $qty[$item->variant_id];
        });
    }

    public static function accountOpen(object $order): bool
    {
        return in_array($order->status, self::WAITING, true) && ! $order->cancellation && $order->paid < $order->total && (! $order->expires_at || now()->lt($order->expires_at));
    }

    public static function refund(object $o, int $amount, string $reason): void
    {
        $pending = DB::table('refunds')->where('order_id', $o->id)->whereIn('status', ['requested', 'approved'])->sum('amount');
        self::ensure($amount > 0 && $amount + $pending <= $o->paid - $o->refunded, 'Check the amount remaining after earlier refund requests.');
        DB::table('refunds')->insert(['order_id' => $o->id, 'branch_id' => $o->branch_id, 'requested_by' => auth()->id(), 'amount' => $amount, 'reason' => $reason, 'created_at' => now(), 'updated_at' => now()]);
        Desk::alert($o->branch_id, 'refunds.approve', $o->number, 'A refund requires review.', '/desk/orders/'.$o->id);
    }

    public static function close(object $o, string $state, string $message, ?int $refund = null): void
    {
        self::ensure(! in_array($o->status, self::TERMINAL, true) && ! self::pending($o->id), 'Resolve any outstanding transfer before closing an open order.');
        foreach (DB::table('order_lines')->where('order_id', $o->id)->orderBy('variant_id')->get() as $line) {
            Stock::release($o->branch_id, $line->variant_id, $line->quantity, $o->number);
        }
        $refund ??= $o->paid - $o->refunded;
        if ($refund > 0) {
            self::refund($o, $refund, $message);
        }
        self::record($o, $message, ['status' => $state, 'expires_at' => null, 'pickup_code' => null, 'cancellation' => null]);
    }

    public static function expire(): void
    {
        $zone = self::timezone();
        // Keep paid goods reserved. Escalate at the end of three open weekdays.
        DB::table('orders')->where('status', 'ready')->whereNotNull('ready_at')->where('ready_at', '<=', now()->subDays(3))->whereNull('reminded_at')->chunkById(50, function ($orders) use ($zone) {
            foreach ($orders as $o) {
                $closed = json_decode(DB::table('branches')->where('id', $o->branch_id)->value('closed_days') ?? '[]', true);
                $start = now()->parse($o->ready_at)->timezone($zone);
                $end = now($zone);
                $days = 0;
                for ($day = $start->copy()->addDay(); $day->lte($end) && $days < 3; $day->addDay()) {
                    if (! in_array($day->dayOfWeekIso, $closed)) {
                        $days++;
                    }
                }
                if ($days < 3) {
                    continue;
                }
                DB::transaction(function () use ($o) {
                    if (DB::table('orders')->where('id', $o->id)->where('status', 'ready')->whereNull('reminded_at')->update(['reminded_at' => now()])) {
                        Desk::alert($o->branch_id, 'orders.handover', $o->number, 'Follow up with the customer. This order has been ready for three working days.', '/desk/orders/'.$o->id);
                    }
                });
            }
        });
        DB::table('orders')->where('expires_at', '<=', now())->where('status', 'accepted')->where('paid', 0)->select('id')->chunkById(100, function ($batch) {
            foreach ($batch as $item) {
                DB::transaction(function () use ($item) {
                    $o = DB::table('orders')->lockForUpdate()->find($item->id);
                    if ($o->status === 'accepted' && ! $o->paid && ! $o->cancellation && $o->expires_at && now()->gte($o->expires_at) && ! self::pending($o->id)) {
                        self::close($o, 'expired', 'The payment window closed. Stock was released. Contact the branch if you already transferred money.');
                    }
                });
            }
        });
    }
}
