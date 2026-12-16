<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_holds', function (Blueprint $t) {
            $t->id();
            $t->primary('id', 'device_holds_pkey');
            $t->foreignId('sale_id');
            $t->foreignId('resolved_by')->nullable();
            $t->string('resolution', 12)->nullable();
            $t->timestamp('created_at');
            $t->timestamp('resolved_at')->nullable();
            $t->foreign('sale_id', 'device_holds_sale_fk')->references('id')->on('device_sales');
            $t->foreign('resolved_by', 'device_holds_actor_fk')->references('id')->on('users');
            $t->unique('sale_id', 'device_holds_sale_uq');
        });
        DB::statement("ALTER TABLE device_holds ADD CONSTRAINT device_resolution_valid CHECK (
            (resolution IS NULL AND resolved_at IS NULL AND resolved_by IS NULL)
            OR (resolution IS NOT NULL AND resolution IN ('restore','discard') AND resolved_at IS NOT NULL AND resolved_by IS NOT NULL)
        )");
    }

    public function down(): void
    {
        Schema::dropIfExists('device_holds');
    }
};
