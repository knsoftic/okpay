#!/usr/bin/env bash
#
# Deploy or update this OKPAY Laravel app on an aaPanel (Linux) server.
#
# First time, in aaPanel > Terminal:
#   cd /www/wwwroot/pay.hiringpost.site
#   curl -fsSL https://raw.githubusercontent.com/knsoftic/okpay/main/deploy.sh | bash
#
# Run the same command again any time to pull the latest code from GitHub.
# .env and storage/ are never touched by git; local edits to tracked files are overwritten.
#
set -euo pipefail

REPO_URL="${REPO_URL:-https://github.com/knsoftic/okpay.git}"
BRANCH="${BRANCH:-main}"
APP_DIR="${APP_DIR:-$(pwd)}"
SITE_URL="${SITE_URL:-https://pay.hiringpost.site}"
WEB_USER="${WEB_USER:-www}"

say()  { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }
warn() { printf '\033[1;33m!!  %s\033[0m\n' "$*"; }
die()  { printf '\033[1;31mXX  %s\033[0m\n' "$*"; exit 1; }

cd "$APP_DIR"

# ---------------------------------------------------------------- PHP 8.2+
if [ -z "${PHP:-}" ]; then
    for v in 84 83 82; do
        if [ -x "/www/server/php/$v/bin/php" ]; then PHP="/www/server/php/$v/bin/php"; break; fi
    done
    PHP="${PHP:-php}"
fi
command -v "$PHP" >/dev/null 2>&1 || die "PHP not found. Install PHP 8.2 or newer from aaPanel > App Store."
"$PHP" -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);' \
    || die "PHP 8.2+ is needed, found $("$PHP" -r 'echo PHP_VERSION;'). Install PHP 8.2+ in aaPanel."
say "Using PHP $("$PHP" -r 'echo PHP_VERSION;') ($PHP)"

missing=""
modules="$("$PHP" -m | tr -d '\r')"   # read once: "php -m | grep -q" can fail on SIGPIPE under pipefail
for ext in ctype curl dom fileinfo mbstring openssl pdo_mysql tokenizer xml; do
    grep -qix "$ext" <<<"$modules" || missing="$missing $ext"
done
[ -z "$missing" ] || die "Missing PHP extensions:$missing
    aaPanel > App Store > PHP $("$PHP" -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;') > Setting > Install extensions"

disabled=",$("$PHP" -r 'echo str_replace(" ", "", ini_get("disable_functions"));'),"
for fn in proc_open putenv; do
    case "$disabled" in
        *",$fn,"*) die "PHP function '$fn' is disabled (Composer needs it).
    aaPanel > App Store > PHP > Setting > Disabled functions: remove '$fn'" ;;
    esac
done

# ---------------------------------------------------------------- code
command -v git >/dev/null 2>&1 || die "git is not installed. Install it first (apt install git, or yum install git)."
safe_dirs="$(git config --global --get-all safe.directory 2>/dev/null || true)"
grep -qxF "$APP_DIR" <<<"$safe_dirs" || git config --global --add safe.directory "$APP_DIR"

if [ ! -d .git ]; then
    say "Getting the code from $REPO_URL"
    git init -q
    git remote add origin "$REPO_URL"
fi
git fetch -q origin "$BRANCH"
git checkout -q -f -B "$BRANCH" "origin/$BRANCH"
say "Code is at $(git log -1 --format='%h %s')"

# ---------------------------------------------------------------- composer
export COMPOSER_ALLOW_SUPERUSER=1
COMPOSER_BIN="$(command -v composer || true)"
if [ -n "$COMPOSER_BIN" ] && grep -q php <<<"$(head -n1 "$COMPOSER_BIN")"; then
    composer_run() { "$PHP" "$COMPOSER_BIN" "$@"; }
