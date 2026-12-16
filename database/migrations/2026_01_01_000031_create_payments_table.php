<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('orders', 'id', 'payments_order_id_fk');
            $t->foreignId('branch_id')->constrained('branches', 'id', 'payments_branch_id_fk');
            $t->foreignId('submitted_by')->constrained('users', 'id', 'payments_submitted_by_fk');
            $t->foreignId('verified_by')->nullable()->constrained('users', 'id', 'payments_verified_by_fk');
            $t->foreignId('shift_id')->nullable()->constrained('shifts', 'id', 'payments_shift_id_fk');
            $t->string('status')->default('submitted');
            $t->string('provider');
            $t->string('account')->nullable();
            $t->bigInteger('amount');
            $t->bigInteger('verified_amount')->default(0);
            $t->bigInteger('excess')->default(0);
            $t->string('reference');
            $t->string('verified_key')->nullable();
            $t->date('paid_on');
            $t->string('evidence')->nullable();
            $t->string('mime')->nullable();
            $t->string('fingerprint')->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->text('note')->nullable();
            $t->text('review')->nullable();
            $t->string('receipt')->nullable();
            $t->timestamps();

            $t->primary('id', 'payments_pkey');
            $t->unique('verified_key', 'payments_verified_key_uq');
            $t->index('fingerprint', 'payments_fingerprint_idx');
            $t->unique('receipt', 'payments_receipt_uq');
            $t->index(['branch_id', 'status'], 'payments_branch_id_status_idx');
        });
        DB::statement("CREATE UNIQUE INDEX one_pending_transfer ON payments(order_id) WHERE status IN ('submitted','review')");
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payment_amount CHECK(amount>0 AND verified_amount>=0 AND excess>=0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
