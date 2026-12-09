<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_order_item_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('material_id')->constrained()->restrictOnDelete();
            $table->string('material_code', 30);
            $table->string('material_name');
            $table->string('unit', 20);
            $table->decimal('quantity_per_unit', 14, 4);
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('baseline_unit_price')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->unique(['purchase_order_item_id', 'material_id'], 'po_item_material_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_item_materials');
    }
};
