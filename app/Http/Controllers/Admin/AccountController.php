<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\OkPay\SettingsController;
use App\Models\OkpayOrder;
use App\Models\User;
use App\Rules\AdminPin;
use App\Rules\FreePin;
use App\Services\Payments\Gateways;
use App\Services\Payments\PaymentSettings;
use App\Support\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Admin: accounts. Each has a name, a 4-digit PIN to log in with, and its own
 * HaoxPay and/or OKPAY credentials.
 */
class AccountController extends Controller
{
    public function __construct(private Gateways $gateways)
    {
    }

    public function index(): View
    {
        $accounts = User::accounts()
            ->withCount([
                'orders',
                'orders as pending_count' => fn ($query) => $query->where('status', OkpayOrder::STATUS_PENDING),
            ])
            ->orderByDesc('is_active')->orderBy('name')
            ->get();

        return view('okpay.accounts.index', [
            'accounts' => $accounts->map(fn (User $user) => ['user' => $user, 'workspace' => new Workspace($user, visiting: true)]),
        ]);
    }

    public function create(): View
    {
        return view('okpay.accounts.create', [
            'gateways' => $this->gateways->labels(),
            'text' => SettingsController::TEXT,
            'defaults' => $this->defaultUrls(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'pin' => ['required', new AdminPin, new FreePin],
        ]);

        // A gateway counts as filled in when its merchant ID or secret key is; then both are needed.
        $credentials = [];
        foreach ($this->gateways->labels() as $gateway => $label) {
            if ($request->filled("{$gateway}.merchant_id") || $request->filled("{$gateway}.secret_key")) {
                $credentials[$gateway] = $request->validate(
                    SettingsController::rules("{$gateway}.", secretRequired: true), [], SettingsController::names($gateway, "{$gateway}.")
                )[$gateway];
            }
        }
        if ($credentials === []) {
            throw ValidationException::withMessages(['haoxpay.merchant_id' => 'Add the HaoxPay or the OKPAY credentials of this account.']);
        }

        $account = DB::transaction(function () use ($data, $credentials) {
            $account = new User(['name' => $data['name'], 'email' => 'account-'.Str::lower(Str::ulid()).'@okpay.local']);
            $account->setPin($data['pin'])->save();

            $settings = PaymentSettings::forAccount($account->id);
            foreach ($credentials as $gateway => $values) {
                $settings->saveGateway($gateway, $values);
            }

            return $account;
        });

        return redirect()->route('okpay.web.account.index', $account)
            ->with('success', "Account \"{$account->name}\" is ready. It logs in with the PIN you typed. A balance below means the credentials work.");
    }

    public function edit(User $account): View
    {
        $settings = PaymentSettings::forAccount($account->id);

        return view('okpay.accounts.edit', [
            'account' => $account,
            'gateways' => $this->gateways->labels(),
            'text' => SettingsController::TEXT,
            'defaults' => $this->defaultUrls(),
            'values' => collect($this->gateways->names())->mapWithKeys(fn ($name) => [$name => $settings->forForm($name)]),
            'connected' => collect($this->gateways->names())->mapWithKeys(fn ($name) => [$name => $settings->hasGateway($name)]),
            'pending' => $account->orders()->pending()->selectRaw('gateway, count(*) as total')->groupBy('gateway')->pluck('total', 'gateway'),
            'callbacks' => SettingsController::callbacks(...),
            'serverIp' => request()->server('SERVER_ADDR'),
        ]);
    }

    /** Name and, when typed, a new PIN. */
    public function update(Request $request, User $account): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'pin' => ['nullable', new AdminPin, new FreePin($account->id)],
        ]);

        $account->name = $data['name'];
        if (filled($data['pin'] ?? null)) {
            $account->setPin($data['pin']);
        }
        $account->save();

        if (filled($data['pin'] ?? null)) {
            $this->logOutEverywhere($account);
        }

        return redirect()->route('okpay.web.accounts.edit', $account)
            ->with('success', filled($data['pin'] ?? null) ? 'Saved. The old PIN no longer works.' : 'Saved.');
    }

    public function updateGateway(Request $request, User $account, string $gateway): RedirectResponse
    {
        $settings = PaymentSettings::forAccount($account->id);
        $data = $request->validateWithBag($gateway,
            SettingsController::rules(secretRequired: $settings->forForm($gateway)['secret_hint'] === null), [], SettingsController::names($gateway)
        );
        $settings->saveGateway($gateway, $data);

        return redirect()->route('okpay.web.account.index', $account)
            ->with('success', $this->gateways->labels()[$gateway].' credentials saved. A balance below means they work.');
    }

    /** Switch an account on or off. Switched off, its PIN and its open logins stop working; its orders stay. */
    public function updateStatus(Request $request, User $account): RedirectResponse
    {
        $active = $request->validate(['active' => ['required', 'boolean']])['active'];
        $account->forceFill(['is_active' => (bool) $active])->save();

        if (! $account->is_active) {
            $this->logOutEverywhere($account);
        }

        return back()->with('success', $account->is_active
            ? "\"{$account->name}\" is on again."
            : "\"{$account->name}\" is off. Its PIN no longer works.");
    }

    private function logOutEverywhere(User $account): void
    {
        $account->forceFill(['remember_token' => Str::random(60)])->save();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $account->id)->delete();
        }
    }

    /** The gateway addresses of the main account, so they don't have to be typed for every account. */
    private function defaultUrls(): array
    {
        $main = PaymentSettings::forAccount(null);

        return collect($this->gateways->names())->mapWithKeys(fn ($name) => [$name => $main->forForm($name)['base_url']])->all();
    }
}
