<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id');
            $t->foreignId('user_id')->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity');

            $t->primary('id', 'sessions_pkey');
            $t->index('user_id', 'sessions_user_id_idx');
            $t->index('last_activity', 'sessions_last_activity_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
    }
};
