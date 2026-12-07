<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manufacturing_orders', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 50)->unique(); // MO/00001
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('bom_id')->constrained('boms')->restrictOnDelete();
            $table->decimal('quantity_to_produce', 12, 4);
            $table->date('planned_date')->nullable();
            $table->string('responsible')->nullable();
            $table->string('state', 20)->default('Draft'); // Draft | Confirmed | In Progress | Done
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manufacturing_orders');
    }
};
