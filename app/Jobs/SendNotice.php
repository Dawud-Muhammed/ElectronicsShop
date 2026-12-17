<?php

namespace App\Jobs;

use App\Mail\GmailTransport;
use App\Models\User;
use App\Services\Access;
use App\Services\Desk;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SendNotice implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 180, 600];

    public function __construct(public int $notice) {}

    public function handle(): void
    {
        $n = DB::table('notices')->where('id', $this->notice)->whereNull('sent_at')->first();
        if (! $n || ! ($u = User::find($n->user_id)) || ! $u->active || ! $u->email) {
            return;
        }
        if (config('mail.default') === 'gmail' && GmailTransport::isReserved($u->email)) {
            return;
        }
        if ($n->branch_id && $n->permission && ! in_array($n->permission, Access::permissions($u, $n->branch_id), true)) {
            return;
        }
        $shop = Desk::brand()['name'];
        Mail::send('mail.notice', ['shop' => $shop, 'n' => $n, 'customer' => $u->kind === 'customer'], fn ($m) => $m->to($u->email, $u->name)->subject($shop.' — '.$n->title));
        DB::table('notices')->where('id', $this->notice)->update(['sent_at' => now()]);
    }
}
