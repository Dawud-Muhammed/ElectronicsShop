<?php

namespace App\Http\Controllers;

use App\Services\BranchOverview;
use App\Services\Desk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class WorkspaceController extends Controller
{
    public function selectBranch(Request $r)
    {
        Desk::check('branches.switch');
        $id = $r->integer('branch_id');
        abort_unless(in_array($id, array_column(Desk::branches(), 'id'), true), 403);
        $old = Desk::branch();
        session(['branch_id' => $id]);
        Desk::audit('branches.switch', 'branch', $id, ['previous' => $old], $id);

        return redirect('/desk');
    }

    public function inbox()
    {
        return Inertia::render('Inbox', ['messages' => Desk::notices()->orderByDesc('id')->paginate(25)]);
    }

    public function read(Request $r)
    {
        Desk::notices()->whereNull('read_at')->when($r->filled('id'), fn ($q) => $q->where('id', $r->integer('id')))->update(['read_at' => now()]);

        return back();
    }

    public function account(Request $r)
    {
        if ($r->user()->kind !== 'customer') {
            return redirect('/desk');
        }
        $id = $r->user()->id;
        $orders = DB::table('orders as o')->join('branches as b', 'b.id', '=', 'o.branch_id')
            ->where('o.user_id', $id)->latest('o.id')->limit(5)
            ->get(['o.id', 'o.number', 'o.total', 'o.status', 'b.name as branch']);
        $repairs = BranchOverview::openRepairs()->where('o.user_id', $id)
            ->orderByDesc('c.updated_at')->get(['c.reference', 'c.status', 'l.name']);
        $devices = DB::table('device_sales as s')->join('order_lines as l', 's.line_id', '=', 'l.id')
            ->join('orders as o', 'l.order_id', '=', 'o.id')->where('o.user_id', $id)->whereNull('s.returned_at')->count();

        return Inertia::render('Account', compact('orders', 'repairs', 'devices'));
    }

    public function overview(BranchOverview $overview)
    {
        return Inertia::render('Overview', $overview->summary());
    }

    private function people()
    {
        return DB::table('users')->where('kind', 'customer')
            ->whereIn('id', DB::table('orders')->where('branch_id', Desk::branch())->whereNotNull('user_id')->select('user_id'));
    }

    public function customers(Request $r)
    {
        Desk::check('customers.view');
        $q = $this->people();
        $search = trim($r->validate(['q' => 'nullable|string|max:160'])['q'] ?? '');
        if ($search !== '') {
            Desk::check('customers.search');
            $q->where(fn ($q) => $q->where('name', 'ilike', "%$search%")->orWhere('phone', 'ilike', "%$search%")->orWhere('email', 'ilike', "%$search%"));
        }
        $items = $q->orderBy('name')->paginate(30, ['id', 'name', 'email', 'phone'])->withQueryString();
        $orders = Desk::can('orders.view') ? DB::table('orders')->where('branch_id', Desk::branch())
            ->whereIn('user_id', $items->pluck('id'))->latest('id')->get(['id', 'user_id', 'number', 'status'])->groupBy('user_id') : [];
        foreach ($items as $row) {
            $row->orders = $orders[$row->id] ?? [];
        }

        return Inertia::render('Customers', ['items' => $items, 'query' => $search]);
    }

    public function contact(Request $r, int $id)
    {
        Desk::check('customers.view');
        Desk::check('notifications.contact_customer');
        abort_unless($this->people()->where('id', $id)->exists(), 404);
        $message = $r->validate(['message' => 'required|string|max:500'])['message'];
        $location = collect(Desk::branches())->firstWhere('id', Desk::branch());
        Desk::notify($id, 'Message from '.$location->name, $message, '/account');
        Desk::audit('customer.contact', 'user', $id);

        return back()->with('success', 'Message added to the customer inbox.');
    }
}
