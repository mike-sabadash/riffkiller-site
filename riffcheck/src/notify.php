<?php
declare(strict_types=1);

/*
 * Notifications. Each message has a dedupe key stored in `notifications` (UNIQUE), so a repeated webhook or
 * a double click never sends twice. Channels:
 *   - Telegram to the owner (RC_TELEGRAM_BOT_TOKEN + RC_TELEGRAM_CHAT_ID), never with a public video link;
 *   - email via Resend (RC_RESEND_API_KEY + RC_MAIL_FROM). Without a key, emails are written to storage/outbox
 *     and shown in the admin, so nothing is lost and no paid service is used without the owner's decision.
 */

function rc_notify_once(string $key, string $channel, string $recipient, string $subject, callable $send): bool
{
    try {
        rc_exec('INSERT INTO notifications(dedupe_key, channel, recipient, subject, status, created_at) VALUES (?,?,?,?,?,?)',
            [$key, $channel, $recipient, $subject, 'PENDING', rc_now()]);
    } catch (PDOException $e) {
        return false; // already sent (or being sent) for this key
    }
    $id = (int)rc_db()->lastInsertId();
    try {
        $status = $send();
        rc_exec('UPDATE notifications SET status = ? WHERE id = ?', [$status, $id]);
        return true;
    } catch (Throwable $e) {
        rc_exec("UPDATE notifications SET status = 'FAILED', error = ? WHERE id = ?", [mb_substr($e->getMessage(), 0, 300), $id]);
        rc_log('notify_failed', ['channel' => $channel, 'key' => $key]);
        return false;
    }
}

function rc_http_post_json(string $url, array $payload, array $headers = []): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $headers),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 12,
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($code < 200 || $code >= 300) throw new RuntimeException("HTTP $code $err " . mb_substr((string)$body, 0, 200));
    return json_decode((string)$body, true) ?: [];
}

function rc_notify_owner(string $key, string $text, array $buttons = []): void
{
    $token = rc_env('RC_TELEGRAM_BOT_TOKEN');
    $chat = rc_env('RC_TELEGRAM_CHAT_ID');
    rc_notify_once('tg:' . $key, 'telegram', 'owner', strtok($text, "\n") ?: '', function () use ($token, $chat, $text, $buttons) {
        if (!$token || !$chat) {
            rc_write_outbox('owner-telegram', 'owner', strtok($text, "\n") ?: 'Notification', $text);
            return 'OUTBOX';
        }
        $payload = ['chat_id' => $chat, 'text' => $text, 'disable_web_page_preview' => true];
        if ($buttons) $payload['reply_markup'] = ['inline_keyboard' => [array_map(fn($b) => ['text' => $b[0], 'url' => $b[1]], $buttons)]];
        rc_http_post_json('https://api.telegram.org/bot' . $token . '/sendMessage', $payload);
        return 'SENT';
    });
    $ownerEmail = rc_env('RC_OWNER_EMAIL');
    if ($ownerEmail) rc_send_email('owner:' . $key, $ownerEmail, strtok($text, "\n") ?: 'Riff Check', $text);
}

function rc_admin_order_url(int $id): string
{
    return rc_base_url() . '/admin/?p=order&id=' . $id;
}

function rc_notify_new_paid_order(int $id): void
{
    $o = rc_order_full($id);
    $due = $o['due_at'] ? gmdate('D, M j', strtotime($o['due_at'])) : '—';
    $v = rc_current_asset($id, 'customer_video');
    $text = "NEW RIFF CHECK\n\nOrder: {$o['public_number']}\nCustomer: {$o['customer_name']} <{$o['customer_email']}>\nRiff: " . rc_riff_label($o)
        . "\nPayment: " . rc_money((int)$o['amount_cents'], $o['currency']) . ' — confirmed' . (rc_test_mode() ? ' (TEST)' : '')
        . "\nVideo: " . ($v && $v['validation_status'] === 'VALID' ? 'uploaded, ' . rc_fmt_duration((float)$v['duration']) : 'not yet — the customer will upload it within ' . RC_VIDEO_LATER_DAYS . ' days')
        . "\nProblem: " . mb_substr(preg_replace('/\s+/', ' ', $o['customer_problem']), 0, 160)
        . "\nDue: " . ($o['due_at'] ? $due : 'counts from the video');
    rc_notify_owner('paid:' . $id, $text, [['Open order', rc_admin_order_url($id)]]);
}

