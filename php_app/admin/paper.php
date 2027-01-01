<?php
/** One paper of a business, unlocked for the review team. Opening a business's papers is written down on the page that links here. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/papers.php';
requireAdminPermission('vendors.review');
$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
$row = preg_match('/^[a-f0-9]{24}$/', $id) ? dbQueryOne('SELECT * FROM uthenga_vendor_papers WHERE id = ? AND vendor_id IS NOT NULL', [$id]) : null;
// Only from the page that records who looked.
$open = $row && (int) ($_SESSION['papers_opened'][$row['vendor_id']] ?? 0) > time() - 3600;
$data = $open ? ut_paper_open($row) : '';
if ($data === '') { http_response_code(404); header('Content-Type: text/plain; charset=UTF-8'); exit('That paper is not here. Open it from the business’s papers page.'); }
while (ob_get_level() > 0) ob_end_clean();
session_write_close();
header('Content-Type: ' . ($row['mime'] === 'application/pdf' ? 'application/pdf' : 'image/jpeg'));
header('Content-Disposition: inline; filename="' . $row['kind'] . ($row['mime'] === 'application/pdf' ? '.pdf' : '.jpg') . '"');
header('Content-Length: ' . strlen($data));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex');
echo $data;
