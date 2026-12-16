<?php

namespace App\Services;

use App\Jobs\SendNotice;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class Desk
{
    public static function branches(): array
    {
        $user = Auth::user();
        if (! $user?->active || $user->kind === 'customer') {
            return [];
        }

        return request()->attributes->get('desk.branches') ?? Access::branches($user);
    }

    public static function branch(): int
    {
        $rows = self::branches();
        $id = (int) session('branch_id');
        if ($id && in_array($id, array_column($rows, 'id'))) {
            return $id;
        }
        abort_unless($rows, 403, 'No active branch assigned.');

        return (int) array_values($rows)[0]->id;
    }

    public static function can(string $permission, ?int $branchId = null): bool
    {
        $user = Auth::user();
        if (! $user?->active || $user->kind === 'customer') {
            return false;
        }
        if ($user->kind === 'owner') {
            return true;
        }
        $id = $branchId ?? self::branch();
        if (! in_array($id, array_column(self::branches(), 'id'))) {
            return false;
        }
        $key = 'desk.perms.'.$user->id.'.'.$id;
        if (! request()->attributes->has($key)) {
            request()->attributes->set($key, Access::permissions($user, $id));
        }

        return in_array($permission, request()->attributes->get($key), true);
    }

    public static function check(string $permission, ?int $branchId = null): void
    {
        abort_unless(self::can($permission, $branchId), 403);
    }

    public static function audit(string $action, string $subject, int|string|null $id = null, array $details = [], ?int $branchId = null): void
    {
        $clean = function ($data) use (&$clean) {
            if (! is_array($data)) {
                return $data;
            }
            foreach ($data as $key => $value) {
                if (preg_match('/password|token|otp|digest|code_secret|pickup_code|serials_|imei|evidence_path/i', (string) $key)) {
                    unset($data[$key]);
                } else {
                    $data[$key] = $clean($value);
                }
            }

            return $data;
        };
        DB::table('audit_entries')->insert([
            'action' => $action, 'subject' => $subject, 'user_id' => Auth::id(), 'reference' => $id === null ? null : (string) $id,
            'details' => json_encode($clean($details), JSON_THROW_ON_ERROR), 'branch_id' => $branchId ?? request()->attributes->get('desk.active'),
            'ip' => request()->ip(), 'created_at' => now(),
        ]);
    }

    public static function notify(int $userId, string $title, string $body, string $url, ?int $branchId = null, ?string $permission = null): void
    {
        $id = DB::table('notices')->insertGetId([
            'user_id' => $userId, 'title' => $title, 'body' => $body, 'url' => $url, 'created_at' => now(), 'branch_id' => $branchId, 'permission' => $permission,
        ]);
        SendNotice::dispatch((int) $id)->afterCommit();
    }

    public static function alert(int $branchId, string $permission, string $title, string $body, string $url): void
    {
        foreach (array_unique(Access::staffIds($branchId, $permission)) as $userId) {
            self::notify($userId, $title, $body, $url, $branchId, $permission);
        }
    }

    public static function notices()
    {
        $q = DB::table('notices')->where('user_id', Auth::id());
        $u = Auth::user();

        return $q->where(function ($q) use ($u) {
            $q->whereNull('branch_id');
            if ($u->kind !== 'customer' && self::branches()) {
                $id = self::branch();
                $q->orWhere(function ($q) use ($u, $id) {
                    $q->where('branch_id', $id)->where(fn ($q) => $q->whereNull('permission')->orWhereIn('permission', Access::permissions($u, $id)));
                });
            }
        });
    }

    public static function brand(): array
    {
        $base = [
            'name' => 'ElectronicsShop',
            'logo' => null,
            'icon' => null,
            'accent' => '#ff7300',
            'country' => 'ET',
            'currency' => 'ETB',
            'timezone' => 'Africa/Addis_Ababa',
            'tax_id' => null,
            'address_format' => 'Street, neighborhood, city and nearest landmark',
            'email' => null,
            'phone' => null,
            'social' => null,
            'notice' => null,
            'about' => 'Explore phones, computers, audio and accessories. Compare specifications, check branch availability and get help with your device.',
            'policies' => 'Contact the selling branch before returning an item. Keep the original receipt, accessories and serial number. Warranty terms vary by device.',
            'pickup' => 'Bring your collection code when we confirm your order is ready.',
            'delivery' => 'Our shop arranges delivery directly. Contact your branch for details.',
            'footer' => 'Keep your receipt for warranty and repair requests.',
            'hold_minutes' => 60,
            'seo_title' => 'Phones, laptops, audio and accessories',
            'seo_description' => 'Shop electronics by model, compare features and check availability at your nearest branch. Get help with pickup, delivery, warranties and repairs.',
            'slides' => [
                ['slug' => 'aero-h1', 'headline' => 'Hear every detail.', 'subtitle' => 'Adaptive noise cancellation · 40h battery'],
                ['slug' => 'nova-x-pro', 'headline' => 'Capture the moment.', 'subtitle' => 'Nova X Pro · 256 GB · Graphite'],
                ['slug' => 'pulse-watch', 'headline' => 'Move at your pace.', 'subtitle' => 'Pulse Watch · 46 mm · GPS'],
            ],
        ];
        $json = DB::table('brand_versions')->whereNotNull('published_at')->orderByDesc('published_at')->orderByDesc('id')->value('data');

        return array_replace($base, $json ? json_decode($json, true, flags: JSON_THROW_ON_ERROR) : []);
    }
}
