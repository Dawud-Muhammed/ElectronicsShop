<?php

namespace App\Http\Controllers;

use App\Services\DeviceDirectory;
use App\Services\RepairWorkflow;
use App\Services\Settlement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

final class DeviceController extends Controller
{
    public function index(Request $r)
    {
        $staff = $r->is('desk/*');
        if (! $staff && $r->user()->kind !== 'customer') {
            return redirect('/desk/devices');
        }
        $r->validate(['q' => 'nullable|string|max:120']);
        $q = trim((string) $r->query('q'));
        $open = $r->boolean('open');
        $units = DeviceDirectory::listing($staff, $q, $open);

        return Inertia::render('Devices', compact('staff', 'units', 'q', 'open'));
    }

    public function create(Request $r, int $sale)
    {
        $fields = $r->validate(['fault' => 'required|string|min:4|max:800']);
        $staff = $r->is('desk/*');
        DB::transaction(fn () => RepairWorkflow::open(DeviceDirectory::lock($sale, $staff), $fields['fault']), 3);

        return back()->with('success', 'Repair request recorded.');
    }

    public function update(Request $r, int $sale, int $repair)
    {
        $staff = $r->is('desk/*');
        $fields = $r->validate([
            'action' => 'required|in:withdraw,receive,warranty,quote,accept,decline,finish,collect,release',
            'note' => 'nullable|required_if:action,receive,warranty,quote,finish,collect,release|string|min:3|max:800',
            'verified' => 'accepted_if:action,receive,collect|boolean',
            'approved_quote' => 'nullable|required_if:action,accept|integer|min:1',
        ]);
        if ($fields['action'] === 'quote') {
            $fields['amount'] = Settlement::amount($r);
        }
        DB::transaction(fn () => RepairWorkflow::advance(DeviceDirectory::lock($sale, $staff), $repair, $fields, $staff), 3);

        return back()->with('success', 'Service ticket updated.');
    }
}
