# Riff Check — devlog

Newest on top. Every agent adds one entry per session (format in `context/README.md`). Never delete entries.

## 2026-11-28 14:25 UTC — ChatGPT — $5 checkout, tab outline, payment incident handoff
- Did: owner created a separate link-only Lava.top USD $5 product (product `5223b28c-cb29-452e-abbc-23f8e4207aed`, offer `8136fb3b-c694-41b6-94e2-6e24328c0be3`); products API confirmed USD 5 after currency correction. PR #104 adds a second catalog checkout button beside $29, tariff parameter, server-side 500-cent amount and matching Lava offer. Custom orders unchanged by intent. JS cache v7. Existing standard product/offer: `e23c51de-13aa-4eb8-8215-f0a114b155a7` / `9ad527e2-f9f8-45fa-bbd7-ec3e5ef78206`.
- Branch / commits: [PR #104](https://github.com/mike-sabadash/riffkiller-site/pull/104), `codex/riffcheck-five-dollar-checkout` head `70d0c9ad774a7b9b896da92e2f8498577dcd8d90`, squash main `636fc33562e4ff762edbfe1701c998cd7828dd37`. Deploy run `46153570237` check and deploy jobs succeeded. Files: src/payments.php, public/api/order.php, public/index.html, public/js/rc.js (under riffcheck/).
- [PR #105](https://github.com/mike-sabadash/riffkiller-site/pull/105), `codex/riffcheck-tab-no-outline`: `3db321f2a5f197088e761990ebb1d1631dd819b3`, `e93092902e4ca55b02613741b32fa90f2c933feb`. Removes active segmented-tab inset outline only, retains fill and geometry; CSS cache v10. Not merged/deployed at last check; CI run `46153178678` failed at npm run test:e2e. Investigate logs and rebase against current main without reverting #104.
- Verified: #104 CI succeeded and production deploy succeeded, but real card checkout failed. No successful live payment verified. Owner reported both buttons show Card payment is temporarily unavailable. Server /var/lib/riffcheck/logs/app-2026-11.log records lava_invoice_failed HTTP 400 for RC-000103 at 14:16:50 and 14:20:39 UTC. DB read confirmed catalog order amount_cents=500; standard offer lookup returned expected ID. Direct diagnostic POST /api/v3/invoice with $5 offer and owner email returned HTTP 400, error "Incorrect email to purchase". This proves rejection of that diagnostic email, not necessarily the actual order email; seller self-purchase restriction is a hypothesis, not confirmed. No funds charged. Do not circumvent merchant verification rules.
- Stopped at: live #104 has unresolved payment incident. Known implementation flaw: discount amount persists on order; subsequent standard selection may still use $5, especially after failed checkout. Tariff changes are DRAFT-only, checkout transitions may lock selection; concurrent requests may race. Summary may still show $29. Offer ID hardcoded. Do not assume both prices work from green CI.
- Next (priority): inspect actual schema/order lifecycle and actual buyer email privately; inspect Lava error response safely (no PII/secrets in logs). Fix server-side tariff selection, retries, atomic state transitions, existing invoice consistency and displayed amount; keep standard and discount offers separate and preserve verified-payment-only PAID invariant. Add targeted PHP and browser tests for both prices, failed/retried checkout, concurrent selection and custom orders; verify fresh real hosted checkout with legitimate buyer under Lava rules, without charging unless authorized. Consider rollback/disable discount if standard checkout cannot be restored safely. Diagnose #105 E2E failure separately. Owner enabled repository Allow auto-merge; attempts on #104/#105 rejected clean/unstable state respectively; per-PR auto-merge not active. Main auto-deploy already works.
- Owner needs to: no further action to read this handoff; coordinate any actual paid test with Lava's authorized process.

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
