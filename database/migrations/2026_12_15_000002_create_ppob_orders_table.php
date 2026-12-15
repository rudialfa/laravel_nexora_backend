<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ppob_orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('number', 50)->unique();   // NXP-..., juga dipakai sebagai order_id Midtrans
            $table->string('ref_id', 50)->unique();   // NX-..., dikirim ke IAK

            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('ppob_product_id')->constrained('ppob_products')->restrictOnDelete();

            // Snapshot produk saat dipesan.
            $table->string('product_code', 64);
            $table->string('product_name', 200);
            $table->string('type', 30);
            $table->string('brand', 100)->nullable();
            $table->string('customer_id', 50);

            $table->unsignedBigInteger('base_price');
            $table->unsignedBigInteger('price');
            $table->unsignedBigInteger('service_fee')->default(0);
            $table->unsignedBigInteger('gross_amount');

            // pending_payment, paid, processing, success, failed, expired, cancelled
            $table->string('status', 20)->default('pending_payment');

            // Pembayaran Midtrans
            $table->string('payment_status', 20)->default('pending');
            $table->string('midtrans_order_id', 50)->unique();
            $table->string('midtrans_transaction_id', 64)->nullable();
            $table->string('payment_type', 30);
            $table->string('bank', 20)->nullable();
            $table->string('va_number', 64)->nullable();
            $table->json('payment_details')->nullable();
            $table->timestamp('payment_expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();

            // IAK
            $table->timestamp('topup_attempted_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('sn', 255)->nullable();
            $table->json('iak_response')->nullable();
            $table->text('failure_reason')->nullable();

            // Refund (diproses admin): none, pending, completed, failed
            $table->string('refund_status', 15)->default('none');
            $table->unsignedBigInteger('refund_amount')->default(0);
            $table->string('refund_reference', 100)->nullable();
            $table->timestamp('refunded_at')->nullable();

            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['status', 'payment_expires_at']);
            $table->index(['status', 'last_checked_at']);
            $table->index('refund_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ppob_orders');
    }
};