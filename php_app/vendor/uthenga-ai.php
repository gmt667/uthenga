<?php
/**
 * What Uthenga AI knows about this business, what people asked that it could not answer,
 * and the owner's own answers, which it repeats word for word from then on.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/dashboard_shell.php';
require_once __DIR__ . '/../includes/amai.php';
requireVendor();
$vendorId = (string) $_SESSION['user_id'];
$mine = array_filter(amai_listing_all(), static fn(array $l): bool => (string) $l['vendor_id'] === $vendorId);
$error = '';
$topic = static function (string $q, string $title): string { $w = amai_listing_words($q, $title); sort($w); return substr(hash('sha256', implode(' ', $w)), 0, 16); };
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!validateCsrf()) throw new RuntimeException('Your session has expired. Please try again.');
        $do = (string) ($_POST['do'] ?? ''); $id = (int) ($_POST['id'] ?? 0);
        $row = $id ? dbQueryOne('SELECT * FROM uthenga_listing_answers WHERE id = ? AND vendor_id = ?', [$id, $vendorId]) : null;
        if ($id && !$row) throw new RuntimeException('That question is not there any more.');
        if ($do === 'answer') {
            $say = trim(mb_substr(strip_tags((string) ($_POST['answer'] ?? '')), 0, 600));
            if (mb_strlen($say) < 2) throw new RuntimeException('Write the answer first.');
            if ($row) {
                $for = !empty($_POST['all']) ? '' : (string) $row['listing_id'];
                if ($for !== $row['listing_id']) dbExecute("DELETE FROM uthenga_listing_answers WHERE vendor_id = ? AND listing_id = '' AND topic = ?", [$vendorId, $row['topic']]);
                dbExecute('UPDATE uthenga_listing_answers SET answer = ?, listing_id = ?, answered_at = NOW() WHERE id = ? AND vendor_id = ?', [$say, $for, $id, $vendorId]);
            } else {
                $ask = trim(mb_substr(strip_tags((string) ($_POST['question'] ?? '')), 0, 240)); $for = (string) ($_POST['listing'] ?? '');
                if ($for !== '' && !isset($mine[$for])) throw new RuntimeException('Pick one of your own listings.');
                $title = $for !== '' ? (string) $mine[$for]['title'] : '';
                if (!amai_listing_words($ask, $title)) throw new RuntimeException('Write the question the way a customer would ask it, like “Is there parking?”');
                if (dbCount('SELECT COUNT(*) FROM uthenga_listing_answers WHERE vendor_id = ? AND answer IS NOT NULL', [$vendorId]) >= 150) throw new RuntimeException('You already have 150 answers. Delete one you no longer need.');
                dbExecute('INSERT INTO uthenga_listing_answers (vendor_id, listing_id, question, topic, answer, times, answered_at) VALUES (?, ?, ?, ?, ?, 0, NOW()) ON DUPLICATE KEY UPDATE question = VALUES(question), answer = VALUES(answer), answered_at = NOW()', [$vendorId, $for, $ask, $topic($ask, $title), $say]);
            }
            $said = 'Saved. Uthenga AI gives this answer from now on.';
        } elseif ($do === 'delete' && $row) { dbExecute('DELETE FROM uthenga_listing_answers WHERE id = ? AND vendor_id = ?', [$id, $vendorId]); $said = $row['answer'] === null ? 'Taken off the list.' : 'Deleted.'; }
        elseif ($do === 'spot') {
            $for = (string) ($_POST['listing'] ?? ''); if (!isset($mine[$for])) throw new RuntimeException('Pick one of your own listings.');
            $at = trim((string) ($_POST['at'] ?? ''));
            if ($at === '' ) { dbExecute('UPDATE listings SET gps_lat = NULL, gps_lng = NULL, location_source = NULL, location_captured_at = NULL WHERE id = ? AND vendor_id = ?', [$for, $vendorId]); $said = 'The exact spot was taken off.'; }
            else {
                // "-13.98, 33.77", or a Google Maps link with the numbers in it.
                if (!preg_match('/(-?\d{1,2}\.\d{3,})\s*,\s*(-?\d{1,3}\.\d{3,})/', rawurldecode($at), $g) && !preg_match('/!3d(-?\d{1,2}\.\d{3,})!4d(-?\d{1,3}\.\d{3,})/', $at, $g)) throw new RuntimeException('Paste the two numbers Google Maps shows for the place, like -13.98312, 33.78125. A short link does not have them in it.');
                [$la, $lo] = [(float) $g[1], (float) $g[2]];
                if ($la < -17.2 || $la > -9.3 || $lo < 32.6 || $lo > 36.0) throw new RuntimeException('That spot is not in Malawi. Check that the first number starts with a minus.');
                dbExecute("UPDATE listings SET gps_lat = ?, gps_lng = ?, location_source = 'vendor', location_captured_at = NOW() WHERE id = ? AND vendor_id = ?", [$la, $lo, $for, $vendorId]);
                $said = 'Saved. Distances to it are now measured to the door.';
            }
        } else throw new RuntimeException('That did not work. Please try again.');
        $_SESSION['ai_notice'] = $said; redirect(BASE_URL . 'vendor/uthenga-ai.php');
    } catch (PDOException $fault) { throw $fault;
    } catch (RuntimeException $problem) { $error = $problem->getMessage(); }
}
$notice = (string) ($_SESSION['ai_notice'] ?? ''); unset($_SESSION['ai_notice']);
$rows = dbQuery("SELECT a.*, l.title FROM uthenga_listing_answers a LEFT JOIN listings l ON l.id = a.listing_id WHERE a.vendor_id = ? ORDER BY a.times DESC, a.asked_at DESC LIMIT 300", [$vendorId]);
$open = array_filter($rows, static fn(array $r): bool => $r['answer'] === null && $r['title'] !== null); $done = array_filter($rows, static fn(array $r): bool => $r['answer'] !== null);
/** What customers ask most, that this listing says nothing about. */
$gaps = static function (array $l): array {
    $f = amai_listing_facts($l); $none = [];
    if (!$f['prices']) $none[] = 'a price';
    if ($l['gps_lat'] === null) $none[] = 'its exact spot on the map';
    if (mb_strlen(trim((string) $l['description'])) < 60) $none[] = 'a description';
    if ($f['kind'] === 'event') { if (!isset($f['times']['start'])) $none[] = 'a starting time'; if (!isset($f['times']['end'])) $none[] = 'when it ends'; }
    foreach (['event' => ['parking', 'children', 'food', 'own food'], 'accommodation' => ['parking', 'wifi', 'breakfast', 'hot water', 'power', 'children'], 'tour' => ['bring', 'children', 'fitness']][$f['kind']] as $k) {
        [$w, $theirs, $label] = AMAI_TOPICS[$k]; $seek = $theirs !== '' ? $theirs : '\b(?:' . $w . ')\b';
        if (preg_match('/' . $seek . '/iu', implode(' ', [...$f['list'], ...$f['said']])) !== 1 && amai_listing_told($l, 'is there ' . preg_replace('/^an? /', '', $label)) === '') $none[] = $label;
    }
    return $none;
};
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
renderDashboardChromeStart(['title' => 'Teach Uthenga AI', 'active' => 'vendor/uthenga-ai.php', 'pageStyles' => ['assets/css/teach.css?v=' . uthenga_asset_version('assets/css/teach.css')], 'scripts' => ['assets/js/teach.js']]);
?>
<?php if ($notice !== ''): ?><div class="alert alert-success" role="status"><?= e($notice) ?></div><?php endif; if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<p class="ta-lead">Customers ask Uthenga AI about your business day and night. It already reads your prices, dates, rooms and what is left. It never makes anything up, so what you have not said, it asks you here.</p>
<section><h2>Waiting for your answer</h2>
<?php if (!$open): ?><p class="cx-none">Nothing just now. When someone asks about something you have not written down, it shows here.</p><?php else: ?><ul class="ta-list"><?php foreach (array_slice($open, 0, 40) as $r): ?>
  <li><p><strong><?= e($r['question']) ?></strong><span><?= e((string) $r['title']) ?>, asked <?= (int) $r['times'] === 1 ? 'once' : number_format((int) $r['times']) . ' times' ?></span></p>
    <form method="post"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><label class="sr-only" for="a<?= (int) $r['id'] ?>">Your answer</label><textarea class="form-control" id="a<?= (int) $r['id'] ?>" name="answer" rows="2" maxlength="600" placeholder="Your answer, the way you would tell a customer"></textarea>
      <div class="ta-do"><?php if (count($mine) > 1): ?><label><input type="checkbox" name="all" value="1"> The same for all my listings</label><?php endif; ?><button class="btn btn-primary btn-sm" name="do" value="answer">Save the answer</button><button class="btn btn-secondary btn-sm" name="do" value="delete" formnovalidate>Leave it</button></div></form></li>
