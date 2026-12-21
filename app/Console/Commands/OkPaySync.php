<?php

namespace App\Console\Commands;

use App\Models\OkpayOrder;
use App\Services\OkPay\OkPayException;
use App\Services\OkPay\OkPayService;
use Illuminate\Console\Command;

/**
 * Settles pending orders whose callback never arrived by asking OKPAY for
 * their status. Scheduled every five minutes in routes/console.php.
 */
class OkPaySync extends Command
{
    protected $signature = 'okpay:sync
        {--older-than=5 : Only orders created at least this many minutes ago}
        {--limit=100 : Most orders to check in one run}';

    protected $description = 'Query OKPAY for pending orders and update their status';

    public function handle(OkPayService $okpay): int
    {
        $orders = OkpayOrder::pending()
            ->where('created_at', '<=', now()->subMinutes((int) $this->option('older-than')))
            // OKPAY keeps only last month's and this month's data.
            ->where('created_at', '>=', now()->subDays(30))
            ->oldest()
            ->limit((int) $this->option('limit'))
            ->get();

        foreach ($orders as $order) {
            try {
                $okpay->refresh($order);
                $this->line("{$order->type} {$order->out_trade_no}: {$order->status}");
            } catch (OkPayException $e) {
                $this->warn("{$order->type} {$order->out_trade_no}: {$e->getMessage()}");
            }
        }

        $this->info("Checked {$orders->count()} pending order(s).");

        return self::SUCCESS;
    }
}
