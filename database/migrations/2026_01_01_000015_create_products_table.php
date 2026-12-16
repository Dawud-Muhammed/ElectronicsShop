<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('name', 150);
            $t->string('slug', 150);
            $t->string('category', 60);
            $t->text('description');
            $t->bigInteger('price');
            $t->text('color')->nullable();
            $t->text('material')->nullable();
            $t->text('fit')->nullable();
            $t->text('included')->nullable();
            $t->text('care')->nullable();
            $t->text('size_system')->nullable();
            $t->text('brand')->nullable();
            $t->text('collection')->nullable();
            $t->jsonb('attributes')->default('{}');
            $t->text('image')->nullable();
            $t->string('status', 20)->default('draft');
            $t->timestamp('created_at')->nullable()->useCurrent();
            $t->timestamp('updated_at')->nullable()->useCurrent();
            $t->boolean('serialized')->default(false);
            $t->integer('warranty_months')->default(0);

            $t->primary('id', 'products_pkey');
            $t->unique('slug', 'products_slug_uq');
            $t->index(['status', 'category'], 'product_status');
        });
        DB::statement("CREATE UNIQUE INDEX products_model_uq ON products (upper(attributes->>'Model')) WHERE attributes->>'Model' IS NOT NULL");
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_price_check CHECK (price >= 0)');
        DB::statement("ALTER TABLE products ADD CONSTRAINT products_status_check CHECK (status IN ('draft', 'published', 'archived'))");
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_warranty_check CHECK (warranty_months >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
