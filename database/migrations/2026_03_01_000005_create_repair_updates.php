<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repair_updates', function (Blueprint $t) {
            $t->id();
            $t->primary('id', 'repair_updates_pkey');
            $t->foreignId('case_id');
            $t->foreignId('user_id');
            $t->string('status', 24);
            $t->text('message');
            $t->timestamp('created_at');
            $t->foreign('case_id', 'repair_updates_case_fk')->references('id')->on('repair_cases');
            $t->foreign('user_id', 'repair_updates_actor_fk')->references('id')->on('users');
            $t->index(['case_id', 'id'], 'repair_updates_case_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('repair_updates');
    }
};
