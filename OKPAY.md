# OKPAY + HaoxPay integration

Laravel 12 + MySQL (`okpay` database). Two payment gateways side by side:
**OKPAY** (its Postman docs) and **HaoxPay** (https://haoxpay.mintlify.site/common/en).
Each order is saved with its `gateway`, and both use the same dashboard, API and orders table.

## Admin and accounts

Everyone logs in at `/login` with a 4-digit PIN; the PIN alone says who it is, so no two may be the same.

- **Admin**: creates accounts (Accounts > New account) with a name, a PIN and that account's HaoxPay and/or OKPAY
  credentials, changes them later, switches accounts off and on, and can open an account and work in it (a yellow
  bar says so). The admin's own credentials (Settings) are the "main account".
- **Account**: pay in, pay out, live balance and orders (search, check status, send a transaction ID) through its own
  credentials. It can't see or change credentials, and sees only its own orders. It can change its own PIN (Change PIN).

Credentials of an account are saved encrypted in `account_settings` and never fall back to `.env` or to the main
account. Orders carry `account_id` (empty = main account); callbacks and `okpay:sync` use the credentials of the
account that made the order. The callback URLs and the server IP to whitelist are the same for every account.

## Setup

1. Set the admin PIN: `php artisan okpay:admin-link` prints a one-time link (valid 60 minutes).
   Open it and choose a 4-digit PIN. Run it again any time to reset a forgotten PIN.
   After 5 wrong PINs, login locks for 5 minutes. The PIN can be changed in Settings.
   Then log in at `/login`.
2. In the admin panel > **Settings**, pick the gateway from the dropdown (OKPAY or HaoxPay) and add
   its URL / API domain, merchant ID and secret key. Each gateway has its own settings.
   They are saved encrypted in the `settings` table and win over the `OKPAY_*` / `HAOXPAY_*` values
   in `.env` (`.env` still works as a fallback). The API token for your system is shown there too.
3. The gateways must reach the callback URLs from the internet. Either set `APP_URL` to a public URL
   (live server, or a tunnel such as ngrok), or set `OKPAY_PAYIN_NOTIFY_URL` / `HAOXPAY_PAYIN_NOTIFY_URL` etc.
4. Give each gateway your server's IP for their whitelist (OKPAY code 16 / HaoxPay code -6 = IP error;
   the panel then names the IP that is missing). Each account's merchant ID has its own whitelist.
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
6. Open the setup link, then add each gateway's credentials in Settings (pick it in the dropdown).
7. Give each gateway the server IP and its callback URLs (shown in Settings for the chosen gateway).

To update after new code is pushed to GitHub, run the same command again.

## Panel pages and mock gateway

The same pages for the main account (`/okpay/...`) and, for the admin, for one account (`/okpay/accounts/{id}/...`):

- Overview: a live balance card per gateway (asks the gateway every 15 seconds while the page is open, through
  `balance`, cached for 10 seconds per account), totals of the last 24 hours, latest orders.
- `pay-in`: makes a deposit and shows its payment link. `pay-out`: shows a summary to confirm, then sends.
  Each opened form can be sent once, so a double click can't pay twice.
- `orders`: the last 7 days (`OkpayOrder::HIDE_AFTER_DAYS`); older orders are hidden, not deleted, and only the admin can
  show them. The admin can also delete one order or an account's whole history for good; pending orders stay for
  30 days, as long as `okpay:sync` still asks about them. Search and filters; an exact order number or transaction ID opens the order, where its status can be checked.

Admin only: `/okpay/accounts` and `/okpay/settings` (main account credentials, API token, admin PIN).
Locally: http://localhost/okpay/public/login

Right now `.env` points `OKPAY_BASE_URL` at a **mock gateway** inside this app (`/okpay-mock`), so
the whole flow works without real credentials: deposit → fake cashier page → signed callback →
order becomes success. For payouts, the "Paid / Failed" buttons on the order page act as OKPAY.
Put the real OKPAY values in Settings and the same panel talks to real OKPAY.

The mock has no login, so its routes only exist when `APP_ENV` is `local` or `testing`
(see `routes/web.php`). Never deploy with `APP_ENV=local`.

## Endpoints (`/api/okpay/...`)

All except callbacks need `Authorization: Bearer <API token>` (the token shown in Settings).
Send `gateway=okpay` (default) or `gateway=haoxpay` to pick the gateway; for an existing order the
saved gateway is used. The API works with the main account only.

