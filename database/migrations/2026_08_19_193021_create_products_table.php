<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();

            // Category relationship
            $table->foreignId('category_id')
                ->constrained('categories')
                ->cascadeOnDelete();

            // Basic product information
            $table->string('name');
            $table->string('sku')->nullable()->unique();
            $table->string('unit')->default('piece');

            // Pricing
            $table->decimal('purchase_price', 12, 2)->default(0);
            $table->decimal('sale_price', 12, 2)->default(0);

            // Inventory
            $table->decimal('current_stock', 12, 2)->default(0);
            $table->decimal('minimum_stock', 12, 2)->default(0);

            // Additional information
            $table->text('description')->nullable();

            // Product status
            $table->boolean('is_active')->default(true);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};