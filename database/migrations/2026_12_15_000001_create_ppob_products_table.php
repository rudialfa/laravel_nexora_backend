<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ppob_products', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('product_code')->unique();
            $table->string('type', 40)->index();
            $table->string('brand', 80)->nullable()->index();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('base_price');
            $table->unsignedBigInteger('price')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->boolean('is_visible')->default(true);
            $table->json('raw_response')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'is_visible']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ppob_products');
    }
};