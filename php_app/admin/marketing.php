<?php
/** News by email: write a letter, try it on yourself, send it to the people who asked for news. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/newsletter.php';
requireAdminPermission('marketing.view');
$pageTitle = 'News by email';
$activeNav = 'admin-marketing';
$may = adminHasPermission('marketing.manage');
$error = '';
$draft = ['subject' => '', 'words' => '', 'audience' => 'all'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAdminPermission('marketing.manage');
    $do = (string) ($_POST['do'] ?? '');
    if ($do === 'some') { // The page asks for the next few until everyone has the letter.
        header('Content-Type: application/json; charset=utf-8');
        try {
            if (!validateCsrf()) throw new RuntimeException('Your session has expired. Open this page again to go on.');
            set_time_limit(120);
            echo json_encode(news_send_some((int) ($_POST['id'] ?? 0)));
        } catch (PDOException $fault) { error_log('[News] ' . $fault->getMessage()); http_response_code(500); echo json_encode(['error' => 'Something went wrong. Nobody gets the letter twice, so you can press Go on.']);
        } catch (RuntimeException $problem) { http_response_code(409); echo json_encode(['error' => $problem->getMessage()]); }
        exit;
    }
    try {
        if (!validateCsrf()) throw new RuntimeException('Your session has expired. Please try again.');
        $draft = ['subject' => mb_substr(trim((string) ($_POST['subject'] ?? '')), 0, 150), 'words' => mb_substr(trim((string) ($_POST['words'] ?? '')), 0, 20000), 'audience' => (string) ($_POST['audience'] ?? 'all')];
        if ($draft['subject'] === '' || $draft['words'] === '') throw new RuntimeException('Write a subject and the letter first.');
        if ($draft['audience'] !== 'all' && !isset(NEWS_TOPICS[$draft['audience']])) $draft['audience'] = 'all';
        if ($do === 'try') {
            $me = (string) (dbQueryOne('SELECT email FROM users WHERE id = ?', [$_SESSION['user_id']])['email'] ?? '');
            [$html, $text] = news_letter($draft['words'], 'example');
            if (!uthenga_mail_deliver($me, $draft['subject'], $html, $text)) throw new RuntimeException('The email could not be sent. Please try again in a few minutes.');
            $tried = 'Sent to ' . $me . '. Read it there, then send it to everyone.';
        } elseif ($do === 'send') {
            [$where, $args] = news_audience($draft['audience']);
            if (!dbCount("SELECT COUNT(*) FROM newsletter_subscribers WHERE {$where}", $args)) throw new RuntimeException('Nobody has asked for this news yet, so there is nobody to send it to.');
            dbExecute("INSERT INTO newsletter_campaigns (subject, body_text, audience, status, sent_count, created_by) VALUES (?, ?, ?, 'sending', 0, ?)", [$draft['subject'], $draft['words'], $draft['audience'], $_SESSION['user_id']]);
            $id = (int) dbLastId();
            logAction('News sent by email', $draft['subject']);
            redirect(BASE_URL . 'admin/marketing.php?send=' . $id);
        }
    } catch (PDOException $fault) { throw $fault;
    } catch (RuntimeException $problem) { $error = $problem->getMessage(); }
}

$readers = ['all' => dbCount("SELECT COUNT(*) FROM newsletter_subscribers WHERE status = 'subscribed'")];
foreach (NEWS_TOPICS as $key => $label) { [$where, $args] = news_audience($key); $readers[$key] = dbCount("SELECT COUNT(*) FROM newsletter_subscribers WHERE {$where}", $args); }
$letters = dbQuery('SELECT id, subject, audience, status, sent_count, created_at FROM newsletter_campaigns ORDER BY id DESC LIMIT 30');
$sending = isset($_GET['send']) ? dbQueryOne("SELECT id, subject, sent_count FROM newsletter_campaigns WHERE id = ? AND status = 'sending'", [(int) $_GET['send']]) : null;
$friends = uthenga_table_exists('referral_codes') ? dbQuery('SELECT u.name, r.uses_count FROM referral_codes r INNER JOIN users u ON u.id = r.user_id WHERE r.uses_count > 0 ORDER BY r.uses_count DESC LIMIT 10') : [];
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
require_once __DIR__ . '/includes/admin_header.php';
?>
<div class="page-header"><div><h1 class="page-title">News by email</h1><p class="text-muted"><?= $readers['all'] === 0 ? 'Nobody has asked for news yet. People can ask at the bottom of every page of the website.' : ($readers['all'] === 1 ? 'One person has asked for news.' : number_format($readers['all']) . ' people have asked for news.') ?></p></div>
  <div><a class="btn btn-secondary btn-sm" href="<?= PUBLIC_BASE_URL ?>newsletter.php" target="_blank" rel="noopener">See the sign-up page</a></div></div>
<?php if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; if (!empty($tried)): ?><div class="alert alert-success" role="status"><?= e($tried) ?></div><?php endif; ?>
<?php if ($sending && $may): ?><section class="news-send" data-news="<?= (int) $sending['id'] ?>"><h2>Sending “<?= e($sending['subject']) ?>”</h2><p role="status" data-news-says>Starting. Keep this page open.</p><button class="btn btn-secondary" type="button" data-news-again hidden>Go on</button></section>
<script>
(() => {
  const box = document.querySelector('[data-news]'), says = box.querySelector('[data-news-says]'), again = box.querySelector('[data-news-again]');
  const token = document.querySelector('meta[name="csrf-token"]').content;
  const stop = (words) => { says.textContent = words; again.hidden = false; };
  const next = async () => {
    again.hidden = true;
    const body = new FormData(); body.set('do', 'some'); body.set('id', box.dataset.news); body.set('csrf_token', token);
    let r;
    try { r = await (await fetch('marketing.php', { method: 'POST', body })).json(); } catch (e) { return stop('The connection was lost. Nobody gets the letter twice, so you can press Go on.'); }
    if (r.error) return stop(r.error);
    const missed = r.failed ? ' ' + r.failed + ' could not be reached.' : '';
    if (r.done) { says.textContent = 'Done. Sent to ' + r.sent + (r.sent === 1 ? ' person.' : ' people.') + missed; return; }
    if (r.stopped) return stop('Sent to ' + r.sent + '. The email service is refusing more just now, so we stopped with ' + r.left + ' to go. Try again later.');
    says.textContent = 'Sent to ' + r.sent + ', ' + r.left + ' to go. Keep this page open.' + missed;
    next();
  };
  again.addEventListener('click', next); next();
})();
</script><?php endif; ?>
<?php if ($may): ?><section><h2>Write a letter</h2>
<form method="post" action="marketing.php" class="ws-form" style="max-width:640px"><?= $csrf ?>
  <label class="form-label" for="ls">Subject</label><input class="form-control" id="ls" name="subject" maxlength="150" required placeholder="Three gospel nights this month" value="<?= e($draft['subject']) ?>">
  <label class="form-label" for="lw">Letter</label><textarea class="form-control" id="lw" name="words" rows="10" required maxlength="20000"><?= e($draft['words']) ?></textarea>
  <p class="text-muted" style="margin:0">Leave an empty line between paragraphs. Web addresses become links. We add a way to stop the emails.</p>
  <label class="form-label" for="la">Who gets it</label><select class="form-control" id="la" name="audience"><option value="all">Everyone who asked for news (<?= number_format($readers['all']) ?>)</option><?php foreach (NEWS_TOPICS as $key => $label): ?><option value="<?= $key ?>" <?= $draft['audience'] === $key ? 'selected' : '' ?>>People who chose “<?= $label ?>” (<?= number_format($readers[$key]) ?>)</option><?php endforeach; ?></select>
  <p><button class="btn btn-secondary" name="do" value="try">Send it only to me</button> <button class="btn btn-primary" name="do" value="send" onclick="const f=this.form;return !f.reportValidity()?false:confirm('Send this letter now to: '+f.audience.selectedOptions[0].textContent+'? It cannot be taken back.')">Send it</button></p></form></section><?php endif; ?>
<?php if ($letters): ?><section><h2>Letters before this</h2><div class="ws-scroll"><table class="ws-table"><thead><tr><th>Subject</th><th>Who got it</th><th class="num">Sent to</th><th>When</th><th><span class="sr-only">Go on</span></th></tr></thead><tbody><?php foreach ($letters as $l): ?><tr><td><strong><?= e($l['subject']) ?></strong></td><td><?= e($l['audience'] === 'all' ? 'Everyone' : (NEWS_TOPICS[$l['audience']] ?? $l['audience'])) ?></td><td class="num"><?= number_format((int) $l['sent_count']) ?></td><td><?= e(office_when($l['created_at'])) ?></td><td><?php if ($l['status'] === 'sending' && $may && (int) $l['id'] !== (int) ($sending['id'] ?? 0)): ?><a class="btn btn-secondary btn-sm" href="?send=<?= (int) $l['id'] ?>">Finish sending</a><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
<?php if ($friends): ?><section><h2>Who brings friends</h2><table class="ws-table" style="max-width:460px"><thead><tr><th>Person</th><th class="num">Friends who joined</th></tr></thead><tbody><?php foreach ($friends as $f): ?><tr><td><?= e($f['name']) ?></td><td class="num"><?= number_format((int) $f['uses_count']) ?></td></tr><?php endforeach; ?></tbody></table></section><?php endif; ?>
<?php require_once __DIR__ . '/includes/admin_footer.php';
