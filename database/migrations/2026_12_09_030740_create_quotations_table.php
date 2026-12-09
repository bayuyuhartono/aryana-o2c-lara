<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->nullable()->unique();
            $table->date('document_date');
            $table->date('valid_until');
            $table->string('status', 20);
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->json('customer_snapshot')->nullable();
            $table->unsignedSmallInteger('payment_term_days')->nullable();
            $table->text('payment_terms_note')->nullable();
            $table->unsignedBigInteger('subtotal')->default(0);
            $table->string('discount_type', 20)->nullable();
            $table->decimal('discount_value', 18, 2)->nullable();
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->unsignedBigInteger('tax_base')->default(0);
            $table->boolean('apply_vat')->default(false);
            $table->decimal('vat_rate', 5, 2)->nullable();
            $table->unsignedBigInteger('vat_amount')->default(0);
            $table->boolean('apply_income_tax23')->default(false);
            $table->decimal('income_tax23_rate', 5, 2)->nullable();
            $table->unsignedBigInteger('income_tax23_amount')->default(0);
            $table->unsignedBigInteger('grand_total')->default(0);
            $table->unsignedBigInteger('amount_due')->default(0);
            $table->text('notes')->nullable();
            foreach (['created', 'issued', 'approved', 'rejected', 'voided'] as $actor) {
                $table->foreignId("{$actor}_by")->nullable()->constrained('users')->nullOnDelete();
            }
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'document_date']);
            $table->index(['status', 'valid_until']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotations');
    }
};
