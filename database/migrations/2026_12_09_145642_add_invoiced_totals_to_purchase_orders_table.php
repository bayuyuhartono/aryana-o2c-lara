<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('invoiced_subtotal')->default(0)->after('material_cost_total');
            $table->unsignedBigInteger('invoiced_discount')->default(0)->after('invoiced_subtotal');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn(['invoiced_subtotal', 'invoiced_discount']);
        });
    }
};
