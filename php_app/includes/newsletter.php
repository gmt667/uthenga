<?php
/** News by email: who asked for it, and sending it to them a few at a time so a big list never times out. */
const NEWS_TOPICS = ['events' => 'Events', 'travel' => 'Places to stay and tours', 'transport' => 'Buses and taxis', 'deals' => 'Lower prices'];

function news_page_url(): string
{
    return PUBLIC_BASE_URL . 'newsletter.php';
}

/** @return array{0:string,1:string,2:string} html, text, address that stops the emails */
function news_letter(string $words, string $token): array
{
    $stop = news_page_url() . '?unsubscribe=' . rawurlencode($token);
    $why = 'You get this because you asked for news from Uthenga.';
    $html = '<div style="font:16px/1.6 Figtree,Arial,sans-serif;color:#06283d;max-width:560px">';
    foreach (preg_split('/\R{2,}/', trim($words)) as $part) {
        // Web addresses in the text become links; everything else stays plain text.
        $html .= '<p>' . nl2br(preg_replace('~https?://[^\s<]+[^\s<.,;:!?)]~', '<a href="$0" style="color:#d5101f">$0</a>', e($part))) . '</p>';
    }
    $html .= '<p style="margin-top:32px;font-size:14px;color:#4d6675">' . $why . ' <a href="' . e($stop) . '" style="color:#4d6675">Stop these emails</a></p></div>';
    return [$html, trim($words) . "\n\n" . $why . "\nStop these emails: " . $stop, $stop];
}

/** The people a letter goes to: they asked for news, for this topic, before it was written. */
function news_audience(string $topic, string $extra = '', array $args = []): array
{
    $where = "status = 'subscribed'" . ($topic !== 'all' ? ' AND JSON_CONTAINS(preferences, ?)' : '') . $extra;
    return [$where, $topic !== 'all' ? [json_encode($topic), ...$args] : $args];
}

/** @return array{sent:int,failed:int,left:int,done:bool,stopped:bool} */
function news_send_some(int $campaignId, int $howMany = 8): array
{
    $lock = 'news_' . $campaignId;
    if ((int) (dbQueryOne('SELECT GET_LOCK(?, 0) AS l', [$lock])['l'] ?? 0) !== 1) throw new RuntimeException('This letter is being sent in another window.');
    try {
        $letter = dbQueryOne("SELECT * FROM newsletter_campaigns WHERE id = ?", [$campaignId]);
        if (!$letter) throw new RuntimeException('That letter was not found.');
        $at = json_decode((string) getSetting($lock, ''), true) ?: ['last' => 0, 'failed' => 0];
        $people = static fn(int $after, string $what): array => (static function () use ($letter, $after, $what): array {
            [$where, $args] = news_audience((string) $letter['audience'], ' AND id > ? AND created_at <= ?', [$after, $letter['created_at']]);
            return dbQuery("SELECT {$what} FROM newsletter_subscribers WHERE {$where} ORDER BY id" . ($what === 'COUNT(*) AS n' ? '' : ' LIMIT 50'), $args);
        })();
        $sent = (int) $letter['sent_count'];
        $row = 0;
        if ($letter['status'] === 'sending') foreach (array_slice($people((int) $at['last'], 'id, email, token'), 0, $howMany) as $one) {
            [$html, $text, $stop] = news_letter((string) $letter['body_text'], (string) $one['token']);
            if (uthenga_mail_deliver((string) $one['email'], (string) $letter['subject'], $html, $text, ['List-Unsubscribe: <' . $stop . '>', 'List-Unsubscribe-Post: List-Unsubscribe=One-Click'])) { $sent++; $row = 0; }
            else { $at['failed']++; $row++; }
            // Written down after every email, so stopping half way never sends anyone the same letter twice.
            $at['last'] = (int) $one['id'];
            if (!setSetting($lock, json_encode($at), $_SESSION['user_id'] ?? null)) throw new RuntimeException('We could not write down who has been sent to, so we stopped.');
            dbExecute('UPDATE newsletter_campaigns SET sent_count = ? WHERE id = ?', [$sent, $campaignId]);
            if ($row >= 3) break; // The mail service is refusing: stop and let a person look.
        }
        $left = $letter['status'] === 'sending' ? (int) $people((int) $at['last'], 'COUNT(*) AS n')[0]['n'] : 0;
        if ($left === 0 && $letter['status'] === 'sending') dbExecute("UPDATE newsletter_campaigns SET status = 'sent', sent_at = NOW() WHERE id = ?", [$campaignId]);
        return ['sent' => $sent, 'failed' => (int) $at['failed'], 'left' => $left, 'done' => $left === 0, 'stopped' => $row >= 3];
    } finally { dbQueryOne('SELECT RELEASE_LOCK(?) AS l', [$lock]); }
}
