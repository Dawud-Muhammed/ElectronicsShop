<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_returns', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('orders', 'id', 'order_returns_order_id_fk');
            $t->foreignId('line_id')->constrained('order_lines', 'id', 'order_returns_line_id_fk');
            $t->integer('quantity');
            $t->string('condition');
            $t->text('reason');
            $t->foreignId('staff_id')->constrained('users', 'id', 'order_returns_staff_id_fk');
            $t->timestamp('created_at');

            $t->primary('id', 'order_returns_pkey');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_returns');
    }
};
