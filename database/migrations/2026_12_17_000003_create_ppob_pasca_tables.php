<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ppob_pasca_products', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name', 200);
            $table->string('category', 30)->index();
            $table->unsignedInteger('admin_fee')->default(0);
            $table->unsignedInteger('commission')->default(0);
            $table->string('status', 20)->default('active')->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ppob_inquiries', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 36)->unique();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('product_code', 60);
            $table->string('product_name', 200);
            $table->string('category', 30);
            $table->string('customer_id', 50);
            $table->string('ref_id', 40)->unique();
            $table->string('tr_id', 30)->nullable();
            $table->unsignedInteger('nominal')->default(0);
            $table->unsignedInteger('admin')->default(0);
            $table->unsignedInteger('price')->default(0);
            $table->unsignedInteger('cost')->default(0);
            $table->unsignedInteger('total')->default(0);
            $table->json('detail')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        Schema::table('ppob_orders', function (Blueprint $table) {
            $table->string('iak_tr_id', 30)->nullable();
            $table->json('bill_detail')->nullable();
        });

        // Pesanan tagihan tidak punya baris di ppob_products: kolomnya harus boleh kosong.
        $kolom = collect(DB::select("SHOW COLUMNS FROM ppob_orders WHERE Field = 'ppob_product_id'"))->first();

        if ($kolom !== null && strtoupper((string) $kolom->Null) === 'NO') {
            Schema::table('ppob_orders', function (Blueprint $table) {
                $table->unsignedBigInteger('ppob_product_id')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        Schema::table('ppob_orders', function (Blueprint $table) {
            $table->dropColumn(['iak_tr_id', 'bill_detail']);
        });

        Schema::dropIfExists('ppob_inquiries');
        Schema::dropIfExists('ppob_pasca_products');
    }
};
