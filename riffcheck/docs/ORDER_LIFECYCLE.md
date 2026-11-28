# Order lifecycle

Three independent fields; all changes through `rc_transition()` (`src/lifecycle.php`), which refuses anything not listed
and writes `order_events`.

## commercial_status
```
DRAFT ──submit (catalog)──▶ AWAITING_PAYMENT ──verified payment──▶ PAID ──▶ REFUNDED
  │                              │  ▲                                  
  └──submit (custom)──▶ AWAITING_APPROVAL ──accept / custom price──┘  
                                 ├──▶ DECLINED
DRAFT / AWAITING_* ──▶ CANCELLED
```

## upload_status
`PENDING → UPLOADING → UPLOADED → VALIDATING → VALID | INVALID`; `VALID/INVALID → UPLOADING` (replacement, see `rc_can_replace_video`).

## production_status
```
NOT_STARTED → READY_FOR_REVIEW → IN_REVIEW → RECORDING → PROCESSING → DUBBING → QUALITY_CHECK → READY_FOR_DELIVERY → DELIVERED
                      ↕ NEEDS_CLARIFICATION (owner asks; customer answers or sends a new video → READY_FOR_REVIEW)
any active step → FAILED → IN_REVIEW
```
Manual MVP shortcuts: IN_REVIEW/RECORDING may go straight to QUALITY_CHECK or READY_FOR_DELIVERY.

## Guards
- Production cannot leave NOT_STARTED unless commercial = PAID; READY_FOR_REVIEW also needs upload = VALID.
- An order enters the owner's queue automatically when it is PAID and the video is VALID (`rc_maybe_ready_for_review`).
- Delivery needs a VALID response video; then the customer gets the "ready" email and the video on the order page.
- If automation fails, nothing is lost: the order stays in its state and is visible in the admin "To do" list.
