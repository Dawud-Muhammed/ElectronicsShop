<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brand_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users', 'id', 'brand_versions_user_id_fk');
            $t->jsonb('data');
            $t->bigInteger('base_version')->nullable();
            $t->string('reason', 180)->nullable();
            $t->timestamp('created_at');
            $t->timestamp('published_at')->nullable();

            $t->primary('id', 'brand_versions_pkey');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_versions');
    }
};
