<?php
/** The address to give PayChangu for its payment messages. See includes/paychangu_webhook.php. */
require_once __DIR__ . '/../../../includes/paychangu_webhook.php'; // stops at uthenga_financial_callback_commit_allowed() while payment is off
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo '{"status":"rejected"}'; exit; }
try { [$code, $word] = uthenga_paychangu_message((string) file_get_contents('php://input'), trim((string) ($_SERVER['HTTP_SIGNATURE'] ?? ''))); }
catch (Throwable $e) { error_log('[PayChangu message] ' . $e->getMessage()); [$code, $word] = [503, 'try again']; }
http_response_code($code);
echo json_encode(['status' => $code === 200 ? 'success' : 'rejected', 'message' => $word]);
