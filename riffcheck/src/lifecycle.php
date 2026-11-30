<?php
declare(strict_types=1);

/*
 * Three independent status fields (docs/ORDER_LIFECYCLE.md). Every change goes through rc_transition(),
 * which refuses transitions that are not listed here and writes an order event.
 */

const RC_COMMERCIAL = [
    'DRAFT' => ['AWAITING_PAYMENT', 'AWAITING_APPROVAL', 'CANCELLED'],
    'AWAITING_APPROVAL' => ['AWAITING_PAYMENT', 'DECLINED', 'CANCELLED'],
    'AWAITING_PAYMENT' => ['PAID', 'CANCELLED'],
    'PAID' => ['REFUNDED'],
    'REFUNDED' => [],
    'CANCELLED' => [],
    'DECLINED' => [],
];

const RC_UPLOAD = [
    'PENDING' => ['UPLOADING'],
    'UPLOADING' => ['UPLOADED', 'UPLOADING', 'INVALID'],
    'UPLOADED' => ['VALIDATING'],
    'VALIDATING' => ['VALID', 'INVALID'],
    'VALID' => ['UPLOADING'],      // replacing the file (only before payment, see rc_can_replace_video)
    'INVALID' => ['UPLOADING'],
];

const RC_PRODUCTION = [
    'NOT_STARTED' => ['READY_FOR_REVIEW'],
    'READY_FOR_REVIEW' => ['IN_REVIEW', 'NEEDS_CLARIFICATION', 'FAILED'],
    'IN_REVIEW' => ['NEEDS_CLARIFICATION', 'RECORDING', 'PROCESSING', 'QUALITY_CHECK', 'READY_FOR_DELIVERY', 'FAILED'],
    'NEEDS_CLARIFICATION' => ['IN_REVIEW', 'READY_FOR_REVIEW', 'FAILED'],
    'RECORDING' => ['PROCESSING', 'DUBBING', 'QUALITY_CHECK', 'READY_FOR_DELIVERY', 'IN_REVIEW', 'FAILED'],
    'PROCESSING' => ['DUBBING', 'QUALITY_CHECK', 'READY_FOR_DELIVERY', 'RECORDING', 'FAILED'],
    'DUBBING' => ['QUALITY_CHECK', 'READY_FOR_DELIVERY', 'PROCESSING', 'FAILED'],
    'QUALITY_CHECK' => ['READY_FOR_DELIVERY', 'RECORDING', 'PROCESSING', 'DUBBING', 'FAILED'],
    'READY_FOR_DELIVERY' => ['DELIVERED', 'QUALITY_CHECK', 'FAILED'],
    'DELIVERED' => [],
    'FAILED' => ['IN_REVIEW', 'READY_FOR_REVIEW'],
];

const RC_STATUS_FIELDS = [
    'commercial_status' => RC_COMMERCIAL,
    'upload_status' => RC_UPLOAD,
    'production_status' => RC_PRODUCTION,
];

class RcTransitionError extends RuntimeException {}

function rc_can_transition(string $field, string $from, string $to): bool
{
    $map = RC_STATUS_FIELDS[$field] ?? null;
    return $map !== null && in_array($to, $map[$from] ?? [], true);
}

/**
 * Moves one status field. Production work never starts for an unpaid order.
 * Returns the reloaded order.
 */
function rc_transition(int $orderId, string $field, string $to, string $actor = 'system', array $meta = []): array
{
    return rc_tx(function () use ($orderId, $field, $to, $actor, $meta) {
        $o = rc_one('SELECT * FROM orders WHERE id = ?', [$orderId]);
        if (!$o) throw new RcTransitionError('Order not found');
        $from = $o[$field];
        if ($from === $to && $field === 'upload_status' && $to === 'UPLOADING') return $o;
        if (!rc_can_transition($field, $from, $to)) {
            throw new RcTransitionError("Transition $field $from → $to is not allowed");
        }
        if ($field === 'production_status' && $o['commercial_status'] !== 'PAID') {
            throw new RcTransitionError('Production cannot start before payment');
        }
        if ($field === 'production_status' && $to === 'READY_FOR_REVIEW' && $o['upload_status'] !== 'VALID') {
            throw new RcTransitionError('The customer video is not valid yet');
        }
        rc_exec("UPDATE orders SET $field = ?, updated_at = ? WHERE id = ?", [$to, rc_now(), $orderId]);
        rc_event($orderId, 'status', ['field' => $field, 'from' => $from, 'to' => $to, 'by' => $actor] + $meta);
        return rc_one('SELECT * FROM orders WHERE id = ?', [$orderId]);
    });
}

function rc_event(int $orderId, string $type, array $meta = []): void
{
    rc_exec('INSERT INTO order_events(order_id, event_type, metadata, created_at) VALUES (?,?,?,?)',
        [$orderId, $type, json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), rc_now()]);
}

/** When a paid order has a valid video, it enters the owner's queue. */
function rc_maybe_ready_for_review(int $orderId): void
{
    $o = rc_one('SELECT commercial_status, upload_status, production_status FROM orders WHERE id = ?', [$orderId]);
    if ($o && $o['commercial_status'] === 'PAID' && $o['upload_status'] === 'VALID' && $o['production_status'] === 'NOT_STARTED') {
        rc_transition($orderId, 'production_status', 'READY_FOR_REVIEW');
    }
}

function rc_can_replace_video(array $o): bool
{
    // Before payment the customer may swap the file freely. After payment only if the owner asked
    // for a new video (NEEDS_CLARIFICATION) or the file was rejected.
    if (in_array($o['commercial_status'], ['DRAFT', 'AWAITING_APPROVAL', 'AWAITING_PAYMENT'], true)) return true;
    if ($o['commercial_status'] === 'PAID') {
        // INVALID or never uploaded (paid before the video) → the customer uploads now.
        return $o['upload_status'] !== 'VALID' || $o['production_status'] === 'NEEDS_CLARIFICATION';
    }
    return false;
}
