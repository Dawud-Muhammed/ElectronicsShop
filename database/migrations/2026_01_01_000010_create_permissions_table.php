<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $t) {
            $t->string('key');
            $t->string('label');
            $t->string('scope');

            $t->primary('key', 'permissions_pkey');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permissions');
    }
};
