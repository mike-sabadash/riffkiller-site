<?php
declare(strict_types=1);

/**
 * Owner status report by email (plain text, Russian — the owner reads it, customers never see it).
 * Daily at 09:00 Moscow time when something happened or something waits for the owner; every Monday always (7 days).
 * Recipient: RC_REPORT_EMAIL (set by the deploy from riffcheck/deploy/report-email).
 */

function rc_report_due(int $now): ?int
{
    if (gmdate('N', $now) === '1') return 7;
    return 1;
}

function rc_owner_report(int $now, int $days): array
{
    $iso = fn(int $t) => gmdate('Y-m-d\TH:i:s\Z', $t);
    $since = $iso($now - $days * 86400);
    $date = fn(?string $s) => $s ? gmdate('d.m', strtotime($s)) : '—';
    $admin = rc_base_url() . '/admin/';
    $L = [];

    // 1. What waits for the owner.
    $todo = rc_all("SELECT o.*, c.name AS customer_name, c.email AS customer_email, r.artist AS riff_artist, r.title AS riff_title
        FROM orders o JOIN customers c ON c.id = o.customer_id LEFT JOIN riffs r ON r.id = o.riff_id
        WHERE (o.commercial_status = 'PAID' AND o.production_status NOT IN ('DELIVERED')) OR o.commercial_status = 'AWAITING_APPROVAL'
        ORDER BY COALESCE(o.due_at, o.created_at)");
    $L[] = 'НУЖНО СДЕЛАТЬ';
    if (!$todo) $L[] = '  Ничего не ждёт.';
    foreach ($todo as $o) {
        $what = $o['commercial_status'] === 'AWAITING_APPROVAL' ? 'запрос на свой рифф — решить' : 'записать разбор, срок ' . $date($o['due_at'])
            . ($o['due_at'] && strtotime($o['due_at']) < $now ? ' — ПРОСРОЧЕН' : '');
        if ($o['production_status'] === 'NEEDS_CLARIFICATION') $what = 'ждём ответа клиента';
        if ($o['commercial_status'] === 'PAID' && $o['upload_status'] !== 'VALID') $what = 'оплачено ' . $date($o['paid_at']) . ', ждём видео (до ' . RC_VIDEO_LATER_DAYS . ' дней, напоминания уходят сами)';
        $L[] = "  {$o['public_number']} · " . rc_riff_label($o) . " · {$o['customer_name']} <{$o['customer_email']}> · $what";
    }

    // 2. Money and the week's slots.
    $paid = rc_one("SELECT COUNT(*) n, COALESCE(SUM(amount_cents),0) c FROM orders WHERE paid_at >= ?", [$since]);
    $paid30 = rc_one("SELECT COUNT(*) n, COALESCE(SUM(amount_cents),0) c FROM orders WHERE paid_at >= ?", [$iso($now - 30 * 86400)]);
    $cap = rc_capacity($now);
    $L[] = '';
    $L[] = 'ДЕНЬГИ И СЛОТЫ';
    $L[] = "  Оплачено за период: {$paid['n']} · " . rc_money((int)$paid['c']) . " (за 30 дней: {$paid30['n']} · " . rc_money((int)$paid30['c']) . ')';
    $L[] = '  Слоты этой недели: занято ' . $cap['used'] . ' из ' . $cap['capacity'] . ', свободно ' . $cap['left'] . ($cap['accepting'] ? '' : ' — приём заказов ВЫКЛЮЧЕН');

    // 3. New leads in the period.
    $leads = rc_all("SELECT o.*, c.name AS customer_name, c.email AS customer_email, c.marketing_opt_in_at, r.artist AS riff_artist, r.title AS riff_title
        FROM orders o JOIN customers c ON c.id = o.customer_id LEFT JOIN riffs r ON r.id = o.riff_id WHERE o.created_at >= ? ORDER BY o.id", [$since]);
    $st = ['DRAFT' => 'не дошёл до оплаты', 'AWAITING_PAYMENT' => 'открыл оплату, не заплатил', 'PAID' => 'оплатил', 'AWAITING_APPROVAL' => 'ждёт решения',
        'CANCELLED' => 'отменён', 'DECLINED' => 'отклонён', 'REFUNDED' => 'возврат'];
    $L[] = '';
    $L[] = 'НОВЫЕ ЛИДЫ (' . count($leads) . ')';
    if (!$leads) $L[] = '  Нет.';
    foreach ($leads as $o) {
        $L[] = "  {$o['public_number']} · " . $date($o['created_at']) . " · {$o['customer_name']} <{$o['customer_email']}> · " . rc_riff_label($o)
            . ' · ' . ($st[$o['commercial_status']] ?? $o['commercial_status'])
            . ($o['marketing_opt_in_at'] ? ' · согласен на предложения' : '') . ($o['utm_source'] ? " · из {$o['utm_source']}" : '');
    }

    // 4. Unpaid in the last 30 days — whom to follow up.
    $unpaid = rc_all("SELECT o.*, c.name AS customer_name, c.email AS customer_email, r.artist AS riff_artist, r.title AS riff_title
        FROM orders o JOIN customers c ON c.id = o.customer_id LEFT JOIN riffs r ON r.id = o.riff_id
        WHERE o.commercial_status = 'AWAITING_PAYMENT' AND o.created_at >= ? ORDER BY o.id", [$iso($now - 30 * 86400)]);
    $L[] = '';
    $L[] = 'НЕ ОПЛАТИЛИ ЗА 30 ДНЕЙ (' . count($unpaid) . ')';
    if (!$unpaid) $L[] = '  Нет.';
    foreach ($unpaid as $o) {
        $L[] = "  {$o['public_number']} · " . $date($o['created_at']) . " · {$o['customer_name']} <{$o['customer_email']}> · " . rc_riff_label($o)
            . ' · напоминание: ' . ($o['reminder_sent_at'] ? 'отправлено ' . $date($o['reminder_sent_at']) : 'нет (кнопка в заказе)');
    }

    // 5. Funnel (daily totals, no personal data).
    $tot = [];
    foreach (rc_all('SELECT name, SUM(count) c FROM analytics WHERE day >= ? GROUP BY name', [gmdate('Y-m-d', $now - ($days - 1) * 86400)]) as $r) $tot[$r['name']] = (int)$r['c'];
    $L[] = '';
    $L[] = 'ВОРОНКА ЗА ПЕРИОД';
    foreach (['landing_viewed' => 'Просмотры', 'cta_clicked' => 'Нажали кнопку заказа', 'order_started' => 'Выбрали рифф', 'details_entered' => 'Указали email', 'upload_completed' => 'Загрузили видео', 'video_later' => 'Выбрали «видео позже»', 'checkout_started' => 'Открыли оплату',
        'payment_completed' => 'Оплатили', 'custom_request_submitted' => 'Свой рифф', 'order_delivered' => 'Разборов отправлено', 'waitlist_joined' => 'Лист ожидания'] as $k => $l) {
        $L[] = "  $l: " . ($tot[$k] ?? 0);
    }

    $src = rc_all('SELECT source, SUM(count) c FROM analytics WHERE day >= ? AND name = ? GROUP BY source ORDER BY c DESC LIMIT 6', [gmdate('Y-m-d', $now - ($days - 1) * 86400), 'landing_viewed']);
    if ($src) {
        $L[] = '  Откуда просмотры: ' . implode(', ', array_map(fn($s) => ($s['source'] ?: 'прямые / неизвестно') . ' ' . (int)$s['c'], $src));
    }
    $L[] = '  (свои визиты не считаются: открой сайт один раз с ?me=1 на каждом своём устройстве; вход в админку делает это сам)';

    $L[] = '';
    $L[] = 'Админка: ' . $admin . ' · все лиды и CSV: ' . $admin . '?p=leads';
    $L[] = 'Письмо приходит каждый день в 09:00 МСК, если что-то произошло или ждёт тебя, и каждый понедельник — сводка за неделю.';

    $busy = $todo || $leads || (int)$paid['n'] > 0;
    $period = $days === 1 ? 'за сутки' : "за $days дней";
    $subject = 'Riff Check ' . $period . ': ' . (int)$paid['n'] . ' оплат, ' . count($leads) . ' лидов' . ($todo ? ', ждут тебя: ' . count($todo) : '');
    return ['subject' => $subject, 'text' => implode("\n", $L), 'busy' => $busy];
}

/** Called by cron once a day. Returns what happened, for the cron log. */
function rc_send_owner_report(?int $now = null, bool $force = false): string
{
    $now ??= time();
    $to = rc_env('RC_REPORT_EMAIL');
    if (!$to) return 'no RC_REPORT_EMAIL';
    $days = rc_report_due($now);
    $r = rc_owner_report($now, $days);
    if (!$force && $days === 1 && !$r['busy']) return 'quiet day, skipped';
    rc_send_email('report:' . gmdate('Y-m-d', $now) . ($force ? ':' . $now : ''), $to, $r['subject'], $r['text']);
    return 'sent (' . $days . ' d)';
}
