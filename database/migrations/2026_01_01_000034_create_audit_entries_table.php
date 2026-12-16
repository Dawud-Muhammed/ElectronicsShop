<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained('users', 'id', 'audit_entries_user_id_fk');
            $t->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'audit_entries_branch_id_fk');
            $t->string('action');
            $t->string('subject');
            $t->string('reference')->nullable();
            $t->jsonb('details');
            $t->ipAddress('ip')->nullable();
            $t->timestamp('created_at');

            $t->primary('id', 'audit_entries_pkey');
            $t->index('action', 'audit_entries_action_idx');
            $t->index(['branch_id', 'created_at'], 'audit_entries_branch_id_created_at_idx');
        });
        DB::unprepared("CREATE OR REPLACE FUNCTION protect_audit_history() RETURNS trigger AS $$ BEGIN RAISE EXCEPTION 'Updates to audit history are forbidden'; END; $$ LANGUAGE plpgsql;
        CREATE TRIGGER preserve_audit BEFORE DELETE OR UPDATE ON audit_entries FOR EACH ROW EXECUTE FUNCTION protect_audit_history()");
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_entries');
        DB::statement('DROP FUNCTION IF EXISTS protect_audit_history()');
    }
};
