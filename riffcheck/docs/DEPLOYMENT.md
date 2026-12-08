# Deployment

Push to `main` of `riffkiller-site` → workflow "Deploy RiffKiller":
1. tests (`npm test`, then `php riffcheck/tests/run.php`), `php -l` on all PHP;
2. RiffKiller install (`scripts/deploy-remote.sh`) — skips `riffcheck/`;
3. **Install the Riff Check app** (`scripts/install-riffcheck-app.sh release.tgz`, as root):
   - code → `/var/www/riffcheck-app` (folder swap), `storage` → symlink to `/var/lib/riffcheck`;
   - `/var/lib/riffcheck/.env` created once (random `RC_SECRET`); managed keys refreshed each deploy:
     `RC_BASE_URL`, `RC_PAYMENT_METHODS`, `RC_USDT_ADDRESS`, `RC_LAVA_PRODUCT_ID`, `RC_ADMIN_PASSWORD_HASH` (from `riffcheck/deploy/`),
     `RC_LAVA_API_KEY`, `RC_LAVA_WEBHOOK_SECRET`, `RC_RESEND_API_KEY`, `RC_TRONGRID_API_KEY`, `RC_MAIL_FROM` (from RiffKiller's `.env`), `RC_FFMPEG`, `RC_FFPROBE`;
   - installs `php-sqlite3` if missing; `/etc/cron.d/riffcheck` (payments-check every minute, cleanup daily);
   - prints a health line (yes/no flags only).
4. **Provision the HTTPS host** (`scripts/provision-riffcheck-host.sh`, by Codex, extended): Nginx server for
   `riffcheck.riffkiller.fun`, root `/var/www/riffcheck-app/public`, PHP through RiffKiller's PHP-FPM socket,
   16 MB bodies (8 MB upload chunks), Let's Encrypt via webroot. Reverts the config if `nginx -t` fails.
5. Verify: landing equals `riffcheck/public/index.html`, `/api/config.php` answers with the price, `/admin/media.php` is 403.

## Your own settings
Telegram for the owner: add the GitHub secret `RC_TELEGRAM_BOT_TOKEN` (BotFather token); the owner presses Start in the bot and writes to it once; the next deploy stores the token, finds the owner's chat id via getUpdates, saves `RC_TELEGRAM_CHAT_ID` and sends a test message. Add lines to `/var/lib/riffcheck/.env` (they are kept): `RC_TELEGRAM_BOT_TOKEN`, `RC_TELEGRAM_CHAT_ID`, `RC_OWNER_EMAIL`, `RC_REPLY_TO`, `RC_LAVA_OFFER_ID` (skips the lookup).

## Switching payment methods
Edit `riffcheck/deploy/payment-methods` (`lava,usdt_trc20`, or `mock` for a test site) and deploy.

## VPS recovery

Follow the [private VPS recovery journal](https://github.com/mike-sabadash/ghostriff-deploy/issues/6) for the current address migration, deployment checks, and recovery status.
