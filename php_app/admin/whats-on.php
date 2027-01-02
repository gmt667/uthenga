<?php
/** What the home page shows: paid boosts first, then our own events, then these. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/shop_helpers.php';
require_once __DIR__ . '/../includes/whats_on.php';
require_once __DIR__ . '/../includes/event_kinds.php';
require_once __DIR__ . '/../includes/image_upload.php';
require_once __DIR__ . '/../includes/videos.php';
require_once __DIR__ . '/../includes/hero_photos.php';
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
    elseif (isset($_POST['photo']) && is_string($_POST['photo'])) {
        $do = $_POST['photo'];
        $photo = dbQueryOne('SELECT * FROM uthenga_hero_photos WHERE id = ?', [(int) ($_POST['photo_id'] ?? 0)]);
        $words = static fn(string $k, int $most): string => mb_substr(trim(is_string($_POST[$k] ?? null) ? $_POST[$k] : ''), 0, $most);
        try {
            if ($do !== 'save' && !$photo) throw new RuntimeException('That photo is not here any more.');
            if ($do === 'flip') {
                if (!$photo['is_active'] && dbCount('SELECT COUNT(*) FROM uthenga_hero_photos WHERE is_active = 1') >= UTHENGA_HERO_PHOTOS_MOST) throw new RuntimeException('The home page shows ' . UTHENGA_HERO_PHOTOS_MOST . ' photos at most. Turn one off first.');
                dbExecute('UPDATE uthenga_hero_photos SET is_active = 1 - is_active, updated_by = ? WHERE id = ?', [$_SESSION['user_id'], $photo['id']]);
                $_SESSION['admin_notice'] = $photo['place'] . ($photo['is_active'] ? ' is off the home page.' : ' is on the home page.');
            } elseif ($do === 'delete') {
                uthenga_hero_photo_drop($photo);
                logAction('Home page photo deleted', $photo['place']);
                $_SESSION['admin_notice'] = $photo['place'] . ' is deleted.';
            } else {
                [$place, $credit, $link, $licence] = [$words('place', 80), $words('credit', 80), $words('credit_url', 300), $words('licence', 30)];
                if (mb_strlen($place) < 3) throw new RuntimeException('Say where the photo was taken.');
                if (!isset(UTHENGA_HERO_LICENCES[$licence])) throw new RuntimeException('Choose why we may use the photo.');
                if ($link !== '' && !(filter_var($link, FILTER_VALIDATE_URL) && preg_match('~^https?://~i', $link))) throw new RuntimeException('The web address must start with https://');
                if ($licence !== '' && ($credit === '' || $link === '')) throw new RuntimeException('A free licence asks for the photographer\'s name and the page the photo came from.');
                if ($photo) {
                    dbExecute('UPDATE uthenga_hero_photos SET place = ?, credit = ?, credit_url = ?, licence = ?, updated_by = ? WHERE id = ?', [$place, $credit, $link, $licence, $_SESSION['user_id'], $photo['id']]);
                    $_SESSION['admin_notice'] = 'Saved.';
                } else {
                    if (dbCount('SELECT COUNT(*) FROM uthenga_hero_photos') >= 100) throw new RuntimeException('There are 100 photos already. Delete one first.');
                    [$big, $small] = uthenga_hero_photo_store($_FILES['picture'] ?? []);
                    $on = dbCount('SELECT COUNT(*) FROM uthenga_hero_photos WHERE is_active = 1') < UTHENGA_HERO_PHOTOS_MOST;
                    dbExecute('INSERT INTO uthenga_hero_photos (image_url, phone_url, place, credit, credit_url, licence, sort, is_active, updated_by) SELECT ?, ?, ?, ?, ?, ?, COALESCE(MAX(sort), 0) + 1, ?, ? FROM uthenga_hero_photos', [$big, $small, $place, $credit, $link, $licence, (int) $on, $_SESSION['user_id']]);
                    $_SESSION['admin_notice'] = $on ? 'The photo is on the home page.' : 'The photo is saved but off, because ' . UTHENGA_HERO_PHOTOS_MOST . ' are showing already.';
                }
                logAction($photo ? 'Home page photo changed' : 'Home page photo added', $place);
            }
            redirect($self . '#photos');
        } catch (RuntimeException $e) { $error = $e->getMessage(); $photoForm = ['id' => $photo['id'] ?? 0, 'place' => $words('place', 80), 'credit' => $words('credit', 80), 'credit_url' => $words('credit_url', 300), 'licence' => $words('licence', 30)]; }
    }
    elseif (isset($_POST['flip']) && $old && in_array($_POST['flip'], ['on_hero', 'is_active'], true)) {
        $field = $_POST['flip'];
        dbExecute("UPDATE uthenga_whats_on SET {$field} = 1 - {$field}, updated_by = ? WHERE id = ?", [$_SESSION['user_id'], $id]);
        $_SESSION['admin_notice'] = uthenga_whats_on_title($old) . ($field === 'on_hero' ? ($old['on_hero'] ? ' is off the home page.' : ' can show on the home page.') : ($old['is_active'] ? ' is hidden.' : ' is showing again.'));
        redirect($self . '?' . http_build_query(['kind' => $_GET['kind'] ?? '']));
    } elseif (isset($_POST['video_off']) && is_string($_POST['video_off'])) {
        $film = ut_videos([$_POST['video_off']])[$_POST['video_off']] ?? null;
        if ($film) {
            ut_video_save($film['item_id'], '', null, (string) $_SESSION['user_id']);
            $of = dbQueryOne('SELECT title FROM listings WHERE BINARY id = ?', [$film['item_id']])['title'] ?? 'your listing';
            logAction('Video taken off', $of . ': ' . $film['title']);
            if ($film['vendor_id']) uthenga_notify_user((string) $film['vendor_id'], 'video', 'Your video was taken off', 'The YouTube video on ' . $of . ' is off. Write to us if you want to know why.', 'vendor/videos.php');
        }
        $_SESSION['admin_notice'] = 'The video is off.';
        redirect($self . '#videos');
    } elseif (isset($_POST['fares']) && $old) {
        foreach ((array) ($_POST['f'] ?? []) as $fareId => $row) {
            $n = static fn(string $k): ?float => is_numeric($row[$k] ?? null) && $row[$k] > 0 ? round((float) $row[$k]) : null;
            if ($n('fare') !== null) dbExecute('UPDATE uthenga_coach_fares SET fare = ?, child = ?, fare_return = ? WHERE id = ? AND coach_id = ?', [$n('fare'), $n('child'), $n('fare_return'), (int) $fareId, $id]);
        }
        logAction('Coach fares changed', $old['title']);
        $_SESSION['admin_notice'] = 'The fares are saved.';
        redirect($self . '?edit=' . rawurlencode($id));
    } elseif (isset($_POST['delete'])) {
        $ids = array_values(array_filter((array) ($_POST['pick'] ?? [$id]), 'is_string'));
        $names = $ids ? array_map('uthenga_whats_on_title', dbQuery('SELECT title, versus FROM uthenga_whats_on WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids)) : [];
        if ($names) {
            $marks = implode(',', array_fill(0, count($ids), '?'));
            dbExecute("DELETE FROM uthenga_whats_on WHERE id IN ($marks)", $ids);
            foreach (array_keys(ut_videos($ids)) as $gone) ut_video_save($gone, '', null, (string) $_SESSION['user_id']);
            foreach (['uthenga_coach_fares', 'uthenga_coach_times', 'uthenga_coach_offices'] as $table) if (uthenga_table_exists($table)) dbExecute("DELETE FROM {$table} WHERE coach_id IN ($marks)", $ids);
            logAction('Posters deleted', implode(', ', array_slice($names, 0, 20)) . (count($names) > 20 ? ' and ' . (count($names) - 20) . ' more' : ''));
        }
        $_SESSION['admin_notice'] = $names ? (count($names) === 1 ? $names[0] . ' is deleted.' : count($names) . ' posters are deleted.') : 'Tick the ones to delete first.';
        redirect($self . '?' . http_build_query(['kind' => $_GET['kind'] ?? '']));
    } else {
        $form = array_map(static fn($v): string => is_string($v) ? trim($v) : '', $_POST) + ['image_url' => $old['image_url'] ?? ''];
        $url = static fn(string $u): bool => $u === '' || (filter_var($u, FILTER_VALIDATE_URL) && preg_match('~^https?://~i', $u));
        if (!isset(UTHENGA_WHATS_ON_KINDS[$form['kind'] ?? ''])) $error = 'Choose what kind of thing it is.';
        elseif (mb_strlen($form['title'] ?? '') < 3) $error = 'Give it a name.';
        elseif ($form['kind'] !== 'bus' && !DateTimeImmutable::createFromFormat('!Y-m-d', $form['starts_on'] ?? '')) $error = 'Choose the date.';
        elseif (($form['ends_on'] ?? '') !== '' && (!DateTimeImmutable::createFromFormat('!Y-m-d', $form['ends_on']) || $form['ends_on'] < ($form['starts_on'] ?? ''))) $error = 'The last day cannot be before the first.';
        elseif (($form['price_from'] ?? '') !== '' && (!is_numeric($form['price_from']) || $form['price_from'] < 0)) $error = 'The price must be a number in kwacha.';
        elseif (!$url($form['seller_url'] ?? '') || !$url($form['source_url'] ?? '')) $error = 'Web addresses must start with https://';
        else {
            try {
                // Checked before anything is saved, so a wrong link loses nothing.
                if (($form['video'] ?? '') !== '' && ut_video_id($form['video']) === '') throw new RuntimeException('That is not a link to a YouTube video. Open the video on YouTube, press Share, and copy the link.');
                if ($old && isset($form['video'])) ut_video_save($id, $form['video'], null, (string) $_SESSION['user_id']);
                $image = ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? (string) ($old['image_url'] ?? '') : uthenga_store_image($_FILES['image'], 'posters');
                if (!empty($_POST['drop_image'])) $image = '';
                $none = static fn(string $v, int $max): ?string => $v === '' ? null : mb_substr($v, 0, $max);
                $values = [$form['kind'], mb_substr($form['title'], 0, 160), $none($form['versus'], 120), isset(UTHENGA_COMPETITIONS[$form['competition'] ?? '']) ? $form['competition'] : null, $none($form['starts_on'], 10), ($form['ends_on'] ?? '') > $form['starts_on'] ? $form['ends_on'] : null, $none($form['starts_at'], 5), mb_substr($form['venue'], 0, 160), mb_substr($form['city'], 0, 60), $form['price_from'] === '' ? null : (float) $form['price_from'], $none($form['prices'], 300), $none($form['about'], 600), $none($form['seller'], 80), $none($form['seller_url'], 400), $none($form['phone'], 40), $none($form['source'], 80), $none($form['source_url'], 400), $image ?: null, isset($_POST['on_hero']) ? 1 : 0, $_SESSION['user_id']];
                if ($old) dbExecute('UPDATE uthenga_whats_on SET kind=?, title=?, versus=?, competition=?, starts_on=?, ends_on=?, starts_at=?, venue=?, city=?, price_from=?, prices=?, about=?, seller=?, seller_url=?, phone=?, source=?, source_url=?, image_url=?, on_hero=?, updated_by=?, updated_at=NOW() WHERE id=?', [...$values, $id]);
                else {
                    $id = mb_substr(trim(preg_replace('/[^a-z0-9]+/', '-', mb_strtolower($form['title'])), '-'), 0, 28) . '-' . bin2hex(random_bytes(3));
                    dbExecute('INSERT INTO uthenga_whats_on (kind, title, versus, competition, starts_on, ends_on, starts_at, venue, city, price_from, prices, about, seller, seller_url, phone, source, source_url, image_url, on_hero, updated_by, id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [...$values, $id]);
                }
                if (!$old && ($form['video'] ?? '') !== '') ut_video_save($id, $form['video'], null, (string) $_SESSION['user_id']);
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
    <label class="form-label" for="lg">League or cup, for a match</label><select class="form-control" id="lg" name="competition"><option value="">None of these</option><?php foreach (UTHENGA_COMPETITIONS as $key => [$label]): ?><option value="<?= $key ?>" <?= ($edit['competition'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
    <div class="ws-three"><div><label class="form-label" for="d">Date</label><input class="form-control" type="date" id="d" name="starts_on" value="<?= $v('starts_on') ?>"></div><div><label class="form-label" for="de">Last day, if it is more than one</label><input class="form-control" type="date" id="de" name="ends_on" value="<?= $v('ends_on') ?>"></div><div><label class="form-label" for="h">Starts at, if confirmed</label><input class="form-control" type="time" id="h" name="starts_at" value="<?= e(substr((string) ($edit['starts_at'] ?? ''), 0, 5)) ?>"></div></div>
    <label class="form-label" for="ve">Venue, or the towns a coach serves</label><input class="form-control" id="ve" name="venue" maxlength="160" value="<?= $v('venue') ?>">
    <label class="form-label" for="c">Town</label><input class="form-control" id="c" name="city" maxlength="60" list="towns" value="<?= $v('city') ?>"><datalist id="towns"><?php foreach (UTHENGA_TOWNS as $town): ?><option value="<?= e($town) ?>"><?php endforeach; ?></datalist>
    <label class="form-label" for="p">Cheapest ticket in kwacha. Leave empty if nobody has said</label><input class="form-control" id="p" name="price_from" inputmode="decimal" value="<?= $edit && ($edit['price_from'] ?? '') !== '' && $edit['price_from'] !== null ? e((string) (float) $edit['price_from']) : '' ?>">
    <label class="form-label" for="pp">All prices, in words</label><input class="form-control" id="pp" name="prices" maxlength="300" value="<?= $v('prices') ?>">
    <label class="form-label" for="a">About it</label><textarea class="form-control" id="a" name="about" rows="3" maxlength="600"><?= $v('about') ?></textarea>
    <p class="text-muted">The next five are notes for staff. Visitors only see the phone number.</p>
    <label class="form-label" for="s">Who sells the tickets</label><input class="form-control" id="s" name="seller" maxlength="80" value="<?= $v('seller') ?>">
    <label class="form-label" for="su">Where they sell them</label><input class="form-control" id="su" name="seller_url" type="url" placeholder="https://" value="<?= $v('seller_url') ?>">
    <label class="form-label" for="ph">Phone to book</label><input class="form-control" id="ph" name="phone" maxlength="40" value="<?= $v('phone') ?>">
    <label class="form-label" for="sr">Where these facts come from</label><input class="form-control" id="sr" name="source" maxlength="80" value="<?= $v('source') ?>">
    <label class="form-label" for="sl">Its web address</label><input class="form-control" id="sl" name="source_url" type="url" placeholder="https://" value="<?= $v('source_url') ?>">
    <label class="form-label" for="im">The organiser's own poster, if they gave it to you</label><input class="form-control" type="file" id="im" name="image" accept="image/jpeg,image/png,image/webp">
    <?php if (!empty($edit['image_url'])): ?><label class="ws-check"><input type="checkbox" name="drop_image" value="1"> Use the drawn poster instead</label><?php endif; ?>
    <label class="form-label" for="yt">YouTube video to play beside it</label><input class="form-control" id="yt" name="video" type="text" inputmode="url" maxlength="500" placeholder="https://youtu.be/" value="<?= e((string) ($edit['video'] ?? ut_video_link(!empty($edit['id']) ? (ut_videos([$edit['id']])[$edit['id']] ?? null) : null))) ?>"><small>On YouTube press Share and copy the link. Empty it to take the video off.</small>
    <label class="ws-check"><input type="checkbox" name="on_hero" value="1" <?= !empty($edit['on_hero']) ? 'checked' : '' ?>> Show it on the home page</label>
    <?php if ($mayEdit): ?><button class="btn btn-primary">Save</button><?php if ($edit && !empty($edit['id'])): ?> <button class="btn btn-secondary" name="delete" value="1" formnovalidate onclick="return confirm('Delete this for good?')">Delete</button><?php endif; endif; ?>
  </form>
  <?php if ($edit && ($edit['kind'] ?? '') === 'bus' && !empty($edit['id']) && ($fares = dbQuery('SELECT * FROM uthenga_coach_fares WHERE coach_id = ? ORDER BY town_from, id', [$edit['id']]))): ?><form method="post" class="ws-form office-fares"><?= $csrf ?><input type="hidden" name="id" value="<?= $v('id') ?>"><input type="hidden" name="fares" value="1">
    <h2>Fares in kwacha</h2><div class="ws-scroll"><table class="ws-table"><thead><tr><th>Route</th><th>Adult</th><th>Child</th><th>Adult return</th></tr></thead><tbody><?php foreach ($fares as $f): ?><tr><td><?= e($f['town_from'] . ' to ' . $f['town_to']) ?></td><?php foreach (['fare' => 'adult', 'child' => 'child', 'fare_return' => 'adult return'] as $field => $say): ?><td><input class="form-control" type="number" min="0" step="1" name="f[<?= (int) $f['id'] ?>][<?= $field ?>]" value="<?= $f[$field] !== null ? (int) $f[$field] : '' ?>" aria-label="<?= e($f['town_from'] . ' to ' . $f['town_to'] . ', ' . $say) ?>"<?= $field === 'fare' ? ' required' : '' ?>></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
    <?php if ($mayEdit): ?><button class="btn btn-primary">Save the fares</button><?php endif; ?></form><?php endif; ?>
</div>
<?php else: $rows = dbQuery('SELECT * FROM uthenga_whats_on' . ($kind !== '' ? ' WHERE kind = ?' : '') . ' ORDER BY starts_on IS NOT NULL AND ' . uthenga_whats_on_last() . ' < CURDATE(), starts_on IS NULL, starts_on, id LIMIT 200', $kind !== '' ? [$kind] : []); $now = uthenga_hero_posters(7); ?>
<section><h2>On the home page now</h2><p>Boosted posters come first, then your businesses' own events, then the ones below. A poster leaves by itself when its day has passed.</p>
  <ul class="office-hero"><?php foreach ($now as $p): ?><li><?= $p['image_url'] ? '<img src="' . e(uthenga_shop_asset_url((string) $p['image_url'])) . '" alt="">' : ut_poster($p['elsewhere']) ?><span><?= e($p['title']) ?><small><?= $p['boosted'] ? 'Boosted' : ($p['elsewhere'] ? 'Listed only' : 'Sold on Uthenga') ?></small></span></li><?php endforeach; ?></ul></section>
<?php if (uthenga_table_exists('uthenga_hero_photos')): $shots = uthenga_hero_photos(true); $failed = $photoForm ?? null;
$photoFields = static function (array $p) { $k = 'ph' . (int) ($p['id'] ?? 0); ?>
      <label class="form-label" for="<?= $k ?>p">Where it was taken</label><input class="form-control" id="<?= $k ?>p" name="place" maxlength="80" required placeholder="Lake Malawi" value="<?= e($p['place'] ?? '') ?>">
      <label class="form-label" for="<?= $k ?>l">Why we may use it</label><select class="form-control" id="<?= $k ?>l" name="licence"><?php foreach (UTHENGA_HERO_LICENCES as $code => $say): ?><option value="<?= e($code) ?>" <?= ($p['licence'] ?? '') === $code ? 'selected' : '' ?>><?= e($code === '' ? $say : 'Free licence, ' . $code) ?></option><?php endforeach; ?></select>
      <label class="form-label" for="<?= $k ?>c">Photographer's name</label><input class="form-control" id="<?= $k ?>c" name="credit" maxlength="80" value="<?= e($p['credit'] ?? '') ?>">
      <label class="form-label" for="<?= $k ?>u">The page the photo came from</label><input class="form-control" type="url" id="<?= $k ?>u" name="credit_url" maxlength="300" placeholder="https://" value="<?= e($p['credit_url'] ?? '') ?>">
<?php }; ?>
<section id="photos"><h2>Photos behind the headline</h2><p>They change together with the posters, every 10 seconds. Everyone gets them in a different order, and nobody sees one again until they have had them all. <?= count(array_filter($shots, static fn(array $p): bool => (bool) $p['is_active'])) ?> are showing.</p>
  <ol class="office-photos"><?php foreach ($shots as $p): ?><li<?= $p['is_active'] ? '' : ' class="is-off"' ?>><img src="<?= e(uthenga_shop_asset_url($p['image_url'])) ?>" alt="" loading="lazy"><div><strong><?= e($p['place']) ?></strong><small><?= $p['is_active'] ? 'Showing' : 'Off' ?><?= $p['credit'] !== '' ? '. Photo by ' . e($p['credit']) : '' ?></small>
    <?php if ($mayEdit): ?><form method="post" class="office-photos__do"><?= $csrf ?><input type="hidden" name="photo_id" value="<?= (int) $p['id'] ?>"><button class="ut-link" name="photo" value="flip"><?= $p['is_active'] ? 'Turn off' : 'Turn on' ?></button><button class="ut-link" name="photo" value="delete" onclick="return confirm('Delete this photo for good?')">Delete</button></form>
    <details<?= $failed && (int) $failed['id'] === (int) $p['id'] ? ' open' : '' ?>><summary>Change the words</summary><form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="photo_id" value="<?= (int) $p['id'] ?>"><?php $photoFields($failed && (int) $failed['id'] === (int) $p['id'] ? $failed : $p); ?><button class="btn btn-primary btn-sm" name="photo" value="save">Save</button></form></details><?php endif; ?></div></li><?php endforeach; ?></ol>
  <?php if (!$shots): ?><p>None yet. Without photos the top of the home page takes its colour from the posters.</p><?php endif; ?>
  <?php if ($mayEdit): ?><details class="office-photos__add"<?= $failed && !$failed['id'] ? ' open' : '' ?>><summary class="btn btn-primary btn-sm">Add a photo</summary><form method="post" enctype="multipart/form-data" class="ws-form"><?= $csrf ?>
      <label class="form-label" for="phf">The photo</label><input class="form-control" type="file" id="phf" name="picture" accept="image/jpeg,image/png,image/webp" required><small>A wide one, taken with the phone on its side. We make it lighter and cut a tall copy for phones.</small>
      <?php $photoFields($failed && !$failed['id'] ? $failed : []); ?><button class="btn btn-primary" name="photo" value="save">Put it on the home page</button></form></details><?php endif; ?></section>
<?php endif; ?>
<section><div class="cx-head"><h2>Listed, not sold here</h2><?php if ($mayEdit): ?><a class="btn btn-primary btn-sm" href="<?= $self ?>?new=1">Add one</a><?php endif; ?></div>
  <nav class="adm-tabs"><a href="<?= $self ?>"<?= $kind === '' ? ' aria-current="page"' : '' ?>>All</a><?php foreach (UTHENGA_WHATS_ON_KINDS as $key => [$label]): ?><a href="<?= $self ?>?kind=<?= $key ?>"<?= $kind === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a><?php endforeach; ?></nav>
  <?php if ($mayEdit && $rows): ?><form method="post" id="bin" class="office-bin"><?= $csrf ?><label><input type="checkbox" data-all> Tick all</label><button class="btn btn-secondary btn-sm" name="delete" value="1" onclick="var n=document.querySelectorAll('input[form=bin][name]:checked').length;return n?confirm('Delete '+n+(n===1?' poster':' posters')+' for good?'):true">Delete ticked</button></form><?php endif; ?>
  <div class="ws-scroll"><table class="ws-table"><thead><tr><?php if ($mayEdit): ?><th></th><?php endif; ?><th>Name</th><th>When</th><th>Tickets</th><th>Home page</th><th></th></tr></thead><tbody><?php foreach ($rows as $w): $past = $w['starts_on'] && ($w['ends_on'] ?? null ?: $w['starts_on']) < uthenga_malawi('Y-m-d'); ?>
    <tr<?= $past || !$w['is_active'] ? ' class="is-off"' : '' ?>><?php if ($mayEdit): ?><td><input type="checkbox" form="bin" name="pick[]" value="<?= e($w['id']) ?>" aria-label="Tick <?= e(uthenga_whats_on_title($w)) ?>"></td><?php endif; ?><td><a href="<?= $self ?>?edit=<?= rawurlencode($w['id']) ?>"><?= e(uthenga_whats_on_title($w)) ?></a><small><?= e($w['venue']) ?></small></td><td><?= $w['starts_on'] ? date('j M Y', strtotime($w['starts_on'])) . (!empty($w['ends_on']) ? ' to ' . date('j M', strtotime($w['ends_on'])) : '') : 'Always' ?><?= $past ? '<small>Finished</small>' : '' ?></td><td><?= $w['price_from'] !== null ? 'From ' . formatMWK((float) $w['price_from']) : 'No price given' ?><small><?= e((string) $w['seller']) ?></small></td>
      <?php foreach (['on_hero' => [$w['on_hero'] ? 'Yes' : 'No', $w['on_hero'] ? 'Take off' : 'Put on'], 'is_active' => ['', $w['is_active'] ? 'Hide' : 'Show']] as $field => [$say, $verb]): ?><td><?= $say ?><?php if ($mayEdit): ?> <form method="post"><?= $csrf ?><input type="hidden" name="id" value="<?= e($w['id']) ?>"><button class="ut-link" name="flip" value="<?= $field ?>"><?= $verb ?></button></form><?php endif; ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div></section>
<?php $films = uthenga_table_exists('uthenga_videos') ? dbQuery('SELECT v.*, l.title AS listing, l.listing_type, u.name AS vendor_name FROM uthenga_videos v INNER JOIN listings l ON BINARY l.id = BINARY v.item_id LEFT JOIN users u ON BINARY u.id = BINARY v.vendor_id ORDER BY v.created_at DESC LIMIT 100') : []; ?>
<section id="videos"><h2>Videos from businesses</h2><?php if (!$films): ?><p>None yet. Businesses add them on their Videos page.</p><?php else: ?><p>These show at once. Take off any that does not belong.</p>
  <div class="ws-scroll"><table class="ws-table"><thead><tr><th>Video</th><th>On</th><th>Added</th><th></th></tr></thead><tbody><?php foreach ($films as $f): ?><tr><td><a href="<?= e(ut_video_link($f)) ?>" target="_blank" rel="noopener"><?= e($f['title'] ?: 'Watch it') ?></a><small><?= e($f['channel']) ?></small></td><td><a href="<?= e(BASE_URL . marketplace_detail_url(['type' => $f['listing_type'], 'id' => $f['item_id']])) ?>"><?= e($f['listing']) ?></a><small><?= e((string) $f['vendor_name']) ?></small></td><td><?= date('j M Y', strtotime($f['created_at'])) ?></td><td><?php if ($mayEdit): ?><form method="post"><?= $csrf ?><button class="ut-link" name="video_off" value="<?= e($f['item_id']) ?>">Take off</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<script>(function () { var all = document.querySelector('[data-all]'); if (all) all.addEventListener('change', function () { document.querySelectorAll('input[form=bin][name]').forEach(function (b) { b.checked = all.checked; }); }); })();</script>
<?php endif;
require __DIR__ . '/includes/admin_footer.php';
