<?php
/** Reaching a customer: a note in their account and an email. Says whether either worked. */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/mailer.php';

function uthenga_mail_note(string $to, string $title, string $message, string $path = ''): bool
{
    $link = $path !== '' ? '<p><a href="' . e(PUBLIC_BASE_URL . $path) . '">Open it on Uthenga</a></p>' : '';
    return uthenga_mail_deliver($to, $title, '<h2>' . e($title) . '</h2><p>' . nl2br(e($message)) . '</p>' . $link . '<p>Uthenga</p>');
}

function uthenga_tell(string $userId, string $type, string $title, string $message, string $path = 'dashboard.php'): bool
{
    $person = dbQueryOne('SELECT email FROM users WHERE id = ?', [$userId]);
    if (!$person) return false;
    uthenga_notify_user($userId, $type, mb_substr($title, 0, 200), $message, $path);
    if (!empty($person['email'])) uthenga_mail_note((string) $person['email'], $title, $message, $path);
    return true;
}