/** Once per order: the customer opened the payment page but has not paid yet (lets the owner follow up). */
function rc_notify_checkout_started(int $id, string $method): void
{
    $o = rc_order_full($id);
    $text = "CHECKOUT STARTED (not paid yet)\n\nOrder: {$o['public_number']}\nCustomer: {$o['customer_name']} <{$o['customer_email']}>\nRiff: " . rc_riff_label($o)
        . "\nAmount: " . rc_money((int)$o['amount_cents'], $o['currency']) . ' — ' . ($method === 'lava' ? 'card' : $method)
        . "\n\nYou will get NEW RIFF CHECK when the payment is confirmed.";
    rc_notify_owner('checkout:' . $id, $text, [['Open order', rc_admin_order_url($id)]]);
}

function rc_notify_custom_request(int $id): void
{
    $o = rc_order_full($id);
    $text = "CUSTOM RIFF REQUEST\n\nOrder: {$o['public_number']}\nCustomer: {$o['customer_name']} <{$o['customer_email']}>\nRiff: " . rc_riff_label($o)
        . ($o['custom_section'] ? "\nPart: {$o['custom_section']}" : '')
        . ($o['custom_timecode'] ? "\nTimecode: {$o['custom_timecode']}" : '')
        . "\nProblem: " . mb_substr(preg_replace('/\s+/', ' ', $o['customer_problem']), 0, 160)
        . "\n\nAccept at standard price, set a custom price, ask a question or decline — in the admin.";
    rc_notify_owner('custom:' . $id, $text, [['Decide', rc_admin_order_url($id)]]);
}

