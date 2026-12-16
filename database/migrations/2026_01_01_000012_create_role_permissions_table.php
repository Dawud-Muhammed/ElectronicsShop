<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_permissions', function (Blueprint $t) {
            $t->foreignId('role_id')->constrained('roles', 'id', 'role_permissions_role_id_fk');
            $t->string('permission');
            $t->string('scope');

            $t->foreign('permission', 'role_permissions_permission_fk')->references('key')->on('permissions');
            $t->primary(['role_id', 'permission'], 'role_permissions_pkey');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_permissions');
    }
};
