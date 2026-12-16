<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Access;
use App\Services\Desk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AdministrationController extends Controller
{
    public function roles(Request $request)
    {
        Desk::check('roles.view');
        $owner = $request->user()->kind === 'owner';
        $keys = DB::table('role_permissions')->get()->groupBy('role_id');
        $people = DB::table('branch_user_roles as a')->join('users as u', 'a.user_id', '=', 'u.id')
            ->where('a.active', true)->when(! $owner, fn ($q) => $q->where('a.branch_id', Desk::branch()))
            ->get(['a.role_id', 'u.name', 'a.user_id'])->groupBy('role_id');
        $roles = DB::table('roles')->where('archived', false)->orderByDesc('protected')->orderBy('name')
            ->get()->map(function ($role) use ($keys, $people, $request) {
                $role->keys = collect($keys->get($role->id))->pluck('permission')->sort()->values();
                $role->members = collect($people->get($role->id))->unique('user_id')->pluck('name')->values();
                $role->editable = ! $role->protected && ! $role->members->count() && ! $role->keys->diff(Access::permissions($request->user(), Desk::branch()))->count();
                if ($request->user()->kind === 'owner' && ! $role->protected) {
                    $role->editable = true;
                }

                return $role;
            });
        $catalog = DB::table('permissions')->orderBy('key')->get();

        return Inertia::render('Roles', compact('roles', 'catalog', 'owner'));
    }

    public function saveRole(Request $request)
    {
        Desk::check('roles.grant_permissions');
        Desk::check($request->id ? 'roles.edit' : 'roles.create');
        $data = $request->validate([
            'id' => 'nullable|integer|min:1', 'name' => ['required', 'string', 'max:100', Rule::unique('roles')->ignore($request->integer('id'))],
            'description' => 'nullable|string|max:400', 'keys' => 'required|array|min:1', 'keys.*' => 'string|distinct|exists:permissions,key',
        ]);
        $keys = $data['keys'];
        $owner = $request->user()->kind === 'owner';
        $permitted = Access::permissions($request->user(), Desk::branch());
        abort_if(array_diff($keys, $permitted), 403);
        DB::transaction(function () use ($data, $keys, $owner, $permitted) {
            $updates = ['name' => $data['name'], 'description' => $data['description'] ?? null, 'updated_at' => now()];
            $previous = [];
            if ($id = $data['id'] ?? null) {
                $role = DB::table('roles')->lockForUpdate()->where('protected', false)->where('archived', false)->find($id);
                abort_unless($role, 403);
                $members = DB::table('branch_user_roles')->where('role_id', $id)->where('active', true)->pluck('user_id');
                $previous = DB::table('role_permissions')->where('role_id', $id)->pluck('permission')->all();
                abort_if(! $owner && ($members->isNotEmpty() || array_diff($previous, $permitted)), 403);
                DB::table('roles')->where('id', $id)->update($updates);
                foreach ($members->unique() as $uid) {
                    Access::invalidate($uid);
                    Desk::notify($uid, 'Role updated', 'Your workspace permissions changed. Please sign in again.', '/staff/login');
                }
            } else {
                $id = DB::table('roles')->insertGetId($updates + ['created_at' => now()]);
            }
            DB::table('role_permissions')->where('role_id', $id)->whereNotIn('permission', $keys)->delete();
            DB::table('role_permissions')->insertOrIgnore(array_map(fn ($key) => ['role_id' => $id, 'permission' => $key, 'scope' => 'Branch'], $keys));
            Desk::audit('roles.saved', 'role', $id, ['before' => $previous, 'after' => $keys]);
        });

        return back()->with('success', 'Role saved.');
    }

    public function archive(Request $request, int $id)
    {
        Desk::check('roles.archive');
        DB::transaction(function () use ($id, $request) {
            $role = DB::table('roles')->where('protected', false)->lockForUpdate()->find($id);
            abort_unless($role, 403);
            abort_if(array_diff(DB::table('role_permissions')->where('role_id', $id)->pluck('permission')->all(),
                Access::permissions($request->user(), Desk::branch())), 403);
            if (DB::table('branch_user_roles')->where('role_id', $id)->where('active', true)->exists()) {
                throw ValidationException::withMessages(['role' => 'Remove active assignments before archiving this role.']);
            }
            DB::table('roles')->where('id', $id)->update(['archived' => true, 'updated_at' => now()]);
            Desk::audit('roles.archived', 'role', $id);
        });

        return back()->with('success', 'Role archived.');
    }

    public function branches(Request $request)
    {
        Desk::check('branches.view');
        $owner = $request->user()->kind === 'owner';
        $records = DB::table('branches')->when(! $owner, fn ($q) => $q->whereIn('id', array_column(Access::branches($request->user()), 'id')))
            ->orderBy('id')->get()->map(function ($row) {
                $row->closed_days = json_decode($row->closed_days);
                $row->opens_at = substr($row->opens_at, 0, 5);
                $row->closes_at = substr($row->closes_at, 0, 5);
                $row->managers = Desk::can('branches.edit', $row->id) ? User::whereIn('id', Access::staffIds($row->id, 'branches.view'))->get(['id', 'name']) : [];

                return $row;
            });

        return Inertia::render('Branches', compact('records', 'owner'));
    }

    public function saveBranch(Request $request)
    {
        $id = $request->integer('id') ?: null;
        Desk::check($id ? 'branches.edit' : 'branches.create', $id);
        $request->merge(['code' => strtoupper((string) $request->code)]);
        $data = $request->validate([
            'name' => 'required|string|max:100', 'address' => 'required|string|max:250', 'phone' => 'required|string|max:32',
            'code' => ['required', 'alpha_dash:ascii', 'max:32', Rule::unique('branches')->ignore($id)],
            'opens_at' => 'required|date_format:H:i', 'closes_at' => 'required|date_format:H:i|after:opens_at',
            'closed_days' => 'present|array|max:6', 'closed_days.*' => 'integer|distinct|min:1|max:7',
            'pickup' => 'required|boolean', 'delivery' => 'required|boolean', 'active' => 'required|boolean',
            'delivery_fee' => 'required|integer|min:0|max:1000000000', 'manager_id' => 'nullable|integer|min:1',
        ]);
        if ($data['active'] && ! $data['pickup'] && ! $data['delivery']) {
            throw ValidationException::withMessages(['pickup' => 'Select pickup or delivery for an active branch.']);
        }
        $data['closed_days'] = json_encode(array_values(array_map('intval', $data['closed_days'])));
        $data['updated_at'] = now();
        DB::transaction(function () use ($id, $data) {
            // Serialize closures so two concurrent requests cannot close the final branch.
            DB::select('SELECT pg_advisory_xact_lock(9810273)');
            if ($id) {
                $branch = DB::table('branches')->lockForUpdate()->find($id);
                abort_unless($branch, 404);
                if (! $data['active'] && $branch->active) {
                    Desk::check('branches.archive', $id);
                    $this->verifyClosure($id);
                }
                if ((int) $data['delivery_fee'] !== (int) $branch->delivery_fee) {
                    Desk::check('delivery.configure_fees', $id);
                }
                if (! empty($data['manager_id'])) {
                    abort_unless(in_array($data['manager_id'], Access::staffIds($id, 'branches.view')), 422);
                }
                DB::table('branches')->where('id', $id)->update($data);
                if (! $data['active']) {
                    DB::table('branch_user_roles')->where('branch_id', $id)->update(['active' => false]);
                }
            } else {
                $data['manager_id'] = null;
                if (! empty($data['delivery_fee'])) {
                    Desk::check('delivery.configure_fees');
                }
                $id = DB::table('branches')->insertGetId($data + ['created_at' => now()]);
            }
            Desk::audit('branch.saved', 'branch', $id, ['active' => $data['active'], 'code' => $data['code']], $id);
        });

        return redirect('/desk/branches')->with('success', 'Branch saved.');
    }

    private function verifyClosure(int $id): void
    {
        if (! DB::table('branches')->where('active', true)->where('id', '!=', $id)->exists()) {
            throw ValidationException::withMessages(['active' => 'Keep at least one active branch.']);
        }
        if (DB::table('branch_user_roles')->where('branch_id', $id)->where('active', true)->exists()) {
            throw ValidationException::withMessages(['active' => 'Reassign staff to another branch or revoke their access here before closing this branch.']);
        }
        $open = DB::table('repair_cases as c')->join('device_sales as s', 'c.sale_id', '=', 's.id')
            ->join('order_lines as l', 's.line_id', '=', 'l.id')->join('orders as o', 'l.order_id', '=', 'o.id')
            ->whereNull('c.closed_at')->where('o.branch_id', $id)->exists()
            || DB::table('shifts')->where('branch_id', $id)->whereNull('closed_at')->exists()
            || DB::table('orders')->where('branch_id', $id)->whereNotIn('status', ['completed', 'cancelled', 'expired', 'rejected'])->exists()
            || DB::table('stock_transfers')->where(fn ($q) => $q->where('from_branch_id', $id)->orWhere('to_branch_id', $id))->whereIn('status', ['requested', 'authorized', 'dispatched', 'shortage'])->exists()
            || DB::table('inventory')->where('branch_id', $id)->where('physical', '>', 0)->exists();
        if ($open) {
            throw ValidationException::withMessages(['active' => 'Resolve open orders, repairs, cash shifts, stock transfers and remaining stock before closing this branch.']);
        }
    }
}
