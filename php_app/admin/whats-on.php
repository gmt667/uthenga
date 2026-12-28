<?php
/** What the home page shows: paid boosts first, then our own events, then these. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/shop_helpers.php';
require_once __DIR__ . '/../includes/whats_on.php';
require_once __DIR__ . '/../includes/image_upload.php';
requireAdminPermission('marketing.view');
$pageTitle = 'Home page posters';
$activeNav = 'admin-whatson';
$mayEdit = adminHasPermission('marketing.manage');
$self = BASE_URL . 'admin/whats-on.php';
$error = '';
$form = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAdminPermission('marketing.manage');
    $id = trim((string) ($_POST['id'] ?? ''));
    $old = $id !== '' ? dbQueryOne('SELECT * FROM uthenga_whats_on WHERE id = ?', [$id]) : null;
    if (!validateCsrf()) $error = 'Please refresh the page and try again.';
    elseif (isset($_POST['flip']) && $old && in_array($_POST['flip'], ['on_hero', 'is_active'], true)) {
        $field = $_POST['flip'];
        dbExecute("UPDATE uthenga_whats_on SET {$field} = 1 - {$field}, updated_by = ? WHERE id = ?", [$_SESSION['user_id'], $id]);
        $_SESSION['admin_notice'] = uthenga_whats_on_title($old) . ($field === 'on_hero' ? ($old['on_hero'] ? ' is off the home page.' : ' can show on the home page.') : ($old['is_active'] ? ' is hidden.' : ' is showing again.'));
        redirect($self . '?' . http_build_query(['kind' => $_GET['kind'] ?? '']));
    } else {
        $form = array_map(static fn($v): string => is_string($v) ? trim($v) : '', $_POST) + ['image_url' => $old['image_url'] ?? ''];
        $url = static fn(string $u): bool => $u === '' || (filter_var($u, FILTER_VALIDATE_URL) && preg_match('~^https?://~i', $u));
        if (!isset(UTHENGA_WHATS_ON_KINDS[$form['kind'] ?? ''])) $error = 'Choose what kind of thing it is.';
        elseif (mb_strlen($form['title'] ?? '') < 3) $error = 'Give it a name.';
        elseif ($form['kind'] !== 'bus' && !DateTimeImmutable::createFromFormat('!Y-m-d', $form['starts_on'] ?? '')) $error = 'Choose the date.';
        elseif (($form['price_from'] ?? '') !== '' && (!is_numeric($form['price_from']) || $form['price_from'] < 0)) $error = 'The price must be a number in kwacha.';
        elseif (!$url($form['seller_url'] ?? '') || !$url($form['source_url'] ?? '')) $error = 'Web addresses must start with https://';
        else {
            try {
                $image = ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? (string) ($old['image_url'] ?? '') : uthenga_store_image($_FILES['image'], 'posters');
                if (!empty($_POST['drop_image'])) $image = '';
                $none = static fn(string $v, int $max): ?string => $v === '' ? null : mb_substr($v, 0, $max);
                $values = [$form['kind'], mb_substr($form['title'], 0, 160), $none($form['versus'], 120), $none($form['starts_on'], 10), $none($form['starts_at'], 5), mb_substr($form['venue'], 0, 160), mb_substr($form['city'], 0, 60), $form['price_from'] === '' ? null : (float) $form['price_from'], $none($form['prices'], 300), $none($form['about'], 600), $none($form['seller'], 80), $none($form['seller_url'], 400), $none($form['phone'], 40), $none($form['source'], 80), $none($form['source_url'], 400), $image ?: null, isset($_POST['on_hero']) ? 1 : 0, $_SESSION['user_id']];
                if ($old) dbExecute('UPDATE uthenga_whats_on SET kind=?, title=?, versus=?, starts_on=?, starts_at=?, venue=?, city=?, price_from=?, prices=?, about=?, seller=?, seller_url=?, phone=?, source=?, source_url=?, image_url=?, on_hero=?, updated_by=?, updated_at=NOW() WHERE id=?', [...$values, $id]);
                else {
                    $id = mb_substr(trim(preg_replace('/[^a-z0-9]+/', '-', mb_strtolower($form['title'])), '-'), 0, 28) . '-' . bin2hex(random_bytes(3));
                    dbExecute('INSERT INTO uthenga_whats_on (kind, title, versus, starts_on, starts_at, venue, city, price_from, prices, about, seller, seller_url, phone, source, source_url, image_url, on_hero, updated_by, id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [...$values, $id]);
                }
                logAction($old ? 'Poster changed' : 'Poster added', $form['title']);
                $_SESSION['admin_notice'] = 'Saved.';
                redirect($self . '?edit=' . rawurlencode($id));
            } catch (RuntimeException $e) { $error = $e->getMessage(); }
        }
        $form['id'] = $id;
    }
}
$edit = $form ?? (isset($_GET['edit']) ? dbQueryOne('SELECT * FROM uthenga_whats_on WHERE id = ?', [(string) $_GET['edit']]) : null);
$adding = isset($_GET['new']) && !$edit;
$kind = isset(UTHENGA_WHATS_ON_KINDS[$_GET['kind'] ?? '']) ? (string) $_GET['kind'] : '';
$notice = $_SESSION['admin_notice'] ?? '';
unset($_SESSION['admin_notice']);
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
require __DIR__ . '/includes/admin_header.php';
if ($error !== '') echo '<div class="alert alert-error" role="alert">' . e($error) . '</div>';
if ($notice !== '') echo '<div class="alert alert-success" role="status">' . e($notice) . '</div>';
if ($edit || $adding): $v = static fn(string $k): string => e((string) ($edit[$k] ?? '')); $safe = ($edit ?: []) + array_fill_keys(['id', 'title', 'versus', 'starts_on', 'starts_at', 'venue', 'city', 'price_from', 'phone', 'kind'], null); if (($safe['price_from'] ?? '') === '') $safe['price_from'] = null; ?>
<p><a href="<?= $self ?>">Back to all posters</a></p>
<div class="office-poster">
  <?php if ($edit): ?><div><?= !empty($edit['image_url']) ? '<img src="' . e(uthenga_shop_asset_url((string) $edit['image_url'])) . '" alt="">' : ut_poster(array_map(static fn($x) => $x, $safe)) ?></div><?php endif; ?>
  <form method="post" enctype="multipart/form-data" class="ws-form"><?= $csrf ?><input type="hidden" name="id" value="<?= $v('id') ?>">
    <label class="form-label" for="k">Kind</label><select class="form-control" id="k" name="kind"><?php foreach (UTHENGA_WHATS_ON_KINDS as $key => [$label]): ?><option value="<?= $key ?>" <?= ($edit['kind'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
    <label class="form-label" for="t">Name, or the home team</label><input class="form-control" id="t" name="title" maxlength="160" required value="<?= $v('title') ?>">
    <label class="form-label" for="vs">Away team, for a match</label><input class="form-control" id="vs" name="versus" maxlength="120" value="<?= $v('versus') ?>">
    <div class="ws-three"><div><label class="form-label" for="d">Date</label><input class="form-control" type="date" id="d" name="starts_on" value="<?= $v('starts_on') ?>"></div><div><label class="form-label" for="h">Starts at, if confirmed</label><input class="form-control" type="time" id="h" name="starts_at" value="<?= e(substr((string) ($edit['starts_at'] ?? ''), 0, 5)) ?>"></div></div>
    <label class="form-label" for="ve">Venue, or the towns a coach serves</label><input class="form-control" id="ve" name="venue" maxlength="160" value="<?= $v('venue') ?>">
    <label class="form-label" for="c">Town</label><input class="form-control" id="c" name="city" maxlength="60" list="towns" value="<?= $v('city') ?>"><datalist id="towns"><?php foreach (UTHENGA_TOWNS as $town): ?><option value="<?= e($town) ?>"><?php endforeach; ?></datalist>
    <label class="form-label" for="p">Cheapest ticket in kwacha. Leave empty if nobody has said</label><input class="form-control" id="p" name="price_from" inputmode="decimal" value="<?= $edit && ($edit['price_from'] ?? '') !== '' && $edit['price_from'] !== null ? e((string) (float) $edit['price_from']) : '' ?>">
    <label class="form-label" for="pp">All prices, in words</label><input class="form-control" id="pp" name="prices" maxlength="300" value="<?= $v('prices') ?>">
    <label class="form-label" for="a">About it</label><textarea class="form-control" id="a" name="about" rows="3" maxlength="600"><?= $v('about') ?></textarea>
    <label class="form-label" for="s">Who sells the tickets</label><input class="form-control" id="s" name="seller" maxlength="80" value="<?= $v('seller') ?>">
    <label class="form-label" for="su">Where they sell them</label><input class="form-control" id="su" name="seller_url" type="url" placeholder="https://" value="<?= $v('seller_url') ?>">
    <label class="form-label" for="ph">Phone to book</label><input class="form-control" id="ph" name="phone" maxlength="40" value="<?= $v('phone') ?>">
    <label class="form-label" for="sr">Where these facts come from</label><input class="form-control" id="sr" name="source" maxlength="80" value="<?= $v('source') ?>">
    <label class="form-label" for="sl">Its web address</label><input class="form-control" id="sl" name="source_url" type="url" placeholder="https://" value="<?= $v('source_url') ?>">
    <label class="form-label" for="im">The organiser's own poster, if they gave it to you</label><input class="form-control" type="file" id="im" name="image" accept="image/jpeg,image/png,image/webp">
    <?php if (!empty($edit['image_url'])): ?><label class="ws-check"><input type="checkbox" name="drop_image" value="1"> Use the drawn poster instead</label><?php endif; ?>
    <label class="ws-check"><input type="checkbox" name="on_hero" value="1" <?= !empty($edit['on_hero']) ? 'checked' : '' ?>> Show it on the home page</label>
    <?php if ($mayEdit): ?><button class="btn btn-primary">Save</button><?php endif; ?>
  </form>
</div>
<?php else: $rows = dbQuery('SELECT * FROM uthenga_whats_on' . ($kind !== '' ? ' WHERE kind = ?' : '') . ' ORDER BY starts_on IS NOT NULL AND starts_on < CURDATE(), starts_on IS NULL, starts_on, id LIMIT 200', $kind !== '' ? [$kind] : []); $now = uthenga_hero_posters(7); ?>
<section><h2>On the home page now</h2><p>Boosted posters come first, then your businesses' own events, then the ones below. A poster leaves by itself when its day has passed.</p>
  <ul class="office-hero"><?php foreach ($now as $p): ?><li><?= $p['image_url'] ? '<img src="' . e(uthenga_shop_asset_url((string) $p['image_url'])) . '" alt="">' : ut_poster($p['elsewhere']) ?><span><?= e($p['title']) ?><small><?= $p['boosted'] ? 'Boosted' : ($p['elsewhere'] ? 'Sold elsewhere' : 'Sold on Uthenga') ?></small></span></li><?php endforeach; ?></ul></section>
<section><div class="cx-head"><h2>Sold elsewhere</h2><?php if ($mayEdit): ?><a class="btn btn-primary btn-sm" href="<?= $self ?>?new=1">Add one</a><?php endif; ?></div>
  <nav class="adm-tabs"><a href="<?= $self ?>"<?= $kind === '' ? ' aria-current="page"' : '' ?>>All</a><?php foreach (UTHENGA_WHATS_ON_KINDS as $key => [$label]): ?><a href="<?= $self ?>?kind=<?= $key ?>"<?= $kind === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a><?php endforeach; ?></nav>
  <div class="ws-scroll"><table class="ws-table"><thead><tr><th>Name</th><th>When</th><th>Tickets</th><th>Home page</th><th></th></tr></thead><tbody><?php foreach ($rows as $w): $past = $w['starts_on'] && $w['starts_on'] < uthenga_malawi('Y-m-d'); ?>
    <tr<?= $past || !$w['is_active'] ? ' class="is-off"' : '' ?>><td><a href="<?= $self ?>?edit=<?= rawurlencode($w['id']) ?>"><?= e(uthenga_whats_on_title($w)) ?></a><small><?= e($w['venue']) ?></small></td><td><?= $w['starts_on'] ? date('j M Y', strtotime($w['starts_on'])) : 'Always' ?><?= $past ? '<small>Finished</small>' : '' ?></td><td><?= $w['price_from'] !== null ? 'From ' . formatMWK((float) $w['price_from']) : 'No price given' ?><small><?= e((string) $w['seller']) ?></small></td>
      <?php foreach (['on_hero' => [$w['on_hero'] ? 'Yes' : 'No', $w['on_hero'] ? 'Take off' : 'Put on'], 'is_active' => ['', $w['is_active'] ? 'Hide' : 'Show']] as $field => [$say, $verb]): ?><td><?= $say ?><?php if ($mayEdit): ?> <form method="post"><?= $csrf ?><input type="hidden" name="id" value="<?= e($w['id']) ?>"><button class="ut-link" name="flip" value="<?= $field ?>"><?= $verb ?></button></form><?php endif; ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div></section>
<?php endif;
require __DIR__ . '/includes/admin_footer.php';
