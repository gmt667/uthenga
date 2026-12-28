<?php
/** Questions to the office, wherever they were asked: the contact form, a customer's account or a business. */
require_once __DIR__ . '/tell.php';

/** Saves the answer and sends it to the person. @return bool whether an email could be sent */
function support_answer(string $ticketId, string $message): bool
{
    $t = dbQueryOne('SELECT * FROM support_tickets WHERE id = ? AND deleted_at IS NULL', [$ticketId]);
    if (!$t) throw new RuntimeException('That question was not found.');
    if ($message === '') throw new RuntimeException('Write the answer first.');
    dbExecute("INSERT INTO ticket_responses (ticket_id, sender, message) VALUES (?, 'System Administrator', ?)", [$ticketId, $message]);
    dbExecute("UPDATE support_tickets SET status = 'resolved', closed_at = NOW(), assigned_admin_id = ? WHERE id = ?", [$_SESSION['user_id'] ?? null, $ticketId]);
    logAction('Question answered', $ticketId . ', ' . $t['customer_name']);
    $about = support_subject($t);
    $person = $t['customer_id'] ? dbQueryOne('SELECT email, role FROM users WHERE id = ?', [$t['customer_id']]) : null;
    if ($person) uthenga_notify_user((string) $t['customer_id'], 'support', 'We answered your question', '“' . mb_substr($about, 0, 120) . '” has an answer.');
    $to = (string) ($person['email'] ?? '') ?: (string) $t['customer_email'];
    if ($to === '') return false;
    $where = $person ? 'dashboard.php?tab=support#' . $ticketId : '';
    return uthenga_mail_note($to, 'Our answer: ' . $about, $message . ($person ? '' : "\n\nTo write back, answer this email.") . "\n\nYou asked:\n" . mb_substr(support_words($t), 0, 1500), $where);
}

/** The contact form adds its own marks to the subject and the message. The office does not need to read them. */
function support_subject(array $ticket): string { return trim(preg_replace('/^\[Contact Form\]\s*/', '', (string) $ticket['subject'])); }
function support_words(array $ticket): string { return trim(preg_replace('/^From: [^\n]*\n\n/', '', (string) $ticket['message'])); }
