<?php
/**
 * The papers a business signs up with: its registration certificate, the owner's ID and three photos of the owner's
 * face. They are encrypted on the server, only the review team can open them, and every opening is written down.
 * People compare the faces; nothing here recognises anyone by machine.
 */
require_once __DIR__ . '/identity.php';
require_once __DIR__ . '/pictures.php';

const UT_PAPERS = ['certificate' => 'Registration certificate', 'id_front' => 'ID, front', 'id_back' => 'ID, back', 'face_front' => 'Face, from the front', 'face_left' => 'Face, left side', 'face_right' => 'Face, right side'];
const UT_PAPER_MOST = 8 * 1024 * 1024;

function ut_papers_dir(): string
{
    $dir = dirname(__DIR__) . '/storage/papers';
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Your file could not be saved. Please try again.');
    return $dir;
}

/** Which papers this kind of ID needs. A passport has nothing on its back. */
function ut_papers_needed(string $idType): array
{
    return array_values(array_filter(array_keys(UT_PAPERS), static fn(string $k): bool => $k !== 'id_back' || $idType !== 'passport'));
}

/** Checks and seals one uploaded paper. It belongs to nobody until ut_papers_give(). Throws in words for the person. */
function ut_paper_store(array $file, string $kind, string $source = 'file'): string
{
    $name = UT_PAPERS[$kind] ?? throw new RuntimeException('That file could not be used.');
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file((string) $file['tmp_name']) || (int) $file['size'] < 100) throw new RuntimeException($name . ': the file did not arrive. It must be under 8 MB. Please choose it again.');
    if ((int) $file['size'] > UT_PAPER_MOST) throw new RuntimeException($name . ': the file must be under 8 MB.');
    // Anyone can open the sign-up page, so unfinished sign-ups may not fill the server.
    $_SESSION['papers_sent'] = (int) ($_SESSION['papers_sent'] ?? 0) + 1;
    if ($_SESSION['papers_sent'] > 40 || dbCount('SELECT COUNT(*) FROM uthenga_vendor_papers WHERE vendor_id IS NULL AND created_at > NOW() - INTERVAL 1 HOUR') > 300) throw new RuntimeException('Too many files were sent. Please wait an hour and try again.');
    ut_papers_sweep();
    $path = (string) $file['tmp_name'];
    $mark = hash_hmac('sha256', (string) file_get_contents($path), uthenga_data_key());
    $type = (string) (new finfo(FILEINFO_MIME_TYPE))->file($path);
    if ($type === 'application/pdf' && $kind === 'certificate') {
        $pdf = (string) file_get_contents($path);
        if (!str_starts_with($pdf, '%PDF-')) throw new RuntimeException($name . ': that PDF cannot be read.');
        // A certificate has no reason to run code, open programs or carry other files.
        if (preg_match('~/(?:JavaScript|JS|Launch|EmbeddedFile|RichMedia|XFA)\b~', $pdf)) throw new RuntimeException($name . ': that PDF has more in it than a document. Take a photo of the certificate instead.');
        $data = $pdf;
    } elseif (in_array($type, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        try { $im = ut_picture_open($path, $type); } catch (RuntimeException $problem) { throw new RuntimeException($name . ': ' . lcfirst($problem->getMessage())); }
        if (min(imagesx($im), imagesy($im)) < 240) throw new RuntimeException($name . ': the picture is too small to read.');
        ut_picture_rewrite($im, $path, 'image/jpeg', str_starts_with($kind, 'face') ? 1100 : 2000);
        $data = (string) file_get_contents($path);
        $type = 'image/jpeg';
    } else throw new RuntimeException($name . ': use a ' . ($kind === 'certificate' ? 'PDF or a photo (JPG or PNG).' : 'photo (JPG or PNG).'));
    $iv = random_bytes(12);
    $sealed = openssl_encrypt($data, 'aes-256-gcm', uthenga_data_key(), OPENSSL_RAW_DATA, $iv, $tag);
    $id = bin2hex(random_bytes(12));
    if ($sealed === false || file_put_contents(ut_papers_dir() . '/' . $id, $iv . $tag . $sealed, LOCK_EX) === false) throw new RuntimeException('Your file could not be saved. Please try again.');
    @chmod(ut_papers_dir() . '/' . $id, 0600);
    dbExecute('INSERT INTO uthenga_vendor_papers (id, kind, mime, bytes, mark, source) VALUES (?, ?, ?, ?, ?, ?)', [$id, $kind, $type, strlen($data), $mark, $source === 'camera' ? 'camera' : 'file']);
    return $id;
}

