<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained('branches', 'id', 'stock_movements_branch_id_fk');
            $t->foreignId('variant_id')->constrained('variants', 'id', 'stock_movements_variant_id_fk');
            $t->foreignId('user_id')->nullable()->constrained('users', 'id', 'stock_movements_user_id_fk');
            $t->foreignId('supplier_id')->nullable()->constrained('suppliers', 'id', 'stock_movements_supplier_id_fk');
            $t->string('type', 30);
            $t->integer('quantity');
            $t->text('reference');
            $t->text('reason');
            $t->integer('physical');
            $t->integer('reserved');
            $t->integer('unavailable');
            $t->timestamp('created_at')->useCurrent();
            $t->bigInteger('unit_cost')->nullable();

            $t->primary('id', 'stock_movements_pkey');
            $t->unique(['branch_id', 'variant_id', 'type', 'reference'], 'stock_movements_branch_id_variant_id_type_reference_uq');
            $t->index(['branch_id', 'created_at'], 'movement_branch_time');
        });
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_cost_check CHECK (unit_cost >= 0)');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION preserve_stock_history() RETURNS trigger AS $$
                BEGIN RAISE EXCEPTION 'Stock history is append-only'; END; $$ LANGUAGE plpgsql;
            CREATE TRIGGER preserve_stock_history BEFORE UPDATE OR DELETE ON stock_movements
                FOR EACH ROW EXECUTE FUNCTION preserve_stock_history();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        DB::statement('DROP FUNCTION IF EXISTS preserve_stock_history()');
    }
};