<?php endforeach; ?></ul><?php endif; ?></section>
<section><h2>What it still does not know</h2>
<?php if (!$mine): ?><p class="cx-none">You have nothing on sale yet. Once you do, this shows what customers will miss.</p><?php else: ?><div class="ta-gaps"><?php foreach (array_slice($mine, 0, 30, true) as $id => $l): $none = $gaps($l); ?>
  <article><h3><?= e($l['title']) ?></h3><p><?= $none ? 'Nothing yet about ' . e(amai_and($none)) . '.' : 'It knows everything people usually ask.' ?></p>
    <form method="post" class="ta-spot"><?= $csrf ?><input type="hidden" name="listing" value="<?= e((string) $id) ?>"><label class="form-label" for="s<?= e((string) $id) ?>">Exact spot, for distances and directions</label><div><input class="form-control" id="s<?= e((string) $id) ?>" name="at" maxlength="400" placeholder="-13.98312, 33.78125" value="<?= $l['gps_lat'] !== null ? e(rtrim(rtrim((string) $l['gps_lat'], '0'), '.') . ', ' . rtrim(rtrim((string) $l['gps_lng'], '0'), '.')) : '' ?>"><button type="button" class="btn btn-secondary btn-sm" data-here>I am there now</button><button class="btn btn-secondary btn-sm" name="do" value="spot">Save</button></div><small role="status">In Google Maps, press and hold on the place to see its two numbers.</small></form></article>
