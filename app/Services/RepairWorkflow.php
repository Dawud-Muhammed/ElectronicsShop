<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RepairWorkflow
{
    /** DeviceDirectory::lock must be held for all writes, including returns. */
    public static function open(object $unit, string $fault): void
    {
        $active = DB::table('repair_cases')->where('sale_id', $unit->id)->whereNull('closed_at')->exists();
        Sales::ensure(! $active, 'This device already has an open service ticket.');
        $id = DB::table('repair_cases')->insertGetId([
            'sale_id' => $unit->id, 'reference' => 'SR-'.strtoupper(Str::random(10)), 'status' => 'requested',
            'fault' => $fault, 'created_at' => now(), 'updated_at' => now(),
        ]);
        self::record($unit, DB::table('repair_cases')->find($id), 'requested', 'Service requested. Bring the device and your receipt to the branch.');
    }

    public static function advance(object $unit, int $id, array $fields, bool $staff): void
    {
        $ticket = DB::table('repair_cases')->where('sale_id', $unit->id)->lockForUpdate()->find($id);
        abort_unless($ticket, 404);
        $action = $fields['action'];
        $note = $fields['note'] ?? '';
        if (! $staff) {
            abort_unless(in_array($action, ['withdraw', 'accept', 'decline'], true), 403);
        }
        if (in_array($action, ['accept', 'decline'], true) && $staff) {
            abort_unless(! $unit->user_id, 403);
            Sales::ensure((bool) ($fields['verified'] ?? false), 'Confirm the buyer’s in-person decision.');
        }

        $next = [
            'requested' => ['withdraw', 'receive'],
            'received' => ['warranty', 'quote', 'release'],
            'quoted' => ['accept', 'decline'],
            'approved' => ['finish', 'release'],
            'ready' => ['collect'],
        ];
        Sales::ensure(! $ticket->closed_at && in_array($action, $next[$ticket->status] ?? [], true), 'This ticket has changed. Check the latest update.');
        $invoice = $ticket->service_order_id ? DB::table('orders')->lockForUpdate()->find($ticket->service_order_id) : null;
        switch ($action) {
            case 'withdraw':
                self::record($unit, $ticket, 'withdrawn', 'Request withdrawn before intake.', ['closed_at' => now()]);
                break;
            case 'receive':
                self::record($unit, $ticket, 'received', 'Received and inspected. '.$note, ['intake' => $note]);
                break;
            case 'warranty':
                Sales::ensure($unit->warranty_until && $ticket->created_at < $unit->warranty_until, 'The request falls outside the warranty period.');
                self::record($unit, $ticket, 'approved', 'Warranty repair approved at no charge. '.$note, ['quote' => 0, 'diagnosis' => $note]);
                break;
            case 'quote':
                $currency = Desk::brand()['currency'];
                $amount = $fields['amount'];
                self::record($unit, $ticket, 'quoted', 'Repair estimate of '.Money::format($amount, $currency).'. '.$note, ['quote' => $amount, 'currency' => $currency, 'diagnosis' => $note]);
                break;
            case 'accept':
                Sales::ensure((int) $fields['approved_quote'] === $ticket->quote && Desk::brand()['currency'] === $ticket->currency, 'The estimate has changed. Refresh the page.');
                $invoice = Sales::open($unit->branch_id, $unit->user_id, 'repair', [
                    'name' => $unit->name, 'phone' => $unit->phone, 'total' => $ticket->quote, 'status' => 'accepted',
                    'quote_note' => 'Repair '.$ticket->reference.' · '.$unit->product, 'pickup_code' => null,
                ]);
                Sales::record($invoice, 'Repair estimate approved. Payment is required before work begins.', [], 'orders.view');
                self::record($unit, $ticket, 'approved', 'Estimate accepted. Pay through order '.$invoice->number.'.', ['service_order_id' => $invoice->id]);
                break;
            case 'decline':
                self::record($unit, $ticket, 'ready', 'Estimate declined. Collect the device at the branch.');
                break;
            case 'release':
                Sales::ensure(! $invoice || $invoice->status === 'cancelled', 'Cancel the repair order first and arrange any refund.');
                self::record($unit, $ticket, 'ready', 'Ready to collect without repair. '.$note);
                break;
            case 'finish':
                self::ensurePaid($invoice);
                self::record($unit, $ticket, 'ready', 'Repair complete. Ready for collection. '.$note);
                break;
            case 'collect':
                if ($invoice && $invoice->status !== 'cancelled') {
                    self::ensurePaid($invoice);
                    Sales::record($invoice, 'Repaired device collected after verification.', [
                        'status' => 'completed', 'completed_at' => now(), 'pickup_code' => null,
                        'handover' => json_encode(['type' => 'customer', 'name' => $unit->name, 'staff_id' => auth()->id(), 'notes' => $note]),
                    ]);
                }
                self::record($unit, $ticket, 'collected', 'Collection verified. '.$note, ['closed_at' => now()]);
                break;
        }
    }

    private static function ensurePaid(?object $invoice): void
    {
        Sales::ensure(! $invoice || ($invoice->status === 'confirmed' && $invoice->total === $invoice->paid && ! $invoice->cancellation && ! Sales::pending($invoice->id)), 'Verify the repair payment and resolve cancellations first.');
    }

    private static function record(object $unit, object $ticket, string $status, string $message, array $changes = []): void
    {
        DB::table('repair_cases')->where('id', $ticket->id)->update($changes + ['status' => $status, 'updated_at' => now()]);
        DB::table('repair_updates')->insert([
            'case_id' => $ticket->id, 'user_id' => auth()->id(), 'status' => $status, 'message' => $message, 'created_at' => now(),
        ]);
        Desk::audit('repair.'.$status, 'repair', $ticket->id, ['sale' => $unit->id], $unit->branch_id);
        $summary = 'Service ticket '.$ticket->reference.' · '.ucfirst($status);
        $url = '/devices?q='.$ticket->reference;
        if ($unit->user_id && $unit->user_id !== auth()->id()) {
            Desk::notify($unit->user_id, $summary, 'Open your service history to review the next step.', $url);
        } else {
            Desk::alert($unit->branch_id, 'devices.manage', $summary, 'Review the service ticket.', '/desk'.$url);
        }
    }
}
