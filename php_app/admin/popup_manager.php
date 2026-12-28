<?php
/** The notice on the home page: a title, a few words, a picture and a button. The newest one that is on is the one people see. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/image_upload.php';
requireAdminPermission('marketing.view');
$pageTitle = 'Home page notice';
$activeNav = 'admin-promotions';
$may = adminHasPermission('marketing.manage');
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAdminPermission('marketing.manage');
    $do = (string) ($_POST['do'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    try {
        if (!validateCsrf()) throw new RuntimeException('Your session has expired. Please try again.');
        if ($do === 'switch') { dbExecute('UPDATE promotional_popups SET is_active = 1 - is_active WHERE id = ?', [$id]); $said = 'Saved.'; }
        elseif ($do === 'delete') { dbExecute('DELETE FROM promotional_popups WHERE id = ?', [$id]); logAction('Home page notice deleted', 'Notice ' . $id); $said = 'Deleted.'; }
        elseif ($do === 'save') {
            $title = mb_substr(trim((string) ($_POST['title'] ?? '')), 0, 200);
            if ($title === '') throw new RuntimeException('Enter a title.');
            $link = mb_substr(trim((string) ($_POST['link'] ?? '')), 0, 500);
            // Our own pages (events.php) or a full web address. Nothing that could run a script.
            if ($link !== '' && !preg_match('#^https?://[^\s]+$#i', $link) && !preg_match('#^/?[a-z0-9_\-/]+(\.php)?(\?[^\s"<>]*)?$#i', $link)) throw new RuntimeException('Enter a page of this site, like events.php, or a full address that starts with https://');
            $day = static function (string $key): ?string {
                $typed = trim((string) ($_POST[$key] ?? ''));
                if ($typed === '') return null;
                $date = DateTime::createFromFormat('!Y-m-d', $typed);
                if (!$date || $date->format('Y-m-d') !== $typed) throw new RuntimeException('Choose the dates from the calendar.');
                return $typed;
            };
            [$from, $to] = [$day('from'), $day('to')];
            if ($from && $to && $to < $from) throw new RuntimeException('The last day must come after the first day.');
            $set = [$title, mb_substr(trim((string) ($_POST['words'] ?? '')), 0, 600) ?: null, mb_substr(trim((string) ($_POST['button'] ?? '')), 0, 100) ?: 'Learn more', $link ?: '#', empty($_POST['on']) ? 0 : 1, $from, $to];
            $picture = ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? null : uthenga_store_image($_FILES['image'], 'notices');
            if ($id) {
                dbExecute('UPDATE promotional_popups SET title = ?, description = ?, cta_text = ?, cta_url = ?, is_active = ?, start_date = ?, end_date = ? WHERE id = ?', [...$set, $id]);
                if ($picture || !empty($_POST['no_picture'])) dbExecute('UPDATE promotional_popups SET image_url = ? WHERE id = ?', [$picture, $id]);
            } else dbExecute('INSERT INTO promotional_popups (title, description, cta_text, cta_url, is_active, start_date, end_date, image_url) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [...$set, $picture]);
            logAction('Home page notice saved', $title);
            $said = 'Saved.';
        } else throw new RuntimeException('That did not work. Please try again.');
        $_SESSION['admin_notice'] = $said;
        redirect(BASE_URL . 'admin/popup_manager.php');
    } catch (PDOException $fault) { throw $fault;
    } catch (RuntimeException $problem) { $error = $problem->getMessage(); }
}
$notice = $_SESSION['admin_notice'] ?? ''; unset($_SESSION['admin_notice']);
$all = dbQuery('SELECT * FROM promotional_popups ORDER BY id DESC');
$editId = (int) ($_POST['id'] ?? $_GET['edit'] ?? 0);
$edit = $editId ? dbQueryOne('SELECT * FROM promotional_popups WHERE id = ?', [$editId]) : null;
$v = static fn(string $post, string $col): string => e((string) ($_POST[$post] ?? $edit[$col] ?? ''));
$today = uthenga_malawi('Y-m-d');
$shown = 0;
foreach ($all as $p) if ($p['is_active'] && (!$p['start_date'] || $p['start_date'] <= $today) && (!$p['end_date'] || $p['end_date'] >= $today)) { $shown = (int) $p['id']; break; }
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
$src = static fn(string $url): string => preg_match('#^https?://#i', $url) ? $url : BASE_URL . ltrim($url, '/');
require_once __DIR__ . '/includes/admin_header.php';
?>
<div class="page-header"><div><h1 class="page-title">Home page notice</h1><p class="text-muted">A short message with a button, near the end of the home page. If several are on, people see the newest.</p></div></div>
<?php if ($notice !== ''): ?><div class="alert alert-success" role="status"><?= e($notice) ?></div><?php endif; if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if (!$all): ?><p class="cx-none">There is no notice, so the home page shows nothing there.</p><?php endif; ?>
<?php foreach ($all as $p): ?><article class="notice-row">
  <?php if ($p['image_url']): ?><img src="<?= e($src((string) $p['image_url'])) ?>" alt="" loading="lazy"><?php endif; ?>
  <div><h2><?= e($p['title']) ?></h2><p><?= e((string) $p['description']) ?></p><p class="text-muted"><?php if ($p['cta_url'] && $p['cta_url'] !== '#'): ?>Button “<?= e($p['cta_text']) ?>” opens <?= e($p['cta_url']) ?>. <?php endif; ?><?= $p['start_date'] ? 'From ' . date('j M Y', strtotime($p['start_date'])) . '. ' : '' ?><?= $p['end_date'] ? 'Until ' . date('j M Y', strtotime($p['end_date'])) . '.' : '' ?></p></div>
  <div><span class="badge <?= (int) $p['id'] === $shown ? 'badge-approved' : 'badge-pending' ?>"><?= (int) $p['id'] === $shown ? 'People see this one' : (!$p['is_active'] ? 'Off' : ($p['start_date'] > $today ? 'Not started' : ($p['end_date'] && $p['end_date'] < $today ? 'Finished' : 'Behind a newer one'))) ?></span>
    <?php if ($may): ?><div class="adm-do"><a class="btn btn-secondary btn-sm" href="?edit=<?= (int) $p['id'] ?>#write">Change</a> <form method="post"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><button class="btn btn-secondary btn-sm" name="do" value="switch"><?= $p['is_active'] ? 'Turn off' : 'Turn on' ?></button> <button class="btn btn-danger btn-sm" name="do" value="delete" onclick="return confirm('Delete this notice? It cannot be brought back.')">Delete</button></form></div><?php endif; ?></div>
</article><?php endforeach; ?>
<?php if ($may): ?><section><h2 id="write"><?= $edit ? 'Change “' . e($edit['title']) . '”' : 'Write a notice' ?></h2>
<form method="post" action="popup_manager.php" enctype="multipart/form-data" class="ws-form" style="max-width:620px"><?= $csrf ?><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= $edit ? (int) $edit['id'] : 0 ?>">
  <label class="form-label" for="nt">Title</label><input class="form-control" id="nt" name="title" maxlength="200" required placeholder="Lake of Stars tickets are out" value="<?= $v('title', 'title') ?>">
  <label class="form-label" for="nw">A few words</label><textarea class="form-control" id="nw" name="words" rows="3" maxlength="600"><?= $v('words', 'description') ?></textarea>
  <div class="ws-three"><div><label class="form-label" for="nb">Words on the button</label><input class="form-control" id="nb" name="button" maxlength="100" placeholder="Learn more" value="<?= $v('button', 'cta_text') ?>"></div>
    <div><label class="form-label" for="nl">Page it opens</label><input class="form-control" id="nl" name="link" maxlength="500" placeholder="events.php" value="<?= ($x = $v('link', 'cta_url')) === '#' ? '' : $x ?>"></div></div>
  <div class="ws-three"><div><label class="form-label" for="nf">First day, if you want one</label><input class="form-control" id="nf" type="date" name="from" value="<?= $v('from', 'start_date') ?>"></div>
    <div><label class="form-label" for="nu">Last day</label><input class="form-control" id="nu" type="date" name="to" value="<?= $v('to', 'end_date') ?>"></div></div>
  <label class="form-label" for="ni">Picture, if you want one</label><input class="form-control" id="ni" type="file" name="image" accept="image/jpeg,image/png,image/webp">
  <?php if (!empty($edit['image_url'])): ?><label class="adm-check"><input type="checkbox" name="no_picture" value="1"> Take the picture away</label><?php endif; ?>
  <label class="adm-check"><input type="checkbox" name="on" value="1" <?= ($_POST ? !empty($_POST['on']) : !$edit || $edit['is_active']) ? 'checked' : '' ?>> Show it on the home page</label>
  <p><button class="btn btn-primary">Save</button><?php if ($edit): ?> <a class="btn btn-secondary" href="popup_manager.php">Leave it as it was</a><?php endif; ?></p></form></section><?php endif; ?>
<?php require_once __DIR__ . '/includes/admin_footer.php';
