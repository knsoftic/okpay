<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Someone who logs in with a 4-digit PIN: the admin, or an account the admin
 * created. The PIN alone says who it is, so no two may have the same one.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token', 'pin_key'];

    protected $attributes = ['is_admin' => false, 'is_active' => true];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** Orders made through this account's own gateway credentials. */
    public function orders(): HasMany
    {
        return $this->hasMany(OkpayOrder::class, 'account_id');
    }

    /** Accounts created by the admin (not the admin). */
    public function scopeAccounts(Builder $query): Builder
    {
        return $query->where('is_admin', false);
    }

    public static function admin(): ?self
    {
        return self::query()->where('is_admin', true)->orderBy('id')->first();
    }

    /** Set the PIN (not saved yet). "Keep me logged in" on other devices stops working. */
    public function setPin(string $pin): static
    {
        return $this->forceFill([
            'password' => $pin, // hashed by the cast
            'pin_key' => self::pinKey($pin),
            'remember_token' => Str::random(60),
        ]);
    }

    /** End this user's open logins and "keep me logged in", except the given session. */
    public function logOutEverywhere(?string $exceptSession = null): void
    {
        $this->forceFill(['remember_token' => Str::random(60)])->save();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $this->id)
                ->when($exceptSession, fn ($query) => $query->where('id', '!=', $exceptSession))
                ->delete();
        }
    }

    public static function findByPin(string $pin): ?self
    {
        $user = self::query()->where('pin_key', self::pinKey($pin))->first();

        if ($user) {
            return Hash::check($pin, $user->password) ? $user : null;
        }

        // A PIN set before pin_key existed: check it the slow way once, then remember its key.
        foreach (self::query()->whereNull('pin_key')->orderBy('id')->get() as $user) {
            if (Hash::check($pin, $user->password)) {
                $user->forceFill(['pin_key' => self::pinKey($pin)])->save();

                return $user;
            }
        }

        return null;
    }

    public static function pinTaken(string $pin, ?int $exceptId = null): bool
    {
        $owner = self::findByPin($pin);

        return $owner !== null && $owner->id !== $exceptId;
    }

    private static function pinKey(string $pin): string
    {
        return hash_hmac('sha256', $pin, (string) config('app.key'));
    }
}
