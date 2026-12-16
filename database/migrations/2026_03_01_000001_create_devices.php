<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $t) {
            $t->id();
            $t->primary('id', 'devices_pkey');
            $t->foreignId('variant_id');
            $t->string('serial', 80);
            $t->timestamp('created_at');
            $t->foreign('variant_id', 'devices_variant_fk')->references('id')->on('variants');
            $t->unique('serial', 'devices_serial_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devices');
    }
};
