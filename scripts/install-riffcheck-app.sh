#!/usr/bin/env bash
# Installs the Riff Check app (riffcheck/ in this repo) on the production host. Run as root by the deploy job:
#   bash install-riffcheck-app.sh <release.tgz>
# Code goes to /var/www/riffcheck-app (outside the RiffKiller web root); orders, videos and .env live in
# /var/lib/riffcheck and survive every deploy. Prints no secrets.
set -euo pipefail
release="${1:?release tarball required}"
app=/var/www/riffcheck-app
data=/var/lib/riffcheck
rk_root="${RIFFKILLER_ROOT:-/var/www/riffkiller}"
note() { echo "::notice::Riff Check: $*"; }

[ "$(id -u)" -eq 0 ] || { echo "::error::Riff Check install needs root" >&2; exit 1; }
web_user="$(ps -eo user=,comm= | awk '$2 ~ /php-fpm/ && $1 != "root" {print $1; exit}')"
web_user="${web_user:-www-data}"
web_group="$(id -gn "$web_user")"

# 1. Code: unpack, then swap the folder in one step.
stage="$(mktemp -d)"
trap 'rm -rf "$stage"' EXIT
tar -xzf "$release" -C "$stage" riffcheck
test -f "$stage/riffcheck/public/index.html"
install -d -m 755 "$(dirname "$app")"
rm -rf "$app.new"
cp -a "$stage/riffcheck" "$app.new"
ln -sfn "$data" "$app.new/storage"
chown -R root:root "$app.new"
find "$app.new" -type d -exec chmod 755 {} + ; find "$app.new" -type f -exec chmod 644 {} +
[ -d "$app" ] && mv "$app" "$app.old"
mv "$app.new" "$app"
rm -rf "$app.old"

# 2. Data folder, private to the PHP user.
install -d -m 770 -o "$web_user" -g "$web_group" "$data" "$data/media" "$data/logs" "$data/outbox" "$data/sessions"
env="$data/.env"
if [ ! -f "$env" ]; then
  umask 077
  { echo "# Riff Check settings (managed keys are refreshed by every deploy; add your own below)"; echo "RC_SECRET=$(head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n')"; } > "$env"
fi
chown "$web_user:$web_group" "$env"; chmod 640 "$env"

set_key() { # set_key KEY VALUE — replaces or appends without echoing the value
  local k="$1" v="$2" tmp; tmp="$(mktemp)"
  grep -v "^$k=" "$env" > "$tmp" || true
  printf '%s=%s\n' "$k" "$v" >> "$tmp"
  cat "$tmp" > "$env"; rm -f "$tmp"
}
rk_val() { grep -E "^\s*$1\s*=" "$rk_root/.env" 2>/dev/null | tail -n1 | cut -d= -f2- | sed -e 's/^[[:space:]"'"'"']*//' -e 's/[[:space:]"'"'"']*$//' || true; }

