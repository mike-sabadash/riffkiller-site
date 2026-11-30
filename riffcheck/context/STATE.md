# Riff Check — current state

_Last updated: 2026-11-30 13:20 UTC by Claude Code (context audit; docs only). Update this file at the end of every session — protocol: `context/README.md`, owner's rules: `context/PROTOCOL.md`._

## Product in one paragraph

Riff Check is Mike Sabadash's paid service: a guitarist uploads a video (≤ 1 min) of one classic-rock riff, pays **$29**,
and Mike records a personal video response within **3 business days**. Audience: English-speaking (mostly US) men 35–64
who follow Mike on Instagram (55k), Facebook (124k), YouTube (22k). Separate product inside the Riff Killer ecosystem
(riffkiller.fun is the riff-practice app). Owner speaks Russian; customer UI is English with a Russian switch.
Full spec: `docs/PRODUCT.md`. Priorities (spec §38): 1) accept a paid order, 2) fulfil it without chaos or loss,
3) quality of the response, 4) speed of production, 5) scale.

## Live

- Site: https://riffcheck.riffkiller.fun (RU: `?lang=ru`), admin: https://riffcheck.riffkiller.fun/admin/ (owner's password).
- **Last confirmed production commit: `6b9b319` (PR #129)** — Deploy RiffKiller run on main 2026-11-30 08:27 UTC succeeded.
  Read-only check 2026-11-30 13:10 UTC (Claude): live landing is byte-identical to `riffcheck/public/index.html` on main;
  `/api/config.php` → $29, methods lava + usdt_trc20, 220 riffs, `maxDurationSeconds` 60, 5 slots; `/api/promo.php` → `enabled:false`;
  `/admin/` 200, `/admin/media.php` 403. **Not verified:** a real or test checkout after PR #104, the $5 button flow, visuals of #123–129.
  The landing hero follows the Figma draft and uses Mike’s portrait.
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
- Catalog checkout offers the standard price and the $5 option introduced by PR #104 (lava.top product `5223b28c-cb29-452e-abbc-23f8e4207aed`, offer `8136fb3b-c694-41b6-94e2-6e24328c0be3`, link-only). **See Known issues 1–2: not verified working.**
- Payments: `src/payments.php` (mock, lava, usdt_trc20), idempotent, amount checked, owner can mark paid by hand.
- Admin: queue, customer video, diagnosis checklist + script notes, production statuses, response upload, deliver,
  refund record, delete videos, settings (price, capacity, pause, password), catalog, waitlist, messages, numbers, lava diagnostics.
- Customer emails EN/RU, owner notifications (Telegram/email if configured, else admin → Messages), retention cleanup.
- Tests: `php riffcheck/tests/run.php` (94 checks, also in CI), `riffcheck/tests/e2e.cjs` (iPhone flow, see README).

## Latest landing update

Five visual refinements were released in PR #122. Subsequent merged PRs #123–129 are recorded in DEVLOG.md: responsive artwork, lime accents, language menu, wordmark, heading scroll reveal (67% viewport), reversible FAQ and earlier Continue motion, and the persistent promo toggle. Preserve these behaviors unless the owner requests changes.

## Pull requests and CI (2026-11-30 13:10 UTC)

| PR | Branch | State | Note |
|---|---|---|---|
| #130 | `codex/riffcheck-context-sync` | open | Docs: PRs #123–129 into context (ChatGPT). Its commits are included in PR #131 (Claude); merging #131 merges #130 too. CI "Verify" failed only on the RiffKiller e2e test below. |
| #106 | `codex/riffcheck-104-105-handoff` | open, not merged | Docs: payment incident after #104. Its DEVLOG entry is now copied into main via the context-audit PR (2026-11-28 14:25 UTC entry) → #106 can be closed after that merge. |
| #105 | `codex/riffcheck-tab-no-outline` | open, not merged | Removes the active riff tab outline (CSS only). CI e2e failed on 2026-11-28; needs rebase on main and re-check. Owner decides if still wanted (later PRs changed the picker). |
| #1 | `codex/migration-hardening-2026-08-25` | draft | Old RiffKiller PR, not Riff Check. |

CI note: "Verify RiffKiller" on docs-only branches can fail on the RiffKiller e2e test
`phone: one camera plays at a time; Split downloads one video with both hands and plays it alone` (run 46418156953,
`videoFileSplit` null). It failed on every run since 2026-11-30 ~12:20 UTC — PR #130 (run 46418156953) and PR #131
(run 46420845185, also after a re-run) — although both change only Markdown; the last green "Verify RiffKiller" was
08:07 UTC on `codex/riffcheck-promo-toggle`. Earlier notes call the phone tests flaky; now it looks time- or environment-dependent.
Not investigated (docs-only task). Deploy on `main` runs unit tests, not this e2e, so it does not block deploys.

## Known issues (open until fixed and verified on production)

1. **Card payment after PR #104 not confirmed working (priority #1 — "accept a paid order").** On 2026-11-28 ~14:17–14:21 UTC the owner saw
   "Card payment is temporarily unavailable" on both buttons; server log had `lava_invoice_failed` HTTP 400 for RC-000103.
   A diagnostic `POST /api/v3/invoice` with the $5 offer and the owner's own email returned 400 "Incorrect email to purchase".
   Hypothesis (not confirmed): lava.top refuses a purchase by the seller's own email. Supporting fact: on 2026-11-28 ~12:00 UTC,
   before #104, a test order with a third-party email (RC-000101) got a real lava.top checkout URL for $29.
   Since then no checkout (standard or $5) has been verified. Details: DEVLOG 2026-11-28 14:25 UTC.
2. **$5 tariff flaw (PR #104, live).** `public/api/order.php` sets `amount_cents = 500` on a DRAFT catalog order when `tariff=discount`
   and never sets it back, so a customer who tried $5 and then chose $29 is still charged $5; the summary may show $29.
   The $5 offer id `8136fb3b-c694-41b6-94e2-6e24328c0be3` is hard-coded in `src/payments.php`. No tests cover two prices,
   retries or concurrent selection. Product intent of the $5 price (promo? permanent?) is not written anywhere — owner to confirm.
3. Owner notifications are not connected (task 2): a new paid order is visible only in the admin.
4. No backups of `/var/lib/riffcheck` (task 6).
5. RiffKiller e2e test `phone: one camera plays at a time; Split…` fails in "Verify RiffKiller" since 2026-11-30 (see CI note above). Riff Killer app, not Riff Check — owner decides who looks at it.

## In progress (claims — one line per agent; remove yours when you stop)
- Claude Code — task 0: fix $5/$29 tariff switching + clearer lava.top error — branch `claude/riffcheck-tariff-fix` — since 2026-11-30 13:50 UTC — files: riffcheck/public/api/order.php, src/orders.php, src/payments.php, tests/run.php, public/js/i18n.js — status: in progress (owner: "исправь срочно").

## Open tasks and next action

| # | Task | Next action | Who |
|---|---|---|---|
| 0 | **Payment incident + $5 tariff (Known issues 1–2)** | Owner: say whether the $5 price stays and for whom. Agent (after OK): fix tariff selection server-side (reset to $29 when standard is chosen, show the charged amount, offer id from config), add tests for both prices / retry / custom orders; then a real hosted-checkout check with a buyer email that is not the seller's, without paying unless the owner authorizes. If not fixable quickly — owner decides whether to hide the $5 button. | Owner, then any agent |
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