<?php endforeach; ?></div><?php endif; ?></section>
<section><h2 id="teach">Teach it something</h2><form method="post" class="ws-form ta-teach"><?= $csrf ?>
  <?php if (count($mine) > 1): ?><label class="form-label" for="tl">About</label><select class="form-control" id="tl" name="listing"><option value="">All my listings</option><?php foreach ($mine as $id => $l): ?><option value="<?= e((string) $id) ?>"<?= (string) ($_POST['listing'] ?? '') === (string) $id ? ' selected' : '' ?>><?= e($l['title']) ?></option><?php endforeach; ?></select><?php elseif ($mine): ?><input type="hidden" name="listing" value="<?= e((string) array_key_first($mine)) ?>"><?php endif; ?>
  <label class="form-label" for="tq">When a customer asks</label><input class="form-control" id="tq" name="question" maxlength="240" required placeholder="Is there parking?" value="<?= $error !== '' ? e((string) ($_POST['question'] ?? '')) : '' ?>">
  <label class="form-label" for="ta">It says</label><textarea class="form-control" id="ta" name="answer" rows="3" maxlength="600" required placeholder="Yes, for 40 cars, and a guard watches them all night."><?= $error !== '' && empty($_POST['id']) ? e((string) ($_POST['answer'] ?? '')) : '' ?></textarea>
  <p class="text-muted">Prices, dates and places left come from your listing by themselves, so do not write them here.</p>
  <p><button class="btn btn-primary" name="do" value="answer">Teach it</button></p></form></section>
<section><h2>Your answers</h2>
<?php if (!$done): ?><p class="cx-none">None yet.</p><?php else: ?><table class="ws-table"><thead><tr><th>When people ask</th><th>It says</th><th>About</th><th><span class="sr-only">Delete</span></th></tr></thead><tbody><?php foreach ($done as $r): ?><tr><td><?= e($r['question']) ?></td><td><?= e((string) $r['answer']) ?></td><td><?= $r['listing_id'] === '' ? 'Everything' : e((string) ($r['title'] ?? 'Taken down')) ?></td><td><form method="post"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-secondary btn-sm" name="do" value="delete">Delete</button></form></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></section>
<?php renderDashboardChromeEnd();
