<?php
/** The big photos behind the headline on the home page, and the office's way of changing them. */
require_once __DIR__ . '/pictures.php';
require_once __DIR__ . '/shop_helpers.php';

const UTHENGA_HERO_PHOTOS_MOST = 60;
const UTHENGA_HERO_SEEN = 'ut_photos'; // which ones this visitor has had, oldest first; assets/js/home.js writes it
/** How free photos may be used. Empty means it is ours, or we were given it. */
const UTHENGA_HERO_LICENCES = [
    '' => 'It is ours, or the owner said yes',
    'Public domain' => 'https://creativecommons.org/publicdomain/mark/1.0/',
    'CC BY 4.0' => 'https://creativecommons.org/licenses/by/4.0/', 'CC BY-SA 4.0' => 'https://creativecommons.org/licenses/by-sa/4.0/',
    'CC BY 3.0' => 'https://creativecommons.org/licenses/by/3.0/', 'CC BY-SA 3.0' => 'https://creativecommons.org/licenses/by-sa/3.0/',
    'CC BY 2.0' => 'https://creativecommons.org/licenses/by/2.0/', 'CC BY-SA 2.0' => 'https://creativecommons.org/licenses/by-sa/2.0/',
];

function uthenga_hero_photos(bool $all = false): array
{
    if (!uthenga_table_exists('uthenga_hero_photos')) return [];
    return dbQuery('SELECT * FROM uthenga_hero_photos' . ($all ? '' : ' WHERE is_active = 1') . ' ORDER BY sort, id LIMIT ' . ($all ? 100 : UTHENGA_HERO_PHOTOS_MOST));
}

/** A different order for everyone: first the ones this visitor has not had yet, then those they had longest ago. */
function uthenga_hero_photos_mixed(): array
{
    $new = uthenga_hero_photos();
    $had = [];
    $seen = array_map('intval', array_slice(explode('.', is_string($_COOKIE[UTHENGA_HERO_SEEN] ?? null) ? $_COOKIE[UTHENGA_HERO_SEEN] : ''), -200));
    foreach ($seen as $id) foreach ($new as $n => $p) if ((int) $p['id'] === $id) { $had[] = $p; unset($new[$n]); }
    shuffle($new);
    // The longer ago half is mixed too, so the second time round is not the first time over again.
    $old = array_splice($had, 0, intdiv(count($had) + 1, 2));
    shuffle($old); shuffle($had);
    return [...$new, ...$old, ...$had];
}

function ut_hero_photo(array $p, bool $first): void
{
    $big = e(uthenga_shop_asset_url($p['image_url'])); $small = e(uthenga_shop_asset_url($p['phone_url'] ?: $p['image_url'])); $later = $first ? '' : 'data-later-';
    echo '<picture data-id="' . (int) $p['id'] . '"' . ($first ? ' class="is-on"' : '') . '><source media="(max-width: 820px)" ' . $later . 'srcset="' . $small . '"><img ' . $later . 'src="' . $big . '" alt=""' . ($first ? ' fetchpriority="high"' : '') . '></picture>';
}

/** "Lake Malawi. Photo by A. Person, CC BY 4.0". Free licences ask for the name, a link, and a word when the photo was cut. */
function ut_hero_credit(array $p): string
{
    $link = static fn(string $url, string $say): string => $url === '' ? e($say) : '<a href="' . e($url) . '" target="_blank" rel="noopener">' . e($say) . '</a>';
    $say = e($p['place']);
    if ($p['credit'] !== '') $say .= '. Photo by ' . $link($p['credit_url'], $p['credit']);
    if ($p['licence'] !== '' && isset(UTHENGA_HERO_LICENCES[$p['licence']])) $say .= ', ' . $link(UTHENGA_HERO_LICENCES[$p['licence']], $p['licence']) . ', cropped';
    return $say;
}

/** Checks an uploaded photo and keeps it in two sizes: wide for computers, tall for phones. Returns both addresses. */
function uthenga_hero_photo_store(array $file): array
{
    if (in_array($file['error'] ?? 4, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($file['size'] ?? 0) > 12 * 1024 * 1024) throw new RuntimeException('That photo is too heavy. Keep it under 12 MB.');
    if (($file['error'] ?? 4) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) throw new RuntimeException('Choose a photo first.');
    $type = (string) (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!in_array($type, ['image/jpeg', 'image/png', 'image/webp'], true)) throw new RuntimeException('Use a JPG, PNG or WebP photo.');
    $im = ut_picture_open($file['tmp_name'], $type);
    if (imagesx($im) < 1200 || imagesx($im) < imagesy($im)) throw new RuntimeException('This space is wide. Use a photo taken with the phone on its side, at least 1200 pixels across.');
    $verdict = ut_picture_judge($file['tmp_name'], $type);
    $dir = ut_picture_root() . '/uploads/home';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new RuntimeException('The photo could not be saved.');
    $name = bin2hex(random_bytes(12)); $files = [];
    foreach (['' => [1600, 16 / 9], '-phone' => [700, 0.82]] as $end => [$wide, $shape]) {
        $w = imagesx($im); $h = imagesy($im);
        [$cw, $ch] = $w / $h > $shape ? [(int) ($h * $shape), $h] : [$w, (int) ($w / $shape)];
        $tw = min($wide, $cw); $th = (int) round($tw / $shape);
        $to = imagecreatetruecolor($tw, $th);
        imagefill($to, 0, 0, imagecolorallocate($to, 6, 40, 61));
        imagecopyresampled($to, $im, 0, 0, intdiv($w - $cw, 2), intdiv($h - $ch, 2), $tw, $th, $cw, $ch);
        $path = $dir . '/' . $name . $end . '.webp';
        if (!imagewebp($to, $path, 68)) throw new RuntimeException('The photo could not be saved.');
        @chmod($path, 0644);
        $files[] = $path;
    }
    ut_picture_keep($files, $verdict);
    return ['uploads/home/' . $name . '.webp', 'uploads/home/' . $name . '-phone.webp'];
}

/** Our own first photos stay in the code; only what the office uploaded is removed from the disk. */
function uthenga_hero_photo_drop(array $p): void
{
    dbExecute('DELETE FROM uthenga_hero_photos WHERE id = ?', [$p['id']]);
    foreach ([$p['image_url'], $p['phone_url']] as $path) if (preg_match('~^uploads/home/[a-f0-9]+(-phone)?\.webp$~', $path)) {
        @unlink(ut_picture_root() . '/' . $path);
        if (ut_pictures_ready()) dbExecute('DELETE FROM uthenga_pictures WHERE path = ?', [$path]);
    }
}
