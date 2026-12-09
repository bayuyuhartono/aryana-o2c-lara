<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_notes', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->nullable()->unique();
            $table->date('document_date');
            $table->string('status', 20);
            $table->string('invoice_status', 20);
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->json('customer_snapshot')->nullable();
            $table->text('shipping_address');
            $table->string('vehicle_number', 50)->nullable();
            $table->string('driver_name', 100)->nullable();
            $table->string('recipient_name', 100)->nullable();
            $table->text('notes')->nullable();
            foreach (['created', 'issued', 'voided'] as $actor) {
                $table->foreignId("{$actor}_by")->nullable()->constrained('users')->nullOnDelete();
            }
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'document_date']);
            $table->index('invoice_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_notes');
    }
};
