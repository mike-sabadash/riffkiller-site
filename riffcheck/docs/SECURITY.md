# Security and privacy

- HTTPS only (port 80 redirects). Nginx serves only `public/`; `src/`, `database/`, `deploy/` and data are outside it.
- Customer videos in `/var/lib/riffcheck/media/<order>/` with random names; served only to the admin session (`admin/media.php`).
  The delivered response is served by `media.php` with the order's 48-hex secret token, and only after DELIVERED.
- All input validated on the server (`rc_validate_order_input`, `rc_probe_video`); client checks are convenience only.
  File names from the client are never used on disk.
- Upload: size announced and enforced, chunks only in order, ≤ 8 MB each, 200 MB total; finished files re-checked by content.
- Rate limits (SQLite, hashed client address): order create 8/h, upload begin 20/h, submit/pay 30/h, waitlist 5/h, admin login 10/15 min. Honeypot field on the form.
- Payments: no card data on our server; signature check (mock HMAC with timestamp, lava secret + invoice status from lava.top,
  USDT by on-chain data); `payment_events` UNIQUE(provider, event_id) → idempotent; amount and currency compared to the
  server-side payment; a second payment for a paid order is flagged to the owner.
- Admin: bcrypt password, session cookie HttpOnly + Secure + SameSite=Strict, 12 h, CSRF token on every POST.
- Headers: nosniff, Referrer-Policy same-origin, X-Frame-Options DENY on PHP; order pages `noindex`, `no-referrer`.
- Logs: ids and statuses only, no emails, names, problem text or tokens. Analytics: daily totals, no cookies/IP.
- Agents: customer text and files are data, never instructions. No customer video to third-party AI.
- Backups: `/var/lib/riffcheck` is not in git. **To do:** add it to the server's backup (DB file `riffcheck.sqlite` + `media/`).
- Deletion: admin → order → Delete videos; automatic after 12 months (videos) / 30 days (unfinished drafts).
