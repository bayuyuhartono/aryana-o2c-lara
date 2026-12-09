<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_delivery_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('delivery_note_id')->constrained()->restrictOnDelete();

            $table->unique(['invoice_id', 'delivery_note_id'], 'invoice_dn_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_delivery_notes');
    }
};
