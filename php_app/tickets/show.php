<?php
/** One ticket for someone without an account. The long secret in the address is the ticket itself, so only its holder has it. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: private, no-store');
[$number, $secret] = array_pad(explode('.', is_string($_GET['t'] ?? null) ? $_GET['t'] : '', 2), 2, '');
$sharedTicket = null;
if (preg_match('/^[A-Z0-9-]{6,40}$/i', $number) && preg_match('/^[a-f0-9]{32,64}$/i', $secret)) foreach (['event_tickets', 'tie_bus_tickets'] as $table) {
    $row = dbQueryOne("SELECT id, booking_id, qr_token FROM $table WHERE id = ?", [strtoupper($number)]);
    if ($row && hash_equals(strtolower((string) $row['qr_token']), strtolower($secret))) { $sharedTicket = $row; break; }
}
if (!$sharedTicket) { require __DIR__ . '/../404.php'; exit; }
$_GET['id'] = $sharedTicket['booking_id'];
require __DIR__ . '/ticket.php';
