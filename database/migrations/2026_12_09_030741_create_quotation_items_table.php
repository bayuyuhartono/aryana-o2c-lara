<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('product_code', 30);
            $table->string('product_name');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('line_subtotal');
            $table->string('notes')->nullable();
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->index(['quotation_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_items');
    }
};
