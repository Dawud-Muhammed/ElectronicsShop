<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_invitations', function (Blueprint $t) {
            $t->id();
            $t->string('email');
            $t->string('name');
            $t->string('phone', 32);
            $t->foreignId('issuer_id')->constrained('users', 'id', 'staff_invitations_issuer_id_fk');
            $t->foreignId('branch_id')->constrained('branches', 'id', 'staff_invitations_branch_id_fk');
            $t->jsonb('grants');
            $t->string('fingerprint', 64);
            $t->string('digest', 64);
            $t->timestamp('expires_at');
            $t->timestamp('accepted_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->timestamps();

            $t->primary('id', 'staff_invitations_pkey');
            $t->index('email', 'staff_invitations_email_idx');
            $t->unique('digest', 'staff_invitations_digest_uq');
        });
        DB::statement('CREATE UNIQUE INDEX active_staff_invitation ON staff_invitations(email) WHERE accepted_at IS NULL AND cancelled_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_invitations');
    }
};