else
    if [ ! -f composer.phar ]; then
        say "Downloading Composer"
        expected="$(curl -fsSL https://composer.github.io/installer.sig)"
        "$PHP" -r "copy('https://getcomposer.org/installer', 'composer-setup.php');"
        actual="$("$PHP" -r "echo hash_file('sha384', 'composer-setup.php');")"
        if [ "$expected" != "$actual" ]; then rm -f composer-setup.php; die "Composer installer checksum mismatch."; fi
        "$PHP" composer-setup.php --quiet --filename=composer.phar
        rm -f composer-setup.php
    fi
    composer_run() { "$PHP" composer.phar "$@"; }
fi
say "Installing PHP packages"
composer_run install --no-dev --optimize-autoloader --no-interaction --no-progress

# ---------------------------------------------------------------- .env
set_env() {
    if grep -q "^$1=" .env; then sed -i "s|^$1=.*|$1=$2|" .env; else printf '%s=%s\n' "$1" "$2" >> .env; fi
}
get_env() { grep "^$1=" .env | head -n1 | cut -d= -f2- || true; }

if [ ! -f .env ]; then
    say "Creating .env for production"
    cp .env.example .env
    set_env APP_ENV production
    set_env APP_DEBUG false
    set_env APP_URL "$SITE_URL"
    set_env LOG_LEVEL info
    set_env DB_DATABASE ""
    set_env DB_USERNAME ""
    "$PHP" artisan key:generate --force --no-interaction
    set_env OKPAY_API_TOKEN "$("$PHP" -r 'echo bin2hex(random_bytes(24));')"
fi

need=""
for key in DB_DATABASE DB_USERNAME DB_PASSWORD; do
    [ -n "$(get_env "$key")" ] || need="$need $key"
done
if [ -n "$need" ]; then
    warn "Database details are missing in $APP_DIR/.env:$need"
    warn "1) aaPanel > Databases > Add database   2) put its name, user and password in .env"
    warn "3) run this script again"
    exit 2
fi

# ---------------------------------------------------------------- database and caches
say "Updating the database"
"$PHP" artisan migrate --force --no-interaction

say "Caching config, routes and views"
"$PHP" artisan optimize --no-interaction

# Files created above belong to root: give storage back to the web server.
chown -R "$WEB_USER:$WEB_USER" storage bootstrap/cache 2>/dev/null \
    || warn "Could not chown storage/ to $WEB_USER. Run as root, or set WEB_USER."
chmod -R ug+rwX storage bootstrap/cache

# ---------------------------------------------------------------- done
cat <<EOF

$(printf '\033[1;32m')Deployed.$(printf '\033[0m')

One-time settings in aaPanel > Website > $(basename "$APP_DIR") > Conf:
  - Site directory > Running directory: /public   (then Save)
  - URL rewrite: choose "laravel5"   (then Save)
  - PHP version: $("$PHP" -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')

Cron (aaPanel > Cron > Shell Script, every 1 minute), settles orders without a callback:
  cd $APP_DIR && $PHP artisan schedule:run >> /dev/null 2>&1

Server IP for the gateways' whitelists: $(curl -fsS -m 10 https://api.ipify.org 2>/dev/null || echo "(check aaPanel home page)")
Tell OKPAY:
  PayIn callback:  $(get_env APP_URL)/api/okpay/callback/payin
  PayOut callback: $(get_env APP_URL)/api/okpay/callback/payout
Tell HaoxPay:
  PayIn callback:  $(get_env APP_URL)/api/haoxpay/callback/payin
  PayOut callback: $(get_env APP_URL)/api/haoxpay/callback/payout

Admin panel: $(get_env APP_URL)/login
  Settings > pick OKPAY or HaoxPay in the dropdown and add its URL, merchant ID and secret key.
  The API token for your system (Authorization: Bearer <token>) is shown there too.
EOF

# First deploy: print a one-time link to set the admin PIN.
"$PHP" artisan okpay:admin-link --if-none --no-interaction
