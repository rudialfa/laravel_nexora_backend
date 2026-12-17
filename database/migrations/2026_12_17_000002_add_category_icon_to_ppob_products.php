<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppob_products', function (Blueprint $table) {
            $table->string('category', 30)->nullable()->after('type')->index();
            $table->string('icon_url', 500)->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('ppob_products', function (Blueprint $table) {
            $table->dropColumn(['category', 'icon_url']);
        });
    }
};