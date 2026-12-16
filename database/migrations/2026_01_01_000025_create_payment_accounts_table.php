<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained('branches', 'id', 'payment_accounts_branch_id_fk');
            $t->string('provider');
            $t->string('holder');
            $t->string('account');
            $t->text('instructions')->nullable();
            $t->string('qr')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();

            $t->primary('id', 'payment_accounts_pkey');
            $t->unique(['branch_id', 'provider', 'account'], 'payment_accounts_branch_id_provider_account_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_accounts');
    }
};
