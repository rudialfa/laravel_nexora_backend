<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ppob_price_logs', function (Blueprint $t) {
            $t->id();
            $t->char('batch', 36)->index();
            $t->string('source', 20); // aturan, naik_turun, excel, kembali
            $t->unsignedBigInteger('ppob_product_id')->index();
            $t->string('product_code', 80)->index();
            $t->unsignedInteger('old_base_price')->nullable();
            $t->unsignedInteger('new_base_price')->nullable();
            $t->unsignedInteger('old_price')->nullable();
            $t->unsignedInteger('new_price')->nullable();
            $t->string('old_status', 20)->nullable();
            $t->string('new_status', 20)->nullable();
            $t->unsignedBigInteger('admin_id')->nullable();
            $t->string('note', 150)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ppob_price_logs');
    }
};
