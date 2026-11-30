# Riff Check — current state

_Last updated: 2026-11-30 by ChatGPT (documentation reconciliation). Update this file at the end of every session._

## Product in one paragraph

Riff Check is Mike Sabadash's paid service: a guitarist uploads a video (≤ 1 min) of one classic-rock riff, pays **$29**,
and Mike records a personal video response within **3 business days**. Audience: English-speaking (mostly US) men 35–64
who follow Mike on Instagram (55k), Facebook (124k), YouTube (22k). Separate product inside the Riff Killer ecosystem
(riffkiller.fun is the riff-practice app). Owner speaks Russian; customer UI is English with a Russian switch.
Full spec: `docs/PRODUCT.md`. Priorities (spec §38): 1) accept a paid order, 2) fulfil it without chaos or loss,
3) quality of the response, 4) speed of production, 5) scale.

## Live

- Site: https://riffcheck.riffkiller.fun (RU: `?lang=ru`), admin: https://riffcheck.riffkiller.fun/admin/ (owner's password).
- Last reported production release: `6b9b319a4ea9fbbe45fdc216d9025de143437f05` (PR #129), Deploy RiffKiller #208 successful per prior deployment report. Visual verification not performed. Recheck live before further work. The landing hero follows the Figma draft and uses Mike’s portrait.
- Server: code `/var/www/riffcheck-app` (folder swap on deploy), data `/var/lib/riffcheck` (SQLite `riffcheck.sqlite`,
  `media/`, `.env`, `logs/`, `outbox/`), cron `/etc/cron.d/riffcheck` (payments-check every minute, cleanup daily).
- Payments are **real**: card via lava.top (one-time product $29, link-only, product `e23c51de-13aa-4eb8-8215-f0a114b155a7`,
  offer `9ad527e2-f9f8-45fa-bbd7-ec3e5ef78206`, fee 8%) and USDT TRC-20 to `TEunwGUHGjVZJ47eZznSh3EbRPn1q1Ra4p`
  (wallet shared with RiffKiller; USDT base prices 9/20/90 are refused). Emails via Resend from hello@riffkiller.fun.
- Verified on prod 2026-11-28: test order RC-000101 reached the real lava.top checkout ($29 matched) and the USDT page,
  admin login works, the test order was cancelled; 5 slots free.

## What works (done)

- Landing (EN default, RU switch), riffkiller.fun look: black, Inter, violet #9355E5, Unbounded for headings,
  hero photo + lighter annotated waveform with 4 frames and unboxed Unbounded numerals (`public/img/`).
- 4-step order form without an account; chunked resumable upload; server-side video validation by content.
- Illustrated band filters in the first order step, with a filled label and a brighter cover for the selected band. The carousel has arrows and swipe, and stays under the header as the page scrolls through the riff list. The landing groups the hero title, byline and order details at left, with an uncropped right-aligned guitar image fading into the full-width background. The EN/RU copy asks for a video of the customer playing and emphasizes the personal review in yellow-lime. The site defaults to English.
- Catalog: 220 classic rock / hard rock / blues-rock riffs (20 in each of 11 categories, including More classics) (`database/seeds/riffs.json`,
  `RC_SEED_VERSION` in `src/db.php`). Every seeded passage has an editorial difficulty level shown in EN/RU. "Classic rock only, no metal" stated in form, scope and FAQ.
- Order lifecycle with 3 status fields (`src/lifecycle.php`); weekly capacity 5 + waitlist; custom riff = owner approves
  before payment (accept / custom price / question / decline).
- Reusable promotional placement above the header. The current Riff Killer campaign is in the `site-promo` block of `public/index.html`; update the artwork, EN/RU strings, billing destination and both date attributes together for the next campaign. It is disabled by default via persistent `/var/lib/riffcheck/promo-enabled`; `/api/promo.php` exposes the flag. Both the flag and campaign dates must allow display. On/off commands are in `riffcheck/README.md`; the flag survives deploys. Last reported production API: enabled false.
- Support contact in the landing footer and legal pages is lostvoxmusic@gmail.com.
- Catalog checkout offers the standard price and the $5 option introduced by PR #104; real charges were not part of this verification.
- Payments: `src/payments.php` (mock, lava, usdt_trc20), idempotent, amount checked, owner can mark paid by hand.
- Admin: queue, customer video, diagnosis checklist + script notes, production statuses, response upload, deliver,
  refund record, delete videos, settings (price, capacity, pause, password), catalog, waitlist, messages, numbers, lava diagnostics.
- Customer emails EN/RU, owner notifications (Telegram/email if configured, else admin → Messages), retention cleanup.
- Tests: `php riffcheck/tests/run.php` (94 checks, also in CI), `riffcheck/tests/e2e.cjs` (iPhone flow, see README).

## Latest landing update

Five visual refinements were released in PR #122. Subsequent merged PRs #123–129 are recorded in DEVLOG.md: responsive artwork, lime accents, language menu, wordmark, heading scroll reveal (67% viewport), reversible FAQ and earlier Continue motion, and the persistent promo toggle. Preserve these behaviors unless the owner requests changes.

## In progress (claims — one line per agent; remove yours when you stop)

## Open tasks and next action

| # | Task | Next action | Who |
|---|---|---|---|
| 1 | Admin password | Change it in admin → Settings | Owner |
| 2 | Owner notifications about new orders | Owner creates a Telegram bot (BotFather) and sends token + chat id, **or** gives an email → set `RC_TELEGRAM_BOT_TOKEN`/`RC_TELEGRAM_CHAT_ID` or `RC_OWNER_EMAIL` in `/var/lib/riffcheck/.env` (only via deploy script or owner; agents have no SSH). Until then new orders are only visible in admin → Messages / To do. | Owner, then agent |
| 3 | Real purchase test | One card purchase $29 + refund in lava.top; confirm the order turns PAID within a minute and the email arrives | Owner |
| 4 | Optional sample review | Portrait is live in the hero and author section. If the owner provides a sample review, publish it as `public/media/sample.mp4`. | Owner, then agent |
| 6 | **Backups of `/var/lib/riffcheck`** (spec §30) | Add a nightly backup in `scripts/install-riffcheck-app.sh` (e.g. `sqlite3 .backup` + tar of DB to `/var/backups/riffcheck`, keep 14 days; media optional) — priority #2 "no loss" | Any agent |
| 7 | Customer re-upload after payment | When owner asks for a new video (NEEDS_CLARIFICATION) the customer can only paste a link. Add the chunked uploader to `order.html` for that stage (API already allows it: `rc_can_replace_video`) | Any agent |
| 8 | Links to Mike's own riff videos in the catalog | Match catalog riffs to reels on instagram.com/mikesabad and fill `reference_url` (admin → Riffs, or seed). Claude's browser could not open Instagram on 2026-11-28 | Any agent / owner |
| 9 | Legal pages | Drafts, not reviewed by a lawyer; owner to decide jurisdiction details (self-employed, RU) | Owner |
| 10 | Phase 4–5 (spec §22–26): local Mac worker, Claude Code + Codex orchestrator, transcription/translation/HeyGen | Not needed for the first paid order. Start only after orders flow; begin by checking real CLI versions on the owner's Mac | Later |
| 11 | Font licence on riffkiller.fun | RiffKiller uses trial TT Travels Next; Riff Check uses free Unbounded. Owner decides | Owner |

## Known gotchas

- Every visible English string needs a Russian line in `public/js/i18n.js`; text inside `translate="no"` is not translated.
- Changed CSS/JS → bump `?v=` in all pages that include it.
- Deploy runs from `main` only; `riffcheck/` is skipped by the RiffKiller install and installed by `scripts/install-riffcheck-app.sh`;
  Nginx host by `scripts/provision-riffcheck-host.sh`. Workflow verifies the landing, `/api/config.php`, 403 on admin media, admin login page.
- lava.top: the product is hidden (link-only) → product list needs `feedVisibility=ALL`; status via `GET /api/v2/invoices/{contractId}`;
  lava.top has one webhook URL per account (RiffKiller's), so Riff Check polls. API spec: https://gate.lava.top/docs/documentation.yaml
- Catalog changes for existing DBs: edit `database/seeds/riffs.json` and raise `RC_SEED_VERSION` (adds missing slugs; v4 fills only blank difficulty on matching passages and preserves set levels).
- Local dev: `php -S` serves `admin/index.php` automatically; Nginx needs `index index.html index.php` (fixed 2026-11-28).
