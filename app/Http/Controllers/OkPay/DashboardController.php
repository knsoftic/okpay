<?php

namespace App\Http\Controllers\OkPay;

use App\Http\Controllers\Controller;
use App\Models\OkpayOrder;
use App\Services\Payments\PaymentException;
use App\Support\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Overview of a workspace: a live balance card per gateway, totals of the last 24 hours and the latest orders. */
class DashboardController extends Controller
{
    /**
     * A balance answer is reused for this long, so several open tabs don't
     * ask the gateway more often than this. The page polls every 15 seconds.
     */
    private const BALANCE_CACHE_SECONDS = 10;

    public function index(Request $request): View
    {
        $workspace = Workspace::of($request);

        return view('okpay.dashboard', [
            'gateways' => $workspace->gateways(),
            'stats' => [
                'payin' => $this->paidToday($workspace, OkpayOrder::TYPE_PAYIN),
                'payout' => $this->paidToday($workspace, OkpayOrder::TYPE_PAYOUT),
                'pending' => $workspace->orders()->recent()->pending()->count(),
                'failed' => $workspace->orders()->where('status', OkpayOrder::STATUS_FAILED)
                    ->where('completed_at', '>=', now()->subDay())->count(),
            ],
            'orders' => $workspace->orders()->recent()->latest('id')->limit(10)->get(),
        ]);
    }

    /** GET balance?gateway=haoxpay&currency=PKR — polled by the live balance cards. */
    public function balance(Request $request): JsonResponse
    {
        $workspace = Workspace::of($request);
        $gateways = $workspace->gateways();

        $name = $request->validate(['gateway' => ['required', Rule::in($gateways->keys())]])['gateway'];
        $currency = $request->validate([
            'currency' => ['required', Rule::in($gateways[$name]['currencies'])],
        ])['currency'];

        // Per account: one account must never be shown another one's balance.
        $key = 'dashboard-balance:'.($workspace->id() ?? 'main').":{$name}:{$currency}";
        if ($request->boolean('fresh')) {
            Cache::forget($key);
        }

        $result = Cache::remember($key, self::BALANCE_CACHE_SECONDS, function () use ($workspace, $name, $currency) {
            try {
                $balance = $workspace->gateway($name)->balance($currency);
                $message = null;
            } catch (PaymentException $e) {
                $balance = null;
                $message = $e->getMessage();
            }

            return ['ok' => $balance !== null, 'balance' => $balance, 'message' => $message, 'checked_at' => now()->toIso8601String()];
        });

        return response()->json(['gateway' => $name, 'currency' => $currency] + $result);
    }

    /** @return array{count: int, sums: array<string, string>} successful orders of the last 24 hours, summed per currency */
    private function paidToday(Workspace $workspace, string $type): array
    {
        $rows = $workspace->orders()
            ->where('type', $type)
            ->where('status', OkpayOrder::STATUS_SUCCESS)
            ->where('completed_at', '>=', now()->subDay())
            ->groupBy('currency')
            ->orderByDesc(DB::raw('count(*)'))
            ->get(['currency', DB::raw('count(*) as total'), DB::raw('sum(coalesce(pay_money, money)) as amount')]);

        return [
            'count' => (int) $rows->sum('total'),
            'sums' => $rows->mapWithKeys(fn ($row) => [$row->currency => number_format((float) $row->amount, 2)])->all(),
        ];
    }
}
