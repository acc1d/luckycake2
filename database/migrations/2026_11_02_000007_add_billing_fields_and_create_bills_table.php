<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->string('billing_status', 30)->default('Nothing to Bill')->after('state');
            $table->date('confirmation_date')->nullable()->after('billing_status');
        });

        Schema::create('bills', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 30)->nullable()->unique();
            $table->foreignId('purchase_order_id')->unique()->constrained('purchase_orders')->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained('vendors')->restrictOnDelete();
            $table->string('bill_reference')->nullable();
            $table->date('bill_date')->nullable();
            $table->date('accounting_date')->nullable();
            $table->string('payment_terms')->nullable();
            $table->string('state', 20)->default('Draft');
            $table->string('payment_state', 20)->default('Not Paid');
            $table->decimal('untaxed_amount', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->decimal('amount_due', 15, 2)->default(0);
            $table->string('payment_journal')->nullable();
            $table->date('payment_date')->nullable();
            $table->string('payment_memo')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bills');
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn(['billing_status', 'confirmation_date']);
        });
    }
};
