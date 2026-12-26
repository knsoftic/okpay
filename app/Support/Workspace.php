<?php

namespace App\Support;

use App\Models\OkpayOrder;
use App\Models\User;
use App\Services\Payments\Gateways;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Whose money a page works with: the main account (admin) or one account.
 * It comes from the URL and the login, never from the session, so an admin
 * with two accounts open in two tabs can't pay from the wrong one.
 */
class Workspace
{
    private ?Collection $gateways = null;

    private ?PaymentSettings $settings = null;

    /**
     * @param  User|null  $account  null = the main account
     * @param  bool  $visiting  true when the admin has opened an account
     */
    public function __construct(public readonly ?User $account, public readonly bool $visiting = false)
    {
    }

    public static function of(Request $request): self
    {
        return $request->attributes->get(self::class) ?? throw new \LogicException('The workspace middleware did not run.');
    }

    public function id(): ?int
    {
        return $this->account?->id;
    }

    public function name(): string
    {
        return $this->account?->name ?? 'Main account';
    }

    /** URL of a workspace page (index, payin.form, orders, ...) for this account. */
    public function url(string $page, array $parameters = []): string
    {
        return $this->visiting
            ? route("okpay.web.account.{$page}", ['workspace' => $this->id()] + $parameters)
            : route("okpay.web.{$page}", $parameters);
    }

    public function is(string $page): bool
    {
        return request()->routeIs("okpay.web.{$page}", "okpay.web.account.{$page}");
    }

    public function settings(): PaymentSettings
    {
        return $this->settings ??= PaymentSettings::forAccount($this->id());
    }

    /** Every order of this account, hidden ones too. */
    public function orders(): Builder
    {
        return OkpayOrder::query()->ofAccount($this->id());
    }

    /** Is the admin looking? Accounts can't show hidden orders or delete history. */
    public function byAdmin(): bool
    {
        return $this->visiting || $this->account === null;
    }

    /** The orders that can be opened here: all for the admin, the ones not hidden for an account. */
    public function openOrders(): Builder
    {
        return $this->byAdmin() ? $this->orders() : $this->orders()->recent();
    }

    public function gateway(string $name): PaymentGateway
    {
        return app(Gateways::class)->get($name, $this->id());
    }

    /**
     * What the pages need to know about each gateway, by name. The main
     * account lists every gateway; an account only the ones it has
     * credentials for.
     */
    public function gateways(): Collection
    {
        return $this->gateways ??= collect(app(Gateways::class)->names())
            ->filter(fn (string $name) => $this->account === null || $this->settings()->hasGateway($name))
            ->mapWithKeys(function (string $name) {
                $gateway = $this->gateway($name);
                $channels = $gateway->channels();
                $currencies = array_keys($channels['payin'] + $channels['payout']);

                return [$name => [
                    'label' => $gateway->label(),
                    'currencies' => $currencies,
                    'currency' => in_array('PKR', $currencies, true) ? 'PKR' : $currencies[0],
                    'channels' => $channels,
                    'utrCurrencies' => $gateway->utrCurrencies(),
                    // Payout bank codes (currency => code => name) for the bank dropdown;
                    // each gateway's config file is named after it (config/haoxpay.php).
                    'bankCodes' => config("{$name}.bank_codes", []),
                ]];
            });
    }

    /** Is OKPAY here the local mock gateway? */
    public function mock(): bool
    {
        return app()->environment(['local', 'testing'])
            && str_contains((string) $this->settings()->get('base_url'), '/okpay-mock');
    }
}
