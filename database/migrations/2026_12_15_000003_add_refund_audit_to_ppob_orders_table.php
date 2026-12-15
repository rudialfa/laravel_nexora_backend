<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppob_orders', function (Blueprint $table) {
            $table->foreignId('refund_processed_by')->nullable()->after('refunded_at')->constrained('users')->nullOnDelete();
            $table->text('refund_failure_reason')->nullable()->after('refund_processed_by');
        });
    }

    public function down(): void
    {
        Schema::table('ppob_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('refund_processed_by');
            $table->dropColumn('refund_failure_reason');
        });
    }
};