<?php
/**
 * No picture from a business reaches the public unchecked. A service rates each one for nudity, violence and self-harm:
 * a clear no is refused, a clear yes goes up, and anything in between waits for the office. When the service is not set
 * up, or cannot be reached, every picture waits. A waiting file is kept out of the web's reach, in storage/pictures.
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth_check.php';

const UT_PICTURE_NO = 0.75;      // refused
const UT_PICTURE_DOUBT = 0.25;   // the office looks
const UT_PICTURE_STRIKES = 3;    // refused pictures in 30 days before uploads stop
const UT_PICTURE_RULES = ['sexual' => 'nudity', 'violence' => 'violence', 'violence/graphic' => 'violence', 'self-harm' => 'self-harm', 'self-harm/intent' => 'self-harm', 'self-harm/instructions' => 'self-harm'];

function ut_pictures_ready(): bool { return uthenga_table_exists('uthenga_pictures'); }
function ut_pictures_service(): bool { return (string) uthenga_env('UTHENGA_PICTURE_KEY', '') !== ''; }
function ut_picture_root(): string { return dirname(__DIR__); }

/** A short description of how a picture looks, so the same one saved again or made smaller is still known. */
function ut_picture_look(GdImage $im): string
{
    $s = imagecreatetruecolor(9, 8);
    imagecopyresampled($s, $im, 0, 0, 0, 0, 9, 8, imagesx($im), imagesy($im));
    $bits = '';
    for ($y = 0; $y < 8; $y++) for ($x = 0, $last = null; $x < 9; $x++) {
        $c = imagecolorat($s, $x, $y);
        $grey = (($c >> 16) & 255) * 299 + (($c >> 8) & 255) * 587 + ($c & 255) * 114;
        if ($last !== null) $bits .= $last > $grey ? '1' : '0';
        $last = $grey;
    }
    return implode('', array_map(static fn(string $n): string => dechex(bindec($n)), str_split($bits, 4)));
}

function ut_picture_apart(string $a, string $b): int
{
    if (strlen($a) !== 16 || strlen($b) !== 16) return 64;
    $n = 0;
    for ($i = 0; $i < 16; $i++) $n += substr_count(decbin(hexdec($a[$i]) ^ hexdec($b[$i])), '1');
    return $n;
}

/** Opens an uploaded picture, turned the right way up. */
function ut_picture_open(string $file, string $type): GdImage
{
    $size = @getimagesize($file);
    if (!$size || $size[0] < 1 || $size[1] < 1) throw new RuntimeException('Use a JPG, PNG or WebP picture.');
    if ($size[0] * $size[1] > 50000000) throw new RuntimeException('That picture is too large. Make it smaller, for example 2000 pixels wide, and try again.');
    $limit = ini_parse_quantity((string) ini_get('memory_limit'));
    if ($limit > 0 && $limit < 536870912) @ini_set('memory_limit', '512M');
    $im = match ($type) { 'image/jpeg' => @imagecreatefromjpeg($file), 'image/png' => @imagecreatefrompng($file), 'image/webp' => @imagecreatefromwebp($file), default => false };
    if (!$im) throw new RuntimeException('We could not open that picture. Save it again as a JPG and try once more.');
    if ($type === 'image/jpeg' && function_exists('exif_read_data')) {
        $turn = [3 => 180, 6 => -90, 8 => 90][(int) (@exif_read_data($file)['Orientation'] ?? 0)] ?? 0;
        if ($turn && ($t = imagerotate($im, $turn, 0))) $im = $t;
    }
    return $im;
}

/** Writes the picture afresh. Whatever was hidden in the file goes, and so does the place where the photo was taken. */
function ut_picture_rewrite(GdImage $im, string $file, string $type, int $most = 2600): void
{
    $w = imagesx($im); $h = imagesy($im);
    if (max($w, $h) > $most) {
        $by = $most / max($w, $h);
        $small = imagecreatetruecolor(max(1, (int) round($w * $by)), max(1, (int) round($h * $by)));
        imagealphablending($small, false); imagesavealpha($small, true);
        imagecopyresampled($small, $im, 0, 0, 0, 0, imagesx($small), imagesy($small), $w, $h);
        $im = $small;
    }
    if ($type !== 'image/jpeg') { imagepalettetotruecolor($im); imagealphablending($im, false); imagesavealpha($im, true); }
    $done = match ($type) { 'image/jpeg' => imagejpeg($im, $file, 88), 'image/png' => imagepng($im, $file, 6), default => imagewebp($im, $file, 88) };
    if (!$done) throw new RuntimeException('The picture could not be saved.');
    clearstatcache(true, $file);
}