function ut_paper_open(array $row): string
{
    $raw = (string) @file_get_contents(ut_papers_dir() . '/' . $row['id']);
    $plain = strlen($raw) > 28 ? openssl_decrypt(substr($raw, 28), 'aes-256-gcm', uthenga_data_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16)) : false;
    return $plain === false ? '' : $plain;
}

function ut_paper_drop(string $id): void
{
    if (!preg_match('/^[a-f0-9]{24}$/', $id)) return;
    dbExecute('DELETE FROM uthenga_vendor_papers WHERE id = ?', [$id]);
    @unlink(ut_papers_dir() . '/' . $id);
}

/** Unfinished sign-ups are cleared after two days, and the papers of a business we turned down after 90. */
function ut_papers_sweep(): void
{
    foreach (dbQuery("SELECT id FROM uthenga_vendor_papers WHERE vendor_id IS NULL AND created_at < NOW() - INTERVAL 2 DAY
        UNION SELECT p.id FROM uthenga_vendor_papers p INNER JOIN vendor_profiles v ON BINARY v.vendor_id = BINARY p.vendor_id WHERE v.approval_status = 'rejected' AND v.updated_at < NOW() - INTERVAL 90 DAY LIMIT 50") as $r) ut_paper_drop($r['id']);
}

/** Reads the papers sent with a form into this sign-up, keeping what came in an earlier try. @return string[] what is wrong */
function ut_papers_from_form(array $files, string $idType, array $have = []): array
{
    $kept = (array) ($_SESSION['business_papers'] ?? []);
    $wrong = [];
    foreach (array_keys(UT_PAPERS) as $kind) {
        $f = $files[$kind] ?? null;
        if (!is_array($f) || is_array($f['error'] ?? null) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
        try {
            $id = ut_paper_store($f, $kind, str_starts_with($kind, 'face') && ($_POST['face_source'] ?? '') === 'camera' ? 'camera' : 'file');
            if (!empty($kept[$kind])) ut_paper_drop($kept[$kind]);
            $kept[$kind] = $id;
        } catch (PDOException $e) { throw $e; } catch (RuntimeException $problem) { $wrong[] = $problem->getMessage(); }
    }
    // A cleared draft no longer counts.
    foreach ($kept as $kind => $id) if (!dbCount('SELECT COUNT(*) FROM uthenga_vendor_papers WHERE id = ? AND vendor_id IS NULL', [$id])) unset($kept[$kind]);
    $_SESSION['business_papers'] = $kept;
    $none = array_diff(ut_papers_needed($idType), array_keys($kept), $have);
    if ($none && !$wrong) {
        $faces = array_filter($none, static fn(string $k): bool => str_starts_with($k, 'face'));
        if (in_array('certificate', $none, true)) $wrong[] = 'Add your registration certificate.';
        if (array_intersect(['id_front', 'id_back'], $none)) $wrong[] = count(array_intersect(['id_front', 'id_back'], $none)) === 2 ? 'Add photos of both sides of your ID.' : (in_array('id_front', $none, true) ? 'Add a photo of the front of your ID.' : 'Add a photo of the back of your ID.');
        if ($faces) $wrong[] = 'Take the three photos of your face: front, left side and right side.';
    }
    $marks = array_column(dbQuery("SELECT mark FROM uthenga_vendor_papers WHERE id IN ('" . implode("','", array_map('strval', array_intersect_key($kept, ['face_front' => 1, 'face_left' => 1, 'face_right' => 1]))) . "')"), 'mark');
    if (count($marks) !== count(array_unique($marks))) $wrong[] = 'The photos of your face must be three different ones: front, left side and right side.';
    return $wrong;
}

/** Gives this sign-up's papers to the business, in place of older ones. */
function ut_papers_give(string $vendorId): void
{
    foreach ((array) ($_SESSION['business_papers'] ?? []) as $kind => $id) {
        foreach (dbQuery('SELECT id FROM uthenga_vendor_papers WHERE BINARY vendor_id = ? AND kind = ? AND id <> ?', [$vendorId, $kind, $id]) as $old) ut_paper_drop($old['id']);
        dbExecute('UPDATE uthenga_vendor_papers SET vendor_id = ? WHERE id = ? AND vendor_id IS NULL', [$vendorId, $id]);
    }
    dbExecute('UPDATE vendor_profiles SET face_agreed_at = COALESCE(face_agreed_at, NOW()) WHERE vendor_id = ?', [$vendorId]);
    unset($_SESSION['business_papers']);
}

/** @return array<string,array> kind => paper */
function ut_papers_of(string $vendorId): array
{
    if (!uthenga_table_exists('uthenga_vendor_papers')) return [];
    return array_column(dbQuery('SELECT * FROM uthenga_vendor_papers WHERE BINARY vendor_id = ? ORDER BY created_at', [$vendorId]), null, 'kind');
}

/** Two numbers, or a long Google Maps link, as a spot in Malawi. */
function ut_spot_read(string $at): array
{
    $at = trim($at);
    if ($at === '') throw new RuntimeException('Show where your business is on the map.');
    if (!preg_match('/!3d(-?\d{1,2}\.\d{3,})!4d(-?\d{1,3}\.\d{3,})/', $at, $g) && !preg_match('/(-?\d{1,2}\.\d{3,})\s*,\s*(-?\d{1,3}\.\d{3,})/', rawurldecode($at), $g)) throw new RuntimeException('We could not read that place. Press your place on the map, or paste the two numbers Google Maps shows, like -13.98312, 33.78125. A short maps.app.goo.gl link does not hold them.');
    [$la, $lo] = [(float) $g[1], (float) $g[2]];
    if ($la < -17.2 || $la > -9.3 || $lo < 32.6 || $lo > 36.0) throw new RuntimeException('That place is not in Malawi. The first number starts with a minus.');
    return [round($la, 6), round($lo, 6)];
}

/** What a business still has to give before it can open. */
function uthenga_business_missing(string $vendorId): array
{
    $p = dbQueryOne('SELECT id_number_enc, id_type, gps_lat FROM vendor_profiles WHERE vendor_id = ?', [$vendorId]);
    if (!$p) return ['your business details'];
    $out = [];
    if (empty($p['id_number_enc'])) $out[] = 'your ID number';
    if ($p['gps_lat'] === null) $out[] = 'your place on the map';
    $none = array_diff(ut_papers_needed((string) $p['id_type']), array_keys(ut_papers_of($vendorId)));
    if (in_array('certificate', $none, true)) $out[] = 'your registration certificate';
    if (array_intersect(['id_front', 'id_back'], $none)) $out[] = 'photos of your ID';
    if (array_filter($none, static fn(string $k): bool => str_starts_with($k, 'face'))) $out[] = 'photos of your face';
    return $out;
}

/** Why a person should look first: something here already belongs to another business. */
function uthenga_business_worries(string $vendorId): array
{
    $me = dbQueryOne('SELECT p.*, u.email_verified_at, u.phone_verified_at FROM vendor_profiles p INNER JOIN users u ON u.id = p.vendor_id WHERE p.vendor_id = ?', [$vendorId]);
    if (!$me) return [];
    uthenga_identity_marks();
    $out = [];
    $name = static fn(array $r): string => (string) $r['business_name'] . (in_array($r['approval_status'], ['suspended', 'rejected'], true) ? ' (' . ($r['approval_status'] === 'suspended' ? 'paused' : 'turned down') . ')' : '');
    $hash = (string) (dbQueryOne('SELECT id_hash FROM vendor_profiles WHERE vendor_id = ?', [$vendorId])['id_hash'] ?? '');
    if ($hash !== '') foreach (dbQuery('SELECT business_name, approval_status FROM vendor_profiles WHERE id_hash = ? AND vendor_id <> ? LIMIT 3', [$hash, $vendorId]) as $r) $out[] = 'The same ID number as ' . $name($r);
    $reg = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $me['business_reg_number']));
    if (strlen($reg) >= 4) foreach (dbQuery("SELECT business_name, approval_status FROM vendor_profiles WHERE vendor_id <> ? AND BINARY REGEXP_REPLACE(UPPER(business_reg_number), '[^A-Z0-9]', '') = BINARY ? LIMIT 3", [$vendorId, $reg]) as $r) $out[] = 'The same registration number as ' . $name($r);
    foreach (dbQuery('SELECT DISTINCT a.kind, v.business_name, v.approval_status FROM uthenga_vendor_papers a INNER JOIN uthenga_vendor_papers b ON b.mark = a.mark AND BINARY b.vendor_id <> BINARY a.vendor_id INNER JOIN vendor_profiles v ON BINARY v.vendor_id = BINARY b.vendor_id WHERE BINARY a.vendor_id = ? LIMIT 6', [$vendorId]) as $r) $out[] = 'The same file for “' . UT_PAPERS[$r['kind']] . '” as ' . $name($r);
    $phone = substr(preg_replace('/\D/', '', (string) $me['phone']), -9);
    if (strlen($phone) === 9) foreach (dbQuery("SELECT business_name, approval_status FROM vendor_profiles WHERE vendor_id <> ? AND approval_status IN ('suspended', 'rejected') AND BINARY RIGHT(REGEXP_REPLACE(phone, '[^0-9]', ''), 9) = BINARY ? LIMIT 3", [$vendorId, $phone]) as $r) $out[] = 'The same phone number as ' . $name($r);
    return array_values(array_unique($out));
}

/** Older ID numbers get their mark the first time it is needed. */
function uthenga_identity_marks(): void
{
    foreach (dbQuery('SELECT vendor_id, id_number_enc FROM vendor_profiles WHERE id_number_enc IS NOT NULL AND id_hash IS NULL LIMIT 200') as $r) {
        $plain = uthenga_unseal($r['id_number_enc']);
        dbExecute('UPDATE vendor_profiles SET id_hash = ? WHERE vendor_id = ?', [$plain !== '' ? uthenga_identity_mark($plain) : '', $r['vendor_id']]);
    }
}

/** Opens a business for selling, whether the office said so or it gave everything we ask for. */
function uthenga_business_open(string $vendorId, string $by = ''): void
{
    $self = $by === '';
    dbExecute("UPDATE vendor_profiles SET approval_status = 'approved', approved_at = NOW(), approved_by = ?, opened_itself = ?, check_note = NULL" . ($self ? '' : ', papers_checked_at = NOW(), papers_checked_by = ' . $GLOBALS['pdo']->quote($by)) . ' WHERE vendor_id = ?', [$self ? null : $by, $self ? 1 : 0, $vendorId]);
    dbExecute("UPDATE users SET is_approved = 1, account_status = 'active' WHERE id = ?", [$vendorId]);
    // Tours they wrote while waiting go up now, if there is still a day to go on them.
    require_once __DIR__ . '/vendor_workspace.php';
    require_once __DIR__ . '/catalog.php';
    foreach (dbQuery("SELECT * FROM listings WHERE vendor_id = ? AND listing_type = 'tour' AND is_active = 0", [$vendorId]) as $tour) {
        $about = json_decode((string) $tour['meta'], true) ?: [];
        if (empty($about['showWhenApproved'])) continue;
        unset($about['showWhenApproved']);
        dbExecute('UPDATE listings SET is_active = ?, meta = ? WHERE id = ?', [uthenga_tour_open_dates($tour) ? 1 : 0, json_encode($about, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $tour['id']]);
    }
    uthenga_cache_invalidate();
}

/** Opens a new business by itself when its email is confirmed, every paper is in and nothing looks wrong. */
function uthenga_business_try_open(string $vendorId): bool
{
    $p = dbQueryOne("SELECT v.business_name, v.city, v.approval_status, u.email_verified_at, u.phone_verified_at, u.account_status FROM vendor_profiles v INNER JOIN users u ON u.id = v.vendor_id WHERE v.vendor_id = ?", [$vendorId]);
    if (!$p || strtolower((string) $p['approval_status']) !== 'pending' || in_array($p['account_status'], ['suspended', 'rejected'], true) || (empty($p['email_verified_at']) && empty($p['phone_verified_at'])) || uthenga_business_missing($vendorId)) return false;
    $worries = uthenga_business_worries($vendorId);
    if ($worries || (string) getSetting('vendor_opens_itself', '1') !== '1') {
        $note = mb_substr(implode('. ', $worries), 0, 400);
        dbExecute('UPDATE vendor_profiles SET check_note = ? WHERE vendor_id = ?', [$note !== '' ? $note : null, $vendorId]);
        uthenga_office_notice('vendors.view', 'A business is waiting for you', $p['business_name'] . ($note !== '' ? ': ' . $note . '.' : ', ' . $p['city'] . '.'), 'admin/vendors.php?status=pending');
        return false;
    }
    uthenga_business_open($vendorId);
    require_once __DIR__ . '/connect.php';
    uthenga_tell_vendor($vendorId, 'approve');
    uthenga_office_notice('vendors.view', 'A new business has opened', $p['business_name'] . ', ' . $p['city'] . '. Look at its papers before its first payout.', 'admin/vendors.php?status=papers');
    dbExecute("INSERT INTO audit_logs (user_id, user_name, user_role, action, details) VALUES (?, 'Uthenga', 'System', 'Vendor Approved', ?)", [$vendorId, $p['business_name'] . ' gave every paper and opened by itself.']);
    return true;
}

/** The map to press. Needs assets/js/papers.js, and a field with the id "city" to start from that town. */
function ut_spot_field(string $spot, bool $need = true): void
{
    ?>
    <div class="pp-map" data-place data-town="city" data-find="<?= e(BASE_URL) ?>api/place.php" data-lib="<?= e(BASE_URL) ?>assets/js/vendor/leaflet/" data-google="<?= e((string) uthenga_env('TIE_GOOGLE_MAPS_BROWSER_KEY', '')) ?>">
      <p>Press your place on the map. You can also let your phone find it, or paste it from Google Maps.</p>
      <div class="pp-map__row"><button type="button" class="btn btn-secondary" data-here hidden>I am there now</button><a class="btn btn-secondary" data-gmaps href="https://www.google.com/maps/search/?api=1&amp;query=Malawi" target="_blank" rel="noopener">Look in Google Maps</a></div>
      <div class="pp-map__box" data-map hidden></div>
      <label class="form-label" for="spot">Place on the map</label>
      <input class="form-control" id="spot" name="spot" maxlength="900" autocomplete="off"<?= $need ? ' required' : '' ?> placeholder="-13.98312, 33.78125" value="<?= e($spot) ?>">
      <small data-say role="status">The two numbers fill in by themselves when you press the map.</small>
    </div>
    <?php
}

/** The fields for the map, the certificate, the ID and the face. $have lists what we already hold. */
function ut_papers_fields(array $old, array $have = [], bool $place = true): void
{
    $kept = (array) ($_SESSION['business_papers'] ?? []);
    $got = static fn(string $k): bool => isset($kept[$k]) || in_array($k, $have, true);
    $file = static function (string $k, string $label, string $accept, string $help = '') use ($got): void {
        echo '<div class="pp-file" data-paper="' . $k . '"><label class="form-label" for="' . $k . '">' . e($label) . '</label><input class="form-control" type="file" id="' . $k . '" name="' . $k . '" accept="' . $accept . '"' . ($got($k) ? '' : ' data-need') . '>' . ($help !== '' ? '<small>' . e($help) . '</small>' : '') . '<p class="pp-got"' . ($got($k) ? '' : ' hidden') . '>We have this one. Choose a file only to change it.</p></div>';
    };
    $photo = 'image/jpeg,image/png,image/webp';
    if ($place): ?>
    <h2 class="ut-auth__part">Where it is</h2>
    <?php ut_spot_field((string) ($old['spot'] ?? '')); endif; ?>
    <h2 class="ut-auth__part">Your papers</h2>
    <p>These are locked away as soon as they arrive. Only our review team can open them, and customers never see them.</p>
    <?php $file('certificate', 'Registration certificate', 'application/pdf,' . $photo, 'From the Registrar General or your district council. A PDF or a clear photo, under 8 MB.'); ?>
    <div class="ut-pair"><?php $file('id_front', 'Your ID, front', $photo); $file('id_back', 'Your ID, back', $photo, 'Not needed for a passport.'); ?></div>
    <h2 class="ut-auth__part">Your face</h2>
    <p>Three quick photos, so we can see that the ID is yours: from the front, your left side and your right side.</p>
    <div class="pp-face" data-face>
      <input type="hidden" name="face_source" value="">
      <ul class="pp-face__shots" data-shots hidden><?php foreach (['face_front' => 'Front', 'face_left' => 'Left side', 'face_right' => 'Right side'] as $k => $w): ?><li data-shot="<?= $k ?>"><span></span><?= $w ?></li><?php endforeach; ?></ul>
      <button type="button" class="btn btn-secondary" data-camera hidden><?= $got('face_front') && $got('face_left') && $got('face_right') ? 'Take them again' : 'Open the camera' ?></button>
      <p class="pp-got" data-face-got<?= $got('face_front') && $got('face_left') && $got('face_right') ? '' : ' hidden' ?>>We have your three photos.</p>
      <div data-files><?php $file('face_front', 'Face, from the front', $photo); $file('face_left', 'Face, left side', $photo); $file('face_right', 'Face, right side', $photo); ?></div>
      <p class="pp-say" data-face-say role="status"></p>
    </div>
    <label class="ut-check"><input type="checkbox" name="face_ok" value="1" required<?= !empty($old['face_ok']) ? ' checked' : '' ?>> I agree that Uthenga keeps these photos and papers to check who I am.</label>
    <?php
}
