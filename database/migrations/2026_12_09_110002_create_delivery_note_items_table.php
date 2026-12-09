<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_note_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_note_id')->constrained()->cascadeOnDelete();
            // Nulled when a PO revision removes a line that only drafts referred to; issuing then fails.
            $table->foreignId('purchase_order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('product_code', 30);
            $table->string('product_name');
            $table->unsignedInteger('quantity');
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->unique(['delivery_note_id', 'purchase_order_item_id'], 'dn_item_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_note_items');
    }
};