/** What the service thinks: kind => 0 to 1, or null when it could not say. */
function ut_picture_scores(GdImage $im): ?array
{
    if (!ut_pictures_service() || !function_exists('curl_init')) return null;
    $w = imagesx($im); $h = imagesy($im); $by = min(1, 1024 / max($w, $h));
    $small = imagecreatetruecolor(max(1, (int) ($w * $by)), max(1, (int) ($h * $by)));
    imagefill($small, 0, 0, imagecolorallocate($small, 255, 255, 255));
    imagecopyresampled($small, $im, 0, 0, 0, 0, imagesx($small), imagesy($small), $w, $h);
    ob_start(); imagejpeg($small, null, 85); $data = (string) ob_get_clean();
    $ask = curl_init((string) uthenga_env('UTHENGA_PICTURE_URL', 'https://api.openai.com/v1/moderations'));
    curl_setopt_array($ask, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . uthenga_env('UTHENGA_PICTURE_KEY', '')],
        CURLOPT_POSTFIELDS => json_encode(['model' => 'omni-moderation-latest', 'input' => [['type' => 'image_url', 'image_url' => ['url' => 'data:image/jpeg;base64,' . base64_encode($data)]]]])]);
    $said = curl_exec($ask); $code = (int) curl_getinfo($ask, CURLINFO_RESPONSE_CODE);
    curl_close($ask);
    $all = $code === 200 ? (json_decode((string) $said, true)['results'][0]['category_scores'] ?? null) : null;
    if (!is_array($all) || !isset($all['sexual'], $all['violence'])) { error_log('[Pictures] the check answered ' . $code); return null; }
    $out = [];
    foreach (UT_PICTURE_RULES as $key => $name) $out[$name] = max($out[$name] ?? 0, round((float) ($all[$key] ?? 0), 3));
    return $out;
}

/** How many refusals still count against an uploader. */
function ut_picture_strikes(string $owner): int
{
    return ut_pictures_ready() ? (int) (dbQueryOne("SELECT COUNT(DISTINCT grp) AS n FROM uthenga_pictures WHERE BINARY owner_id = ? AND state = 'refused' AND forgiven = 0 AND decided_at > NOW() - INTERVAL 30 DAY", [$owner])['n'] ?? 0) : 0;
}

function ut_picture_mine(): array { return [(string) ($_SESSION['user_id'] ?? ''), in_array($_SESSION['user_role'] ?? '', ADMIN_ROLES, true)]; }

/**
 * Judges an uploaded picture and writes it afresh where it lies. Throws, in words for the uploader, when it is refused.
 * Returns the verdict to hand to ut_picture_keep() once the file is in its place.
 */
function ut_picture_judge(string $file, string $type): array
{
    [$owner, $office] = ut_picture_mine();
    if (!ut_pictures_ready()) return ['state' => 'ok'];
    if (!$office) {
        if (ut_picture_strikes($owner) >= UT_PICTURE_STRIKES) throw new RuntimeException('You cannot add pictures for now, because several broke our rules. Write to us if you think this is a mistake.');
        if (dbCount('SELECT COUNT(DISTINCT grp) FROM uthenga_pictures WHERE BINARY owner_id = ? AND created_at > NOW() - INTERVAL 1 HOUR', [$owner]) >= 80) throw new RuntimeException('That is a lot of pictures in one hour. Please wait a little and go on.');
    }
    $mark = hash_file('sha256', $file);
    $im = ut_picture_open($file, $type);
    $look = ut_picture_look($im);
    $verdict = ['state' => 'ok', 'why' => '', 'scores' => '', 'mark' => $mark, 'look' => $look, 'owner' => $owner, 'grp' => bin2hex(random_bytes(12))];
    $known = dbQueryOne("SELECT why FROM uthenga_pictures WHERE mark = ? AND state = 'refused' AND forgiven = 0 LIMIT 1", [$mark]);
    $near = null;
    if (!$known && trim($look, '0') !== '' && trim($look, 'f') !== '') foreach (dbQuery("SELECT look FROM uthenga_pictures WHERE state = 'refused' AND forgiven = 0 AND look <> '' ORDER BY created_at DESC LIMIT 2000") as $r) if (ut_picture_apart($look, $r['look']) <= 4) { $near = true; break; }
    $scores = $known ? null : ut_picture_scores($im);
    $worst = ''; $most = 0.0;
    foreach ($scores ?? [] as $name => $n) if ($n > $most) { $most = $n; $worst = $name; }
    $verdict['scores'] = $scores ? json_encode($scores) : '';
    if ($known || $most >= UT_PICTURE_NO) {
        $why = $known ? (string) $known['why'] : $worst;
        ut_picture_refusal($verdict, $why);
        throw new RuntimeException(ut_picture_no($why) . ($office ? '' : ut_picture_warning($owner)));
    }
    if (!$office) {
        if ($near) { $verdict['state'] = 'held'; $verdict['why'] = 'Looks like one that was refused before'; }
        elseif ($scores === null) { $verdict['state'] = 'held'; $verdict['why'] = ut_pictures_service() ? 'The automatic check could not be reached' : ''; }
        elseif ($most >= UT_PICTURE_DOUBT) { $verdict['state'] = 'held'; $verdict['why'] = 'May show ' . $worst; }
    }
    ut_picture_rewrite($im, $file, $type);
    return $verdict;
}

