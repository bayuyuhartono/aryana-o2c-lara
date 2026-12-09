<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->nullable()->unique();
            $table->date('document_date');
            $table->date('due_date')->nullable();
            $table->string('status', 20);
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->json('customer_snapshot')->nullable();
            $table->text('billing_address');
            $table->unsignedSmallInteger('payment_term_days')->nullable();
            $table->unsignedBigInteger('subtotal')->default(0);
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->unsignedBigInteger('dpp')->default(0);
            $table->decimal('vat_rate', 5, 2)->nullable();
            $table->unsignedBigInteger('vat_amount')->default(0);
            $table->decimal('income_tax23_rate', 5, 2)->nullable();
            $table->unsignedBigInteger('income_tax23_amount')->default(0);
            $table->unsignedBigInteger('grand_total')->default(0);
            $table->unsignedBigInteger('amount_due')->default(0);
            $table->unsignedBigInteger('paid_amount')->default(0);
            $table->text('notes')->nullable();
            foreach (['created', 'issued', 'voided'] as $actor) {
                $table->foreignId("{$actor}_by")->nullable()->constrained('users')->nullOnDelete();
            }
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'document_date'], 'invoices_status_date_index');
            $table->index(['status', 'due_date'], 'invoices_status_due_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
