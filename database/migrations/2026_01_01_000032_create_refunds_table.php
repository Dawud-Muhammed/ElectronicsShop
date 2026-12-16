<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('orders', 'id', 'refunds_order_id_fk');
            $t->foreignId('branch_id')->constrained('branches', 'id', 'refunds_branch_id_fk');
            $t->foreignId('requested_by')->nullable()->constrained('users', 'id', 'refunds_requested_by_fk');
            $t->foreignId('approved_by')->nullable()->constrained('users', 'id', 'refunds_approved_by_fk');
            $t->foreignId('paid_by')->nullable()->constrained('users', 'id', 'refunds_paid_by_fk');
            $t->string('status')->default('requested');
            $t->bigInteger('amount');
            $t->text('reason');
            $t->text('decision')->nullable();
            $t->string('reference')->unique()->nullable();
            $t->string('evidence')->nullable();
            $t->string('mime')->nullable();
            $t->timestamp('refunded_at')->nullable();
            $t->timestamps();

            $t->primary('id', 'refunds_pkey');
            $t->index('order_id', 'refunds_order_id_idx');
        });
        DB::statement('ALTER TABLE refunds ADD CONSTRAINT refund_amount CHECK(amount>0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
    }
};