function ut_picture_no(string $why): string
{
    return 'We cannot use that picture' . (in_array($why, UT_PICTURE_RULES, true) ? ', because it seems to show ' . $why : ', because it breaks our rules') . '. Choose another one.';
}

function ut_picture_warning(string $owner): string
{
    $left = UT_PICTURE_STRIKES - ut_picture_strikes($owner);
    return $left > 0 ? ' If this is a mistake, write to us.' : ' You cannot add more pictures until our office has looked. Write to us if this is a mistake.';
}

/** A refused picture is not kept, only what is needed to know it again. */
function ut_picture_refusal(array $v, string $why): void
{
    dbExecute("INSERT INTO uthenga_pictures (path, grp, owner_id, state, why, scores, mark, look, decided_at) VALUES (?, ?, ?, 'refused', ?, ?, ?, ?, NOW())", ['refused/' . $v['grp'], $v['grp'], $v['owner'], mb_substr($why, 0, 200), $v['scores'], $v['mark'], $v['look']]);
    logAction('Picture refused', $why);
    if (ut_picture_strikes($v['owner']) === UT_PICTURE_STRIKES) uthenga_office_notice('marketing.view', 'A business cannot add pictures now', uthenga_vendor_business_name($v['owner']) . ' had ' . UT_PICTURE_STRIKES . ' pictures refused.', 'admin/pictures.php#paused');
}

/** Files the verdict. A waiting picture, in all its sizes, moves out of the web's reach. */
function ut_picture_keep(string|array $files, array $v): void
{
    if (empty($v['grp'])) return;
    $root = ut_picture_root() . '/';
    foreach ((array) $files as $file) {
        $real = realpath($file);
        if (!$real || !str_starts_with($real, $root)) throw new RuntimeException('The picture could not be saved.');
        $path = substr($real, strlen($root));
        dbExecute('INSERT INTO uthenga_pictures (path, grp, owner_id, state, why, scores, mark, look, decided_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ' . ($v['state'] === 'ok' ? 'NOW()' : 'NULL') . ')', [$path, $v['grp'], $v['owner'], $v['state'], $v['why'], $v['scores'], $v['mark'], $v['look']]);
        if ($v['state'] === 'held') ut_picture_move($real, $root . 'storage/pictures/' . $path);
    }
    if ($v['state'] === 'held' && !dbCount("SELECT COUNT(*) FROM notifications WHERE title = 'Pictures to check' AND created_at > NOW() - INTERVAL 1 HOUR AND is_read = 0")) uthenga_office_notice('marketing.view', 'Pictures to check', uthenga_vendor_business_name($v['owner']) . ' added pictures. Customers see them once you agree.', 'admin/pictures.php');
}

function ut_picture_move(string $from, string $to): void
{
    if (!is_dir(dirname($to)) && !mkdir(dirname($to), 0755, true) && !is_dir(dirname($to))) throw new RuntimeException('The picture could not be saved.');
    if (!rename($from, $to)) throw new RuntimeException('The picture could not be saved.');
}

/** The office's answer for one picture and all its sizes. */
function ut_picture_decide(string $grp, bool $yes, string $why, string $by): bool
{
    $rows = dbQuery("SELECT * FROM uthenga_pictures WHERE grp = ? AND state = 'held'", [$grp]);
    if (!$rows) return false;
    $root = ut_picture_root() . '/';
    foreach ($rows as $r) {
        $kept = $root . 'storage/pictures/' . $r['path'];
        if ($yes && is_file($kept)) { ut_picture_move($kept, $root . $r['path']); @chmod($root . $r['path'], 0644); }
        elseif (!$yes) @unlink($kept);
    }
    dbExecute("UPDATE uthenga_pictures SET state = ?, why = ?, decided_by = ?, decided_at = NOW() WHERE grp = ? AND state = 'held'", [$yes ? 'ok' : 'refused', $yes ? $rows[0]['why'] : mb_substr($why, 0, 200), $by, $grp]);
    foreach (glob($root . 'cache/listings_*.cache') ?: [] as $old) @unlink($old);
    return true;
}

