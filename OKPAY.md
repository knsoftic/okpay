# OKPAY integration

Laravel 12 + MySQL (`okpay` database). Based on the OKPAY Postman docs.

## Setup

1. Set the admin PIN: `php artisan okpay:admin-link` prints a one-time link (valid 60 minutes).
   Open it and choose a 4-digit PIN. Run it again any time to reset a forgotten PIN.
   After 5 wrong PINs, login locks for 5 minutes. The PIN can be changed in Settings.
   Then log in at `/login`.
2. In the admin panel > **Settings**, add OKPAY's gateway URL, merchant ID (mchId) and secret key.
   They are saved encrypted in the `settings` table and win over the `OKPAY_*` values in `.env`
   (`.env` still works as a fallback). The API token for your system is shown there too.
3. OKPAY must reach the callback URLs from the internet. Either set `APP_URL` to a public URL
   (live server, or a tunnel such as ngrok), or set `OKPAY_PAYIN_NOTIFY_URL` / `OKPAY_PAYOUT_NOTIFY_URL`.
4. Give OKPAY your server's IP for their whitelist (error code 16 = IP error).
5. Run the scheduler so stuck orders get settled: `php artisan schedule:work`
   (or a cron / Task Scheduler entry running `php artisan schedule:run` every minute).

## Deploy on the server (aaPanel, pay.hiringpost.site)

1. aaPanel > App Store: PHP 8.2+ installed, with the `fileinfo` extension. In PHP > Setting >
   Disabled functions, remove `proc_open` and `putenv` (Composer needs them). Git must be installed.
2. aaPanel > Databases > Add database. Note its name, user and password.
3. aaPanel > Terminal:
   ```
   cd /www/wwwroot/pay.hiringpost.site
   curl -fsSL https://raw.githubusercontent.com/knsoftic/okpay/main/deploy.sh | bash
   ```
   The first run creates `.env` (production, new APP_KEY and OKPAY_API_TOKEN) and stops to ask
   for the database. Put the DB name/user/password in `.env` (aaPanel > Files), then run the
   same command again. When no admin exists yet, it ends by printing the admin setup link.
4. aaPanel > Website > pay.hiringpost.site > Conf: Running directory `/public`, URL rewrite `laravel5`.
5. aaPanel > Cron: the `schedule:run` line the script prints, every minute.
6. Open the setup link, then add OKPAY's credentials in Settings.
7. Give OKPAY the server IP and the callback URLs (both shown in Settings).

To update after new code is pushed to GitHub, run the same command again.

## Admin panel and mock gateway

`/okpay` (after login): balance, the latest orders, and forms to create a deposit or payout.
`/okpay/settings`: OKPAY credentials, callback URLs, server IP, and the API token (show, copy, replace).
Locally: http://localhost/okpay/public/login

Right now `.env` points `OKPAY_BASE_URL` at a **mock gateway** inside this app (`/okpay-mock`), so
the whole flow works without real credentials: deposit → fake cashier page → signed callback →
order becomes success. For payouts, the "Mock: paid / Mock: fail" buttons act as OKPAY.
Put the real OKPAY values in Settings and the same dashboard talks to real OKPAY.

The mock has no login, so its routes only exist when `APP_ENV` is `local` or `testing`
(see `routes/web.php`). Never deploy with `APP_ENV=local`.

## Endpoints (`/api/okpay/...`)

All except callbacks need `Authorization: Bearer <API token>` (the token shown in Settings).

| Method | Path | What |
|---|---|---|
| POST | `payin` | Create a deposit. Answer has `order.pay_url`: send the user there. |
| POST | `payout` | Send money to a bank account / wallet. |
| GET | `orders/{out_trade_no}?refresh=1` | Show an order (`refresh=1` asks OKPAY first). |
| GET | `balance?currency=PKR` | Merchant balance. |
| GET | `banks?currency=PKR` | Bank codes for payouts. |
| POST | `utr-repair` | India only: `out_trade_no` + `utr`. |
| POST | `callback/payin`, `callback/payout` | Called by OKPAY. Signature checked, answers `success`. |

Fields use OKPAY's own names: `currency`, `pay_type`, `money`, `account`, `userName`, `bankCode`,
`phone`, `reserve1..3`, `realname`, `email`, `returnUrl`, `attach`, plus optional `user_id`.
Allowed pay types and required fields per country are in `config/okpay.php` (`channels`).

Example (Pakistan JazzCash deposit):
```
curl -X POST http://localhost/okpay/public/api/okpay/payin \
  -H "Authorization: Bearer $OKPAY_API_TOKEN" \
  -d currency=PKR -d pay_type=JAZZCASH -d money=500
```

Answer status: `201` accepted by OKPAY, `422` rejected (see `message`), `202` result unknown
(order stays `pending`; `okpay:sync` settles it), `503` OKPAY not configured.

## Where to put your business logic

`app/Listeners/HandleOkPayOrderStatusChanged.php` runs once each time an order's status changes.
Credit the user's balance there on payin `success` (use `pay_money`), and refund on payout `failed`.
`success` is final, so a deposit can't be credited twice even if OKPAY repeats the callback.

## Code map

- `app/Services/OkPay/OkPaySigner.php`: MD5 signature (sort, skip empty, `&key=`, lowercase)
- `app/Services/OkPay/OkPayClient.php`: HTTP calls to OKPAY
- `app/Services/OkPay/OkPayService.php`: orders, callbacks, status queries
- `app/Services/OkPay/OkPaySettings.php`: settings from the admin panel, falling back to `.env`
- `app/Http/Controllers/Admin/*`: PIN login (with lockout) and the one-time PIN setup link
- `app/Http/Controllers/OkPay/*`: API + callback controllers, `routes/api.php`
- `app/Console/Commands/OkPaySync.php`: `php artisan okpay:sync`
- `app/Console/Commands/OkPayAdminLink.php`: `php artisan okpay:admin-link`
- `tests/Feature/*`, `tests/Unit/OkPaySignerTest.php`: `php artisan test`
