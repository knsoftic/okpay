<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Accounts the admin creates: each has its own PIN, its own gateway
     * credentials and its own orders. An order without an account belongs to
     * the main account (the admin's own credentials, in `settings`).
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_admin')->default(false)->after('password');
            $table->boolean('is_active')->default(true)->after('is_admin');
            // Keyed hash of the PIN: finds the account of a PIN and keeps PINs unique.
            $table->string('pin_key', 64)->nullable()->unique()->after('is_active');
        });

        // Until now the panel had one login: the first user is the admin.
        if ($first = DB::table('users')->min('id')) {
            DB::table('users')->where('id', $first)->update(['is_admin' => true]);
        }

        // Gateway credentials of an account, encrypted (see App\Models\AccountSetting).
        Schema::create('account_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key', 64);
            $table->text('value')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'key']);
        });

        Schema::table('okpay_orders', function (Blueprint $table) {
            // An account with orders can't be deleted: its orders must not turn into the main account's.
            $table->foreignId('account_id')->nullable()->after('user_id')->constrained('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('okpay_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('account_id');
        });

        Schema::dropIfExists('account_settings');

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['pin_key']);
            $table->dropColumn(['is_admin', 'is_active', 'pin_key']);
        });
    }
};