| Method | Path | What |
|---|---|---|
| POST | `payin` | Create a deposit. Answer has `order.pay_url`: send the user there. |
| POST | `payout` | Send money to a bank account / wallet. |
| GET | `orders/{out_trade_no}?refresh=1` | Show an order (`refresh=1` asks its gateway first). |
| GET | `balance?currency=PKR&gateway=haoxpay` | Merchant balance (normal units, e.g. `12345.50`). |
| GET | `banks?currency=PKR` | OKPAY's bank codes for payouts (OKPAY only). |
| POST | `utr-repair` | Paid but not credited deposit: `out_trade_no` + `utr` (OKPAY: INR; HaoxPay: INR, PKR). |
| POST | `callback/payin`, `callback/payout` | Called by OKPAY. Signature checked, answers `success`. |
| POST | `/api/haoxpay/callback/payin`, `/api/haoxpay/callback/payout` | Called by HaoxPay (JSON). Signature checked, answers `SUCCESS`. |

Fields use OKPAY's own names: `currency`, `pay_type`, `money`, `account`, `userName`, `bankCode`,
`phone`, `reserve1..3`, `realname`, `email`, `returnUrl`, `attach`, plus optional `user_id`.
Allowed pay types and required fields per country are in `config/okpay.php` and `config/haoxpay.php`
(`channels`). For HaoxPay, `money` is in normal units (500.50 PKR); it is sent to HaoxPay in the
smallest unit (50050), and `pay_type` is HaoxPay's payMethodCode (e.g. `PKR_Easypaisa`, `UPI`, `QRIS`).
HaoxPay payout fields: `account` (UPI id / bank account / wallet number), `bankCode` (IFSC or bank code),
`userName` (payee name, required for India).

Example (Pakistan JazzCash deposit):
```
curl -X POST http://localhost/okpay/public/api/okpay/payin \
  -H "Authorization: Bearer $OKPAY_API_TOKEN" \
  -d currency=PKR -d pay_type=JAZZCASH -d money=500
```

Example (HaoxPay India UPI payout):
```
curl -X POST http://localhost/okpay/public/api/okpay/payout \
  -H "Authorization: Bearer $OKPAY_API_TOKEN" \
  -d gateway=haoxpay -d currency=INR -d pay_type=UPI -d money=500 \
  -d account=name@okaxis -d userName="RAHUL SHARMA"
```

Answer status: `201` accepted by the gateway, `422` rejected (see `message`), `202` result unknown
(order stays `pending`; `okpay:sync` settles it), `503` gateway not configured.

## Where to put your business logic

`app/Listeners/HandleOkPayOrderStatusChanged.php` runs once each time an order's status changes.
Credit the user's balance there on payin `success` (use `pay_money`), and refund on payout `failed`.
`success` is final, so a deposit can't be credited twice even if a gateway repeats the callback.
`$event->order->gateway` says which gateway it came from.

## Code map

- `app/Services/OkPay/OkPaySigner.php`: MD5 signature (sort, skip empty, `&key=`, lowercase)
- `app/Services/OkPay/OkPayClient.php`: HTTP calls to OKPAY
- `app/Services/OkPay/OkPayService.php`: orders, callbacks, status queries
- `app/Services/HaoxPay/*`: HaoxPay signer (MD5 uppercase), client (JSON) and service
- `app/Services/Payments/Gateways.php`: picks OKPAY or HaoxPay (`PaymentGateway` interface) with one account's credentials
- `app/Services/Payments/PaymentSettings.php`: credentials of the main account (falling back to `.env`) or of one account
- `app/Support/Workspace.php` + `app/Http/Middleware/OpenWorkspace.php`: whose account a panel page works with
- `app/Http/Controllers/Admin/*`: PIN login (with lockout), accounts, and the one-time PIN setup link
- `app/Http/Controllers/OkPay/*`: panel pages, API and OKPAY callback controllers
- `public/css/panel.css`, `public/js/panel.js`, `resources/views/okpay/*`: the panel's look
- `app/Http/Controllers/HaoxPay/CallbackController.php`: HaoxPay callbacks
- `app/Console/Commands/OkPaySync.php`: `php artisan okpay:sync`
- `app/Console/Commands/OkPayAdminLink.php`: `php artisan okpay:admin-link`
- `tests/Feature/*`, `tests/Unit/*SignerTest.php`: `php artisan test`
