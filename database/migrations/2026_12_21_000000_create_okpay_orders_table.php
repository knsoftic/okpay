<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('okpay_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 10);                       // payin | payout
            $table->string('out_trade_no', 32)->unique();     // our order number
            $table->string('transaction_id', 64)->nullable()->index(); // OKPAY's order number
            $table->string('currency', 8);
            $table->string('pay_type', 32);
            $table->decimal('money', 16, 2);                  // order amount
            $table->decimal('pay_money', 16, 2)->nullable();  // payin: what the user really paid
            $table->decimal('real_money', 16, 2)->nullable(); // payin: merchant receives / payout: merchant pays
            $table->decimal('ratio', 8, 4)->nullable();       // fee percent
            $table->decimal('single_ratio', 16, 2)->nullable(); // fixed fee per order
            $table->string('status', 16)->default('pending')->index(); // pending | success | failed
            $table->string('account')->nullable();            // payout beneficiary account
            $table->string('user_name')->nullable();          // payout beneficiary name
            $table->text('pay_url')->nullable();              // payin cashier URL
            $table->string('attach')->nullable();
            $table->integer('api_code')->nullable();          // OKPAY "code" from the create call
            $table->string('api_msg')->nullable();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->json('callback_payload')->nullable();
            $table->timestamp('notified_at')->nullable();     // last callback received
            $table->timestamp('completed_at')->nullable();    // reached success / failed
            $table->timestamps();

            $table->index(['type', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('okpay_orders');
    }
};
