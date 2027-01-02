<?php
/**
 * What WhatsApp, Facebook and others show when someone shares a link: a title, a line of facts and a
 * picture of 1200 by 630 with the poster on it. The picture is drawn once and kept until the facts change.
 */
require_once __DIR__ . '/public_components.php';
require_once __DIR__ . '/whats_on.php';
require_once __DIR__ . '/shared_taxi.php';
require_once __DIR__ . '/tourism_places.php';

/** Everything a card needs, or null when there is nothing public with that number. $kind is listing, on, taxi or place. */
function uthenga_share_facts(string $kind, string $id): ?array
{
    $day = static fn(?string $date, ?string $time = ''): string => $date && ($at = strtotime($date)) ? date('l j F Y', $at) . ($time ? ', ' . substr($time, 0, 5) : '') : '';
    $card = null;
    if ($kind === 'on') {
        $w = uthenga_table_exists('uthenga_whats_on') ? dbQueryOne('SELECT * FROM uthenga_whats_on WHERE id = ? AND is_active = 1', [$id]) : null;
        if ($w) $card = ['title' => uthenga_whats_on_title($w), 'when' => $w['kind'] === 'bus' ? '' : (!empty($w['ends_on']) ? uthenga_days_say($w['starts_on'], $w['ends_on'], true) : $day($w['starts_on'], $w['starts_at'])), 'where' => $w['kind'] === 'bus' ? '' : implode(', ', array_filter([$w['venue'], stripos((string) $w['venue'], (string) $w['city']) === false ? $w['city'] : ''])),
            'price' => $w['price_from'] !== null ? 'From ' . formatMWK((float) $w['price_from']) : '', 'picture' => (string) $w['image_url'], 'look' => (string) $w['kind'], 'about' => (string) $w['about'], 'url' => 'whats-on.php?id=' . rawurlencode($id)];
    } elseif ($kind === 'place') {
        if ($p = uthenga_place($id)) $card = ['title' => $p['n'], 'when' => $p['line'], 'where' => $p['d'] . ' district, Malawi', 'price' => '', 'picture' => uthenga_place_photo($id), 'look' => 'music', 'about' => $p['line'], 'url' => uthenga_place_url($id)];
    } elseif ($kind === 'taxi') {
        $t = UthengaTaxi::trip($id);
        if ($t) $card = ['title' => $t['pickup_location'] . ' to ' . $t['destination'], 'when' => $day($t['departure_datetime'], date('H:i', strtotime($t['departure_datetime']))), 'where' => 'Shared taxi', 'price' => formatMWK((float) $t['price_per_seat']) . ' a seat', 'picture' => (string) ($t['image_url'] ?? ''), 'look' => 'bus', 'about' => '', 'url' => 'mbanda/trip_detail.php?id=' . rawurlencode($id)];
    } else {
        $l = null;
        foreach (['event', 'property', 'tour'] as $type) if ($l = marketplace_resolve_entity($type, $id)) break;
        if ($l) {
            $meta = json_decode((string) ($l['meta'] ?? ''), true) ?: [];
            $price = uthenga_from_price($l);
            $of = (string) $l['listing_type'];
            $card = ['title' => (string) $l['title'], 'when' => $of === 'event' ? $day((string) ($meta['date'] ?? ''), (string) ($meta['time'] ?? '')) : '', 'where' => (string) $l['location'],
                'price' => $price > 0 ? 'From ' . formatMWK($price) . ($of === 'accommodation' ? ' a night' : '') : ($of === 'event' ? 'Free' : ''), 'picture' => (string) $l['image'], 'look' => empty($meta['teams']) ? 'music' : 'football', 'about' => trim(strip_tags((string) $l['description'])), 'url' => 'event-details.php?' . http_build_query(['type' => $l['type'], 'id' => $id])];
        }
    }
    if (!$card) return null;
    $card['kind'] = $kind; $card['id'] = $id;
    $facts = implode('. ', array_filter([$card['when'], $card['where'], $card['price']]));
    $card['text'] = $facts !== '' ? $facts . '.' : mb_strimwidth($card['about'] ?: 'On Uthenga.', 0, 160, '…');
    $card['mark'] = substr(sha1(json_encode([$card['title'], $facts, $card['picture'], 5])), 0, 10);
    return $card;
}

