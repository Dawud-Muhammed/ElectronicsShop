<?php

namespace App\Http\Middleware;

use App\Services\Access;
use App\Services\Desk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Middleware;

class InertiaProps extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $r): array
    {
        $u = $r->user();
        $rows = Desk::branches();
        $current = $rows ? Desk::branch() : null;
        $grants = $current ? Access::permissions($u, $current) : [];
        $active = collect($rows)->firstWhere('id', $current);

        return array_merge(parent::share($r), [
            'canTestMail' => $u?->kind === 'owner' && config('mail.default') === 'gmail',
            'user' => $u?->only(['id', 'name', 'kind', 'phone', 'email']),
            'branches' => in_array('branches.switch', $grants) ? $rows : ($active ? [$active] : []),
            'branch' => $active, 'permissions' => $grants, 'locale' => 'en', 'storeBranch' => (int) session('store_branch'), 'shops' => fn () => DB::table('branches')->where('active', true)->orderBy('id')->get(['id', 'name']),
            'brand' => fn () => Desk::brand(),
            'unread' => fn () => $u ? Desk::notices()->whereNull('read_at')->count() : 0,
            'flash' => fn () => ['success' => session('success') ?? session('status'), 'error' => session('error')],
        ]);
    }
}
