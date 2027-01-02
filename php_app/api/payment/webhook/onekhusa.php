<?php
/** The address to give OneKhusa for its messages. See onekhusa_message() in includes/payment_services.php. */
require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../../../includes/payment_services.php';
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo '{"status":"rejected"}'; exit; }
try { [$code, $word] = onekhusa_message((string) file_get_contents('php://input'), trim((string) ($_SERVER['HTTP_X_ONEKHUSA_WEBHOOK_EVENT'] ?? '')), trim((string) ($_SERVER['HTTP_X_ONEKHUSA_WEBHOOK_SIGNATURE'] ?? ''))); }
catch (Throwable $e) { error_log('[OneKhusa message] ' . $e->getMessage()); [$code, $word] = [503, 'try again']; }
http_response_code($code);
echo json_encode(['status' => $code === 200 ? 'success' : 'rejected', 'message' => $word]);
