<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('materials', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 50)->unique();
            $table->string('name');
            $table->string('product_type', 50)->default('Goods');
            $table->boolean('track_inventory')->default(true);
            $table->string('unit', 20)->default('pcs');
            $table->decimal('qty_on_hand', 12, 4)->default(0);
            $table->decimal('cost', 15, 2)->default(0);
            // Boleh kosong (mis. Air, karena dari internal)
            $table->foreignId('vendor_id')->nullable()->constrained('vendors')->nullOnDelete();
            $table->string('status', 20)->default('Active');
            $table->text('internal_notes')->nullable();
            $table->string('image_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('materials');
    }
};
