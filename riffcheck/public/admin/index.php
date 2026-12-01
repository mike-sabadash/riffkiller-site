<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
rc_security_headers();
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

// Riff Check admin: one file, server-rendered. Everything behind the password; every POST checks CSRF.

$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$p = (string)($_GET['p'] ?? 'orders');
$flash = '';

if ($p === 'logout') { rc_session_start(); $_SESSION = []; session_destroy(); header('Location: /admin/'); exit; }

if (!rc_admin_logged_in()) {
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        rc_rate_limit('admin_login', 10, 900);
        if (rc_admin_login((string)($_POST['password'] ?? ''))) { header('Location: /admin/' . (isset($_GET['next']) ? '?' . preg_replace('/[^a-z0-9=&_]/i', '', (string)$_GET['next']) : '')); exit; }
        $err = rc_admin_password_hash() === '' ? 'Admin password is not set on the server.' : 'Wrong password.';
    }
    admin_head('Sign in');
    echo '<main class="adm-login"><h1>Riff Check admin</h1>' . ($err ? '<p class="notice notice--err">' . $h($err) . '</p>' : '')
        . '<form method="post"><div class="field"><label for="pw">Password</label><input id="pw" type="password" name="password" autocomplete="current-password" autofocus required></div><button class="btn btn--block">Sign in</button></form></main></body></html>';
    exit;
}

// ---- POST actions ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!rc_csrf_ok($_POST['csrf'] ?? null)) { http_response_code(400); exit('Session expired. Go back and reload.'); }
    $a = (string)($_POST['a'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    try {
        switch ($a) {
            case 'transition':
                rc_transition($id, 'production_status', (string)$_POST['to'], 'owner');
                if ($_POST['to'] === 'NEEDS_CLARIFICATION') {
                    rc_exec('UPDATE orders SET owner_message = ? WHERE id = ?', [rc_clean_text($_POST['message'] ?? '', 1000), $id]);
                    rc_notify_customer($id, 'clarification', ['nonce' => (string)time()]);
                }
                $flash = 'Status updated.';
                break;
            case 'save_review':
                $diag = ['checks' => array_values(array_intersect((array)($_POST['checks'] ?? []), RC_DIAG_ITEMS)), 'main' => rc_clean_text($_POST['main'] ?? '', 300)];
                rc_exec('UPDATE orders SET internal_notes = ?, diagnosis = ?, response_message = ?, edit_status = ?, translation_status = ?, updated_at = ? WHERE id = ?', [
                    rc_clean_text($_POST['notes'] ?? '', 5000), json_encode($diag, JSON_UNESCAPED_UNICODE),
                    rc_clean_text($_POST['response_message'] ?? '', 1500),
                    in_array($_POST['edit_status'] ?? '', ['', 'todo', 'in_progress', 'done'], true) ? $_POST['edit_status'] : '',
                    in_array($_POST['translation_status'] ?? '', ['', 'todo', 'in_progress', 'done', 'not_needed'], true) ? $_POST['translation_status'] : '',
                    rc_now(), $id]);
                $flash = 'Saved.';
                break;
            case 'custom':
                rc_custom_decision($id, (string)$_POST['decision'], ['price' => $_POST['price'] ?? '', 'message' => $_POST['message'] ?? '']);
                $flash = 'Decision sent to the customer.';
                break;
            case 'mark_paid':
                $r = rc_mark_paid_manually($id, (string)($_POST['note'] ?? ''));
                $flash = 'Payment recorded (' . $r . ').';
                break;
            case 'refund_record':
                $o = rc_one('SELECT * FROM orders WHERE id = ?', [$id]);
                if ($o && $o['commercial_status'] === 'PAID') { rc_transition($id, 'commercial_status', 'REFUNDED', 'owner', ['note' => rc_clean_text($_POST['note'] ?? '', 200)]); $flash = 'Marked as refunded. Make the actual refund in the payment provider or wallet.'; }
                break;
            case 'remind':
                rc_send_payment_reminder($id, 'owner');
                $flash = 'Payment reminder sent.';
                break;
            case 'cancel':
                rc_transition($id, 'commercial_status', 'CANCELLED', 'owner');
                $flash = 'Order cancelled.';
                break;
            case 'deliver':
                admin_deliver($id);
                $flash = 'Delivered. The customer got an email with the link.';
                break;
            case 'delete_media':
                $n = rc_delete_order_media($id);
                $flash = "Deleted $n file(s).";
                break;
            case 'settings':
                rc_set_setting('price_cents', (string)max(100, (int)round(((float)$_POST['price']) * 100)));
                rc_set_setting('weekly_capacity', (string)max(0, min(100, (int)$_POST['capacity'])));
                rc_set_setting('accepting_orders', !empty($_POST['accepting']) ? '1' : '0');
                rc_set_setting('turnaround_business_days', (string)max(1, min(30, (int)$_POST['days'])));
                $flash = 'Settings saved.';
                break;
            case 'password':
                $pw = (string)($_POST['new'] ?? '');
                if (strlen($pw) < 10) throw new RcInputError('Use at least 10 characters.');
                if (!password_verify((string)($_POST['current'] ?? ''), rc_admin_password_hash())) throw new RcInputError('Current password is wrong.');
                rc_set_setting('admin_password_hash', password_hash($pw, PASSWORD_DEFAULT));
                $flash = 'Password changed.';
                break;
            case 'riff_save':
                $rid = (int)($_POST['rid'] ?? 0);
                $f = [rc_clean_text($_POST['artist'] ?? '', 80), rc_clean_text($_POST['title'] ?? '', 120), rc_clean_text($_POST['section'] ?? '', 160),
                    rc_clean_url($_POST['reference_url'] ?? ''), rc_clean_text($_POST['difficulty'] ?? '', 20), !empty($_POST['available']) ? 1 : 0, (int)($_POST['sort'] ?? 100)];
                if ($f[0] === '' || $f[1] === '') throw new RcInputError('Artist and song are required.');
                if ($rid) rc_exec('UPDATE riffs SET artist=?, title=?, section=?, reference_url=?, difficulty=?, is_available=?, sort=?, updated_at=? WHERE id=?', array_merge($f, [rc_now(), $rid]));
                else rc_exec('INSERT INTO riffs(slug, artist, title, section, reference_url, difficulty, is_available, sort, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
                    array_merge([trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($f[0] . ' ' . $f[1])), '-') . '-' . substr(bin2hex(random_bytes(2)), 0, 4)], $f, [rc_now(), rc_now()]));
                $flash = 'Riff saved.';
                break;
        }
    } catch (RcInputError | RcTransitionError $e) {
        $flash = 'Error: ' . $e->getMessage();
    }
    $back = $_POST['back'] ?? '/admin/';
    $_SESSION['rc_flash'] = $flash;
    header('Location: ' . (str_starts_with((string)$back, '/admin/') ? $back : '/admin/'), true, 303);
    exit;
}
$flash = $_SESSION['rc_flash'] ?? '';
unset($_SESSION['rc_flash']);

