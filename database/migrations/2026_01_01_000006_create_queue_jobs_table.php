<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('queue_jobs', function (Blueprint $t) {
            $t->id();
            $t->string('queue');
            $t->longText('payload');
            $t->unsignedSmallInteger('attempts');
            $t->unsignedInteger('reserved_at')->nullable();
            $t->unsignedInteger('available_at');
            $t->unsignedInteger('created_at');

            $t->primary('id', 'queue_jobs_pkey');
            $t->index('queue', 'queue_jobs_queue_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('queue_jobs');
    }
};
