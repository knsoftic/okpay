<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which payment gateway an order went through ("okpay", "haoxpay").
        Schema::table('okpay_orders', function (Blueprint $table) {
            $table->string('gateway', 20)->default('okpay')->after('user_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('okpay_orders', function (Blueprint $table) {
            $table->dropIndex(['gateway']);
            $table->dropColumn('gateway');
        });
    }
};