/** For $share in the page head. */
function uthenga_share_for(string $kind, string $id): ?array
{
    $c = uthenga_share_facts($kind, $id);
    return $c ? ['title' => $c['title'], 'text' => ut_with_usd($c['text']), 'url' => PUBLIC_BASE_URL . $c['url'], 'image' => PUBLIC_BASE_URL . 'share-image.php?' . http_build_query(['of' => $kind, 'id' => $id, 'v' => $c['mark']])] : null;
}

/** The picture as a GD image: our own files, or the one photo library the site uses. Never any other address. */
function uthenga_share_picture(string $src): ?GdImage
{
    if ($src === '') return null;
    foreach ([PUBLIC_BASE_URL, BASE_URL] as $ours) if (str_starts_with($src, $ours)) $src = substr($src, strlen($ours));
    if (preg_match('~^https?://~i', $src)) {
        if (!preg_match('~^https://images\.unsplash\.com/photo-[\w-]+~', $src, $m) || !function_exists('curl_init')) return null;
        $c = curl_init($m[0] . '?w=1000&q=80&fm=jpg');
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS]);
        $data = curl_exec($c); if (curl_getinfo($c, CURLINFO_RESPONSE_CODE) !== 200) $data = '';
    } else {
        $root = dirname(__DIR__); $file = realpath($root . '/' . ltrim(strtok($src, '?'), '/'));
        if (!$file || !(str_starts_with($file, $root . '/uploads/') || str_starts_with($file, $root . '/assets/')) || filesize($file) > 12000000) return null;
        $data = file_get_contents($file);
    }
    $size = $data ? @getimagesizefromstring($data) : false;
    if (!$size || $size[0] < 200 || $size[1] < 200 || $size[0] * $size[1] > 30000000) return null;
    $img = @imagecreatefromstring($data);
    return $img ?: null;
}

/** Breaks words into lines no wider than $width. */
function uthenga_share_lines(string $text, string $font, float $size, int $width): array
{
    $lines = ['']; 
    foreach (preg_split('/\s+/u', trim($text)) as $word) {
        $try = trim(end($lines) . ' ' . $word); $box = imagettfbbox($size, 0, $font, $try);
        if ($box[2] - $box[0] <= $width || end($lines) === '') $lines[count($lines) - 1] = $try; else $lines[] = $word;
    }
    return $lines;
}

