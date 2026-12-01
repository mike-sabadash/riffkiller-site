# Riff Check — devlog

Newest on top. Every agent adds one entry per session (format in `context/README.md`). Never delete entries.

## 2026-12-01 — Claude Code — price $49 (PR #143, #144, #145)

- Owner: $49 instead of $29 ("да, меняй", wording too). Discussed economics: one review realistically takes ~1 hour today (learning the riff, takes, HeyGen); suggestions still open: shrink the catalog to riffs Mike already plays, drop HeyGen (simple English / subtitles), one-take answers 3–5 min.
- Did: lava.top product "Riff Check — personal guitar feedback" price edited $29 → $49 in the owner's Chrome (offer id unchanged, payout $45.08); data-op 0003 price_cents=4900; default 4900; texts (meta/OG/JSON-LD/button fallback/learn CTAs/terms/admin note); FAQ "Why does it cost $49?" EN/RU; tests follow the setting. Deploy live check had 2900 hard-coded → failed after a successful deploy; fixed in #144.
- Verified: config 4900 "$49"; RC-000108 (Claude, mailinator, utm test) got a lava checkout — the server's price guard passes only when lava's amount equals ours, so lava = $49. RC-000108 cancelled by data-op 0004.
- Next: owner — catalog list of riffs he plays; English approach (A simple English / B subtitles / C captions); 3 free founder reviews.

- 2026-11-30 21:10 UTC — Claude Code — PR #142: data-op 0002 cancelled RC-000102/103/104 (owner: "да, отмени"); confirmed in the deploy log. All orders so far were tests; real orders start from RC-000109 (RC-000108 = Claude's $49 check, cancelled by data-op 0004).

## 2026-11-30 20:50 UTC — Claude Code — agent access to production data (PR #141)

