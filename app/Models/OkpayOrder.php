<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OkpayOrder extends Model
{
    public const TYPE_PAYIN = 'payin';
    public const TYPE_PAYOUT = 'payout';

    public const STATUS_PENDING = 'pending';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';

    /** Orders older than this are hidden from accounts, not deleted. The admin can still show them. */
    public const HIDE_AFTER_DAYS = 7;

    /** Pending orders are checked with the gateway for this long (it keeps only last month's data). */
    public const SYNC_DAYS = 30;

    protected $fillable = [
        'user_id', 'account_id', 'gateway', 'type', 'out_trade_no', 'transaction_id', 'currency', 'pay_type',
        'money', 'pay_money', 'real_money', 'ratio', 'single_ratio', 'status',
        'account', 'user_name', 'pay_url', 'attach', 'api_code', 'api_msg',
        'request_payload', 'response_payload', 'callback_payload',
        'notified_at', 'completed_at',
    ];

    protected $hidden = ['request_payload', 'response_payload', 'callback_payload'];

    protected function casts(): array
    {
        return [
            'money' => 'decimal:2',
            'pay_money' => 'decimal:2',
            'real_money' => 'decimal:2',
            'ratio' => 'decimal:4',
            'single_ratio' => 'decimal:2',
            'api_code' => 'integer',
            'request_payload' => 'array',
            'response_payload' => 'array',
            'callback_payload' => 'array',
            'notified_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected $attributes = ['gateway' => 'okpay'];

    /** A new unique order number (out_trade_no / referenceId): YmdHis + 6 random digits. */
    public static function newOrderNumber(): string
    {
        do {
            $number = now()->format('YmdHis').str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while (self::where('out_trade_no', $number)->exists());

        return $number;
    }

    /** Map a gateway's order status (0 pending, 1 success, 2 failed; OKPAY and HaoxPay agree) to ours. */
    public static function statusFromRemote(mixed $status): ?string
    {
        return match (trim((string) $status)) {
            '0' => self::STATUS_PENDING,
            '1' => self::STATUS_SUCCESS,
            '2' => self::STATUS_FAILED,
            default => null,
        };
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The account whose gateway credentials made this order; null = the main account. */
    public function account(): BelongsTo
    {
        return $this->belongsTo(User::class, 'account_id');
    }

    /** Orders of one account; null = the main account. */
    public function scopeOfAccount(Builder $query, ?int $accountId): Builder
    {
        return $accountId === null ? $query->whereNull('account_id') : $query->where('account_id', $accountId);
    }

    public function isPayin(): bool
    {
        return $this->type === self::TYPE_PAYIN;
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /** Not hidden yet. */
    public function scopeRecent(Builder $query): Builder
    {
        return $query->where('created_at', '>=', now()->subDays(self::HIDE_AFTER_DAYS));
    }

    public function scopeHidden(Builder $query): Builder
    {
        return $query->where('created_at', '<', now()->subDays(self::HIDE_AFTER_DAYS));
    }

    /** Pending orders can't be deleted while the gateway may still report their result. */
    public function isDeletable(): bool
    {
        return ! $this->isPending() || $this->created_at < now()->subDays(self::SYNC_DAYS);
    }

    public function scopeDeletable(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query->where('status', '!=', self::STATUS_PENDING)
            ->orWhere('created_at', '<', now()->subDays(self::SYNC_DAYS)));
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }
}
