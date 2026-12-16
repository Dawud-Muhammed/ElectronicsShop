<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->string('number');
            $t->foreignId('branch_id')->constrained('branches', 'id', 'orders_branch_id_fk');
            $t->foreignId('user_id')->nullable()->constrained('users', 'id', 'orders_user_id_fk');
            $t->string('kind');
            $t->string('name');
            $t->string('phone')->nullable();
            $t->string('status')->default('requested');
            $t->string('method')->default('pickup');
            $t->text('address')->nullable();
            foreach (['total', 'deposit', 'paid', 'refunded', 'delivery_fee', 'adjustment'] as $field) {
                $t->bigInteger($field)->default(0);
            }
            $t->timestamp('expires_at')->nullable();
            $t->text('quote_note')->nullable();
            $t->text('cancellation')->nullable();
            $t->text('pickup_code')->nullable();
            $t->jsonb('accounts')->default('[]');
            $t->jsonb('handover')->nullable();
            $t->jsonb('receipt_header');
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->text('payment_help')->nullable();
            $t->foreignId('prepared_by')->nullable()->constrained('users', 'id', 'orders_prepared_by_fk');
            $t->string('shelf')->nullable();
            $t->timestamp('ready_at')->nullable();
            $t->timestamp('reminded_at')->nullable();

            $t->primary('id', 'orders_pkey');
            $t->unique('number', 'orders_number_uq');
            $t->index('expires_at', 'orders_expires_at_idx');
            $t->index(['branch_id', 'status'], 'orders_branch_id_status_idx');
            $t->index(['user_id', 'created_at'], 'orders_user_id_created_at_idx');
        });
        DB::statement('ALTER TABLE orders ADD CONSTRAINT order_totals CHECK(total > 0 AND deposit BETWEEN 0 AND total AND paid BETWEEN 0 AND total AND refunded BETWEEN 0 AND paid)');
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
