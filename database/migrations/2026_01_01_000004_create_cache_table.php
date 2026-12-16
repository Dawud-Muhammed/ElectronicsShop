<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cache', function (Blueprint $t) {
            $t->string('key');
            $t->mediumText('value');
            $t->bigInteger('expiration');

            $t->primary('key', 'cache_pkey');
            $t->index('expiration', 'cache_expiration_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cache');
    }
};