/** Draws the card and returns it as a JPEG. $card needs title, when, where, price, picture, look and id. */
function uthenga_share_draw(array $card): string
{
    $W = 1200; $H = 630; $bold = __DIR__ . '/fonts/bricolage-bold.ttf'; $plain = __DIR__ . '/fonts/figtree-medium.ttf';
    $im = imagecreatetruecolor($W, $H); imageantialias($im, true);
    $hex = static fn(string $h, int $clear = 0): int => imagecolorallocatealpha($im, hexdec(substr($h, 1, 2)), hexdec(substr($h, 3, 2)), hexdec(substr($h, 5, 2)), $clear);
    $clean = static fn(string $t): string => trim(preg_replace('/[^\x20-\x7E\x{A0}-\x{17F}\x{2013}\x{2014}\x{2018}-\x{201D}\x{2026}]/u', '', strtr($t, ['ŵ' => 'w', 'Ŵ' => 'W'])));
    $photo = uthenga_share_picture($card['picture']);
    $textWidth = 1056;
    if ($photo) {
        [$paper, $ink, $spot] = ['#06283d', '#ffffff', '#5cb8fa'];
        imagefill($im, 0, 0, $hex($paper));
        $pw = imagesx($photo); $ph = imagesy($photo);
        if ($pw / $ph < ($card['look'] !== 'bus' && ($card['kind'] ?? '') === 'on' ? 1.1 : .95)) { // a poster: shown whole, because its words matter
            $w = (int) round($H * $pw / $ph); imagecopyresampled($im, $photo, $W - $w, 0, 0, 0, $w, $H, $pw, $ph);
        } else { // a photo: fills the right half
            $w = 560; $cut = (int) min($pw, $ph * $w / $H); $tall = (int) min($ph, $cut * $H / $w);
            imagecopyresampled($im, $photo, $W - $w, 0, (int) (($pw - $cut) / 2), (int) (($ph - $tall) / 2), $w, $H, $cut, $tall);
        }
        $textWidth = $W - $w - 72 - 48;
    } else {
        $sets = (UTHENGA_WHATS_ON_KINDS[$card['look']] ?? UTHENGA_WHATS_ON_KINDS['music'])[2];
        [$paper, $ink, $spot] = $card['colours'] ?? $sets[crc32($card['id']) % count($sets)];
        imagefill($im, 0, 0, $hex($paper));
        // Drawn at three times the size and brought down, so that the curves are smooth.
        $big = imagecreatetruecolor(1800, $H * 3); imagefill($big, 0, 0, $hex($paper));
        $mix = static fn(string $a, string $b): int => imagecolorallocate($big, ...array_map(static fn(int $i): int => (int) round(hexdec(substr($a, $i, 2)) * .78 + hexdec(substr($b, $i, 2)) * .22), [1, 3, 5])); $soft = $mix($paper, $ink); $back = $hex($paper);
        $ring = static function (int $x, int $y, int $across) use ($big, $soft, $back): void { imagefilledellipse($big, $x, $y, $across + 14, $across + 14, $soft); imagefilledellipse($big, $x, $y, $across - 14, $across - 14, $back); };
        if ($card['look'] === 'football') { $ring(1800, 945, 1260); imagefilledrectangle($big, 1794, 0, 1800, $H * 3, $soft); }
        elseif ($card['look'] === 'bus') { for ($y = 60; $y < $H * 3; $y += 330) imagefilledrectangle($big, 1536, $y, 1578, $y + 180, $hex($spot)); }
        else for ($r = 2610; $r >= 540; $r -= 270) $ring(1800, 0, $r);
        imagecopyresampled($im, $big, $W - 600, 0, 0, 0, 600, $H, 1800, $H * 3); imagedestroy($big);
        $textWidth = $card['look'] === 'bus' ? 960 : 1000;
    }
    $title = $clean($card['title']) ?: 'Uthenga';
    $small = [];
    foreach (['when', 'where'] as $part) foreach (array_slice(uthenga_share_lines($clean($part === 'when' ? preg_replace('/ 20\d\d\b/', '', (string) $card[$part]) : (string) $card[$part]), $plain, 27, $textWidth), 0, 2) as $line) if ($line !== '') $small[] = $line;
    $price = $clean((string) $card['price']);
    $room = $H - 72 - 176 - count($small) * 41 - ($price !== '' ? 58 : 0); // what the name may take above the mark
    foreach ([84, 72, 62, 54, 46, 40, 35, 30] as $size) { $lines = uthenga_share_lines($title, $bold, $size, $textWidth); $widest = max(array_map(static fn(string $l): int => imagettfbbox($size, 0, $bold, $l)[2], $lines)); if ($widest <= $textWidth && count($lines) * $size * 1.24 <= $room) break; }
    if (($most = max(1, (int) floor($room / ($size * 1.24)))) < count($lines)) { $lines = array_slice($lines, 0, $most); $lines[$most - 1] .= '…'; }
    $y = 72 + $size * .8;
    foreach ($lines as $line) { imagettftext($im, $size, 0, 72, (int) $y, $hex($ink), $bold, $line); $y += $size * 1.24; }
    $y += 40 - $size * .8;
    foreach ($small as $line) { imagettftext($im, 27, 0, 72, (int) $y, $hex($ink), $plain, $line); $y += 41; }
    if ($price !== '') imagettftext($im, 34, 0, 72, (int) $y + 14, $hex($photo ? $spot : $ink), $bold, $price);
    // Our mark, straight on the card: in its colours on the dark blue, in one colour where they would be lost.
    $logo = @imagecreatefrompng(dirname(__DIR__) . '/assets/images/' . ($paper === '#06283d' ? 'logo-dark.png' : 'logo-white.png'));
    if ($logo) {
        if ($paper !== '#06283d' && $ink !== '#ffffff') imagefilter($logo, IMG_FILTER_COLORIZE, hexdec(substr($ink, 1, 2)) - 255, hexdec(substr($ink, 3, 2)) - 255, hexdec(substr($ink, 5, 2)) - 255);
        $lh = 104; $lw = (int) round($lh * imagesx($logo) / imagesy($logo)); imagecopyresampled($im, $logo, 70, $H - $lh - 34, 0, 0, $lw, $lh, imagesx($logo), imagesy($logo));
    }
    ob_start(); imagejpeg($im, null, 84); return (string) ob_get_clean();
}
