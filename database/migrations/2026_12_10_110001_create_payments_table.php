<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->date('payment_date');
            $table->unsignedBigInteger('amount');
            $table->string('method', 20);
            $table->string('reference')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20);
            $table->string('receipt_number', 40)->nullable()->unique();
            foreach (['created', 'verified', 'rejected', 'voided'] as $actor) {
                $table->foreignId("{$actor}_by")->nullable()->constrained('users')->nullOnDelete();
            }
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'payment_date'], 'payments_status_date_index');
            $table->index(['invoice_id', 'status'], 'payments_invoice_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
