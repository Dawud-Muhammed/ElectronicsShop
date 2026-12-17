<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class Access
{
    public static function branches(User $user): array
    {
        if (! $user->active || $user->kind === 'customer') {
            return [];
        }
        $query = DB::table('branches')->where('active', true);
        if ($user->kind !== 'owner') {
            $query->whereIn('id', DB::table('branch_user_roles as a')
                ->join('roles as r', 'a.role_id', '=', 'r.id')
                ->where('a.user_id', $user->id)->where('a.active', true)
                ->where('r.archived', false)->where('r.protected', false)->select('a.branch_id'));
        }

        return $query->orderBy('id')->get()->all();
    }

    private static function grants()
    {
        return DB::table('branch_user_roles as a')
            ->join('roles as r', 'r.id', '=', 'a.role_id')
            ->join('role_permissions as p', 'p.role_id', '=', 'a.role_id')
            ->join('branches as b', 'b.id', '=', 'a.branch_id')
            ->where('b.active', true)->where('a.active', true)
            ->where('r.archived', false)->where('r.protected', false);
    }

    public static function permissions(User $user, int $branchId): array
    {
        if (! $user->active || $user->kind === 'customer') {
            return [];
        }
        if ($user->kind === 'owner') {
            return DB::table('permissions')->orderBy('key')->pluck('key')->all();
        }

        return self::grants()->where('a.user_id', $user->id)->where('a.branch_id', $branchId)
            ->distinct()->pluck('p.permission')->all();
    }

    public static function staffIds(int $branchId, string $permission): array
    {
        if (! DB::table('branches')->where('id', $branchId)->where('active', true)->exists()
            || ! DB::table('permissions')->where('key', $permission)->exists()) {
            return [];
        }
        $granted = self::grants()->where('a.branch_id', $branchId)->where('p.permission', $permission)->select('a.user_id');

        return DB::table('users')->where('active', true)->where(fn ($q) => $q->where('kind', 'owner')
            ->orWhere(fn ($q) => $q->where('kind', 'staff')->whereIn('id', $granted)))
            ->orderBy('id')->pluck('id')->all();
    }

    public static function needsOtp(User $user): bool
    {
        if ($user->email_otp) {
            return true;
        }
        $demoUser = app()->environment('demo') && str_ends_with($user->email, '@electronics.test');
        if (($demoUser || app()->environment('local', 'testing')) && config('identity.demo_skip_otp')) {
            return false;
        }

        return $user->kind === 'owner' || ($user->kind === 'staff' && self::grants()->where('a.user_id', $user->id)
            ->where('p.permission', 'payments.approve')->exists());
    }

    public static function invalidate(int $id): void
    {
        DB::table('users')->where('id', $id)->increment('session_epoch', 1, ['remember_token' => null]);
        DB::table('sessions')->where('user_id', $id)->delete();
    }
}
