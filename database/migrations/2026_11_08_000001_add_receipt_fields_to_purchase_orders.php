<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fitur Receive: barang dari vendor diterima di gudang.
 * receipt_status: null (masih RFQ) → Not Received (setelah Confirm Order) → Fully Received (setelah Receive)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->string('receipt_status', 30)->nullable()->after('billing_status');
            $table->date('receipt_date')->nullable()->after('receipt_status');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn(['receipt_status', 'receipt_date']);
        });
    }
};