const RC_DIAG_ITEMS = ['Timing / rushing', 'Groove / feel', 'Palm muting', 'String noise / muting', 'Accents / attack', 'Bends', 'Vibrato',
    'Picking hand', 'Fretting hand / fingering', 'Tension', 'Articulation', 'Transition / one phrase', 'Tone / settings'];

function admin_deliver(int $id): void
{
    $o = rc_one('SELECT * FROM orders WHERE id = ?', [$id]);
    $resp = rc_current_asset($id, 'response_video');
    if (!$o || $o['commercial_status'] !== 'PAID') throw new RcInputError('Only paid orders can be delivered.');
    if (!$resp || $resp['validation_status'] !== 'VALID') throw new RcInputError('Upload the response video first.');
    $path = ['IN_REVIEW', 'RECORDING', 'PROCESSING', 'DUBBING', 'QUALITY_CHECK'];
    if (in_array($o['production_status'], $path, true)) rc_transition($id, 'production_status', 'READY_FOR_DELIVERY', 'owner');
    elseif ($o['production_status'] === 'READY_FOR_REVIEW') { rc_transition($id, 'production_status', 'IN_REVIEW', 'owner'); rc_transition($id, 'production_status', 'READY_FOR_DELIVERY', 'owner'); }
    rc_transition($id, 'production_status', 'DELIVERED', 'owner');
    rc_exec('UPDATE orders SET delivered_at = ? WHERE id = ?', [rc_now(), $id]);
    rc_notify_customer($id, 'delivered');
    rc_track('order_delivered');
}

function admin_head(string $title): void
{
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
        . '<title>' . htmlspecialchars($title) . ' — Riff Check admin</title><link rel="stylesheet" href="/css/rc.css?v=22"><link rel="stylesheet" href="/admin/admin.css?v=2"><script src="/admin/admin.js?v=3" defer></script></head><body class="adm">';
}

function admin_nav(string $p): void
{
    $items = ['orders' => 'Orders', 'leads' => 'Leads', 'catalog' => 'Riffs', 'settings' => 'Settings', 'waitlist' => 'Waitlist', 'outbox' => 'Messages', 'stats' => 'Numbers'];
    echo '<header class="adm-top"><a class="mark" href="/admin/">Riff <span>Check</span></a><nav>';
    foreach ($items as $k => $v) echo '<a href="/admin/?p=' . $k . '"' . ($p === $k || ($k === 'orders' && $p === 'order') ? ' aria-current="page"' : '') . '>' . $v . '</a>';
    echo '<a href="/admin/?p=logout">Log out</a></nav></header>';
}

function form_open(string $a, int $id = 0, string $back = ''): string
{
    return '<form method="post"><input type="hidden" name="csrf" value="' . rc_csrf() . '"><input type="hidden" name="a" value="' . $a . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="back" value="' . htmlspecialchars($back ?: ($_SERVER['REQUEST_URI'] ?? '/admin/')) . '">';
}

