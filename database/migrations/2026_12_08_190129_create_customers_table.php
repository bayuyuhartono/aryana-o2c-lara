<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('company_name');
            $table->string('npwp', 16)->nullable()->index();
            $table->string('pic_name');
            $table->string('pic_phone', 30)->nullable();
            $table->string('pic_email')->nullable();
            $table->text('shipping_address');
            $table->text('billing_address');
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->index('company_name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