/** The path of one of our own pictures inside an address, or ''. */
function ut_picture_path(string $url): string
{
    foreach ([PUBLIC_BASE_URL, BASE_URL] as $ours) if ($ours !== '' && str_starts_with($url, $ours)) { $url = substr($url, strlen($ours)); break; }
    return ltrim((string) strtok($url, '?'), '/');
}

/** Lets a picture through that the office has just approved somewhere else, such as on a boosted poster. */
function ut_picture_allow(string $url, string $by): void
{
    if (!ut_pictures_ready()) return;
    foreach (dbQuery("SELECT DISTINCT grp FROM uthenga_pictures WHERE path = ? AND state = 'held'", [ut_picture_path($url)]) as $r) ut_picture_decide($r['grp'], true, '', $by);
}

/** The owner took the picture away before the office looked at it, so nobody has to check it any more. */
function ut_picture_drop(string $url): void
{
    if (!ut_pictures_ready()) return;
    foreach (dbQuery("SELECT path FROM uthenga_pictures WHERE path = ? AND state = 'held'", [ut_picture_path($url)]) as $r) {
        @unlink(ut_picture_root() . '/storage/pictures/' . $r['path']);
        dbExecute("DELETE FROM uthenga_pictures WHERE path = ? AND state = 'held'", [$r['path']]);
    }
}

/** Which of these addresses the public cannot see yet. */
function ut_pictures_hidden(array $urls): array
{
    $by = [];
    foreach ($urls as $u) if (is_string($u) && ($p = ut_picture_path($u)) !== '') $by[$p][] = $u;
    if (!$by || !ut_pictures_ready()) return [];
    $out = [];
    foreach (dbQuery("SELECT path FROM uthenga_pictures WHERE state <> 'ok' AND path IN (" . implode(',', array_fill(0, count($by), '?')) . ')', array_keys($by)) as $r) foreach ($by[$r['path']] ?? [] as $u) $out[$u] = true;
    return $out;
}

/** Pictures come from an upload, which is checked, never from an address somewhere else. Gives '' for anything that is not ours. */
function ut_own_picture(string $url): string
{
    $url = trim($url);
    if ($url === '' || str_contains($url, '..') || preg_match('/[\s"\'<>\\\\]/', $url)) return '';
    foreach (array_filter([PUBLIC_BASE_URL, BASE_URL !== '/' ? BASE_URL : '']) as $ours) if (str_starts_with($url, $ours)) return $url;
    if (preg_match('~^/?(?:uploads|assets|api/tie)/~', $url)) return $url;
    return preg_match('~^https://images\.unsplash\.com/photo-[\w-]+~', $url) ? $url : '';
}

/** Answers for a picture that is not in its public place: its owner and the office see it, everyone else sees that it is being checked. */
function ut_picture_show(string $path): never
{
    $row = ut_pictures_ready() ? dbQueryOne('SELECT owner_id, state FROM uthenga_pictures WHERE path = ?', [$path]) : null;
    if (!$row || $row['state'] === 'ok') { http_response_code(404); exit; }
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    [$me, $office] = ut_picture_mine();
    $kept = ut_picture_root() . '/storage/pictures/' . $path;
    $types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if ($row['state'] === 'held' && isset($types[$ext]) && is_file($kept) && ($office || ($me !== '' && $me === (string) $row['owner_id']))) {
        header('Content-Type: ' . $types[$ext]);
        header('Content-Length: ' . filesize($kept));
        readfile($kept);
        exit;
    }
    header('Content-Type: image/svg+xml');
    exit('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 600" preserveAspectRatio="xMidYMid slice"><rect width="800" height="600" fill="#dbe7ef"/><text x="400" y="310" text-anchor="middle" font-family="sans-serif" font-size="30" fill="#375468">' . ($row['state'] === 'held' ? 'Picture coming soon' : 'No picture') . '</text></svg>');
}

/** The same check for the business tools, which answer in their own way. */
function ut_picture_judge_api(string $file, string $type): array
{
    try { return ut_picture_judge($file, $type); }
    catch (PDOException $e) { throw $e; }
    catch (RuntimeException $problem) { throw UthengaTieErrors::validation(['file' => $problem->getMessage()]); }
}