$labels = [
    'READY_FOR_REVIEW' => 'To review', 'IN_REVIEW' => 'Reviewing', 'NEEDS_CLARIFICATION' => 'Waiting for customer', 'RECORDING' => 'Recording',
    'PROCESSING' => 'Editing', 'DUBBING' => 'Dubbing', 'QUALITY_CHECK' => 'Final check', 'READY_FOR_DELIVERY' => 'Ready to send', 'DELIVERED' => 'Delivered',
    'FAILED' => 'Problem', 'NOT_STARTED' => '—', 'AWAITING_APPROVAL' => 'Needs your decision', 'AWAITING_PAYMENT' => 'Awaiting payment', 'PAID' => 'Paid',
    'DRAFT' => 'Draft', 'REFUNDED' => 'Refunded', 'CANCELLED' => 'Cancelled', 'DECLINED' => 'Declined',
];

// ---- Leads: everyone who left an email (support follow-up; offers only to those who opted in) ----
$leadFilters = ['all' => 'All', 'unpaid' => 'Did not pay', 'paid' => 'Paid', 'optin' => 'Agreed to offers'];
function admin_leads(string $f): array
{
    $where = ['unpaid' => "o.commercial_status IN ('DRAFT','AWAITING_PAYMENT')", 'paid' => 'o.paid_at IS NOT NULL', 'optin' => 'c.marketing_opt_in_at IS NOT NULL'][$f] ?? '1=1';
    return rc_all("SELECT o.id, o.public_number, o.created_at, o.commercial_status, o.production_status, o.reminder_sent_at, o.lang, o.utm_source,
                   c.name, c.email, c.marketing_opt_in_at, o.order_type, o.custom_artist, o.custom_title, o.custom_section, r.artist AS riff_artist, r.title AS riff_title, r.section AS riff_section
                   FROM orders o JOIN customers c ON c.id = o.customer_id LEFT JOIN riffs r ON r.id = o.riff_id WHERE $where ORDER BY o.id DESC");
}
if ($p === 'leads' && isset($_GET['csv'])) {
    $f = array_key_exists($_GET['f'] ?? '', $leadFilters) ? (string)$_GET['f'] : 'all';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="riffcheck-leads-' . $f . '-' . gmdate('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['order', 'date', 'name', 'email', 'riff', 'status', 'production', 'offers_opt_in', 'reminder_sent', 'language', 'source']);
    foreach (admin_leads($f) as $l) {
        fputcsv($out, [$l['public_number'], substr($l['created_at'], 0, 10), $l['name'], $l['email'], rc_riff_label($l), $l['commercial_status'], $l['production_status'],
            $l['marketing_opt_in_at'] ? 'yes' : 'no', $l['reminder_sent_at'] ? substr($l['reminder_sent_at'], 0, 10) : '', $l['lang'], $l['utm_source']]);
    }
    exit;
}

admin_head($p === 'order' ? 'Order' : ucfirst($p));
admin_nav($p);
echo '<main class="adm-main">';
if ($flash) echo '<p class="notice ' . (str_starts_with($flash, 'Error') ? 'notice--err' : 'notice--ok') . '">' . $h($flash) . '</p>';
if (rc_test_mode()) echo '<p class="notice notice--warn">Test mode: payments are simulated.</p>';

switch ($p) {
// ---------------------------------------------------------------------------------
case 'orders':
    $f = (string)($_GET['f'] ?? 'todo');
    $where = [
        'todo' => "(o.commercial_status = 'PAID' AND o.production_status NOT IN ('DELIVERED')) OR o.commercial_status = 'AWAITING_APPROVAL'",
        'pay' => "o.commercial_status = 'AWAITING_PAYMENT'",
        'done' => "o.production_status = 'DELIVERED'",
        'all' => "o.commercial_status != 'DRAFT'",
        'drafts' => "o.commercial_status = 'DRAFT'",
    ][$f] ?? '1=0';
    $rows = rc_all("SELECT o.*, c.name AS customer_name, r.artist AS riff_artist, r.title AS riff_title FROM orders o JOIN customers c ON c.id = o.customer_id
        LEFT JOIN riffs r ON r.id = o.riff_id WHERE $where ORDER BY CASE WHEN o.due_at IS NULL THEN 1 ELSE 0 END, o.due_at, o.created_at DESC LIMIT 300");
    $cap = rc_capacity();
    echo '<div class="adm-head"><h1>Orders</h1><p>This week: <b>' . $cap['used'] . '</b> paid of ' . $cap['capacity'] . ($cap['reserved'] ? ', ' . $cap['reserved'] . ' at checkout' : '') . ($cap['accepting'] ? '' : ' — <b>paused</b>') . '</p></div>';
    echo '<nav class="adm-tabs">';
    foreach (['todo' => 'To do', 'pay' => 'Awaiting payment', 'done' => 'Delivered', 'all' => 'All', 'drafts' => 'Unfinished'] as $k => $v) echo '<a href="?p=orders&f=' . $k . '"' . ($f === $k ? ' aria-current="page"' : '') . '>' . $v . '</a>';
    echo '</nav>';
    if (!$rows) { echo '<p class="adm-empty">Nothing here.</p>'; break; }
    echo '<div class="adm-table-wrap"><table class="adm-table"><thead><tr><th>Order</th><th>Customer</th><th>Riff</th><th>Type</th><th>Payment</th><th>Production</th><th>Received</th><th>Due</th></tr></thead><tbody>';
    foreach ($rows as $o) {
        $late = $o['due_at'] && $o['production_status'] !== 'DELIVERED' && strtotime($o['due_at']) < time();
        echo '<tr><td><a href="?p=order&id=' . $o['id'] . '">' . $h($o['public_number']) . '</a></td><td>' . $h($o['customer_name']) . '</td><td>' . $h(rc_riff_label($o)) . '</td><td>' . ($o['order_type'] === 'custom' ? 'Custom' : 'List') . '</td>'
            . '<td>' . $h($labels[$o['commercial_status']] ?? $o['commercial_status']) . '</td><td>' . $h($labels[$o['production_status']] ?? $o['production_status']) . '</td>'
            . '<td>' . $h(gmdate('M j', strtotime($o['created_at']))) . '</td><td class="' . ($late ? 'late' : '') . '">' . ($o['due_at'] ? $h(gmdate('D M j', strtotime($o['due_at']))) : '—') . '</td></tr>';
    }
    echo '</tbody></table></div>';
    break;

// ---------------------------------------------------------------------------------
case 'order':
    $id = (int)($_GET['id'] ?? 0);
    $o = rc_order_full($id);
    if (!$o) { echo '<p>Order not found.</p>'; break; }
    $cv = rc_current_asset($id, 'customer_video');
    $rv = rc_current_asset($id, 'response_video');
    $diag = json_decode($o['diagnosis'] ?: '{}', true) ?: [];
    $back = '/admin/?p=order&id=' . $id;
    echo '<p><a href="/admin/">← Orders</a></p><div class="adm-head"><h1>' . $h($o['public_number']) . ' — ' . $h(rc_riff_label($o)) . '</h1>'
        . '<p><span class="pill">' . $h($labels[$o['commercial_status']] ?? '') . '</span> <span class="pill">' . $h($labels[$o['production_status']] ?? '') . '</span>'
        . ($o['due_at'] ? ' Due <b>' . $h(gmdate('l, M j', strtotime($o['due_at']))) . '</b>' : '') . '</p></div>';
    echo '<div class="adm-grid"><section class="adm-card"><h2>Customer video</h2>';
    if ($cv && $cv['validation_status'] === 'VALID') {
        echo '<video controls playsinline preload="metadata" src="/admin/media.php?asset=' . $cv['id'] . '"></video><p class="fine">' . rc_fmt_duration((float)$cv['duration']) . ', ' . round($cv['size'] / 1048576, 1) . ' MB, ' . (int)$cv['width'] . '×' . (int)$cv['height']
            . ($cv['preview_key'] === '' ? ' — browser copy is being prepared; if it does not play, <a href="/admin/media.php?asset=' . $cv['id'] . '&original=1">download the original</a>' : '') . '</p>';
    } else echo '<p>' . $h($cv ? $cv['validation_status'] . ' ' . $cv['validation_error'] : 'No video yet.') . '</p>';
    echo '<h2>What they wrote</h2><p class="adm-quote">' . nl2br($h($o['customer_problem'])) . '</p>';
    echo '<dl class="adm-dl"><div><dt>Name</dt><dd>' . $h($o['customer_name']) . '</dd></div><div><dt>Email</dt><dd><a href="mailto:' . $h($o['customer_email']) . '">' . $h($o['customer_email']) . '</a>'
        . ($o['marketing_opt_in_at'] ? ' · agreed to offers' : '') . '</dd></div>';
    if ($o['commercial_status'] === 'AWAITING_PAYMENT') {
        echo '<div><dt>Reminder</dt><dd>' . ($o['reminder_sent_at'] ? 'sent ' . $h(substr($o['reminder_sent_at'], 0, 10)) : 'not sent') . ' '
            . form_open('remind', $id, $back) . '<button class="btn btn--ghost" onclick="return confirm(\'Email ' . $h($o['customer_email']) . ' a payment reminder?\')">Send payment reminder</button></form></dd></div>';
    }
    if ($o['order_type'] === 'custom') {
        echo '<div><dt>Part</dt><dd>' . $h($o['custom_section'] ?: '—') . '</dd></div><div><dt>Reference</dt><dd>' . ($o['custom_reference_url'] ? '<a href="' . $h($o['custom_reference_url']) . '" rel="noreferrer" target="_blank">' . $h($o['custom_reference_url']) . '</a>' : '—') . ($o['custom_timecode'] ? ' at ' . $h($o['custom_timecode']) : '') . '</dd></div>';
    } else {
        echo '<div><dt>Part</dt><dd>' . $h($o['riff_section'] ?: 'Main riff') . '</dd></div>' . ($o['riff_reference_url'] ? '<div><dt>Your video</dt><dd><a href="' . $h($o['riff_reference_url']) . '" target="_blank">open</a></dd></div>' : '');
    }
    echo '<div><dt>Amount</dt><dd>' . $h(rc_money((int)$o['amount_cents'], $o['currency'])) . '</dd></div><div><dt>May publish</dt><dd>' . ($o['publish_permission'] ? 'Yes' : 'No — private') . '</dd></div>'
        . '<div><dt>Source</dt><dd>' . $h($o['utm_source'] ?: '—') . '</dd></div><div><dt>Customer page</dt><dd><a href="' . $h(rc_order_url($o)) . '" target="_blank">open</a></dd></div></dl></section>';

    echo '<section class="adm-card"><h2>Next step</h2>';
    if ($o['commercial_status'] === 'AWAITING_APPROVAL') {
        echo '<p>Custom request. Rule of thumb: if it needs more than 10 minutes of study, don\'t take it at the standard price.</p>'
            . form_open('custom', $id, $back) . '<input type="hidden" name="decision" value="accept"><div class="field"><label>Message (optional)</label><textarea name="message" rows="2"></textarea></div><button class="btn btn--block">Accept at ' . $h(rc_money(rc_price_cents())) . '</button></form>'
            . form_open('custom', $id, $back) . '<input type="hidden" name="decision" value="price"><div class="row2"><div class="field"><label>Custom price, USD</label><input type="number" name="price" min="1" step="1" required></div><div class="field"><label>Why (optional)</label><input type="text" name="message"></div></div><button class="btn btn--ghost btn--block">Offer this price</button></form>'
            . form_open('custom', $id, $back) . '<input type="hidden" name="decision" value="clarify"><div class="field"><label>Question to the customer</label><textarea name="message" rows="2" required></textarea></div><button class="btn btn--ghost btn--block">Ask</button></form>'
            . form_open('custom', $id, $back) . '<input type="hidden" name="decision" value="decline"><div class="field"><label>Reason (optional, the customer sees it)</label><input type="text" name="message"></div><button class="btn btn--ghost btn--block">Decline</button></form>';
    } elseif ($o['commercial_status'] === 'AWAITING_PAYMENT') {
        echo '<p>Waiting for the customer to pay. Payments are confirmed automatically. If you received a payment that was not matched (for example USDT with a wrong amount), record it here.</p>'
            . form_open('mark_paid', $id, $back) . '<div class="field"><label>Note (transaction id, amount)</label><input type="text" name="note" required></div><button class="btn btn--ghost btn--block" onclick="return confirm(\'Mark as paid? The customer gets the confirmation email.\')">Mark as paid</button></form>'
            . form_open('cancel', $id, $back) . '<button class="btn btn--ghost btn--block">Cancel order</button></form>';
    } elseif ($o['commercial_status'] === 'PAID' && $o['production_status'] !== 'DELIVERED') {
        $next = RC_PRODUCTION[$o['production_status']] ?? [];
        echo '<div class="adm-actions">';
        foreach ($next as $to) {
            if (in_array($to, ['NEEDS_CLARIFICATION', 'DELIVERED'], true)) continue;
            echo form_open('transition', $id, $back) . '<input type="hidden" name="to" value="' . $to . '"><button class="btn btn--small' . ($to === 'IN_REVIEW' || $to === 'READY_FOR_DELIVERY' ? '' : ' btn--ghost') . '">' . $h($labels[$to] ?? $to) . '</button></form>';
        }
        echo '</div>';
        if (in_array('NEEDS_CLARIFICATION', $next, true)) {
            echo '<details><summary>Ask the customer something (or for a new video)</summary>' . form_open('transition', $id, $back) . '<input type="hidden" name="to" value="NEEDS_CLARIFICATION"><div class="field"><textarea name="message" rows="3" required placeholder="e.g. The camera cuts off your picking hand — could you record it again with both hands in the frame?"></textarea></div><button class="btn btn--small">Send question</button></form></details>';
        }
    } elseif ($o['production_status'] === 'DELIVERED') {
        echo '<p>Delivered ' . $h(gmdate('M j, H:i', strtotime((string)$o['delivered_at']))) . ' UTC.</p>';
    } else {
        echo '<p>No action needed.</p>';
    }

    if ($o['commercial_status'] === 'PAID') {
        echo '<h2>Review</h2>' . form_open('save_review', $id, $back) . '<fieldset class="adm-checks"><legend>What I hear</legend>';
        foreach (RC_DIAG_ITEMS as $it) echo '<label class="check"><input type="checkbox" name="checks[]" value="' . $h($it) . '"' . (in_array($it, $diag['checks'] ?? [], true) ? ' checked' : '') . '> <span>' . $h($it) . '</span></label>';
        echo '</fieldset><div class="field"><label>Main fix (one sentence)</label><input type="text" name="main" value="' . $h($diag['main'] ?? '') . '"></div>'
            . '<div class="field"><label>Notes and script for the recording (private)</label><textarea name="notes" rows="6" placeholder="1. Greeting — Hi ' . $h($o['customer_name']) . ', thanks for sending your riff.&#10;2. One honest observation&#10;3. 1–3 problems&#10;4. Demo slow → normal&#10;5. Exercise&#10;6. Short send-off">' . $h($o['internal_notes']) . '</textarea></div>'
            . '<div class="row2"><div class="field"><label>Editing</label><select name="edit_status">' . admin_opts(['' => '—', 'todo' => 'To do', 'in_progress' => 'In progress', 'done' => 'Done'], $o['edit_status']) . '</select></div>'
            . '<div class="field"><label>English dub / translation</label><select name="translation_status">' . admin_opts(['' => '—', 'todo' => 'To do', 'in_progress' => 'In progress', 'done' => 'Done', 'not_needed' => 'Not needed'], $o['translation_status']) . '</select></div></div>'
            . '<div class="field"><label>Short message under the video (the customer sees it)</label><textarea name="response_message" rows="3">' . $h($o['response_message']) . '</textarea></div><button class="btn btn--ghost btn--small">Save</button></form>';

        echo '<h2>Response video</h2>';
        if ($rv && $rv['validation_status'] === 'VALID') {
            echo '<video controls playsinline preload="metadata" src="/admin/media.php?asset=' . $rv['id'] . '"></video><p class="fine">' . rc_fmt_duration((float)$rv['duration']) . ', ' . round($rv['size'] / 1048576, 1) . ' MB. This is exactly what the customer will see.</p>';
        } elseif ($rv && $rv['validation_status'] === 'INVALID') {
            echo '<p class="notice notice--err">' . $h($rv['validation_error']) . '</p>';
        }
        if ($o['production_status'] !== 'DELIVERED') {
            echo '<div id="respUpload" data-order="' . $id . '" data-csrf="' . rc_csrf() . '"><input type="file" accept="video/*" id="respFile"><div class="bar"><i id="respBar"></i></div><p class="fine" id="respMsg">MP4 (H.264) plays everywhere. Other formats are converted automatically.</p></div>';
            if ($rv && $rv['validation_status'] === 'VALID') echo form_open('deliver', $id, $back) . '<button class="btn btn--block" onclick="return confirm(\'Send the video to ' . $h($o['customer_email']) . '?\')">Deliver to customer</button></form>';
        }
    }
    if ($o['commercial_status'] === 'PAID') echo '<details><summary>Refund</summary><p class="fine">Make the refund in lava.top or send the USDT back first, then record it here.</p>' . form_open('refund_record', $id, $back) . '<input type="text" name="note" placeholder="Note"><button class="btn btn--ghost btn--small">Mark as refunded</button></form></details>';
    echo '<details><summary>Delete this order\'s videos</summary><p class="fine">For a deletion request or after the retention period. This cannot be undone.</p>' . form_open('delete_media', $id, $back) . '<button class="btn btn--ghost btn--small" onclick="return confirm(\'Delete all videos of this order permanently?\')">Delete videos</button></form></details>';
    echo '</section></div>';

    echo '<section class="adm-card"><h2>History</h2><ol class="adm-log">';
    foreach (rc_all('SELECT * FROM order_events WHERE order_id = ? ORDER BY id DESC', [$id]) as $e) {
        $m = json_decode($e['metadata'], true) ?: [];
        $txt = $e['event_type'] === 'status' ? ($m['field'] ?? '') . ': ' . ($m['from'] ?? '') . ' → ' . ($m['to'] ?? '') . ' (' . ($m['by'] ?? '') . ')' : $e['event_type'] . ($m ? ' ' . json_encode($m, JSON_UNESCAPED_UNICODE) : '');
        echo '<li><time>' . $h(gmdate('M j H:i', strtotime($e['created_at']))) . '</time> ' . $h($txt) . '</li>';
    }
    echo '</ol></section>';
    break;

// ---------------------------------------------------------------------------------
case 'catalog':
    $edit = isset($_GET['edit']) ? rc_one('SELECT * FROM riffs WHERE id = ?', [(int)$_GET['edit']]) : null;
    echo '<div class="adm-head"><h1>Riffs</h1><p>Only riffs you really play and have a video of. Hidden riffs are not offered.</p></div><div class="adm-grid"><section class="adm-card"><table class="adm-table"><thead><tr><th>Riff</th><th>Part</th><th>Level</th><th>Shown</th><th></th></tr></thead><tbody>';
    foreach (rc_all('SELECT * FROM riffs ORDER BY sort, id') as $r) {
        echo '<tr><td>' . $h($r['artist'] . ' — ' . $r['title']) . '</td><td>' . $h($r['section']) . '</td><td>' . $h($r['difficulty']) . '</td><td>' . ($r['is_available'] ? 'Yes' : 'Hidden') . '</td><td><a href="?p=catalog&edit=' . $r['id'] . '">Edit</a></td></tr>';
    }
    $r = $edit ?: ['id' => 0, 'artist' => '', 'title' => '', 'section' => 'Main riff', 'reference_url' => '', 'difficulty' => '', 'is_available' => 1, 'sort' => 100];
    echo '</tbody></table></section><section class="adm-card"><h2>' . ($edit ? 'Edit riff' : 'Add a riff') . '</h2>' . form_open('riff_save', 0, '/admin/?p=catalog') . '<input type="hidden" name="rid" value="' . (int)$r['id'] . '">'
        . '<div class="row2"><div class="field"><label>Artist</label><input type="text" name="artist" value="' . $h($r['artist']) . '" required></div><div class="field"><label>Song</label><input type="text" name="title" value="' . $h($r['title']) . '" required></div></div>'
        . '<div class="field"><label>Which part</label><input type="text" name="section" value="' . $h($r['section']) . '"></div>'
        . '<div class="field"><label>Link to your video of it</label><input type="url" name="reference_url" value="' . $h($r['reference_url']) . '"></div>'
        . '<div class="row2"><div class="field"><label>Level</label><input type="text" name="difficulty" value="' . $h($r['difficulty']) . '" placeholder="Beginner / Intermediate"></div><div class="field"><label>Order in list</label><input type="number" name="sort" value="' . (int)$r['sort'] . '"></div></div>'
        . '<label class="check"><input type="checkbox" name="available"' . ($r['is_available'] ? ' checked' : '') . '> <span>Shown to customers</span></label><p></p><button class="btn btn--block">Save riff</button></form></section></div>';
    break;

// ---------------------------------------------------------------------------------
case 'settings':
    echo '<div class="adm-head"><h1>Settings</h1></div><div class="adm-grid"><section class="adm-card">' . form_open('settings', 0, '/admin/?p=settings')
        . '<div class="row2"><div class="field"><label>Price, USD</label><input type="number" name="price" min="1" step="1" value="' . (rc_price_cents() / 100) . '"></div>'
        . '<div class="field"><label>Orders per week</label><input type="number" name="capacity" min="0" max="100" value="' . (int)rc_setting('weekly_capacity') . '"></div></div>'
        . '<div class="field"><label>Delivery time, business days</label><input type="number" name="days" min="1" max="30" value="' . (int)rc_setting('turnaround_business_days') . '"></div>'
        . '<label class="check"><input type="checkbox" name="accepting"' . (rc_setting('accepting_orders') === '1' ? ' checked' : '') . '> <span>Accepting orders (untick to pause — visitors can leave an email)</span></label><p></p>'
        . '<p class="fine">Card payments use the lava.top product price ($49). If you change the price here, change it in lava.top too — otherwise card checkout is refused to protect customers. USDT prices of 9, 20 and 90 are reserved by RiffKiller.</p>'
        . '<button class="btn btn--block">Save</button></form></section>';
    $lavaDebug = json_decode(rc_setting('lava_offer_debug') ?: '{}', true) ?: [];
    echo '<section class="adm-card"><h2>Payments</h2><p>Enabled: <b>' . $h(implode(', ', array_column(rc_payment_method_labels(), 'label')) ?: 'none') . '</b></p>'
        . '<p class="fine">Card (lava.top): key ' . (rc_env('RC_LAVA_API_KEY') ? 'set' : 'missing') . ', product ' . $h(rc_env('RC_LAVA_PRODUCT_ID', '—')) . ', offer ' . $h(RcLavaProvider::offerId() ?: 'not found')
        . ($lavaDebug ? ' (last lookup ' . $h($lavaDebug['at'] ?? '') . ', HTTP ' . $h($lavaDebug['http'] ?? '') . ', items ' . $h($lavaDebug['items'] ?? '—') . ')' : '') . '</p>'
        . '<h2>Change password</h2>' . form_open('password', 0, '/admin/?p=settings') . '<div class="field"><label>Current password</label><input type="password" name="current" autocomplete="current-password" required></div><div class="field"><label>New password (10+ characters)</label><input type="password" name="new" autocomplete="new-password" minlength="10" required></div><button class="btn btn--ghost btn--block">Change password</button></form></section></div>';
    break;

// ---------------------------------------------------------------------------------
case 'leads':
    $f = array_key_exists($_GET['f'] ?? '', $leadFilters) ? (string)$_GET['f'] : 'all';
    $rows = admin_leads($f);
    echo '<div class="adm-head"><h1>Leads</h1><p>Everyone who left an email in the order form. Write to anyone about their order; send offers only to people in “Agreed to offers”.</p></div><nav class="adm-tabs">';
    foreach ($leadFilters as $k => $v) echo '<a href="?p=leads&f=' . $k . '"' . ($f === $k ? ' aria-current="page"' : '') . '>' . $v . '</a>';
    echo '</nav><section class="adm-card"><p><a class="btn btn--ghost" href="?p=leads&f=' . $f . '&csv=1">Download CSV</a></p><table class="adm-table"><thead><tr><th>Order</th><th>Date</th><th>Name</th><th>Email</th><th>Riff</th><th>Status</th><th>Offers</th><th>Reminder</th></tr></thead><tbody>';
    foreach ($rows as $l) {
        echo '<tr><td><a href="?p=order&id=' . $l['id'] . '">' . $h($l['public_number']) . '</a></td><td>' . $h(substr($l['created_at'], 0, 10)) . '</td><td>' . $h($l['name']) . '</td>'
            . '<td><a href="mailto:' . $h($l['email']) . '">' . $h($l['email']) . '</a></td><td>' . $h(rc_riff_label($l)) . '</td>'
            . '<td>' . $h($labels[$l['commercial_status']] ?? $l['commercial_status']) . ($l['commercial_status'] === 'PAID' ? ' · ' . $h($labels[$l['production_status']] ?? '') : '') . '</td>'
            . '<td>' . ($l['marketing_opt_in_at'] ? 'Yes' : '—') . '</td><td>' . ($l['reminder_sent_at'] ? $h(substr($l['reminder_sent_at'], 0, 10)) : '—') . '</td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="8">No one here yet.</td></tr>';
    echo '</tbody></table></section>';
    break;

case 'waitlist':
    $rows = rc_all('SELECT * FROM waitlist ORDER BY id DESC');
    echo '<div class="adm-head"><h1>Waitlist</h1><p>' . count($rows) . ' people asked to hear when a slot opens.</p></div><section class="adm-card">';
    if ($rows) echo '<textarea rows="8" readonly>' . $h(implode(', ', array_column($rows, 'email'))) . '</textarea>';
    echo '</section>';
    break;

// ---------------------------------------------------------------------------------
case 'outbox':
    echo '<div class="adm-head"><h1>Messages</h1><p>Every email and notification, newest first. "OUTBOX" means it was saved here because the channel is not connected.</p></div><section class="adm-card"><table class="adm-table"><thead><tr><th>When</th><th>Channel</th><th>To</th><th>Subject</th><th>Status</th></tr></thead><tbody>';
    foreach (rc_all('SELECT * FROM notifications ORDER BY id DESC LIMIT 200') as $n) {
        echo '<tr><td>' . $h(gmdate('M j H:i', strtotime($n['created_at']))) . '</td><td>' . $h($n['channel']) . '</td><td>' . $h($n['recipient']) . '</td><td>' . $h($n['subject']) . '</td><td>' . $h($n['status'] . ($n['error'] ? ': ' . $n['error'] : '')) . '</td></tr>';
    }
    echo '</tbody></table></section>';
    break;

// ---------------------------------------------------------------------------------
case 'stats':
    $since = gmdate('Y-m-d', time() - 29 * 86400);
    $tot = [];
    foreach (rc_all('SELECT name, SUM(count) c FROM analytics WHERE day >= ? GROUP BY name', [$since]) as $r) $tot[$r['name']] = (int)$r['c'];
    $src = rc_all('SELECT source, SUM(count) c FROM analytics WHERE day >= ? AND name = ? GROUP BY source ORDER BY c DESC', [$since, 'landing_viewed']);
    $orders = rc_one("SELECT COUNT(*) paid, SUM(amount_cents) cents FROM orders WHERE paid_at >= ?", [$since . 'T00:00:00Z']);
    $avg = rc_one("SELECT AVG((julianday(delivered_at) - julianday(paid_at)) * 24) h FROM orders WHERE delivered_at IS NOT NULL AND paid_at >= ?", [$since . 'T00:00:00Z']);
    $repeat = rc_one("SELECT COUNT(*) c FROM (SELECT c.email FROM orders o JOIN customers c ON c.id = o.customer_id WHERE o.paid_at IS NOT NULL GROUP BY c.email HAVING COUNT(*) > 1)");
    $refunds = rc_one("SELECT COUNT(*) c FROM orders WHERE commercial_status = 'REFUNDED'");
    $pct = fn($a, $b) => $b ? round(100 * $a / $b) . '%' : '—';
    $v = $tot['landing_viewed'] ?? 0;
    echo '<div class="adm-head"><h1>Numbers, last 30 days</h1><p>Daily totals only — no cookies, no personal data. Your own visits are not counted once this browser has opened the admin (or the site with ?me=1). Counts before 30.11 include tests and some events counted twice.</p></div><div class="adm-grid"><section class="adm-card"><table class="adm-table"><tbody>';
    foreach (['landing_viewed' => 'Page views', 'cta_clicked' => 'CTA clicks', 'riff_selected' => 'Riff picked', 'order_started' => 'Step 1 done (riff)', 'details_entered' => 'Step 2 done (email)', 'order_created' => 'Order saved', 'upload_started' => 'Uploads started', 'upload_completed' => 'Uploads finished', 'video_later' => 'Chose “video later”',
        'checkout_started' => 'Checkouts started', 'payment_completed' => 'Payments', 'custom_request_submitted' => 'Custom requests', 'order_delivered' => 'Delivered', 'waitlist_joined' => 'Waitlist sign-ups'] as $k => $l) {
        echo '<tr><td>' . $l . '</td><td><b>' . ($tot[$k] ?? 0) . '</b></td><td>' . ($k !== 'landing_viewed' ? $pct($tot[$k] ?? 0, $v) . ' of views' : '') . '</td></tr>';
    }
    echo '</tbody></table></section><section class="adm-card"><p>Paid orders: <b>' . (int)$orders['paid'] . '</b>, revenue ' . $h(rc_money((int)$orders['cents'])) . ' (before fees)</p>'
        . '<p>Average time from payment to delivery: <b>' . ($avg['h'] ? round((float)$avg['h']) . ' h' : '—') . '</b></p><p>Repeat customers: <b>' . (int)$repeat['c'] . '</b>, refunds: <b>' . (int)$refunds['c'] . '</b></p>'
        . '<h2>Where views come from</h2><ul>';
    foreach ($src as $s) echo '<li>' . $h($s['source'] ?: 'direct / unknown') . ': ' . (int)$s['c'] . '</li>';
    echo '</ul><p class="fine">Tag your links: riffcheck.riffkiller.fun/?utm_source=instagram (or facebook, youtube).</p></section></div>';
    break;
}
echo '</main></body></html>';

function admin_opts(array $opts, string $cur): string
{
    $out = '';
    foreach ($opts as $k => $v) $out .= '<option value="' . htmlspecialchars((string)$k) . '"' . ((string)$k === $cur ? ' selected' : '') . '>' . htmlspecialchars($v) . '</option>';
    return $out;
}
