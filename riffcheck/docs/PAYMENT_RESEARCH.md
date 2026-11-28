# Payments — what is used and why

Owner context: lives in Russia, works as self-employed, audience mostly in the US paying by card. Stripe and PayPal are
not assumed available (spec §15). No KYC workarounds.

| Option | Status | Notes |
|---|---|---|
| **lava.top** (cards, USD, hosted checkout) | **Used** | Owner's account already verified and used by RiffKiller for USD subscriptions. One-time product $29 created 26.11 (fee 8%, owner receives $26.68). Refunds from the lava.top dashboard. API: `POST /api/v3/invoice`, `GET /api/v2/invoices/{id}`, `GET /api/v2/products`. One webhook URL per account (RiffKiller's), so Riff Check polls invoice status. |
| **USDT TRC-20 to own wallet** | **Used** | Owner's wallet, already used by RiffKiller. No fees besides network. Few US guitarists pay in crypto — secondary method. |
| Card number for transfers | Rejected | A card can't accept payments from a website without an acquirer; publishing a card for transfers breaks bank rules. |
| Stripe / PayPal | Not available to the owner as-is | Would need a non-Russian entity and bank account. Revisit only with a legal setup. |
| Robokassa / YooKassa | Code exists in RiffKiller, no keys | RUB-oriented; useful for Russian-speaking customers later. |
| Paddle / Lemon Squeezy (merchant of record) | Not checked | Need onboarding as a seller; check eligibility before spending time. |

Open: confirm with the owner whether lava.top payouts and tax reporting cover this product like RiffKiller.
