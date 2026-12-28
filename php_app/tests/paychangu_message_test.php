<?php
/** Payment messages: only PayChangu's own signature is believed, and nothing inside a message can mark a sale as paid. */
putenv('TIE_PAYCHANGU_WEBHOOK_SECRET=test-hook'); $_ENV['TIE_PAYCHANGU_WEBHOOK_SECRET'] = $_SERVER['TIE_PAYCHANGU_WEBHOOK_SECRET'] = 'test-hook';
require_once dirname(__DIR__) . '/includes/paychangu_webhook.php';
$bad = 0; $ok = static function (string $what, bool $yes) use (&$bad): void { echo ($yes ? 'PASS ' : 'FAIL ') . $what . "\n"; $bad += $yes ? 0 : 1; };
$body = json_encode(['tx_ref' => 'UTH-TEST0000', 'status' => 'success', 'demo' => true]);
$secret = (string) uthenga_env('TIE_PAYCHANGU_WEBHOOK_SECRET', '');
$ok('no signature is refused', uthenga_paychangu_message($body, '')[0] === 401);
$ok('a wrong signature is refused', uthenga_paychangu_message($body, hash_hmac('sha256', $body, 'guess'))[0] === 401);
if ($secret !== '') $ok('a real one is ' . (uthenga_financial_callback_commit_allowed() ? 'taken' : 'held back while payment is off'), uthenga_paychangu_message($body, hash_hmac('sha256', $body, $secret))[0] === (uthenga_financial_callback_commit_allowed() ? 200 : 503));
foreach (['api/payment/webhook/paychangu.php', 'includes/paychangu_webhook.php'] as $file) $ok("$file passes nothing from the message on as proof", !preg_match('/verifyAndPostLedgers\([^)]*,/', (string) file_get_contents(dirname(__DIR__) . '/' . $file)));
exit($bad ? 1 : 0);
