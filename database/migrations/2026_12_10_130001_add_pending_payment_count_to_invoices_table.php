<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->unsignedInteger('pending_payment_count')->default(0)->after('paid_amount');
        });

        // Existing data: count the pending payments each invoice already has.
        DB::statement("UPDATE invoices SET pending_payment_count = (SELECT COUNT(*) FROM payments WHERE payments.invoice_id = invoices.id AND payments.status = 'pending')");
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('pending_payment_count');
        });
    }
};
