<?php
/** Anyone can tell the office that something on Uthenga is wrong, naked, violent or a trick. */
require_once __DIR__ . '/includes/info_page.php';
require_once __DIR__ . '/includes/identity.php';
const UT_REPORT_REASONS = ['picture' => 'The picture is naked, violent or harmful', 'trick' => 'It looks like a trick to get money', 'false' => 'It is not true, or not theirs', 'danger' => 'It is dangerous or against the law', 'other' => 'Something else'];
$id = is_string($_REQUEST['id'] ?? null) ? mb_substr($_REQUEST['id'], 0, 64) : '';
$item = $id !== '' ? (dbQueryOne('SELECT id, title FROM listings WHERE BINARY id = ?', [$id]) ?: (uthenga_table_exists('uthenga_whats_on') ? dbQueryOne('SELECT id, title FROM uthenga_whats_on WHERE BINARY id = ?', [$id]) : null)) : null;
if (!$item || !uthenga_table_exists('uthenga_reports')) { http_response_code(404); require __DIR__ . '/404.php'; exit; }
$sent = false; $error = '';
$in = ['reason' => '', 'words' => '', 'contact' => (string) ($_SESSION['user_email'] ?? '')];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['reason' => 30, 'words' => 2000, 'contact' => 190] as $k => $max) $in[$k] = mb_substr(trim(is_string($_POST[$k] ?? null) ? $_POST[$k] : ''), 0, $max);
    // Enough to see that reports come from different people, without keeping anyone's address.
    $from = hash_hmac('sha256', 'from|' . (string) ($_SERVER['REMOTE_ADDR'] ?? ''), uthenga_data_key());
    if (!validateCsrf()) $error = 'This page has been open a while. Please send it again.';
    elseif (!isset(UT_REPORT_REASONS[$in['reason']])) $error = 'Choose what is wrong.';
    elseif ($in['reason'] === 'other' && $in['words'] === '') $error = 'Tell us in a few words what is wrong.';
    elseif (dbCount('SELECT COUNT(*) FROM uthenga_reports WHERE from_mark = ? AND created_at > NOW() - INTERVAL 1 HOUR', [$from]) >= 8) $error = 'You have sent several reports this hour. Please call us instead.';
    else {
        if (!dbCount("SELECT COUNT(*) FROM uthenga_reports WHERE from_mark = ? AND BINARY item_id = ? AND state = 'open'", [$from, $item['id']])) {
            dbExecute('INSERT INTO uthenga_reports (item_id, reason, words, contact, user_id, from_mark) VALUES (?, ?, ?, ?, ?, ?)', [$item['id'], $in['reason'], $in['words'], $in['contact'], $_SESSION['user_id'] ?? null, $from]);
            uthenga_office_notice('support.view', 'Somebody reported a page', $item['title'] . ': ' . UT_REPORT_REASONS[$in['reason']] . '.', 'admin/flagged.php');
        }
        $sent = true;
    }
}
uthenga_info_start('Report ' . $item['title']);
if ($sent): ?><p>Thank you. Our office will look at it. If you are in danger or have lost money, also tell the police.</p><p><a class="btn btn-primary" href="<?= BASE_URL ?>">Back to Uthenga</a></p>
<?php else: ?>
<form method="post" class="in-form" style="max-width:620px">
  <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><input type="hidden" name="id" value="<?= e($item['id']) ?>">
  <fieldset class="rp"><legend>What is wrong?</legend><?php foreach (UT_REPORT_REASONS as $k => $w): ?><label><input type="radio" name="reason" value="<?= $k ?>" required<?= $in['reason'] === $k ? ' checked' : '' ?>> <?= e($w) ?></label><?php endforeach; ?></fieldset>
  <div><label class="form-label" for="r-words">Tell us more, if you can</label><textarea class="form-control" id="r-words" name="words" rows="4" maxlength="2000"><?= e($in['words']) ?></textarea></div>
  <div><label class="form-label" for="r-contact">Your phone or email, only if you want an answer</label><input class="form-control" id="r-contact" name="contact" maxlength="190" value="<?= e($in['contact']) ?>"></div>
  <button class="btn btn-primary">Send</button>
</form>
<?php endif; uthenga_info_end();
