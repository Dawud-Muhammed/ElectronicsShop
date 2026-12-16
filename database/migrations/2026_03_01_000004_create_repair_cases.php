<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repair_cases', function (Blueprint $t) {
            $t->id();
            $t->primary('id', 'repair_cases_pkey');
            $t->foreignId('sale_id');
            $t->foreignId('service_order_id')->nullable();
            $t->string('reference', 24);
            $t->string('status', 24);
            $t->text('fault');
            $t->text('intake')->nullable();
            $t->text('diagnosis')->nullable();
            $t->bigInteger('quote')->nullable();
            $t->string('currency', 3)->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->foreign('sale_id', 'repair_sale_fk')->references('id')->on('device_sales');
            $t->foreign('service_order_id', 'repair_service_order_fk')->references('id')->on('orders');
            $t->unique('reference', 'repair_reference_uq');
            $t->unique('service_order_id', 'repair_service_order_uq');
            $t->index(['sale_id', 'id'], 'repair_sale_ix');
        });
        DB::statement('ALTER TABLE repair_cases ADD CONSTRAINT repair_amount_valid CHECK (quote IS NULL OR quote >= 0)');
        DB::statement('CREATE UNIQUE INDEX one_active_repair ON repair_cases(sale_id) WHERE closed_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('repair_cases');
    }
};
