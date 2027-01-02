<?php
/**
 * Brings in the picture of each drink listed in php_app/database/drink_photos.php, cuts it out of its
 * background and keeps a copy on this site, so the shop never depends on another site being up.
 * A photo the office has uploaded is never replaced. Add --again to fetch pictures already here, or --again and
 * the codes of the drinks to fetch only those.
 */
if (PHP_SAPI !== 'cli') exit;
ini_set('memory_limit', '1G'); set_time_limit(0);
chdir(dirname(__DIR__) . '/php_app');
require 'config.php'; require_once 'db.php';

/** Left, top, right and bottom of what can be seen. */
function drink_edges(GdImage $im): array
{
    $w = imagesx($im); $h = imagesy($im); [$l, $t, $r, $b] = [$w, $h, -1, -1];
    for ($y = 0; $y < $h; $y++) for ($x = 0; $x < $w; $x++) if ((imagecolorat($im, $x, $y) >> 24) < 100) { $l = min($l, $x); $r = max($r, $x); $t = min($t, $y); $b = max($b, $y); }
    return [$l, $t, $r, $b];
}

/** The drink on nothing: a white background is cleared from the edges inwards, then the empty space is cut off. */
function drink_cut_out(GdImage $in): GdImage
{
    $w = imagesx($in); $h = imagesy($in); $fit = min(1, 1000 / max($w, $h)); $nw = max(1, (int) round($w * $fit)); $nh = max(1, (int) round($h * $fit));
    $im = imagecreatetruecolor($nw, $nh); imagealphablending($im, false); imagesavealpha($im, true);
    imagefill($im, 0, 0, imagecolorallocatealpha($im, 255, 255, 255, 127));
    imagecopyresampled($im, $in, 0, 0, 0, 0, $nw, $nh, $w, $h); $w = $nw; $h = $nh;
    // Some pictures are a white card inside an empty frame: take the frame off first.
    [$l, $t, $r, $b] = drink_edges($im);
    if ($r - $l > 20 && $b - $t > 20 && ($l || $t || $r < $w - 1 || $b < $h - 1)) {
        $l += 2; $t += 2; $r -= 2; $b -= 2; $cut = imagecreatetruecolor($r - $l + 1, $b - $t + 1); imagealphablending($cut, false); imagesavealpha($cut, true);
        imagecopy($cut, $im, 0, 0, $l, $t, $r - $l + 1, $b - $t + 1); $im = $cut; $w = imagesx($im); $h = imagesy($im);
    }
    $solid = true;
    foreach ([[0, 0], [$w - 1, 0], [0, $h - 1], [$w - 1, $h - 1]] as [$x, $y]) if ((imagecolorat($im, $x, $y) >> 24) > 20) $solid = false;
    if ($solid) {
        // How far a pixel is from the background, which is the colour of the top corners.
        $edge = [255, 255, 255]; $a = imagecolorat($im, 2, 2); $z = imagecolorat($im, $w - 3, 2);
        foreach ([16, 8, 0] as $i => $s) $edge[$i] = intdiv((($a >> $s) & 255) + (($z >> $s) & 255), 2);
        if (min($edge) < 215) $edge = [255, 255, 255];
        $off = static function (int $x, int $y) use ($im, $edge): int { $c = imagecolorat($im, $x, $y); return max(abs((($c >> 16) & 255) - $edge[0]), abs((($c >> 8) & 255) - $edge[1]), abs(($c & 255) - $edge[2])); };
        $before = imagecreatetruecolor($w, $h); imagealphablending($before, false); imagecopy($before, $im, 0, 0, 0, 0, $w, $h);
        $seen = new SplFixedArray($w * $h); $todo = [];
        for ($x = 0; $x < $w; $x++) { $todo[] = $x; $todo[] = ($h - 1) * $w + $x; }
        for ($y = 0; $y < $h; $y++) { $todo[] = $y * $w; $todo[] = $y * $w + $w - 1; }
        $clear = imagecolorallocatealpha($im, 255, 255, 255, 127);
        while ($todo) {
            $at = array_pop($todo); if ($seen[$at]) continue; $seen[$at] = 1;
            $x = $at % $w; $y = intdiv($at, $w); $d = $off($x, $y);
            if ($d > 14) { // The soft edge: part drink, part white.
                if ($d < 60) { $c = imagecolorat($im, $x, $y); imagesetpixel($im, $x, $y, imagecolorallocatealpha($im, ($c >> 16) & 255, ($c >> 8) & 255, $c & 255, (int) (127 * (1 - $d / 60)))); }
                continue;
            }
            imagesetpixel($im, $x, $y, $clear);
            if ($x > 0) $todo[] = $at - 1; if ($x < $w - 1) $todo[] = $at + 1; if ($y > 0) $todo[] = $at - $w; if ($y < $h - 1) $todo[] = $at + $w;
        }
        // Clear glass can let the background in through the side of a bottle. Put back what lies between its two edges.
        $sides = []; $wide = 0; $rows = 0;
        for ($y = 0; $y < $h; $y++) {
            $first = $last = -1;
            for ($x = 0; $x < $w; $x++) if ((imagecolorat($im, $x, $y) >> 24) < 60) { if ($first < 0) $first = $x; $last = $x; }
            if ($first >= 0) { $sides[$y] = [$first, $last]; $wide = max($wide, $last - $first); $rows++; }
        }
        // Where a side is missing for a few rows, take it from the rows above and below.
        $whole = $sides;
        foreach ($sides as $y => [$first, $last]) for ($n = 4; $n <= max(32, $h * .2); $n += 4) if (isset($sides[$y - $n], $sides[$y + $n])) {
            $whole[$y] = [min($whole[$y][0], max($sides[$y - $n][0], $sides[$y + $n][0])), max($whole[$y][1], min($sides[$y - $n][1], $sides[$y + $n][1]))];
        }
        // A bottle is the same on both sides, so a bite out of one side is filled from the other.
        $mid = array_map(static fn($s) => $s[0] + $s[1], array_values($whole)); sort($mid); $mid = $mid[intdiv(count($mid), 2)] ?? 0;
        foreach ($whole as $y => [$first, $last]) $whole[$y] = [max(0, min($first, $mid - $last)), min($w - 1, max($last, $mid - $first))];
        if ($wide > 0 && $rows / $wide > 2) foreach ($whole as $y => [$first, $last]) for ($x = $first + 1; $x < $last; $x++) if ((imagecolorat($im, $x, $y) >> 24) > 0) imagesetpixel($im, $x, $y, imagecolorat($before, $x, $y) & 0xFFFFFF);
    }
    [$l, $t, $r, $b] = drink_edges($im);
    if ($r < 0) throw new RuntimeException('nothing was left after the background was cleared');
    $cw = $r - $l + 1; $ch = $b - $t + 1; $fit = min(1, 800 / $ch, 640 / $cw); $ow = max(1, (int) round($cw * $fit)); $oh = max(1, (int) round($ch * $fit));
    $out = imagecreatetruecolor($ow, $oh); imagealphablending($out, false); imagesavealpha($out, true);
    imagecopyresampled($out, $im, 0, 0, $l, $t, $ow, $oh, $cw, $ch);
    return $out;
}

