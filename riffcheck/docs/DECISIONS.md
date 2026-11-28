# Decisions

| Date | Decision | Why |
|---|---|---|
| 26.11 | Riff Check lives in `riffkiller-site/riffcheck/` (owner created the folder) but is deployed separately to `/var/www/riffcheck-app`, excluded from the RiffKiller web root. | One repo and one deploy pipeline that already work; product stays isolated. |
| 26.11 | Stack: static HTML/CSS/JS + PHP 8 + SQLite, no build step, no framework. Spec suggested Next.js + PostgreSQL + S3 "after checking the infrastructure". | The VPS already runs PHP-FPM + Nginx + ffmpeg for RiffKiller; Node apps would need a process manager and a separate DB. SQLite with WAL handles the expected volume (5–20 orders/week). Revisit at ~1000 orders/day. |
| 26.11 | Videos on the server disk (`/var/lib/riffcheck/media`), not S3. | Private by construction (outside web root, streamed after auth/token), no extra paid service. Disk: 200 MB × 20/week ≈ 4 GB/week worst case; 12-month retention. Check disk monthly. |
| 26.11 | Payments: lava.top (cards, USD) + USDT TRC-20; mock provider for tests. Stripe/PayPal not assumed available. | lava.top is already verified for the owner and used by RiffKiller; owner gave the USDT wallet and allowed reusing RiffKiller keys. |
| 26.11 | lava.top payments confirmed by asking lava.top for the invoice status from the server (cron each minute + on return), webhook optional. | lava.top allows one webhook URL per account and it is RiffKiller's. Server-side status from the provider is as authoritative as a webhook; the return page alone never marks paid. |
| 26.11 | lava.top product created as type "Consultation", link-only, $29, id `e23c51de-13aa-4eb8-8215-f0a114b155a7`; offer id is looked up via the API. | Created in the owner's account by Claude (owner logged in and asked). Link-only so nobody buys without uploading a video. |
| 28.11 | Codex's static demo (`riff-check/`, PR #97–#99) replaced by the app; its HTTPS host provisioning kept and extended for PHP. | Same domain, one product. |
| 28.11 | Design: riffkiller.fun family — black, Inter, violet #9355E5, Zen Dots wordmark; signature element = an annotated waveform ("your take, three things I'd fix"). | Owner asked for a modern dark design consistent with Riff Killer; the waveform shows what the service does without stock photos. |
| 28.11 | English by default, Russian switch (`?lang=ru`, remembered). Customer emails in the order's language. | Owner's request. |
| 28.11 | Admin password: bcrypt hash in `deploy/admin-password.hash` (password given to the owner in chat); can be changed in admin → Settings (stored in the DB, overrides the file). | Repo is public; a hash of a random 20-char password is safe to publish. |
| 28.11 | Not done yet: Telegram bot, local Mac worker, Claude Code + Codex orchestrator, HeyGen. | Spec: not required for the first paid order. Manual production first. |
