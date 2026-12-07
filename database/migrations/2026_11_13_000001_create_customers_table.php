<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tugas 9: pendataan customer di modul Sales.
 * Field mengikuti form Customer di Odoo 18 (Sales > Orders > Customers).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('customer_type', 20)->default('Company'); // Company | Individual
            $table->string('name');
            $table->string('company_employer')->nullable(); // untuk customer Individual
            $table->string('job_position')->nullable();
            $table->string('street')->nullable();
            $table->string('street2')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('zip', 20)->nullable();
            $table->string('country', 100)->default('Indonesia');
            $table->string('tax_id', 50)->nullable(); // NPWP/NIK
            $table->string('phone', 50)->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            $table->string('tags')->nullable();
            $table->string('payment_terms', 50)->default('Immediate Payment');
            $table->string('status', 20)->default('Active');
            $table->text('internal_notes')->nullable();
            $table->string('image_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
