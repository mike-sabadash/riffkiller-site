# Business rules (as implemented)

Source: `PRODUCT.md` (the owner's spec, 26.11.2026). Where the code decides something, the file is named.

## Offer
- One product: one riff, one customer video ≤ 1 min, one personal video response. Price **$49** since 01.12.2026, was $29 (setting `price_cents`).
- One price for catalog orders: **$49** from settings, set by the server at checkout (the $5 test price of PR #104 was removed on 30.11 by the owner's decision). Custom orders: the price the owner sets when accepting.
- Delivery: within **3 business days** after payment is confirmed and a reviewable video exists (`turnaround_business_days`).
  Due date = paid_at + 3 business days (Mon–Fri), `rc_add_business_days()`.
- Not included: whole songs, tabs/transcriptions, calls, open chat, follow-up reviews. Shown on the landing and in Terms.
- No guarantees of progress in N days anywhere in the copy.

## Capacity (`rc_capacity()`)
- Real limit: **5 orders per week** (setting `weekly_capacity`), week = Monday 00:00 UTC.
- Counted: orders paid this week + checkouts started in the last 30 min (card) / 75 min (USDT) — a short reservation so two
  people can't pay for the last slot.
- Custom requests waiting for a decision do not take a slot. An accepted custom order is never refused at checkout.
- Full or paused → no checkout; landing shows the next opening date and a waitlist email form. Pause also stops custom requests.

## Orders
- No account. Identity = email + secret order link (48 hex chars).
- Catalog riffs only from `riffs` with `is_available = 1`. Seeded with the riffs Mike plays for RiffKiller — **Mike to confirm the list and add links to his videos in the admin.**
- Custom riff: request first (artist, song, part, reference link, timecode, video, problem). No payment until the owner
  accepts at the standard price, sets a custom price ($1–$1000), asks a question, or declines.
  Internal rule (admin hint only): more than ~10 min of study → not at the standard price.
- Problem text ≤ 500 characters, plain words.
- Consent before upload: own video / understands the format / Terms + Privacy. Publishing permission is separate and optional (default private).

## Video (`rc_probe_video()`)
- MP4, MOV, WebM; ≤ 200 MB; ≤ 1:00; must have a video track and sound; decodable at start, middle and end.
- Checked on the server by content (ffprobe/ffmpeg), not by name or browser type. Chunked, resumable upload.
- Before payment the customer may replace the video; after payment only when the owner asks (NEEDS_CLARIFICATION).

## Payments (`src/payments.php`)
- Card: lava.top hosted checkout, one-time product "Riff Check — personal guitar feedback", $49 since 01.12.2026 (fee 8% → $45.08).
  lava.top's amount must equal our price or checkout is refused.
- USDT TRC-20 to `TEunwGUHGjVZJ47eZznSh3EbRPn1q1Ra4p` (shared with RiffKiller): unique amount 29.01–29.99, 60 min window
  + 15 min grace, matched by exact amount on confirmed transfers; one transaction pays one order.
  Base prices 9, 20, 90 are refused for USDT (RiffKiller's prices on the same wallet).
- Owner can record an unmatched payment by hand (admin → "Mark as paid"), which goes through the same handler.

## Retention
- Customer video and response: 12 months after delivery or after the order is closed; unfinished drafts: 30 days (`cli.php cleanup`, daily).
- Deletion on request: admin → order → "Delete videos".

## Notifications
- Owner is also told once per order when the customer opens the payment page ("CHECKOUT STARTED"), so unpaid orders can be followed up.
- Owner: Telegram (when `RC_TELEGRAM_BOT_TOKEN` + `RC_TELEGRAM_CHAT_ID` are set) and/or email (`RC_OWNER_EMAIL`); otherwise listed in admin → Messages.
  No public video links in notifications — only the admin link.
- Customer emails in the customer's language (EN/RU): confirmed, custom received/accepted/question/declined, clarification, delivered.
- Every message has a dedupe key: a repeated webhook never sends twice.

## Leads (30.11.2026, owner)
- Every order form stores name + email at creation (before payment); kept after the 30-day video cleanup, deleted on request.
- Admin → Leads: all / did not pay / paid / agreed to offers, CSV export.
- Optional unticked box "email me practice tips and occasional offers" → `customers.marketing_opt_in_at`. Offers go **only** to opted-in people, each with an unsubscribe. Order-related messages (support) may go to anyone about their own order.
- One automatic payment reminder 24 h after an unpaid checkout (up to 7 days; only checkouts from 30.11.2026 on). Older/any unpaid order: "Send payment reminder" button on the order page.
- Owner Telegram/email alerts show `Name <email>`.

## Owner report by email (30.11.2026, owner)
- `cli.php report` from cron at 06:00 UTC (09:00 MSK) to `RC_REPORT_EMAIL` (deploy file `deploy/report-email`).
- Weekdays: sent only if something happened in 24 h or waits for the owner. Mondays: always, 7-day summary.
- Content (Russian): to do (reviews with due dates, custom requests), money and weekly slots, new leads with emails and opt-in, unpaid in 30 days with reminder status, funnel. First report is sent right after the first deploy with the address.

## Pay now, video later (30.11.2026, owner)
- Catalog orders only: "No video yet? Pay now and upload it within 7 days" under the upload box (consents still required). Custom requests still need the video first.
- Paid without video: production stays NOT_STARTED, `due_at` empty; the order page shows an uploader; the confirmation email (`confirmed_novideo`) asks for the video.
- When the video is valid: `due_at` = now + turnaround business days, order goes to READY_FOR_REVIEW, owner gets "VIDEO ARRIVED".
- Upload reminders by email on day 2 and day 5 after payment (cron `payments-check`, once each). After 7 days nothing automatic: the owner decides (write or refund); the email report lists these orders under "Нужно сделать".
- The paid order takes its weekly slot at payment.
