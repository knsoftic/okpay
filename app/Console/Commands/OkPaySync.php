<?php

namespace App\Console\Commands;

use App\Models\OkpayOrder;
use App\Services\Payments\Gateways;
use App\Services\Payments\PaymentException;
use Illuminate\Console\Command;

/**
 * Settles pending orders whose callback never arrived by asking their gateway for
 * their status. Scheduled every five minutes in routes/console.php.
 */
class OkPaySync extends Command
{
    protected $signature = 'okpay:sync
        {--older-than=5 : Only orders created at least this many minutes ago}
        {--limit=100 : Most orders to check in one run}';

    protected $description = 'Ask the gateway (OKPAY or HaoxPay) about pending orders and update their status';

    public function handle(Gateways $gateways): int
    {
        $orders = OkpayOrder::pending()
            ->where('created_at', '<=', now()->subMinutes((int) $this->option('older-than')))
            // OKPAY keeps only last month's and this month's data.
            ->where('created_at', '>=', now()->subDays(OkpayOrder::SYNC_DAYS))
            ->oldest()
            ->limit((int) $this->option('limit'))
            ->get();

        foreach ($orders as $order) {
            try {
                $gateways->for($order)->refresh($order);
                $this->line("{$order->gateway} {$order->type} {$order->out_trade_no}: {$order->status}");
            } catch (PaymentException $e) {
                $this->warn("{$order->gateway} {$order->type} {$order->out_trade_no}: {$e->getMessage()}");
            }
        }

        $this->info("Checked {$orders->count()} pending order(s).");

        return self::SUCCESS;
    }
}
