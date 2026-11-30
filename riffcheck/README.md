# Riff Check

Personal asynchronous video feedback on one guitar riff, by Mike Sabadash. $29, delivered within 3 business days.
Live at **https://riffcheck.riffkiller.fun** (admin: `/admin/`).

Lives in the `riffkiller-site` repository but is a separate product: its own code, database, storage, host and deploy step.
It shares no code with RiffKiller, GhostRiff or Rechord.

## Working on it

Start with `context/README.md` (handoff protocol, current state, devlog). Agents take turns; leave the trail.

## Layout

```
riffcheck/
  public/            web root of riffcheck.riffkiller.fun (the only folder Nginx serves)
    index.html       landing + 4-step order form (EN, RU switch)
    order.html       order status / confirmation / delivery page (secret link)
    api/             JSON endpoints: config, order, upload (chunked), misc (events, waitlist)
    pay/             mock.php (test checkout), usdt.php (USDT page), webhook.php
    admin/           owner panel (password + CSRF), media, response upload
    media.php        delivered response video, token-protected, Range support
    legal/           Terms, Privacy, Refund (drafts, not reviewed by a lawyer)
    js/ css/ fonts/  no build step; fonts self-hosted (Inter, Zen Dots — as riffkiller.fun)
  src/               PHP: lifecycle, orders, media validation, payments, notifications, CLI
  database/          schema.sql (SQLite), seeds/riffs.json
  deploy/            non-secret production config (payment methods, wallet, lava product, admin hash)
  tests/             run.php (business rules, 76 checks), e2e.cjs (phone order → payment → delivery)
  docs/              product spec and decisions
```

## Run locally

```
mkdir -p /tmp/rcs && printf 'RC_PAYMENT_METHODS=mock\nRC_INSECURE_COOKIES=1\nRC_ADMIN_PASSWORD_HASH=%s\n' \
  "$(php -r 'echo password_hash("test-password-123", PASSWORD_DEFAULT);')" > /tmp/rcs/.env
RC_STORAGE=/tmp/rcs php -S 127.0.0.1:8099 -t riffcheck/public
php riffcheck/tests/run.php                       # needs ffmpeg + ffprobe
BASE=http://127.0.0.1:8099 ADMIN_PW=test-password-123 VIDEO=some.mp4 node riffcheck/tests/e2e.cjs
```

## Deploy

Push to `main` → the existing "Deploy RiffKiller" workflow also runs `scripts/install-riffcheck-app.sh`
(code → `/var/www/riffcheck-app`, data → `/var/lib/riffcheck`, cron) and `scripts/provision-riffcheck-host.sh`
(Nginx host + Let's Encrypt). See `docs/DEPLOYMENT.md`.

## Top promotional banner

Disabled by default (including on fresh installs). On the production server, enable with:

```sh
sudo sh -c 'printf "on\\n" > /var/lib/riffcheck/promo-enabled && chmod 644 /var/lib/riffcheck/promo-enabled'
```

Disable with:

```sh
sudo sh -c 'printf "off\\n" > /var/lib/riffcheck/promo-enabled && chmod 644 /var/lib/riffcheck/promo-enabled'
```

The flag persists across deployments. No rebuild or restart is required; reload the page. All responsive variants use the same flag. The existing campaign start/end dates in `public/index.html` still apply; update them for a new campaign. Missing, invalid or unreachable flag means hidden.