if (($argv[1] ?? '') === '--try') { imagewebp(drink_cut_out(imagecreatefromstring(file_get_contents($argv[2]))), $argv[3], 88); exit; }

$again = in_array('--again', $argv, true); $dir = 'uploads/shop/official'; if (!is_dir($dir)) mkdir($dir, 0755, true);
$only = array_diff(array_slice($argv, 1), ['--again']); $got = $kept = 0; $failed = []; $data = [];
foreach (require 'database/drink_photos.php' as $sku => $row) {
    if ($only && !in_array($sku, $only, true)) continue;
    [$url, $owner] = $row; $note = $row[2] ?? null; $file = $dir . '/' . strtolower($sku) . '.webp';
    $p = dbQueryOne('SELECT id, primary_image_url FROM shop_products WHERE sku = ? AND deleted_at IS NULL', [$sku]);
    if (!$p) { $failed[] = "$sku is not in the shop"; continue; }
    $now = (string) $p['primary_image_url'];
    if ($now !== '' && str_contains($now, 'uploads/shop/') && !str_contains($now, 'uploads/shop/official/')) { $kept++; continue; }
    if ($again || !is_file($file)) {
        try {
            if (!isset($data[$url])) {
                $c = curl_init($url); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 4, CURLOPT_TIMEOUT => 60, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
                    CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; UthengaShop/1.0; +https://uthenga.co)', CURLOPT_HTTPHEADER => ['Accept: image/webp,image/png,image/jpeg']]);
                $body = curl_exec($c); $code = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE); $why = curl_error($c); curl_close($c);
                if (!is_string($body) || $code !== 200) throw new RuntimeException($why !== '' ? $why : "the site answered $code");
                $data = [$url => $body];
            }
            $im = @imagecreatefromstring($data[$url]); if (!$im) throw new RuntimeException('that is not a picture');
            imagepalettetotruecolor($im);
            if (!imagewebp(drink_cut_out($im), $file, 88)) throw new RuntimeException('could not save it');
            unset($im); chmod($file, 0644); $got++;
        } catch (Throwable $e) { $failed[] = "$sku: " . $e->getMessage(); continue; }
    }
    dbExecute('UPDATE shop_products SET primary_image_url = ?, image_credit = ?, image_credit_url = ?, image_note = ? WHERE id = ?', [$file, $owner, mb_substr($url, 0, 300), $note, $p['id']]);
}
echo "$got pictures brought in, $kept left because the office uploaded its own.\n"; foreach ($failed as $f) echo "  $f\n";
