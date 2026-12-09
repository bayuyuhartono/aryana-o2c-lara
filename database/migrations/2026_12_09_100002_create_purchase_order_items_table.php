<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quotation_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('product_code', 30);
            $table->string('product_name');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('line_subtotal');
            $table->string('notes')->nullable();
            $table->unsignedSmallInteger('position');
            $table->boolean('sync_bom_to_master')->default(false);
            $table->json('baseline_bom')->nullable();
            $table->unsignedInteger('delivered_quantity')->default(0);
            $table->unsignedInteger('invoiced_quantity')->default(0);
            $table->timestamps();

            $table->index(['purchase_order_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_items');
    }
};
