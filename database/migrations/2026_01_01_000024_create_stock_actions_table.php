<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_actions', function (Blueprint $t) {
            $t->uuid('token');
            $t->foreignId('actor')->constrained('users', 'id', 'stock_actions_actor_fk');
            $t->foreignId('branch_id')->constrained('branches', 'id', 'stock_actions_branch_id_fk');
            $t->text('action');
            $t->timestamp('created_at')->useCurrent();

            $t->primary('token', 'stock_actions_pkey');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_actions');
    }
};
