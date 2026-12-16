<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('orders', 'id', 'order_events_order_id_fk');
            $t->foreignId('actor_id')->nullable()->constrained('users', 'id', 'order_events_actor_id_fk');
            $t->string('status');
            $t->text('message');
            $t->bigInteger('total');
            $t->timestamp('created_at');

            $t->primary('id', 'order_events_pkey');
            $t->index('order_id', 'order_events_order_id_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_events');
    }
};