/** Customer emails. Plain, personal, from Mike. */
function rc_notify_customer(int $id, string $kind, array $extra = []): void
{
    $o = rc_order_full($id);
    if ($kind === 'confirmed' && $o['upload_status'] !== 'VALID') $kind = 'confirmed_novideo';
    $name = $o['customer_name'];
    $riff = rc_riff_label($o);
    $link = rc_order_url($o) . (($o['lang'] ?? 'en') === 'ru' ? '&lang=ru' : '');
    $days = (int)rc_setting('turnaround_business_days');
    $msg = trim((string)$o['owner_message']);
    $test = rc_test_mode() ? "\n\n(Test mode: no real payment was taken.)" : '';
    if (($o['lang'] ?? 'en') === 'ru') {
        $test = rc_test_mode() ? "\n\n(Тестовый режим: деньги не списывались.)" : '';
        $ru = [
            'confirmed_novideo' => ['Оплата получена — пришлите видео', "Привет, $name!\n\nОплата получена, заказ {$o['public_number']} — $riff — подтверждён.\n\nОсталось прислать видео: до 1 минуты, видно обе руки, хорошо слышна гитара. Загрузить его можно в течение " . RC_VIDEO_LATER_DAYS . " дней здесь: $link\n\nРазбор придёт в течение $days рабочих дней после того, как видео будет у меня.\n\nМайк$test"],
            'upload_reminder' => ['Жду ваше видео для Riff Check', "Привет, $name!\n\nВаш Riff Check ($riff) оплачен, но видео пока нет. Запишите рифф — до 1 минуты, видно обе руки — и загрузите его здесь: $link\n\nКак только видео придёт, я начну разбор.\n\nМайк"],
            'confirmed' => ['Ваш Riff Check подтверждён', "Привет, $name!\n\nЯ получил ваш рифф, заказ подтверждён.\n\nПосмотрю, как вы играете, и запишу личное видео: что можно улучшить и как над этим работать.\n\nРазбор придёт в течение $days рабочих дней.\n\nЗаказ {$o['public_number']} — $riff\nСтатус заказа: $link\n\nСпасибо, что прислали свою игру!\n\nМайк$test"],
            'custom_received' => ['Я получил ваш запрос', "Привет, $name!\n\nСпасибо за запрос — $riff.\n\nЯ посмотрю его и отвечу, обычно в течение двух рабочих дней. Деньги не спишутся, пока вы не согласитесь.\n\nВаш запрос: $link\n\nМайк"],
            'custom_accepted' => ['Да, я разберу ваш рифф', "Привет, $name!\n\nХорошие новости — я возьмусь за $riff.\n\nЦена: " . rc_money((int)$o['amount_cents'], $o['currency']) . ($msg ? "\n\n$msg" : '') . "\n\nКогда будете готовы, оплатите здесь: $link\n\nМайк"],
            'custom_clarify' => ['Короткий вопрос по вашему риффу', "Привет, $name!\n\nПрежде чем взяться за $riff, мне нужно уточнить:\n\n$msg\n\nОтветить можно на странице заказа: $link\n\nМайк"],
            'custom_declined' => ['О вашем запросе', "Привет, $name!\n\nСпасибо, что прислали $riff. К сожалению, взяться за него я не могу" . ($msg ? ":\n\n$msg" : '.') . "\n\nДеньги не списаны. Можно в любой момент выбрать рифф из списка: " . rc_base_url() . "/?lang=ru#order\n\nМайк"],
            'clarification' => ['Riff Check: нужно кое-что уточнить', "Привет, $name!\n\nЯ начал разбирать ваш рифф ($riff), и мне нужно кое-что от вас, прежде чем записать ответ:\n\n$msg\n\nОтветить можно здесь: $link. Если я попросил новое видео, запишите рифф длительностью до 1 минуты и вставьте ссылку в ответ.\n\nМайк"],
            'pay_reminder' => ['Ваш Riff Check ждёт оплаты', "Привет, $name!\n\nВы начали заказ — $riff, — но оплата не прошла.\n\nЕсли что-то не сработало на странице оплаты картой, попробуйте ещё раз или оплатите в USDT — всё на странице заказа: $link\n\nВаше видео сохранено, загружать заново не нужно.\n\nМайк"],
            'delivered' => ['Ваш Riff Check готов', "Привет, $name!\n\nВаш личный разбор — $riff — готов.\n\nСмотреть: $link\n\nЕго можно пересматривать сколько угодно и скачать. Не спешите — и приятной практики.\n\nМайк"],
        ];
        if (!isset($ru[$kind])) return;
        [$subject, $body] = $ru[$kind];
        rc_send_email('cust:' . $kind . ':' . $id . (isset($extra['nonce']) ? ':' . $extra['nonce'] : ''), $o['customer_email'], $subject, $body);
        return;
    }
    switch ($kind) {
        case 'confirmed_novideo':
            $subject = 'Payment received — now send your video';
            $body = "Hi $name,\n\nYour payment is in and order {$o['public_number']} — $riff — is confirmed.\n\nThe last step is your video: up to 1 minute, both hands in the frame, the guitar clearly audible. Upload it within " . RC_VIDEO_LATER_DAYS . " days here: $link\n\nYou'll get your Riff Check within $days business days after your video reaches me.\n\nMike$test";
            break;
        case 'upload_reminder':
            $subject = 'Waiting for your Riff Check video';
            $body = "Hi $name,\n\nYour Riff Check ($riff) is paid, but I don't have your video yet. Record the riff — up to 1 minute, both hands in the frame — and upload it here: $link\n\nI'll start as soon as it arrives.\n\nMike";
            break;
        case 'confirmed':
            $subject = 'Your Riff Check is confirmed';
            $body = "Hi $name,\n\nI've received your riff and your order is confirmed.\n\nI'll review your playing and record a personal video showing what you can improve and how to work on it.\n\nYou'll receive your Riff Check within $days business days.\n\nOrder {$o['public_number']} — $riff\nCheck the status any time: $link\n\nThanks for sending your playing!\n\nMike$test";
            break;
        case 'custom_received':
            $subject = 'I got your riff request';
            $body = "Hi $name,\n\nThanks for your request — $riff.\n\nI'll take a look and get back to you, usually within two business days. You won't be charged unless you accept my reply.\n\nYour request: $link\n\nMike";
            break;
        case 'custom_accepted':
            $subject = "Yes, I'll check your riff";
            $body = "Hi $name,\n\nGood news — I can review your playing of $riff.\n\nPrice: " . rc_money((int)$o['amount_cents'], $o['currency']) . ($msg ? "\n\n$msg" : '') . "\n\nWhen you're ready, complete the payment here: $link\n\nMike";
            break;
        case 'custom_clarify':
            $subject = 'A quick question about your riff';
            $body = "Hi $name,\n\nBefore I can say yes to $riff, I need one thing from you:\n\n$msg\n\nReply on your order page: $link\n\nMike";
            break;
        case 'custom_declined':
            $subject = 'About your riff request';
            $body = "Hi $name,\n\nThanks for sending $riff. I'm not able to take this one" . ($msg ? ":\n\n$msg" : '.') . "\n\nNothing was charged. You're welcome to send a riff from the list any time: " . rc_base_url() . "/#order\n\nMike";
            break;
        case 'clarification':
            $subject = 'Your Riff Check: I need one thing from you';
            $body = "Hi $name,\n\nI started on your riff ($riff), and I need one thing before I record your feedback:\n\n$msg\n\nYou can reply here: $link. If I asked for a new video, keep it to 1 minute or less and paste the link in your reply.\n\nMike";
            break;
        case 'pay_reminder':
            $subject = 'Your Riff Check is waiting for payment';
            $body = "Hi $name,\n\nYou started an order for $riff, but the payment didn't go through.\n\nIf something went wrong on the card page, you can try again or pay with USDT — both are on your order page: $link\n\nYour video is saved, no need to upload it again.\n\nMike";
            break;
        case 'delivered':
            $subject = 'Your Riff Check is ready';
            $body = "Hi $name,\n\nYour personal feedback on $riff is ready.\n\nWatch it here: $link\n\nYou can watch it as many times as you like and download it. Take it slow, and enjoy the practice.\n\nMike";
            break;
        default:
            return;
    }
    rc_send_email('cust:' . $kind . ':' . $id . (isset($extra['nonce']) ? ':' . $extra['nonce'] : ''), $o['customer_email'], $subject, $body);
}

function rc_send_email(string $key, string $to, string $subject, string $text): void
{
    $apiKey = rc_env('RC_RESEND_API_KEY');
    $from = rc_env('RC_MAIL_FROM', 'Mike from Riff Check <riffcheck@riffkiller.fun>');
    $replyTo = rc_env('RC_REPLY_TO');
    rc_notify_once('mail:' . $key, 'email', $to, $subject, function () use ($apiKey, $from, $replyTo, $to, $subject, $text) {
        if (!$apiKey) {
            rc_write_outbox('email', $to, $subject, $text);
            return 'OUTBOX';
        }
        $payload = ['from' => $from, 'to' => [$to], 'subject' => $subject, 'text' => $text];
        if ($replyTo) $payload['reply_to'] = $replyTo;
        rc_http_post_json('https://api.resend.com/emails', $payload, ['Authorization: Bearer ' . $apiKey]);
        return 'SENT';
    });
}

function rc_write_outbox(string $kind, string $to, string $subject, string $text): void
{
    $dir = rc_ensure_dir(rc_storage('outbox'));
    $f = $dir . '/' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '-' . $kind . '.txt';
    file_put_contents($f, "To: $to\nSubject: $subject\n\n$text\n");
}