- Owner: "сделай доступ, чтобы ты мог делать всё, что есть в админке и без админки".
- Tried an agent admin token (hash in repo, token in the owner's Drive): storing the token in Drive was refused by the safety check as a secret leak; removed the token approach entirely (no token exists anywhere).
- Did: `cli.php data-ops` (deploy/data-ops/*.php applied once, transaction, `data_ops` table) and `cli.php agent-status` (orders without personal data) — both run by the installer on every deploy. Op 0001 cancelled RC-000106/107 (Claude's payment tests). Verified in deploy log.
- Note: RC-000102/103/104 are the owner's own tests (owner 30.11); still open — cancel with a data-op if the owner agrees.
- Next: as before.

## 2026-11-30 (later) — Claude Code — production payment check

- Owner asked: "оплата сейчас работает?". Checked on production with the "pay now, video later" path (X-RC-Internal, utm test, mailinator emails):
  RC-000106 → card: real lava.top page "Riff Check — personal guitar feedback", $29.00, pay button active; RC-000107 → USDT: page with 29.97 USDT to the TRC-20 wallet.
- Not verified: an actual charge (no card used). RC-000106/107 are test orders awaiting payment — owner should cancel them in the admin (otherwise one payment reminder goes to the mailinator address).

## 2026-11-30 15:10 UTC — Claude Code — audit follow-up: copy, pay-later, numbers, layout, SEO, calendar

- Task: owner's answers to the audit + "переделать продающую составляющую без редизайна", "всё вести в календаре и почте", layout request (order box edge to edge on phones).
- Did / PRs (all merged, CI green, deployed, live checked): #136 sales copy; #137 pay now, upload within 7 days (catalog only; due date from the video; reminders day 2/5; VIDEO ARRIVED alert; order-page uploader); #138 honest numbers (X-RC-Internal / ?me=1 / admin marks browser; server-only counting for order/upload/checkout; details_entered, order_created, video_later; sources in report); #139 order box edge to edge ≤700px; #140 SEO (/learn/ three guides from the Notion methodology, JSON-LD Service/Offer/Person/FAQPage/Article, robots, sitemap).
- Verified: PHP 131 checks, e2e incl. full pay-later path on phone, live 200 for /, /learn/*, robots, sitemap; landing == main.
- Calendar (owner's Google Calendar): 1.12 11:00 Search Console, 1.12 18:00 free-review outreach (DM text inside), 4.12 12:00 sample review + reel, Mondays 10:00 weekly review. Summary email sent to the owner.
- Not verified: real payment without video on production; Google indexing.
- Next: agent — add Search Console meta when the owner sends it; put the sample video into #sampleSlot when it arrives; task 6 backups. Owner — calendar items, task 3.

## 2026-11-30 14:50 UTC — Claude Code — marketing & product audit (docs only)

- Task: owner: "плохой UX/UI? почему не регистрируются? много воды?" → audit.
- Finding: all 5 orders in the DB are tests (RC-000101/105 Claude, rest Mike). No real visitor has left an email yet. Main causes: almost no outside traffic (riffkiller banner off, no tagged links) and no proof (no real sample review, no testimonials) for a $29 ask from a cold visitor; video required before payment. Page is ~8 430 px on a phone, riff list at ~5 420 px; 3 sections repeat one idea.
- Output: Claude Doc "Riff Check — маркетинговый и продуктовый аудит (30.11.2026)" https://claude.ai/artifact/Vr45pDNTQ9PXpwPs84LoRu — plan for 2 weeks (Mike: 3–5 free reviews for proof + reels; agents: sample in hero, shorter page, exclude internal visits, per-step counters, "record later" link, riff search).
- No code or production changes.
- Owner needs to: answer the 5 questions at the end of the doc (audience language, free reviews, trust facts, riffkiller banner, pay-now-video-later).

## 2026-11-30 14:20 UTC — Claude Code — owner email report + calendar

- Task: owner: "заведи в календаре, обратную связь на почту, статус и полный отчёт раз в какое-то время, без админки".
- Did: `src/report.php` + `cli.php report` (cron 06:00 UTC): Russian plain-text report — to do with due dates, money/slots, new leads with emails and opt-in, unpaid 30 d with reminder status, funnel. Weekdays only if busy; Mondays always (7 d). Installer sets `RC_REPORT_EMAIL` from `deploy/report-email` and sends the first report once. Google Calendar: weekly event Mondays 10:00 MSK in the owner's calendar with a checklist and links.
- Branch / PR: `claude/riffcheck-owner-report`, PR #135 — merged. CI: first run hit the known flaky RiffKiller phone e2e (partClips), re-run green. 113 PHP checks.
- Deployment status: success; log "owner report: sent (7 d)"; Gmail shows "Riff Check за 7 дней: 0 оплат, 5 лидов".
- Not verified: the 06:00 UTC cron run (first one tomorrow).
- Next: owner — read the report; task 3; language menu.

## 2026-11-30 15:20 UTC — Claude Code — leads for support and upsell

- Task: owner: lead contacts in alerts; "сохранять для разных случаев — поддержка и апсейл"; "сделай".
- Did: owner alerts show `Name <email>`; optional unticked box "email me practice tips and occasional offers" (`customers.marketing_opt_in_at`); admin → Leads (all / did not pay / paid / agreed to offers) + CSV; automatic payment reminder once, 24 h–7 d after an unpaid checkout started on/after 30.11 (EN/RU, cron payments-check); "Send payment reminder" button on unpaid orders; privacy policy updated; `rc_migrate()` adds `customers.marketing_opt_in_at`, `orders.reminder_sent_at`.
- Files changed: riffcheck/src/{db,orders,notify,cli}.php, riffcheck/public/{index.html,order.html,js/rc.js,js/i18n.js,legal/privacy.html,admin/index.php}, riffcheck/tests/run.php, riffcheck/docs/{BUSINESS_RULES,DECISIONS}.md (removed a duplicated 30.11 row).
- Branch / PR: `claude/riffcheck-lead-contact`, PR #134 — merged as `6333b9f`.
- CI status: Verify RiffKiller green; locally 108 PHP checks + Riff Check e2e passed.
- Deployment status: Deploy RiffKiller succeeded; health db/telegram/email true.
- Verified: live landing == main, rc.js v21 sends `marketing`, privacy text live, /admin/?p=leads responds (login page). Locally: Leads page and CSV render.
- Not verified: Leads page with production data (owner login); a real reminder email.
- Decisions: offers only to opted-in people with unsubscribe; order messages (support) to anyone about their own order. A bulk offers mailing would need an unsubscribe link — not built.
- Next: owner — look at Leads, decide on RC-000104 (button), real $29 purchase (task 3), language menu.

## 2026-11-30 13:50 UTC — Claude Code — owner Telegram notifications (task 2)

- Task: task 2; owner created the bot and the GitHub secret himself.
- Did: deploy passes secret `RC_TELEGRAM_BOT_TOKEN` to the installer over SSH stdin; installer stores it, finds the owner's private chat via getUpdates, saves `RC_TELEGRAM_CHAT_ID`, sends a test message once. New owner alert "CHECKOUT STARTED (not paid yet)" once per order.
- Files changed: .github/workflows/deploy.yml, scripts/install-riffcheck-app.sh, riffcheck/src/{notify,orders}.php, riffcheck/tests/run.php, riffcheck/docs/{DEPLOYMENT,BUSINESS_RULES}.md.
- Branch / PR: `claude/riffcheck-telegram`, PR #133 — merged as `6766fd3`.
- CI status: Verify RiffKiller green; 99 PHP checks.
- Deployment status: first deploy ran seconds before the owner pressed Start (warning); re-run of run 46430061658 → "Telegram connected; test message sent to the owner"; health telegram:true.
- Not verified: owner confirming the test message arrived; a real CHECKOUT STARTED alert.
- Next: owner — one real $29 purchase (task 3), language menu decision, RC-000104. Agents — task 6 backups.

## 2026-11-30 16:25 UTC — Claude Code — housekeeping

- Owner closed PR #106 (handoff already in main) and archived the $5 lava.top product `5223b28c-…` (Claude found it in Chrome; the archive click itself was done by the owner). Live `/api/config.php` still shows $29 + lava + usdt.
- Next / Owner needs to: unchanged — notifications (task 2), one real $29 purchase (task 3), language menu decision, RC-000104.

## 2026-11-30 14:45 UTC — Claude Code — one price $29: remove the $5 test checkout

- Task: owner: "исправь срочно!" then "убери тестовый 5 баксов, должно быть 29" (Known issues 1–2, task 0).
- Did: removed the $5 button and client tariff; `rc_start_checkout()` sets every unpaid catalog order to the current price from settings (repairs orders stuck at 500 cents, event `price_reset`); custom orders keep the owner's price; lava.top uses one offer; when lava.top refuses the buyer's email the customer sees a clear EN/RU message and the provider reason is logged. e2e no longer depends on the header language menu (removed by #127).
- Files changed: riffcheck/public/{index.html,js/rc.js,js/i18n.js,order.html,api/order.php}, riffcheck/src/{orders.php,payments.php}, riffcheck/tests/{run.php,e2e.cjs}, riffcheck/docs/{DECISIONS,BUSINESS_RULES}.md.
- Branch: `claude/riffcheck-tariff-fix`.
- Commits: ``, merge `074c40b`.
- Pull Request: #132 — merged.
- CI status: green (Verify RiffKiller: 176 + 48, incl. the phone e2e that failed earlier today).
- Deployment status: Deploy RiffKiller on `074c40b` succeeded.
- Verified: local 98 PHP checks + phone e2e (mock payment → delivery). Production: landing == main, no $5 in HTML/JS, config $29; test order RC-000105 (third-party email, `tariff=discount` sent on purpose) → real lava.top checkout URL for the $29 offer; RC-000105 cancelled in admin.
- Not verified: a real card charge, the confirmation email, refund (task 3 — owner).
- Decisions: $29 only (owner). The 28.11 lava.top 400 was "Incorrect email to purchase" for the seller's own email — real buyers are not affected.
- Known issues: header language menu removed by #127 (Known issue 6, owner to confirm); orders RC-000103/104 awaiting payment from 28.11 (Known issue 7).
- Stopped at: done; nothing half-finished.
- Next: owner — task 2 (notifications), task 3 (one real $29 purchase + refund), look at RC-000104; any agent — task 6 (backups), task 7.
- Owner needs to: answer about the language menu; tasks 1–3.
- Owner asked: "были заказы? мне на почту ничего не приходило" — admin (30.11 ~14:40 UTC): **0 paid orders**. Funnel (30 days): 141 page views, 13 orders started, 8 uploads finished, 5 checkouts, 0 payments. Orders: RC-000101/105 Claude tests (cancelled), RC-000102 unfinished draft, RC-000103 owner's own email ($5, awaiting payment), RC-000104 another Gmail ($5, awaiting payment, 28.11 — possibly a real customer hit by the incident). No emails reached the owner because owner notifications are not configured (task 2) and customer emails are sent only after payment.

## 2026-11-30 13:20 UTC — Claude Code — context audit (docs only)

- Task: owner asked to check that the shared context is current and available to every agent, and to keep it that way; documentation only — no code, business logic or production changes.
- Did: checked main (last 25 commits), open PRs (#130, #106, #105, #1), CI runs and the live site (read-only). Built on PR #130 instead of duplicating it. Saved the owner's protocol verbatim as `context/PROTOCOL.md`; rewrote `context/README.md` to match it (claims with files/status, extended DEVLOG format, levels written/pushed/merged/deployed/verified, deploy only with owner's permission, handoff details, security list). Added to `STATE.md`: confirmed production commit with today's read-only checks, PR/CI table, **Known issues** (card payment not verified since PR #104; $5 tariff flaw; no notifications; no backups), task 0. Copied the unmerged PR #106 incident entry into this DEVLOG. Recorded the 60 s video limit and the $5 price in `docs/DECISIONS.md` / `BUSINESS_RULES.md`. Removed "merge immediately" from `riffcheck/AGENTS.md`/`CLAUDE.md` (conflicted with the owner's rule). Added root `AGENTS.md` (Codex/ChatGPT start at the repo root) and a Riff Check pointer in root `CLAUDE.md`. Made `context/CODEX_PROMPT.md` agent-neutral.
- Files changed: riffcheck/context/{README,STATE,DEVLOG,PROTOCOL,CODEX_PROMPT}.md, riffcheck/{AGENTS,CLAUDE}.md, riffcheck/docs/{DECISIONS,BUSINESS_RULES}.md, AGENTS.md (new), CLAUDE.md (one section added).
- Branch: `claude/riffcheck-context-audit` (from `codex/riffcheck-context-sync` = PR #130).
- Commits: see the PR.
- Pull Request: #131 (includes #130's commits).
- CI status: PR #131 "Verify RiffKiller" failed twice (run 46420845185, attempt 2) only on the RiffKiller e2e `phone: one camera plays at a time; Split…`; all other checks passed. Same failure on #130. Merged anyway as docs-only per protocol (STATE/DEVLOG must be on main); recorded as Known issue 5.
- Deployment status: docs only; merging deploys nothing new for the site (`*.md` are not served).
- Verified: live landing == main `6b9b319`; config $29, lava + usdt, 220 riffs, 60 s; promo off; admin 200; admin media 403.
- Not verified: any checkout after PR #104 (no test order made — this task must not change production); visuals of #123–129.
- Decisions: GitHub `riffcheck/context/` stays the only shared memory; Claude's project notes and Notion only mirror it.
- Known issues: STATE.md "Known issues" 1–4.
- Stopped at: docs PR open; after merge, close #106 (superseded) and #130 (merged via this PR).
- Next: owner — decide on the $5 price (task 0); then any agent — fix the tariff flow and verify a real checkout; then tasks 6 and 7.
- Owner needs to: answer task 0; tasks 1–3 in STATE.md.

## 2026-11-30 — ChatGPT — reconcile shared context (PRs #123–129)
- Did: documentation-only reconciliation against main commit history; no runtime changes.
- #123 `8c54a2d`: responsive promo artwork; #124 `09836bb`: lime interactive accents; #125 `f59b6cf`: tablet alignment, language menu, homepage promo link, return-to-hero control, progressive heading accents and mobile artwork.
- #126 `7f400c60`: pick-check branding, subsequently refined by #127 `41e4c9e`: gray-white wordmark, scroll polish, tablet artwork, heading reveal reaching the upper third (67% viewport threshold).
- #128 `f468f05`: reversible FAQ motion, earlier Continue reveal, replacement mobile artwork.
- #129 `6b9b319a4ea9fbbe45fdc216d9025de143437f05`: persistent opt-in promo flag, default off, all responsive artwork retained, existing campaign dates still apply. Commands in riffcheck/README.md.
- Verified: merge commits and changed paths inspected in GitHub; previous deployment report records Verify RiffKiller #166 and Deploy RiffKiller #208 successful, API enabled false. Visual verification of #129 was not performed. No new payment test or deployment verification in this documentation session.
- Stopped at: documentation reconciliation; existing open tasks retained.
- Next: consult STATE.md; check current main and live site before further work.
- Owner needs to: no new action for this documentation update.

## 2026-11-28 — Riff Check — final landing polish
- Five requested changes only: smooth hero top boundary; supplied AC/DC PNG banner with 20px corners; supplied author portrait; lime accents in major section headings; edge-to-edge waveform without border.
- Kept existing payment, promo schedule, order flow, and mobile promo fallback unchanged.
- Verified before commit: `git diff --check`; `php riffcheck/tests/run.php` — 94 passed, 0 failed.
- Branch: `codex/riffcheck-final-polish`. Release via PR to main and existing deployment workflow.

## 2026-11-28 19:17 UTC — Codex — implemented the Figma hero draft
- Did: rebuilt the first screen with native text, the supplied portrait next to Mike's introduction, and the existing order controls. Reused the uncropped guitar photo with a soft fade, and stacked it below the offer on phones. Added the same portrait to the author section.
- Branch / commits: `codex/riffcheck-hero-portrait` at `b397151`, PR #120 merged at `56c64cc` (deploy `46180342475`). PR #121 (`091414f`) fixed loading in the author section, merged at `5a9faf1` (deploy `46180612657`).
- Verified: 94 PHP checks, PHP and JS syntax checks, phone E2E with mock payment and delivery, plus live desktop and mobile EN/RU layout, portrait loading and order CTA.
- Stopped at: live and verified.
- Next: any agent starts task 6, then task 7.
- Owner needs to: no action for this release. An optional sample review remains open.

## 2026-11-28 19:03 UTC — Codex — compact AC/DC promo
- Did: followed the shorter Figma banner, kept each feature on one line and separated the offer copy from the photo. The entire banner links to the pricing page. Updated the reusable banner dimensions and breakpoints.
- Branch / commits: `codex/riffcheck-short-promo` at `6555d41`, PR #119 merged at `1124ee6`, deploy run `46179049878`.
- Verified: 94 PHP checks, lint of changed PHP, phone-size order and delivery E2E, and responsive EN/RU banner checks.
- Stopped at: live and verified.
- Next: any agent starts task 6, then task 7.
- Owner needs to: no action for this release.

## 2026-11-28 18:18 UTC — Codex — deployed the approved full-bleed hero
- Did: brought the approved prototype into Riff Check. Kept the entire guitar image, moved it right and blended its edges. Grouped the headline, byline, instructions, CTA and live offer details at left. Used a single yellow-lime accent on the review wording and localized the revised copy.
- Branch / commits: `codex/riffcheck-full-bleed-hero` at `208a62d`, PR #118 merged and deployed at `24ef749` (run `46174891262`).
- Verified: 94 PHP checks, PHP and JS lint, mobile E2E mock payment and delivery, and live EN/RU desktop and iPhone-size checks of the title, accent, full image and order CTA.
- Stopped at: live and verified.
- Next: any agent starts task 6, then task 7.
- Owner needs to: no action for this release.

## 2026-11-28 18:08 UTC — Codex — revised the hero concept against the Riff Killer reference
- Did: grouped the headline, byline, description and order details at left and gave the guitar its own column on the right, following Mike's annotations. Restored the black-violet palette.
- Branch / commits: standalone `hero-review/` prototype in the owner's workspace; no production code changes for this review.
- Verified: rendered and inspected desktop and phone screenshots.
- Stopped at: revised concept available for review.
- Next: implement the concept if selected.
- Owner needs to: no action for the live site.

## 2026-11-28 17:55 UTC — Codex — reviewed the hero and drew a concept
- Did: reviewed the live headline's visual weight and the split between its headline and ordering information. Built a standalone English prototype with a benefit-first headline, Mike’s byline and a single reading column. Moved the image behind the primary action on mobile.
- Branch / commits: no production code for this review. The preview is in the owner's workspace under `hero-review/`.
- Verified: inspected 1440 × 900 and 390 × 844 renders. Local browser reported no failed assets, overflow or console errors.
- Stopped at: design concept ready for review.
- Next: apply the concept to the live hero if selected.
- Owner needs to: no action unless ready to use the concept.

## 2026-11-28 17:55 UTC — Codex — compact promotion and independent artwork corners
- Did: reduced banner dimensions for desktop, tablet and mobile. Reframed mobile artwork according to the owner's crop, preserved the feature list and offer details, rounded all four corners of the artwork separately, and made the mobile yellow badge text smaller, less bold and optically centered, then lowered the whole badge 2 px against the mobile brand label. Added base breakpoints and sizing rules in `docs/BANNERS.md`.
- Branch / commits: PR #115 (`10a73d5`) deployed at `b191573`; PR #116 (`cc67551`) deployed at `e57cd5b`; PR #117 (`bcdca39`) deployed at `547553a` (run `46172806911`).
- Verified: 94 PHP checks, lint and full phone-size mock order. Inspected photos and checked production slot geometry, artwork radius, badge styling, expiry behavior and billing destination at 1320, 900, 390 and 320 px.
- Stopped at: live and verified.
- Next: change promo artwork, offer copy, URL and dates together for a future campaign; any agent may start task 6.
- Owner needs to: no action for this release.

## 2026-11-28 17:55 UTC — Codex — first-person hero for personal riff reviews
- Did: replaced the slogan with an explicit request for a video of the customer playing and a promise that Mike reviews it personally. Used the section heading scale and updated the EN/RU first-person intro and social preview title.
- Branch / commits: `codex/riffcheck-personal-hero` at `176c4e0`, PR #114 merged and deployed at `cf420c5`.
- Verified: 94 PHP checks and lint, local mock order through delivery, screenshots and production browser checks of the English default, Russian translation, title sizing and promo in desktop and phone viewports.
- Stopped at: live and verified.
- Next: any agent starts task 6, then task 7.
- Owner needs to: no action for this release.

## 2026-11-28 17:55 UTC — Codex — permanent promotion slot and responsive Riff Killer campaign
- Did: placed a reusable promotion above the header. Used the supplied Figma layers for desktop and tablet, with translatable offer text and the feature list beneath the AC/DC logo on mobile. Linked the offer to Riff Killer billing. The campaign is visible in the same Pacific-time window as the $63 yearly price.
- Branch / commits: PR #112 (`955c000`) deployed at `d8703f0`, and mobile feature-list PR #113 (`951c5c6`) deployed at `762b64e`.
- Verified: 94 PHP checks and lint, local mobile mock checkout to delivery, looked at screenshots. Verified top placement, carousel-independent layout, dates and CTA at 1320, 900, 390 and 320 px on production. The Riff Killer billing options reported $63 for the yearly sale.
- Stopped at: live and verified.
- Next: to rotate the promotion, replace the campaign content and date attributes together. Any agent may start task 6.
- Owner needs to: no action for this release.

## 2026-11-28 15:45 UTC — Codex — refined carousel and custom form alignment
- Did: centered matching carousel arrows, aligned custom riff inputs, softened the selected card fill and dimmed other covers.
- Branch / commits: `codex/riffcheck-control-alignment` at `f7dd57e`, PR #111 merged and deployed at `da415e1`.
- Verified: 94 PHP checks, PHP lint, mobile order through mock payment and delivery, mobile and desktop screenshots and live browser alignment.
- Stopped at: live and verified.
- Next: any agent starts task 6, then task 7.
- Owner needs to: no action for this release.

## 2026-11-28 15:26 UTC — Codex — one-minute customer video limit
- Did: set the customer upload limit to 60 seconds and exposed it to the browser via config. Updated EN/RU order and FAQ copy, legal terms, replacement messages and the product spec. The FAQ recommends 15–45 seconds and one or two takes of the riff. Existing uploads and the owner response limit were preserved.
- Branch / commits: `codex/riffcheck-one-minute-video` at `ea68a29`, PR #110 merged and deployed at `c31dfa3` (run `46159721125`).
- Verified: 94 PHP checks and lint, including 60 seconds accepted, 61 seconds rejected and a longer owner response accepted. Mobile browser rejected the 61-second fixture and completed a standard mock order with a shorter file. Live config reports 60 seconds, and checked EN/RU FAQ and customer upload hints.
- Stopped at: live and verified.
- Next: any agent starts task 6, then task 7.
- Owner needs to: no action for this release.

## 2026-11-28 15:26 UTC — Codex — deployed catalog scrolling and landing readability
- Did: removed the horizontal scrollbar and added carousel arrows. The document now owns vertical scrolling, with band tabs pinned inside the catalog and sticky Continue. Kept the native page scrollbar and removed the separate catalog indicator after owner feedback. Removed decorative outlines and used typography and spacing to separate FAQ questions and answers, technique tags and scope notes. Updated the landing and legal support address to lostvoxmusic@gmail.com.
- Branch / commits: `codex/riffcheck-landing-reading` at `7ec1f00`, PR #108 deployed at `9c37133` (run `46158993169`). Follow-up `codex/riffcheck-typography` at `4030cb7`, PR #109 deployed at `e897293` (run `46159369015`).
- Verified: 92 PHP checks and lint. Mobile mock order and delivery passed; browser teardown used a timeout in the local runner. Inspected phone-size screenshots, and verified a touch gesture started outside the catalog on an emulated iPhone, desktop wheel scrolling, carousel, sticky release, native scrollbar, borderless FAQ and contact on the live site. Public config still shows $29 and 220 riffs.
- Stopped at: live and verified.
- Next: any agent starts task 6, then task 7.
- Owner needs to: no action for this release.

## 2026-11-28 14:59 UTC — Codex — deployed riff levels and picker refinements
- Did: rated the 220 catalog passages on three levels using recording tempo, rhythmic precision and technique. Seed v4 fills missing ratings for matching passages. Replaced the selection outline with a filled label, tinted both scrollbars, switched the callouts to plain display-font numerals and faded the waveform. Incorporated the latest main with the $5 checkout from PR #104 and resolved its asset-version conflict.
- Branch / commits: `codex/riffcheck-picker-refinement` at `de26899`, PR #107 merged and deployed at `84e9dd5` (run `46157300030`).
- Verified: 92 PHP checks, lint, iPhone 13 e2e through standard mock checkout and delivery, inspected mobile screenshots. Live browser showed 220 rated riffs, Russian labels, the borderless filter, tinted scrollbar and dimmed waveform. Live page still includes the $5 checkout button and the standard price remains $29.
- Stopped at: live and verified. No real charge was attempted.
- Next: any agent starts task 6, then task 7.
- Owner needs to: no action for this release.

## 2026-11-28 14:25 UTC — ChatGPT — $5 checkout, tab outline, payment incident handoff
- Did: owner created a separate link-only Lava.top USD $5 product (product `5223b28c-cb29-452e-abbc-23f8e4207aed`, offer `8136fb3b-c694-41b6-94e2-6e24328c0be3`); products API confirmed USD 5 after currency correction. PR #104 adds a second catalog checkout button beside $29, tariff parameter, server-side 500-cent amount and matching Lava offer. Custom orders unchanged by intent. JS cache v7. Existing standard product/offer: `e23c51de-13aa-4eb8-8215-f0a114b155a7` / `9ad527e2-f9f8-45fa-bbd7-ec3e5ef78206`.
- Branch / commits: [PR #104](https://github.com/mike-sabadash/riffkiller-site/pull/104), `codex/riffcheck-five-dollar-checkout` head `70d0c9ad774a7b9b896da92e2f8498577dcd8d90`, squash main `636fc33562e4ff762edbfe1701c998cd7828dd37`. Deploy run `46153570237` check and deploy jobs succeeded. Files: src/payments.php, public/api/order.php, public/index.html, public/js/rc.js (under riffcheck/).
- [PR #105](https://github.com/mike-sabadash/riffkiller-site/pull/105), `codex/riffcheck-tab-no-outline`: `3db321f2a5f197088e761990ebb1d1631dd819b3`, `e93092902e4ca55b02613741b32fa90f2c933feb`. Removes active segmented-tab inset outline only, retains fill and geometry; CSS cache v10. Not merged/deployed at last check; CI run `46153178678` failed at npm run test:e2e. Investigate logs and rebase against current main without reverting #104.
- Verified: #104 CI succeeded and production deploy succeeded, but real card checkout failed. No successful live payment verified. Owner reported both buttons show Card payment is temporarily unavailable. Server /var/lib/riffcheck/logs/app-2026-11.log records lava_invoice_failed HTTP 400 for RC-000103 at 14:16:50 and 14:20:39 UTC. DB read confirmed catalog order amount_cents=500; standard offer lookup returned expected ID. Direct diagnostic POST /api/v3/invoice with $5 offer and owner email returned HTTP 400, error "Incorrect email to purchase". This proves rejection of that diagnostic email, not necessarily the actual order email; seller self-purchase restriction is a hypothesis, not confirmed. No funds charged. Do not circumvent merchant verification rules.
- Stopped at: live #104 has unresolved payment incident. Known implementation flaw: discount amount persists on order; subsequent standard selection may still use $5, especially after failed checkout. Tariff changes are DRAFT-only, checkout transitions may lock selection; concurrent requests may race. Summary may still show $29. Offer ID hardcoded. Do not assume both prices work from green CI.
- Next (priority): inspect actual schema/order lifecycle and actual buyer email privately; inspect Lava error response safely (no PII/secrets in logs). Fix server-side tariff selection, retries, atomic state transitions, existing invoice consistency and displayed amount; keep standard and discount offers separate and preserve verified-payment-only PAID invariant. Add targeted PHP and browser tests for both prices, failed/retried checkout, concurrent selection and custom orders; verify fresh real hosted checkout with legitimate buyer under Lava rules, without charging unless authorized. Consider rollback/disable discount if standard checkout cannot be restored safely. Diagnose #105 E2E failure separately. Owner enabled repository Allow auto-merge; attempts on #104/#105 rejected clean/unstable state respectively; per-PR auto-merge not active. Main auto-deploy already works.
- Owner needs to: no further action to read this handoff; coordinate any actual paid test with Lava's authorized process.
- _Copied into main on 2026-11-30 by Claude from unmerged PR #106 (`codex/riffcheck-104-105-handoff`, ChatGPT), unchanged._

## 2026-11-28 13:04 UTC — Codex — expanded live riff catalog
- Did: added 166 classic-rock riff choices to the existing categories and advanced the insert-only seed to v3. Checked the Lava.top dashboard and official pricing documentation. The one-time USD product and dynamic USD API amount have a $5 minimum. No additional offer for merchant review or checkout change was made.
- Branch / commits: `codex/riffcheck-catalog-expansion` at `56eb9a8`, PR #103 merged and deployed at `4db1c6b` (run `46147579177`).
- Verified: 88 PHP tests, both changed PHP files linted, iPhone 13 e2e passed through mock checkout and delivery, inspected mobile screenshot. Live config shows ten artists with 20 entries each plus 20 More classics. Compared original riff IDs and entries, $29 price, payment methods and live payment mode before and after.
- Stopped at: the expanded catalog is live.
- Next: any agent starts task 6. For Lava.top verification or a real payment integration test, use the process authorized by Lava.top.
- Owner needs to: no action for the catalog.

## 2026-11-28 12:42 UTC — Codex — deployed illustrated band filters and hero refinements
- Did: published illustrated band filters, placed the selected border above the artwork, reduced the hero title (especially in Russian), matched Riff Killer button styling, and used lime on the hero slot counter. Recorded the owner's standing request to deploy after checks pass.
- Branch / commits: `codex/riffcheck-band-cards` (`b5b83c4`, PR #100), `codex/riffcheck-band-outline` (`e2e0c96`, PR #101), `codex/riffcheck-hero-refinement` (`c64eb75`, PR #102). All merged. Final release `fe69421`, Deploy RiffKiller run `46145862342`.
- Verified: 87 PHP checks passed, changed PHP files linted, iPhone 13 e2e passed from band selection and test payment through delivery. On production checked EN/RU on desktop and phone, CSS v9, CTA size and corners, lime slot counter, image loading, filter selection, outline overlay and real $29 config. Inspected screenshots.
- Stopped at: release live and verified.
- Next: any agent starts task 6 in STATE.md, then task 7.
- Owner needs to: no action for this release.

## 2026-11-28 12:28 UTC — Codex — illustrated band filters
- Did: replaced the text pills on the first order step with scrollable band cards. Used six Riff Killer covers and a Riff Check guitar still for groups without a cover.
- Branch / commits: `codex/riffcheck-band-cards` at `b5b83c4`, [PR #100](https://github.com/mike-sabadash/riffkiller-site/pull/100). Awaiting merge and deployment.
- Verified: 87 PHP checks passed, changed PHP files linted, iPhone 13 e2e passed with group selection, mock checkout and delivery. Inspected phone screenshots.
- Stopped at: PR open, production untouched.
- Next: owner approves deployment, then agent merges and verifies the live band cards and filter. Backups remain the first unclaimed task.
- Owner needs to: say when to publish the cards.

## 2026-11-28 12:30 UTC — Claude — handoff setup
- Did: created `riffcheck/context/` (README protocol, STATE, DEVLOG, CODEX_PROMPT); AGENTS.md/CLAUDE.md now start from it.
- Branch / commits: `claude/riffcheck-context` → merged to main.
- Verified: docs only.
- Stopped at: clean stop, nothing half-done.
- Next: any agent — task 6 in STATE.md (nightly backup of `/var/lib/riffcheck`), then task 7 (re-upload after payment).
- Owner needs to: tasks 1–5 in STATE.md.

## 2026-11-28 12:10 UTC — Claude — admin 403 fix, live verification
- Did: Nginx `index index.html index.php` (was 403 on `/admin/`); deploy now checks the admin login page.
- Branch / commits: `claude/riffcheck-mvp` → main `6f72de9`, deployed.
- Verified on prod: order RC-000101 → real lava.top checkout URL ($29), USDT page (29.19), admin login, lava diagnostics
  (offer found, HTTP 200), test order cancelled, slots back to 5.
- Next: owner tasks; agents — backups.

## 2026-11-28 11:40 UTC — Claude — classic rock catalog, hero images, fonts, lava lookup
- Did: catalog 54 riffs grouped by band (owner: "not only my reels, top classic hard rock, no metal, group by band");
  hero photo + 4 frames per owner's reference; Unbounded + Inter (Cyrillic); lava hidden product lookup with `feedVisibility=ALL`.
- Branch / commits: `claude/riffcheck-mvp` → main `07c2aab`, `aebb1a9`, deployed.
- Verified: 87 tests, e2e (iPhone, RU), live `/api/config.php` → 54 riffs, methods lava + usdt.

## 2026-11-28 11:00 UTC — Claude — MVP live
- Did: full app in `riffcheck/` replacing Codex's static demo (`riff-check/`, PR #97–#99); install + host scripts; CI step.
- Branch / commits: `claude/riffcheck-mvp` → main `1428fa5`, deployed.
- Verified: 76 tests, e2e, 176 RiffKiller tests; deploy log health: db, ffmpeg, ffprobe, admin password, email = yes; telegram = no.

## 2026-11-26 — Claude — spec, payments decision, lava.top product
- Owner sent the spec (`docs/PRODUCT.md`), created `riffcheck/` in riffkiller-site, asked for a finished, deployed version.
- Payments: lava.top (cards, USD) + USDT; a "card number" can't accept site payments. lava.top product $29 created in the owner's account (owner logged in, asked Claude to create it).
- Owner allowed reusing RiffKiller's server keys (lava.top, Resend).

## before 2026-11-28 10:32 UTC — Codex — static demo + HTTPS host (PRs #97–#99)
- Static landing at `riff-check/`, Let's Encrypt + Nginx host `scripts/provision-riffcheck-host.sh`, pinned FFmpeg in CI.
- Superseded by the app on 2026-11-28; host provisioning kept and extended for PHP.
