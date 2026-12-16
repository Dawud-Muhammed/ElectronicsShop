<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_identifiers', function (Blueprint $t) {
            $t->id();
            $t->primary('id', 'device_identifiers_pkey');
            $t->foreignId('device_id');
            $t->smallInteger('slot');
            $t->string('imei', 15);
            $t->foreign('device_id', 'device_imei_device_fk')->references('id')->on('devices');
            $t->unique('imei', 'device_imei_uq');
            $t->unique(['device_id', 'slot'], 'device_imei_slot_uq');
        });
        DB::statement("ALTER TABLE device_identifiers ADD CONSTRAINT device_imei_format CHECK (slot IN (1,2) AND imei ~ '^[0-9]{15}$')");
    }

    public function down(): void
    {
        Schema::dropIfExists('device_identifiers');
    }
};
