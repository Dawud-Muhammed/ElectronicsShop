<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('template')->nullable();
            $t->string('description', 400)->nullable();
            $t->boolean('protected')->default(false);
            $t->boolean('archived')->default(false);
            $t->timestamps();

            $t->primary('id', 'roles_pkey');
            $t->unique('name', 'roles_name_uq');
            $t->unique('template', 'roles_template_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
