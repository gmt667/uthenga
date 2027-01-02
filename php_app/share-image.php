<?php
/** The picture that goes with a shared link. See includes/share_card.php. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/share_card.php';
session_write_close();
$kind = (string) ($_GET['of'] ?? ''); $id = trim((string) ($_GET['id'] ?? ''));
$card = in_array($kind, ['listing', 'on', 'taxi', 'place'], true) && $id !== '' && strlen($id) <= 100 ? uthenga_share_facts($kind, $id) : null;
$jpg = '';
if ($card && function_exists('imagettftext')) {
    $folder = __DIR__ . '/cache/share'; $name = $folder . '/' . substr(sha1($kind . '|' . $id), 0, 20); $file = $name . '-' . $card['mark'] . '.jpg';
    if (is_file($file)) $jpg = (string) file_get_contents($file);
    else try {
        $jpg = uthenga_share_draw($card);
        if (is_dir($folder) || @mkdir($folder, 0755)) { foreach (glob($name . '-*.jpg') ?: [] as $old) @unlink($old); @file_put_contents($file, $jpg, LOCK_EX); }
    } catch (Throwable $e) { error_log('[Share picture] ' . $e->getMessage()); $jpg = ''; }
}
if ($jpg === '') $jpg = (string) file_get_contents(__DIR__ . '/assets/images/share.jpg');
foreach (['Pragma', 'Expires', 'Set-Cookie'] as $h) header_remove($h);
header('Content-Type: image/jpeg'); header('Content-Length: ' . strlen($jpg)); header('Cache-Control: public, max-age=86400');
echo $jpg;
