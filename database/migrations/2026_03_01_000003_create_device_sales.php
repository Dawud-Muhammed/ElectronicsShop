<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_sales', function (Blueprint $t) {
            $t->id();
            $t->primary('id', 'device_sales_pkey');
            $t->foreignId('device_id');
            $t->foreignId('line_id');
            $t->timestamp('issued_at');
            $t->timestamp('warranty_until')->nullable();
            $t->timestamp('returned_at')->nullable();
            $t->foreignId('return_id')->nullable();
            $t->foreign('device_id', 'device_sales_device_fk')->references('id')->on('devices');
            $t->foreign('line_id', 'device_sales_line_fk')->references('id')->on('order_lines');
            $t->foreign('return_id', 'device_sales_return_fk')->references('id')->on('order_returns');
            $t->index('line_id', 'device_sales_line_ix');
        });
        DB::statement('ALTER TABLE device_sales ADD CONSTRAINT device_return_consistent CHECK ((returned_at IS NULL) = (return_id IS NULL))');
        DB::statement('CREATE UNIQUE INDEX single_current_sale ON device_sales(device_id) WHERE returned_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('device_sales');
    }
};
