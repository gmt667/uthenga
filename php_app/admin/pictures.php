<?php
/** Pictures from businesses that a person has to agree to, and who may not add any for now. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/pictures.php';
requireAdminPermission('marketing.view');
$pageTitle = 'Pictures to check';
$activeNav = 'admin-pictures';
$mayEdit = adminHasPermission('marketing.manage');
$self = BASE_URL . 'admin/pictures.php';
$whys = ['nudity' => 'Nudity', 'violence' => 'Violence', 'self-harm' => 'Self-harm', 'hate or harm' => 'Hate, weapons or drugs', 'stolen or misleading' => 'Not theirs, or misleading'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAdminPermission('marketing.manage');
    $me = (string) $_SESSION['user_id'];
    $say = 'Please refresh the page and try again.';
    if (validateCsrf()) {
        $yes = is_string($_POST['yes'] ?? null) ? $_POST['yes'] : ''; $no = is_string($_POST['no'] ?? null) ? $_POST['no'] : '';
        if ($yes !== '') { $say = ut_picture_decide($yes, true, '', $me) ? 'The picture is showing.' : 'Somebody else has already decided that one.'; logAction('Picture allowed', $yes); }
        elseif ($no !== '') {
            $why = (string) ($_POST['why'][$no] ?? ''); if (!isset($whys[$why])) $why = 'our rules';
            $owner = (string) (dbQueryOne("SELECT owner_id FROM uthenga_pictures WHERE grp = ? AND state = 'held'", [$no])['owner_id'] ?? '');
            if (ut_picture_decide($no, false, $why, $me)) {
                $say = 'Refused. They have been told.';
                logAction('Picture refused', uthenga_vendor_business_name($owner) . ': ' . $why);
                uthenga_notify_user($owner, 'picture', 'A picture was not accepted', 'One of your pictures is not on the website (' . ($whys[$why] ?? 'it breaks our rules') . '). Add another one. ' . (ut_picture_strikes($owner) >= UT_PICTURE_STRIKES ? 'You cannot add pictures until we have spoken. Write to us.' : ''), 'vendor/portal.php');
            } else $say = 'Somebody else has already decided that one.';
        } elseif (isset($_POST['all']) && is_array($_POST['seen'] ?? null)) {
            $n = 0; foreach ($_POST['seen'] as $g) if (is_string($g)) $n += (int) ut_picture_decide($g, true, '', $me);
            $say = $n . ($n === 1 ? ' picture is' : ' pictures are') . ' showing.'; logAction('Pictures allowed', (string) $n);
        } elseif (is_string($_POST['forgive'] ?? null)) {
            dbExecute("UPDATE uthenga_pictures SET forgiven = 1 WHERE BINARY owner_id = ? AND state = 'refused'", [$_POST['forgive']]);
            logAction('Pictures allowed again', uthenga_vendor_business_name($_POST['forgive']));
            uthenga_notify_user($_POST['forgive'], 'picture', 'You can add pictures again', 'Please keep to our rules: nothing naked, violent or harmful.', 'vendor/portal.php');
            $say = 'They can add pictures again, and have been told.';
        }
    }
    $_SESSION['admin_notice'] = $say;
    redirect($self);
}
$held = dbQuery("SELECT grp, owner_id, why, scores, MIN(created_at) AS at, SUBSTRING_INDEX(GROUP_CONCAT(path ORDER BY path LIKE '%-detail.jpg' DESC, path), ',', 1) AS path FROM uthenga_pictures WHERE state = 'held' GROUP BY grp, owner_id, why, scores ORDER BY at LIMIT 60");
$all = dbCount("SELECT COUNT(DISTINCT grp) FROM uthenga_pictures WHERE state = 'held'");
$paused = dbQuery("SELECT owner_id, COUNT(DISTINCT grp) AS n, GROUP_CONCAT(DISTINCT why SEPARATOR ', ') AS why FROM uthenga_pictures WHERE state = 'refused' AND forgiven = 0 AND decided_at > NOW() - INTERVAL 30 DAY GROUP BY owner_id HAVING n >= " . UT_PICTURE_STRIKES);
$lately = dbQuery("SELECT owner_id, why, MAX(decided_at) AS at, MAX(decided_by) AS by_whom FROM uthenga_pictures WHERE state = 'refused' GROUP BY grp, owner_id, why ORDER BY at DESC LIMIT 20");
require_once __DIR__ . '/includes/admin_header.php';
if ($n = $_SESSION['admin_notice'] ?? null) { unset($_SESSION['admin_notice']); echo '<div class="alert alert-success" role="status">' . e($n) . '</div>'; }
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
$see = static fn(string $path): string => BASE_URL . (str_starts_with($path, 'storage/') ? 'admin/picture-held.php?f=' . rawurlencode($path) : $path);
?>
<h1>Pictures to check</h1>
<p><?= ut_pictures_service() ? 'Every picture a business adds is checked for nudity, violence and self-harm. Clear ones go up at once, bad ones are refused, and the ones we are not sure of wait here.' : 'Every picture a business adds waits here until you agree. To have clear ones go up by themselves, turn on the automatic check: run scripts/set_picture_check.php in the cPanel Terminal.' ?></p>
<?php if (!$held): ?><p class="cx-none">Nothing is waiting.</p><?php else: ?>
<form method="post"><?= $csrf ?>
  <div class="pk__all"><label class="ws-check"><input type="checkbox" id="pk-clear"> Show them clearly</label><?php if ($mayEdit && count($held) > 1): ?><button class="btn btn-secondary" name="all" value="1" onclick="return confirm('Put all <?= count($held) ?> pictures on this page on the website?')">All of these are fine</button><?php endif; ?></div>
  <ul class="pk" id="pk"><?php foreach ($held as $h): ?><li><input type="hidden" name="seen[]" value="<?= e($h['grp']) ?>"><button type="button" class="pk__pic" aria-label="Show this picture clearly"><img src="<?= e($see($h['path'])) ?>" alt="Picture from <?= e(uthenga_vendor_business_name($h['owner_id'])) ?>" loading="lazy"></button>
    <p><strong><?= e(uthenga_vendor_business_name($h['owner_id'])) ?></strong><small><?= e(uthenga_local_time((string) $h['at'], 'j M, H:i')) ?><?= $h['why'] !== '' ? '. ' . e($h['why']) : '' ?></small></p>
    <?php if ($mayEdit): ?><div class="pk__do"><button class="btn btn-primary btn-sm" name="yes" value="<?= e($h['grp']) ?>">Allow</button><select class="form-control" name="why[<?= e($h['grp']) ?>]" aria-label="Why not"><?php foreach ($whys as $k => $w): ?><option value="<?= e($k) ?>"><?= e($w) ?></option><?php endforeach; ?></select><button class="btn btn-danger btn-sm" name="no" value="<?= e($h['grp']) ?>">Refuse</button></div><?php endif; ?></li><?php endforeach; ?></ul>
  <?php if ($all > count($held)): ?><p><?= $all - count($held) ?> more after these.</p><?php endif; ?>
</form><?php endif; ?>
<?php if ($paused): ?><section id="paused"><h2>Cannot add pictures</h2><p>They had <?= UT_PICTURE_STRIKES ?> or more refused in 30 days.</p><div class="ws-scroll"><table class="ws-table"><thead><tr><th>Business</th><th>Refused</th><th>Why</th><th></th></tr></thead><tbody><?php foreach ($paused as $p): ?><tr><td><?= e(uthenga_vendor_business_name($p['owner_id'])) ?></td><td><?= (int) $p['n'] ?></td><td><?= e($p['why']) ?></td><td><?php if ($mayEdit): ?><form method="post"><?= $csrf ?><button class="ut-link" name="forgive" value="<?= e($p['owner_id']) ?>">Let them add pictures again</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
<?php if ($lately): ?><section><h2>Refused lately</h2><p>Refused pictures are not kept. The same one cannot be added again.</p><div class="ws-scroll"><table class="ws-table"><thead><tr><th>Business</th><th>Why</th><th>When</th><th>By</th></tr></thead><tbody><?php foreach ($lately as $l): ?><tr><td><?= e(uthenga_vendor_business_name($l['owner_id'])) ?></td><td><?= e($l['why']) ?></td><td><?= e(uthenga_local_time((string) $l['at'], 'j M, H:i')) ?></td><td><?= $l['by_whom'] ? e(dbQueryOne('SELECT name FROM users WHERE id = ?', [$l['by_whom']])['name'] ?? 'The office') : 'The automatic check' ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
<script>(function () { var list = document.getElementById('pk'), all = document.getElementById('pk-clear'); if (!list) return; all.addEventListener('change', function () { list.classList.toggle('is-clear', all.checked); }); list.addEventListener('click', function (e) { var b = e.target.closest('.pk__pic'); if (b) b.classList.toggle('is-clear'); }); })();</script>
<?php require_once __DIR__ . '/includes/admin_footer.php';
