# Riff Check — current state

_Last updated: 2026-11-30 14:45 UTC by Claude Code ($29-only fix deployed and verified). Update this file at the end of every session — protocol: `context/README.md`, owner's rules: `context/PROTOCOL.md`._

## Product in one paragraph

Riff Check is Mike Sabadash's paid service: a guitarist uploads a video (≤ 1 min) of one classic-rock riff, pays **$29**,
and Mike records a personal video response within **3 business days**. Audience: English-speaking (mostly US) men 35–64
who follow Mike on Instagram (55k), Facebook (124k), YouTube (22k). Separate product inside the Riff Killer ecosystem
(riffkiller.fun is the riff-practice app). Owner speaks Russian; customer UI is English with a Russian switch.
Full spec: `docs/PRODUCT.md`. Priorities (spec §38): 1) accept a paid order, 2) fulfil it without chaos or loss,
3) quality of the response, 4) speed of production, 5) scale.

## Live

- Site: https://riffcheck.riffkiller.fun (RU: `?lang=ru`), admin: https://riffcheck.riffkiller.fun/admin/ (owner's password).
- **Last confirmed production commit: `074c40b` (PR #132, $29 only)** — Deploy RiffKiller succeeded 2026-11-30 ~14:30 UTC; CI on the PR fully green (176 + 48 checks).
  Verified on production 2026-11-30 ~14:35 UTC (Claude): landing byte-identical to main, no $5 button (HTML and rc.js v20);
  `/api/config.php` → $29, lava + usdt_trc20; a test order RC-000105 with a third-party email reached the **real lava.top checkout for $29**
  (the old `tariff=discount` parameter was sent on purpose and ignored); RC-000105 cancelled. Not verified: an actual paid card charge
  and the confirmation email (task 3). The landing hero follows the Figma draft and uses Mike’s portrait.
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
- One price: catalog orders cost **$29** (server sets it at checkout). The $5 test price from PR #104 was removed on 30.11 by the owner (PR #132); its lava.top product `5223b28c-…` was archived by the owner on 30.11.
- Payments: `src/payments.php` (mock, lava, usdt_trc20), idempotent, amount checked, owner can mark paid by hand.
- Admin: queue, customer video, diagnosis checklist + script notes, production statuses, response upload, deliver,
  refund record, delete videos, settings (price, capacity, pause, password), catalog, waitlist, messages, numbers, lava diagnostics.
- **Agent access to production (30.11)**: no agent password/token. To change data: a data-op file in `riffcheck/deploy/data-ops/` (see its README) → PR → merge. To read: the deploy log group "Riff Check orders (no personal data)"; re-run the last Deploy RiffKiller run to refresh. Personal data stays in the admin and the owner's email report.
- **After the audit (30.11)**: English audience; trust facts 25+ years / 200K+ / creator of Riff DNA on the page; pay-now-video-later; honest numbers; SEO guides at /learn/. Audit doc: https://claude.ai/artifact/Vr45pDNTQ9PXpwPs84LoRu. Owner tasks are in his Google Calendar: 1.12 Search Console (send the verification meta to an agent → add to index.html head), 1.12 invite 3–5 followers for free reviews (owner marks paid in admin, note "free beta"), 4.12 sample review video → put into `#sampleSlot` (`public/media/sample.mp4` + poster), reels with utm links.
- **Owner report** (30.11): email to `RC_REPORT_EMAIL` (from `deploy/report-email`) at 09:00 MSK if anything happened, always on Mondays; plus a weekly Google Calendar event "Riff Check: недельный отчёт и лиды" (Mondays 10:00 MSK, owner's calendar). Rules: `docs/BUSINESS_RULES.md`.
- **Leads** (30.11): admin → Leads (filters + CSV); optional offers opt-in in the form; one automatic payment reminder 24 h after an unpaid checkout (from 30.11), button "Send payment reminder" on unpaid orders. Rules: `docs/BUSINESS_RULES.md` → Leads.
- Customer emails EN/RU, owner notifications (Telegram/email if configured, else admin → Messages), retention cleanup.
- Tests: `php riffcheck/tests/run.php` (94 checks, also in CI), `riffcheck/tests/e2e.cjs` (iPhone flow, see README).

## Latest landing update

Five visual refinements were released in PR #122. Subsequent merged PRs #123–129 are recorded in DEVLOG.md: responsive artwork, lime accents, language menu, wordmark, heading scroll reveal (67% viewport), reversible FAQ and earlier Continue motion, and the persistent promo toggle. Preserve these behaviors unless the owner requests changes.

## Pull requests and CI (2026-11-30 13:10 UTC)

| PR | Branch | State | Note |
|---|---|---|---|
| #130 | `codex/riffcheck-context-sync` | open | Docs: PRs #123–129 into context (ChatGPT). Its commits are included in PR #131 (Claude); merging #131 merges #130 too. CI "Verify" failed only on the RiffKiller e2e test below. |
| #145 | `claude/riffcheck-cancel-108` | merging | Data-op 0004 cancels RC-000108 (Claude's $49 checkout check). |
| #144 | `claude/riffcheck-deploy-check` | **merged, deployed** | Deploy live check no longer expects priceCents 2900. |
| #143 | `claude/riffcheck-price-49` | **merged, deployed** | **Price $49** (owner 01.12): lava.top product edited to $49, data-op 0003, texts, FAQ 'Why $49'. Live check: RC-000108 → lava checkout accepted at $49. |
| #142 | `claude/riffcheck-cancel-owner-tests` | **merged, deployed** | Data-op 0002 cancelled the owner's test orders RC-000102/103/104. |
| #141 | `claude/riffcheck-agent-access` | **merged, deployed** | Agents change prod data via `deploy/data-ops/*.php` (once each); PII-free order overview in every deploy log. Op 0001 cancelled RC-000106/107. |
| #140 | `claude/riffcheck-seo` | **merged, deployed** | /learn/ 3 Riff DNA guides, JSON-LD, sitemap, robots. |
| #139 | `claude/riffcheck-order-box-width` | **merged, deployed** | Order box edge to edge on phones (owner). |
| #138 | `claude/riffcheck-analytics` | **merged, deployed** | Own visits not counted (admin / ?me=1), no double counting, form steps, sources in report. |
| #137 | `claude/riffcheck-pay-later` | **merged, deployed** | Pay now, upload video within 7 days (catalog). |
| #136 | `claude/riffcheck-sales-copy` | **merged, deployed** | Sales copy: 25+ years, 200K+, Riff DNA, refund line, FAQ. |
| #135 | `claude/riffcheck-owner-report` | **merged, deployed** | Owner email report (daily 09:00 MSK if busy, Mondays always). First report delivered to the owner's Gmail 30.11. |
| #134 | `claude/riffcheck-lead-contact` | **merged, deployed** (`6333b9f`) | Leads: email in owner alerts, offers opt-in box, admin Leads page + CSV, automatic payment reminder after 24 h + manual button, privacy updated. |
| #133 | `claude/riffcheck-telegram` | **merged, deployed** | Owner Telegram notifications + checkout-started alert. CI green. |
| #132 | `claude/riffcheck-tariff-fix` | **merged, deployed** | $29 only, stuck-order repair, lava email message. CI green. |
| #106 | `codex/riffcheck-104-105-handoff` | **closed by owner 30.11** (content already in main) | Docs: payment incident after #104. Its DEVLOG entry is now copied into main via the context-audit PR (2026-11-28 14:25 UTC entry) → #106 can be closed after that merge. |
| #105 | `codex/riffcheck-tab-no-outline` | open, not merged | Removes the active riff tab outline (CSS only). CI e2e failed on 2026-11-28; needs rebase on main and re-check. Owner decides if still wanted (later PRs changed the picker). |
| #1 | `codex/migration-hardening-2026-08-25` | draft | Old RiffKiller PR, not Riff Check. |

CI note: "Verify RiffKiller" on docs-only branches can fail on the RiffKiller e2e test
`phone: one camera plays at a time; Split downloads one video with both hands and plays it alone` (run 46418156953,
`videoFileSplit` null). It failed on every run since 2026-11-30 ~12:20 UTC — PR #130 (run 46418156953) and PR #131
(run 46420845185, also after a re-run) — although both change only Markdown; the last green "Verify RiffKiller" was
08:07 UTC on `codex/riffcheck-promo-toggle`. Earlier notes call the phone tests flaky; now it looks time- or environment-dependent.
Not investigated (docs-only task). Deploy on `main` runs unit tests, not this e2e, so it does not block deploys.

## Known issues (open until fixed and verified on production)

1. ~~Card payment after PR #104 not working~~ — **fixed and verified 30.11** (PR #132): real lava.top checkout for $29 with a third-party email.
   The 28.11 failure was lava.top's 400 "Incorrect email to purchase" for the seller's own email; the site now explains that case (EN/RU).
   Still open: one real paid charge + refund (task 3).
2. ~~$5 tariff flaw~~ — **removed 30.11** (PR #132): no $5 option; unpaid catalog orders are reset to $29 at checkout.
3. ~~Owner notifications not connected~~ — **done 30.11** (PR #133): Telegram bot "Riff Check Orders"; token in GitHub secret `RC_TELEGRAM_BOT_TOKEN`, chat id found by the installer; deploy log: "Telegram connected; test message sent".
4. No backups of `/var/lib/riffcheck` (task 6).
5. RiffKiller e2e test `phone: one camera plays at a time; Split…` fails in "Verify RiffKiller" since 2026-11-30 (see CI note above). Riff Killer app, not Riff Check — owner decides who looks at it.
6. **Header language menu is gone.** PR #127 ("wordmark and scroll polish") removed the EN/RU menu from the header (`index.html`); CSS for `.top__menu-panel` remains. Russian is reachable only via `?lang=ru` (order page still has its RU link). Not mentioned in #127 — **owner to confirm** whether to bring it back.
7. Orders RC-000103 (owner's own email) and RC-000104 (another Gmail address) from 28.11 are still "Awaiting payment" with $5 stored; if paid now they are charged $29 (reset at checkout). All test orders RC-000101…107 are cancelled (30.11); RC-000104 was the owner's own test, not a customer.

## In progress (claims — one line per agent; remove yours when you stop)

## Open tasks and next action

| # | Task | Next action | Who |
|---|---|---|---|
| 0 | ~~Payment incident + $5 tariff~~ | Done 30.11 (PR #132, owner: $29 only). Remaining: task 3. | — |
| 1 | Admin password | Change it in admin → Settings | Owner |
| 2 | ~~Owner notifications~~ | Done 30.11 (PR #133, main `6766fd3`, deploy re-run). Owner also gets "CHECKOUT STARTED (not paid yet)" once per order. To change the bot: replace the GitHub secret and delete `RC_TELEGRAM_CHAT_ID` from the server .env (needs SSH/owner). | — |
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
