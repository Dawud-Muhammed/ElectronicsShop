<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('variants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained('products', 'id', 'variants_product_id_fk');
            $t->string('sku', 80);
            $t->string('size', 40);
            $t->string('barcode', 80)->nullable();
            $t->bigInteger('price');
            $t->bigInteger('cost')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamp('created_at')->nullable()->useCurrent();
            $t->timestamp('updated_at')->nullable()->useCurrent();

            $t->primary('id', 'variants_pkey');
            $t->unique('sku', 'variants_sku_uq');
            $t->unique('barcode', 'variants_barcode_uq');
            $t->unique(['product_id', 'size'], 'variants_product_id_size_uq');
        });
        DB::statement('ALTER TABLE variants ADD CONSTRAINT variants_price_check CHECK (price > 0 AND cost >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('variants');
    }
};
