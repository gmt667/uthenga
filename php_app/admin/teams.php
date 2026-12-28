<?php
/** The teams vendors choose from when they set up a match, and the logo each one shows. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/shop_helpers.php';
require_once __DIR__ . '/../includes/teams.php';
require_once __DIR__ . '/../includes/image_upload.php';
requireAdminPermission('marketing.view');
$pageTitle = 'Teams and logos';
$activeNav = 'admin-teams';
$mayEdit = adminHasPermission('marketing.manage');
$self = BASE_URL . 'admin/teams.php';
$sports = ['football' => 'Football', 'netball' => 'Netball', 'basketball' => 'Basketball', 'other' => 'Other'];
$error = '';
$plain = static fn(string $s): string => preg_replace('/[^a-z0-9]+/', '', mb_strtolower($s));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAdminPermission('marketing.manage');
    $who = $_SESSION['user_id'];
    $team = dbQueryOne('SELECT * FROM uthenga_teams WHERE id = ?', [(string) ($_POST['id'] ?? '')]);
    try {
        if (!validateCsrf()) throw new RuntimeException('Please refresh the page and try again.');
        $act = (string) ($_POST['act'] ?? '');
        $done = '';
        if ($act === 'logos') {
            // A file finds its team by its name: "mighty-wanderers.png" goes to Mighty Wanderers.
            $all = dbQuery('SELECT id, name FROM uthenga_teams');
            $saved = $lost = [];
            foreach ((array) ($_FILES['logos']['name'] ?? []) as $i => $file) {
                if (($_FILES['logos']['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
                $stem = $plain(preg_replace('/\b(logo|badge|crest|fc)\b/i', '', str_replace(['-', '_'], ' ', pathinfo((string) $file, PATHINFO_FILENAME))));
                $match = null;
                foreach ($all as $t) if ($stem !== '' && in_array($stem, [$plain($t['id']), $plain($t['name']), $plain(preg_replace('/\bfc\b/i', '', $t['name']))], true)) { $match = $t; break; }
                if (!$match) { $lost[] = (string) $file; continue; }
                $url = uthenga_store_image(array_combine(['name', 'type', 'tmp_name', 'error', 'size'], array_map(static fn($k) => $_FILES['logos'][$k][$i], ['name', 'type', 'tmp_name', 'error', 'size'])), 'teams');
                dbExecute('UPDATE uthenga_teams SET logo_url = ?, updated_by = ? WHERE id = ?', [$url, $who, $match['id']]);
                $saved[] = $match['name'];
            }
            if (!$saved && !$lost) throw new RuntimeException('Choose the logo files first.');
            $done = ($saved ? count($saved) . (count($saved) === 1 ? ' logo is saved: ' : ' logos are saved: ') . implode(', ', $saved) . '.' : '') . ($lost ? ' No team is called ' . implode(', ', $lost) . '. Rename the file to the team\'s name, or add the logo under the team below.' : '');
        } elseif ($act === 'add') {
            $name = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($_POST['name'] ?? ''))));
            $id = trim(preg_replace('/[^a-z0-9]+/', '-', mb_strtolower($name)), '-');
            if (mb_strlen($name) < 2 || $id === '' || !isset($sports[$_POST['sport'] ?? ''])) throw new RuntimeException('Give the team a name and a sport.');
            if (dbQueryOne('SELECT id FROM uthenga_teams WHERE id = ? OR (name = ? AND sport = ?)', [$id, $name, $_POST['sport']])) throw new RuntimeException($name . ' is already in the list.');
            $league = trim(strip_tags((string) ($_POST['league'] ?? ''))) ?: 'More teams';
            $colour = preg_match('/^#[0-9a-f]{6}$/i', (string) ($_POST['colour'] ?? '')) ? $_POST['colour'] : '#0a3d91';
            $logo = ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? null : uthenga_store_image($_FILES['logo'], 'teams');
            dbExecute('INSERT INTO uthenga_teams (id, name, sport, league, initials, colour_a, logo_url, sort_order, updated_by) VALUES (?,?,?,?,?,?,?,900,?)', [mb_substr($id, 0, 60), mb_substr($name, 0, 100), $_POST['sport'], mb_substr($league, 0, 80), mb_substr(uthenga_team_initials($name), 0, 4), $colour, $logo, $who]);
            $done = $name . ' is added.';
        } elseif ($team && $act === 'logo') {
            dbExecute('UPDATE uthenga_teams SET logo_url = ?, updated_by = ? WHERE id = ?', [uthenga_store_image($_FILES['logo'] ?? [], 'teams'), $who, $team['id']]);
            $done = 'The logo of ' . $team['name'] . ' is saved.';
        } elseif ($team && $act === 'nologo') {
            dbExecute('UPDATE uthenga_teams SET logo_url = NULL, updated_by = ? WHERE id = ?', [$who, $team['id']]);
            $done = $team['name'] . ' has its drawn badge again.';
        } elseif ($team && $act === 'flip') {
            dbExecute('UPDATE uthenga_teams SET is_active = 1 - is_active, updated_by = ? WHERE id = ?', [$who, $team['id']]);
            $done = $team['name'] . ($team['is_active'] ? ' is off the list. Matches already set up keep its name.' : ' is back on the list.');
        } else throw new RuntimeException('That team is no longer in the list.');
        logAction('Teams changed', trim($done));
        $_SESSION['admin_notice'] = trim($done);
        redirect($self);
    } catch (RuntimeException $problem) { $error = $problem->getMessage(); }
}

$groups = [];
foreach (dbQuery('SELECT * FROM uthenga_teams ORDER BY sort_order, name') as $t) $groups[$t['league']][] = $t;
$with = count(array_filter(array_merge(...array_values($groups ?: [[]])), static fn(array $t): bool => !empty($t['logo_url'])));
$total = array_sum(array_map('count', $groups));
$notice = $_SESSION['admin_notice'] ?? '';
unset($_SESSION['admin_notice']);
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
require __DIR__ . '/includes/admin_header.php';
if ($error !== '') echo '<div class="alert alert-error" role="alert">' . e($error) . '</div>';
if ($notice !== '') echo '<div class="alert alert-success" role="status">' . e($notice) . '</div>';
?>
<p><?= $total ?> teams, <?= $with ?> with their own logo. Vendors choose from these when they set up a match. A team without a logo shows a badge we draw from its initials.</p>
<?php if ($mayEdit): ?>
<div class="tm-tools">
  <form method="post" enctype="multipart/form-data" class="ws-form"><?= $csrf ?><input type="hidden" name="act" value="logos">
    <h2>Add many logos at once</h2>
    <p>Name each file after its team, for example <b>mighty-wanderers.png</b>, then choose them all together. Use logos the club or league has given you.</p>
    <input class="form-control" type="file" name="logos[]" multiple accept="image/jpeg,image/png,image/webp" aria-label="Logo files" required>
    <button class="btn btn-primary">Save the logos</button>
  </form>
  <form method="post" enctype="multipart/form-data" class="ws-form"><?= $csrf ?><input type="hidden" name="act" value="add">
    <h2>Add a team</h2>
    <label class="form-label" for="n">Name</label><input class="form-control" id="n" name="name" maxlength="100" required>
    <div class="ws-three"><div><label class="form-label" for="s">Sport</label><select class="form-control" id="s" name="sport"><?php foreach ($sports as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div>
      <div><label class="form-label" for="l">League</label><input class="form-control" id="l" name="league" maxlength="80" list="leagues"><datalist id="leagues"><?php foreach (array_keys($groups) as $g): ?><option value="<?= e($g) ?>"><?php endforeach; ?></datalist></div>
      <div><label class="form-label" for="c">Colour</label><input class="form-control" type="color" id="c" name="colour" value="#0a3d91"></div></div>
    <label class="form-label" for="g">Logo, if you have it</label><input class="form-control" type="file" id="g" name="logo" accept="image/jpeg,image/png,image/webp">
    <button class="btn btn-secondary">Add the team</button>
  </form>
</div>
<?php endif; ?>
<?php foreach ($groups as $league => $teams): ?><section><h2><?= e($league) ?></h2><ul class="tm-grid"><?php foreach ($teams as $t): ?>
  <li<?= $t['is_active'] ? '' : ' class="is-off"' ?>><?= ut_team_badge($t) ?><strong><?= e($t['name']) ?></strong>
    <?php if ($mayEdit): ?><form method="post" enctype="multipart/form-data"><?= $csrf ?><input type="hidden" name="id" value="<?= e($t['id']) ?>">
      <label class="ut-link"><?= $t['logo_url'] ? 'Change logo' : 'Add logo' ?><input type="file" name="logo" accept="image/jpeg,image/png,image/webp" aria-label="Logo of <?= e($t['name']) ?>" onchange="this.form.act.value='logo';this.form.submit()"></label>
      <input type="hidden" name="act" value="flip">
      <?php if ($t['logo_url']): ?><button class="ut-link" onclick="this.form.act.value='nologo'">Remove logo</button><?php endif; ?>
      <button class="ut-link"><?= $t['is_active'] ? 'Hide' : 'Show' ?></button></form><?php endif; ?></li><?php endforeach; ?></ul></section><?php endforeach;
require __DIR__ . '/includes/admin_footer.php';