set_key RC_BASE_URL "https://riffcheck.riffkiller.fun"
set_key RC_PAYMENT_METHODS "$(tr -d ' \n' < "$app/deploy/payment-methods")"
set_key RC_USDT_ADDRESS "$(tr -d ' \n' < "$app/deploy/usdt-address")"
set_key RC_LAVA_PRODUCT_ID "$(tr -d ' \n' < "$app/deploy/lava-product-id")"
set_key RC_ADMIN_PASSWORD_HASH "$(tr -d '\n' < "$app/deploy/admin-password.hash")"
report_new=""; grep -q '^RC_REPORT_EMAIL=.' "$env" || report_new=1
[ -f "$app/deploy/report-email" ] && set_key RC_REPORT_EMAIL "$(tr -d ' \n' < "$app/deploy/report-email")"
# Keys shared with RiffKiller (the owner allowed reusing them, 26.11.2026). Copied on the server only.
for pair in RC_LAVA_API_KEY:LAVA_API_KEY RC_LAVA_WEBHOOK_SECRET:LAVA_WEBHOOK_SECRET RC_RESEND_API_KEY:RESEND_API_KEY RC_TRONGRID_API_KEY:TRONGRID_API_KEY; do
  v="$(rk_val "${pair#*:}")"
  if [ -n "$v" ]; then set_key "${pair%%:*}" "$v"; note "${pair%%:*} taken from RiffKiller"; else note "${pair#*:} is empty in RiffKiller .env"; fi
done
from="$(rk_val RESEND_FROM_EMAIL)"
addr="$(printf '%s' "$from" | grep -oE '[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+' | head -n1 || true)"
[ -n "$addr" ] && set_key RC_MAIL_FROM "Mike from Riff Check <$addr>"
[ -n "$addr" ] && note "emails sent from $addr"
ff="$(command -v ffmpeg || true)"; fp="$(command -v ffprobe || true)"
[ -n "$ff" ] && set_key RC_FFMPEG "$ff"
[ -n "$fp" ] && set_key RC_FFPROBE "$fp"
unset v from
# Owner Telegram notifications. The deploy job sends the bot token (GitHub secret RC_TELEGRAM_BOT_TOKEN) on stdin.
tg_token=""; [ -t 0 ] || IFS= read -r tg_token || true
tg_token="$(printf '%s' "$tg_token" | tr -d ' \r\n')"
if [ -n "$tg_token" ]; then
  set_key RC_TELEGRAM_BOT_TOKEN "$tg_token"
  tg_chat="$( (grep -E '^RC_TELEGRAM_CHAT_ID=' "$env" || true) | tail -n1 | cut -d= -f2- | tr -d ' ')"
  if [ -z "$tg_chat" ]; then
    # The owner pressed Start in the new bot: take the private chat that wrote to it last.
    tg_chat="$(curl -s --max-time 15 "https://api.telegram.org/bot$tg_token/getUpdates" | php -r '
      $j = json_decode(stream_get_contents(STDIN), true); $id = "";
      foreach (($j["result"] ?? []) as $u) { $c = $u["message"]["chat"] ?? null; if ($c && ($c["type"] ?? "") === "private") $id = (string)$c["id"]; }
      echo $id;' 2>/dev/null || true)"
    if [ -n "$tg_chat" ]; then
      set_key RC_TELEGRAM_CHAT_ID "$tg_chat"
      curl -s --max-time 15 -o /dev/null "https://api.telegram.org/bot$tg_token/sendMessage" \
        --data-urlencode "chat_id=$tg_chat" \
        --data-urlencode "text=Riff Check: notifications are on. New orders, uploads and payments will appear here." || true
      note "Telegram connected; test message sent to the owner"
    else
      echo "::warning::Riff Check: Telegram token set, but nobody wrote to the bot yet — open the bot, press Start, send any message, then redeploy" >&2
    fi
  else
    note "Telegram notifications on"
  fi
  unset tg_token tg_chat
else
  grep -q '^RC_TELEGRAM_BOT_TOKEN=.' "$env" && note "Telegram notifications on (token kept from earlier)" || note "Telegram not configured (GitHub secret RC_TELEGRAM_BOT_TOKEN is empty)"
fi
chown "$web_user:$web_group" "$env"; chmod 640 "$env"

# 3. PHP needs SQLite.
php_bin="$(command -v php || true)"
fpm_ver="$(ls /etc/php/ 2>/dev/null | sort -V | tail -n1)"
if ! php -m 2>/dev/null | grep -qi '^pdo_sqlite$'; then
  note "installing php${fpm_ver}-sqlite3"
  DEBIAN_FRONTEND=noninteractive timeout 300 apt-get install -y -q "php${fpm_ver}-sqlite3" >/dev/null
  systemctl reload "php${fpm_ver}-fpm" 2>/dev/null || systemctl restart "php${fpm_ver}-fpm" 2>/dev/null || true
fi
php -m | grep -qi '^pdo_sqlite$' || { echo "::error::PHP has no pdo_sqlite" >&2; exit 1; }

# 4. Background jobs: payment checks every minute, retention cleanup daily.
cat > /etc/cron.d/riffcheck <<CRON
# Managed by the Riff Check deploy
* * * * * $web_user $php_bin $app/src/cli.php payments-check >> $data/logs/cron.log 2>&1
17 4 * * * $web_user $php_bin $app/src/cli.php cleanup >> $data/logs/cron.log 2>&1
0 6 * * * $web_user $php_bin $app/src/cli.php report >> $data/logs/cron.log 2>&1
CRON
chmod 644 /etc/cron.d/riffcheck

# 5. Self-check as the web user (prints only yes/no flags).
note "health $(su -s /bin/sh "$web_user" -c "$php_bin $app/src/cli.php health")"
# One-time data changes from git (riffcheck/deploy/data-ops/*.php), each applied once — how agents change data (owner 30.11).
note "$(su -s /bin/sh "$web_user" -c "$php_bin $app/src/cli.php data-ops" 2>&1 || echo 'data-ops failed')"
# Order overview without personal data, so agents can read the state from the deploy log.
echo "::group::Riff Check orders (no personal data)"; su -s /bin/sh "$web_user" -c "$php_bin $app/src/cli.php agent-status" || true; echo "::endgroup::"
# First time a report address is set: send one report now so the owner sees what it looks like.
[ -n "$report_new" ] && grep -q '^RC_REPORT_EMAIL=.' "$env" && note "$(su -s /bin/sh "$web_user" -c "$php_bin $app/src/cli.php report --now")"
command -v ffprobe >/dev/null || echo "::warning::Riff Check: ffprobe missing — uploads cannot be validated" >&2
note "installed to $app, data in $data (web user $web_user)"
