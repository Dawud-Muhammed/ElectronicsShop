<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained('branches', 'id', 'shifts_branch_id_fk');
            $t->foreignId('user_id')->constrained('users', 'id', 'shifts_user_id_fk');
            $t->bigInteger('opening');
            $t->bigInteger('counted')->nullable();
            $t->bigInteger('expected')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->text('note')->nullable();
            $t->foreignId('reviewer_id')->nullable()->constrained('users', 'id', 'shifts_reviewer_id_fk');
            $t->timestamps();

            $t->primary('id', 'shifts_pkey');
        });
        DB::statement('CREATE UNIQUE INDEX one_active_shift ON shifts(user_id,branch_id) WHERE closed_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('shifts');
    }
};
