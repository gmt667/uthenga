<?php
/** The lodge and hotel dashboard: bookings, calendar, room board, rooms and prices, and the page customers see. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
requireApprovedVendor();
require_once __DIR__ . '/../includes/dashboard_shell.php';
require_once __DIR__ . '/../includes/stays.php';

$vendorId = (string) $_SESSION['user_id'];
$self = BASE_URL . 'vendor/stays.php';
$places = stay_places($vendorId);
$byId = array_column($places, null, 'id');
$today = uthenga_malawi('Y-m-d');
$pages = ['bookings' => 'Bookings', 'booking' => 'Booking', 'new' => 'Add a booking', 'calendar' => 'Calendar', 'board' => 'Room board', 'rooms' => 'Rooms and prices', 'room' => 'Room', 'place' => 'Your place', 'guests' => 'Guests'];
$go = isset($pages[$_GET['go'] ?? '']) ? (string) $_GET['go'] : 'bookings';
$text = static fn(string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';

// The place being worked on. It is remembered, so a business with several is not asked each time.
$keep = 'acc_active_prop_' . $vendorId;
$at = (string) ($_POST['at'] ?? ($text('at') ?: ($_SESSION[$keep] ?? '')));
$adding = $go === 'place' && isset($_GET['add']);
$place = $adding ? null : ($byId[$at] ?? ($places[0] ?? null));
if ($place) $_SESSION[$keep] = $place['id'];
if (!$place && !($go === 'place' && $_SERVER['REQUEST_METHOD'] === 'POST')) $go = 'place';
$url = static fn(string $go, array $more = []): string => $self . '?' . http_build_query(['go' => $go] + $more);

// What a stay costs, asked by the booking form while it is filled in.
if (isset($_GET['price']) && $place) {
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    try {
        $p = stay_price((string) $place['id'], (int) $text('room'), stay_day($text('in'), 'arriving day'), stay_day($text('out'), 'leaving day'));
        $many = max(1, (int) $text('many'));
        exit(json_encode(['ok' => $p['free'] >= $many, 'say' => $p['free'] >= $many ? $p['nights'] . ($p['nights'] === 1 ? ' night, ' : ' nights, ') . formatMWK($p['total'] * $many) . '. ' . $p['free'] . ' free.' : ($p['full_on'] ? 'Full on ' . date('l j F', strtotime($p['full_on'])) . '.' : 'Only ' . $p['free'] . ' free.')]));
    } catch (RuntimeException $problem) { exit(json_encode(['ok' => false, 'say' => $problem instanceof PDOException ? 'That could not be worked out.' : $problem->getMessage()])); }
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = (string) ($_POST['do'] ?? ''); $in = $_POST; $id = (string) ($_POST['id'] ?? '');
    $to = $place ? $url($go, array_filter(['at' => $place['id'], 'id' => $text('id'), 'room' => $text('room'), 'from' => $text('from')])) : $url('place', ['add' => 1]);
    try {
        // A very large upload arrives as an empty form.
        if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) throw new RuntimeException('Those photos are too large together. Add fewer at a time.');
        if (!validateCsrf()) throw new RuntimeException('Your session has expired. Please try again.');
        if ($do !== 'place' && !$place) throw new RuntimeException('Add your place first.');
        if (isset($_POST['at']) && $_POST['at'] !== '' && !isset($byId[$_POST['at']])) throw new RuntimeException('That place is not yours.');
        $p = (string) ($place['id'] ?? '');
        $say = '';
        switch ($do) {
            case 'book':
                $new = stay_book($p, $vendorId, $in); $say = trim((string) $in['guest_name']) . ' is booked.';
                try {
                    if (trim((string) ($in['paid'] ?? '')) !== '') $say .= ' ' . stay_take_money($p, $new, $vendorId, $in['paid'], (string) ($in['how'] ?? ''));
                    if (!empty($in['here'])) $say .= ' They are in ' . stay_check_in($p, $new, $vendorId) . '.';
                } catch (PDOException $e) { throw $e; } catch (RuntimeException $problem) { $_SESSION['vendor_notice'] = ['bad', $say . ' ' . $problem->getMessage()]; redirect($url('booking', ['id' => $new])); }
                $to = $url('booking', ['id' => $new]); break;
            case 'in': $say = 'Checked in to ' . stay_check_in($p, $id, $vendorId, (string) ($in['door'] ?? '')) . '.'; break;
            case 'out': $left = stay_check_out($p, $id, $vendorId); $say = $left['name'] . ' has left.' . ($left['clean'] ? ' To clean: ' . implode(', ', $left['clean']) . '.' : '') . ($left['owed'] > 0 ? ' ' . formatMWK($left['owed']) . ' was still to pay.' : ''); break;
            case 'swap': $say = stay_swap($p, $id, $vendorId, (string) ($in['door'] ?? '')); break;
            case 'pay': $say = stay_take_money($p, $id, $vendorId, $in['amount'] ?? '', (string) ($in['how'] ?? '')); break;
            case 'change': $say = stay_change($p, $id, $vendorId, $in); break;
            case 'cancel': $say = stay_cancel($p, $id, $vendorId); break;
            case 'gone': $say = stay_no_show($p, $id, $vendorId) . ' is marked as not coming. The nights left are on sale again.'; break;
            case 'yes':
                global $pdo;
                try { (new UthengaAccommodationService($pdo))->reservationAction($p, $vendorId, ['reservation_id' => $id, 'operation' => 'APPROVE'], 'desk-' . bin2hex(random_bytes(6))); } catch (UthengaTieException $problem) { throw new RuntimeException(stay_words($problem)); }
                $say = 'The booking is confirmed.'; break;
            case 'message': $say = stay_message($p, $id, $vendorId, (string) ($in['words'] ?? '')); break;
            case 'note': dbExecute('UPDATE tie_accommodation_reservations SET vendor_notes = ? WHERE id = ? AND property_id = ?', [mb_substr(trim((string) ($in['note'] ?? '')), 0, 2000), $id, $p]); $say = 'Note saved.'; break;
            case 'clean': $say = stay_clean($p, $id, $vendorId); break;
            case 'dirty': $u = stay_once(static fn(): array => stay_door($p, $id)); stay_to_clean($p, $id, $vendorId, 'Marked by the owner'); $say = $u['unit_code'] . ' is on the cleaning list.'; break;
            case 'shut': $say = stay_shut($p, $id, $vendorId, (string) ($in['from'] ?? ''), (string) ($in['to'] ?? ''), (string) ($in['why'] ?? '')); break;
            case 'open': $say = stay_open($p, $id, $vendorId); break;
            case 'rename': $say = stay_rename($p, $id, (string) ($in['name'] ?? '')); break;
            case 'nights': $say = stay_set_nights($p, $vendorId, $in); break;
            case 'room': [$room, $say] = stay_save_room($place, $vendorId, $in, $_FILES); $to = $url('rooms', ['at' => $p]); break;
            case 'room_show':
                $on = ($in['show'] ?? '') === '1'; $room = dbQueryOne('SELECT room_name FROM room_types WHERE id = ? AND property_id = ?', [(int) $id, $p]) ?: throw new RuntimeException('That room is not at this place.');
                if (!$on && $place['is_active'] && dbCount('SELECT COUNT(*) FROM room_types WHERE property_id = ? AND is_active = 1 AND id <> ?', [$p, (int) $id]) === 0) throw new RuntimeException('This is the only room you sell. Hide the whole place under Your place instead.');
                dbExecute('UPDATE room_types SET is_active = ?, version = version + 1 WHERE id = ?', [$on ? 1 : 0, (int) $id]); if ($on) uthenga_room_changed((int) $id); uthenga_cache_invalidate();
                $say = $room['room_name'] . ($on ? ' can be booked again.' : ' cannot be booked any more. Guests who already booked keep their rooms.'); break;
            case 'photo': $say = stay_change_photos($place, (int) ($in['room'] ?? 0), (string) ($in['what'] ?? ''), (string) ($in['url'] ?? ''), $_FILES); break;
            case 'place':
                $own = ($in['at'] ?? '') !== '' ? $place : null; $new = stay_save_place($own, $vendorId, $in, $_FILES); $_SESSION[$keep] = $new;
                $say = $own ? 'Saved.' . ($place['is_active'] ? ' Customers see it now.' : '') : trim((string) $in['name']) . ' is saved. Now add your first room, and it goes on the website.';
                $to = $own ? $url('place', ['at' => $new]) : $url('room', ['at' => $new]); break;
            case 'show': stay_show($place, ($in['show'] ?? '') === '1'); $say = ($in['show'] ?? '') === '1' ? $place['name'] . ' is on the website.' : $place['name'] . ' is hidden. Nobody new can book it, and guests who already booked keep their rooms.'; break;
            default: throw new RuntimeException('That did not work. Refresh the page and try again.');
        }
        $_SESSION['vendor_notice'] = ['good', $say];
        $back = (string) ($in['back'] ?? '');
        redirect($back === 'today' ? BASE_URL . 'vendor/portal.php' : $to);
    } catch (RuntimeException $problem) {
        if ($problem instanceof PDOException) { error_log('[Stays] ' . $problem->getMessage()); $problem = new RuntimeException('That could not be saved. Nothing was changed. Please try again.'); }
        // Long forms keep what was typed; the rest go back to where the button was.
        if (!in_array($do, ['book', 'room', 'place', 'nights', 'change'], true)) { $_SESSION['vendor_notice'] = ['bad', $problem->getMessage()]; redirect(($in['back'] ?? '') === 'today' ? BASE_URL . 'vendor/portal.php' : $to); }
        $error = $problem->getMessage();
        $adding = $do === 'place' && ($in['at'] ?? '') === ''; if ($adding) $place = null;
    }
}

// A booking is worked on at its own place, whichever one was open before.
$one = $go === 'booking' ? (stay_bookings($places, '', '', $text('id'))[0] ?? null) : null;
if ($one) { $place = $byId[$one['property_id']]; $_SESSION[$keep] = $place['id']; }
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">' . ($place ? '<input type="hidden" name="at" value="' . e($place['id']) . '">' : '');
$press = static fn(string $do, string $id, string $word, string $class = 'btn btn-secondary btn-sm', string $ask = '', array $more = []): string => '<form method="post"' . ($ask !== '' ? ' data-ask="' . e($ask) . '"' : '') . '>' . $csrf . '<input type="hidden" name="do" value="' . $do . '"><input type="hidden" name="id" value="' . e($id) . '">' . implode('', array_map(static fn($k, $v): string => '<input type="hidden" name="' . e($k) . '" value="' . e((string) $v) . '">', array_keys($more), $more)) . '<button class="' . $class . '">' . e($word) . '</button></form>';
$old = static fn(string $k, $saved = ''): string => e((string) ($_SERVER['REQUEST_METHOD'] === 'POST' && is_string($_POST[$k] ?? null) ? $_POST[$k] : $saved));
$ticked = static fn(string $k, string $v, array $saved): string => in_array($v, $_SERVER['REQUEST_METHOD'] === 'POST' ? (array) ($_POST[$k] ?? []) : $saved, true) ? ' checked' : '';
$short = static fn(string $d): string => date('D j M', strtotime($d));

$title = $pages[$go]; $tab = $go; $actions = '';
if ($go === 'bookings') $actions = '<a class="btn btn-primary btn-sm" href="' . $url('new') . '">Add a booking</a>';
if ($go === 'booking') { $tab = 'bookings'; if ($one) $title = (string) $one['guest_name']; }
if ($go === 'new') $tab = 'bookings';
if ($go === 'room') { $tab = 'rooms'; $room = (int) $text('room') ? (dbQueryOne('SELECT * FROM room_types WHERE id = ? AND property_id = ?', [(int) $text('room'), $place['id']]) ?: null) : null; $title = $room ? (string) $room['room_name'] : 'Add a room'; }
if ($go === 'rooms') $actions = '<a class="btn btn-primary btn-sm" href="' . $url('room', ['at' => $place['id']]) . '">Add a room</a>';

renderDashboardChromeStart(['title' => $title, 'active' => 'vendor/stays.php?go=' . $tab, 'actions' => $actions, 'pageStyles' => ['assets/css/stays.css?v=' . uthenga_asset_version('assets/css/stays.css'), 'assets/css/papers.css?v=' . uthenga_asset_version('assets/css/papers.css')], 'scripts' => $go === 'place' ? ['assets/js/papers.js', 'assets/js/stays.js'] : ['assets/js/stays.js']]);
if ($notice = $_SESSION['vendor_notice'] ?? null) { unset($_SESSION['vendor_notice']); echo '<div class="alert alert-' . ($notice[0] === 'good' ? 'success' : 'error') . '" role="status">' . e($notice[1]) . '</div>'; }
if ($error !== '') echo '<div class="alert alert-error" role="alert">' . e($error) . '</div>';

/** Which place, when there are several. */
$pick = static function (string $go) use ($places, $place, $url): void {
    if (count($places) < 2) return;
    echo '<nav class="st-pick" aria-label="Which place">';
    foreach ($places as $p) echo '<a href="' . e($url($go, ['at' => $p['id']])) . '"' . ($place && $p['id'] === $place['id'] ? ' aria-current="true"' : '') . '>' . e($p['name']) . '</a>';
    echo '</nav>';
};
$photosBox = static function (array $photos, int $room) use ($csrf): void { ?>
  <ul class="st-photos"><?php foreach ($photos as $n => $url): ?><li><img src="<?= e($url) ?>" alt="Photo <?= $n + 1 ?>" loading="lazy">
    <form method="post"><?= $csrf ?><input type="hidden" name="do" value="photo"><input type="hidden" name="room" value="<?= $room ?>"><input type="hidden" name="url" value="<?= e($url) ?>"><?php if ($n === 0): ?><span>Shown first</span><?php else: ?><button class="ut-link" name="what" value="first">Show first</button><?php endif; ?><button class="ut-link" name="what" value="remove">Remove</button></form></li><?php endforeach; ?></ul>
  <form method="post" enctype="multipart/form-data" class="st-add"><?= $csrf ?><input type="hidden" name="do" value="photo"><input type="hidden" name="what" value="add"><input type="hidden" name="room" value="<?= $room ?>">
    <label class="btn btn-secondary">Add photos<input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple data-shrink data-send></label><noscript><button class="btn btn-secondary">Send</button></noscript><small data-busy hidden>Sending your photos…</small></form>
<?php };

if ($go === 'bookings'):
    $group = in_array($text('show'), ['here', 'left', 'off'], true) ? $text('show') : 'coming'; $find = $text('q');
    $rows = stay_bookings($places, $group, $find); $several = count($places) > 1;
    $count = static fn(string $where): int => dbCount("SELECT COUNT(*) FROM tie_accommodation_reservations WHERE property_id IN (" . implode(',', array_fill(0, count($places), '?')) . ") AND $where", array_column($places, 'id')); ?>
<nav class="st-pick" aria-label="Which bookings"><?php foreach (['coming' => ['Coming', "status IN ('HOLD_PENDING', 'PENDING_APPROVAL', 'CONFIRMED')"], 'here' => ['Here now', "status = 'CHECKED_IN'"], 'left' => ['Left', ''], 'off' => ['Cancelled', '']] as $k => [$w, $sql]): ?><a href="<?= e($url('bookings', ['show' => $k])) ?>"<?= $find === '' && $group === $k ? ' aria-current="true"' : '' ?>><?= $w ?><?= $sql !== '' ? ' <b>' . $count($sql) . '</b>' : '' ?></a><?php endforeach; ?></nav>
<form class="ws-filter" method="get"><input type="hidden" name="go" value="bookings"><label class="sr-only" for="q">Find a guest</label><input class="form-control" id="q" type="search" name="q" value="<?= e($find) ?>" placeholder="Name, phone or booking number"><button class="btn btn-secondary">Find</button></form>
<?php if (!$rows): ?><p class="cx-none"><?= $find !== '' ? 'No guest matches that. Try part of the name or phone number.' : ['coming' => 'Nobody is booked yet. Online bookings show here by themselves. Add the ones that ring or walk in, so their rooms are not sold twice.', 'here' => 'Nobody is staying with you now.', 'left' => 'Guests who have left will be listed here.', 'off' => 'Nothing has been cancelled.'][$group] ?></p>
<?php else: ?><ul class="st-list"><?php foreach ($rows as $r): ?>
  <li><a href="<?= e($url('booking', ['id' => $r['id']])) ?>"><span class="cx-date"><b><?= date('j', strtotime($r['check_in_date'])) ?></b><?= date('M', strtotime($r['check_in_date'])) ?></span>
    <span class="st-who"><strong><?= e($r['guest_name']) ?></strong><span><?= e(stay_line($r)) ?>, <?= $r['nights'] ?> <?= $r['nights'] === 1 ? 'night' : 'nights' ?>, until <?= $short($r['check_out_date']) ?><?= $several ? '. ' . e($r['place']) : '' ?></span></span>
    <span class="st-end"><span class="tag tag-<?= $r['key'] ?>"><?= e($r['say']) ?></span><span><?= (float) $r['balance_due'] > 0 && !in_array($r['key'], ['closed'], true) ? formatMWK((float) $r['balance_due']) . ' to pay' : ((float) $r['amount_paid'] > 0 ? 'Paid' : '') ?></span></span></a></li><?php endforeach; ?></ul><?php endif; ?>

<?php elseif ($go === 'booking'): ?>
<p><a href="<?= e($url('bookings')) ?>">All bookings</a></p>
<?php if (!$one): ?><p class="cx-none">That booking does not exist or is not yours.</p><?php else:
    $r = $one; $open = in_array($r['status'], ['CONFIRMED', 'CHECKED_IN', 'PENDING_APPROVAL'], true); $owed = (float) $r['balance_due'];
    $ready = $r['room_type_id'] ? array_values(array_filter(stay_doors((string) $r['property_id']), static fn(array $u): bool => $u['state'] === 'ready' && (int) $u['room_type_id'] === (int) $r['room_type_id'] && (!$u['block_id'] || $u['start_date'] >= $r['check_out_date']))) : [];
    $canIn = $r['status'] === 'CONFIRMED' && $r['check_in_date'] <= $today && $r['check_out_date'] > $today;
    $tel = preg_replace('/[^+\d]/', '', (string) $r['guest_phone']); $wa = preg_replace('/^(?:\+?265|0)/', '265', $tel);
    $paid = dbQuery("SELECT after_state, created_at FROM tie_accommodation_audit_events WHERE entity_id = ? AND action_key = 'payment.taken' ORDER BY id", [$r['id']]); ?>
<div class="st-now">
  <div><span class="tag tag-<?= $r['key'] ?>"><?= e($r['say']) ?></span><p class="st-days"><?= $short($r['check_in_date']) ?> to <?= $short($r['check_out_date']) ?></p><p><?= e(stay_line($r)) ?>, <?= $r['nights'] ?> <?= $r['nights'] === 1 ? 'night' : 'nights' ?>, <?= (int) $r['adults'] ?> <?= (int) $r['adults'] === 1 ? 'person' : 'people' ?><?= $r['doors'] ? '. In <strong>' . e($r['doors']) . '</strong>' : '' ?></p><?php if (count($places) > 1): ?><p><?= e($r['place']) ?></p><?php endif; ?></div>
  <div class="st-do">
    <?php if ($r['status'] === 'PENDING_APPROVAL'): ?><?= $press('yes', $r['id'], 'Say yes to this booking', 'btn btn-primary') . $press('cancel', $r['id'], 'Say no', 'btn btn-secondary', 'Turn this booking down?') ?>
    <?php elseif ($canIn && $ready): ?><form method="post" class="st-in"><?= $csrf ?><input type="hidden" name="do" value="in"><input type="hidden" name="id" value="<?= e($r['id']) ?>"><?php if ((int) $r['quantity'] === 1 && count($ready) > 1): ?><label class="sr-only" for="door">Which room</label><select class="form-control" id="door" name="door"><?php foreach ($ready as $u): ?><option value="<?= e($u['id']) ?>"><?= e($u['unit_code']) ?></option><?php endforeach; ?></select><?php endif; ?><button class="btn btn-primary">Check in</button></form>
    <?php elseif ($canIn): ?><p>No clean <?= e((string) $r['rooms']) ?> is ready. <a href="<?= e($url('board', ['at' => $r['property_id']])) ?>">Open the room board</a></p>
    <?php elseif ($r['status'] === 'CHECKED_IN'): ?><?= $press('out', $r['id'], 'Check out', 'btn btn-primary', trim(($owed > 0 ? $r['guest_name'] . ' still has ' . strip_tags(formatMWK($owed)) . ' to pay. ' : '') . ($r['check_out_date'] > $today ? 'They are booked until ' . $short($r['check_out_date']) . '. ' : '') . ($owed > 0 || $r['check_out_date'] > $today ? 'Check them out now?' : ''))) ?>
    <?php elseif ($r['status'] === 'CONFIRMED' && $r['check_in_date'] > $today): ?><p>You can check them in from <?= date('l j F', strtotime($r['check_in_date'])) ?>.</p><?php endif; ?>
    <?php if ($r['status'] === 'CONFIRMED' && $r['check_in_date'] < $today): ?><?= $press('gone', $r['id'], 'They did not come', 'btn btn-secondary', 'Mark that ' . $r['guest_name'] . ' did not come? The nights left go back on sale.') ?><?php endif; ?>
  </div>
</div>
<div class="vw-split vw-split--even">
  <section><h2>Money</h2>
    <dl class="ws-facts"><dt>The stay costs</dt><dd><?= formatMWK((float) $r['subtotal']) ?></dd><dt>Paid</dt><dd><?= formatMWK((float) $r['amount_paid']) ?></dd><dt>Still to pay</dt><dd><?= formatMWK($owed) ?></dd></dl>
    <?php if ($r['online'] && (float) $r['amount_paid'] > 0): ?><p>Paid through Uthenga. It is in your <a href="<?= BASE_URL ?>vendor/portal.php?tab=money">money</a>.</p><?php endif; ?>
    <?php if ($paid): ?><ul class="st-paid"><?php foreach ($paid as $p): $x = json_decode((string) $p['after_state'], true) ?: []; ?><li><?= e(uthenga_local_time((string) $p['created_at'], 'j M, H:i')) ?>: <?= formatMWK((float) ($x['amount'] ?? 0)) ?>, <?= e((string) ($x['how'] ?? '')) ?></li><?php endforeach; ?></ul><?php endif; ?>
    <?php if ($owed > 0 && in_array($r['status'], ['CONFIRMED', 'CHECKED_IN', 'CHECKED_OUT'], true)): ?><form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="do" value="pay"><input type="hidden" name="id" value="<?= e($r['id']) ?>">
      <div class="ws-three"><div><label class="form-label" for="amount">They paid me (MK)</label><input class="form-control" id="amount" name="amount" inputmode="decimal" required value="<?= (float) $owed ?>"></div><div><label class="form-label" for="how">How</label><select class="form-control" id="how" name="how"><?php foreach (STAY_PAID_BY as $h): ?><option><?= $h ?></option><?php endforeach; ?></select></div></div><button class="btn btn-secondary">Save payment</button></form><?php endif; ?></section>
  <section><h2>Guest</h2>
    <p><?php if ($tel !== ''): ?><a href="tel:<?= e($tel) ?>"><?= e($r['guest_phone']) ?></a> <?php if (strlen($wa) >= 11): ?>or <a href="https://wa.me/<?= e(ltrim($wa, '+')) ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif; ?><br><?php endif; ?><?php if ($r['guest_email']): ?><a href="mailto:<?= e($r['guest_email']) ?>"><?= e($r['guest_email']) ?></a><?php endif; ?><?= $tel === '' && !$r['guest_email'] ? 'No phone or email saved.' : '' ?></p>
    <?php if (trim((string) $r['guest_notes']) !== ''): ?><blockquote class="ws-quote"><?= nl2br(e($r['guest_notes'])) ?></blockquote><?php endif; ?>
    <?php if ($r['guest_email'] || ($r['customer_id'] && $r['customer_id'] !== $vendorId)): ?><form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="do" value="message"><input type="hidden" name="id" value="<?= e($r['id']) ?>"><label class="form-label" for="words">Send them a message</label><textarea class="form-control" id="words" name="words" rows="2" maxlength="1000" required placeholder="We have your room ready from 2 o’clock."></textarea><button class="btn btn-secondary">Send</button></form><?php endif; ?>
    <form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="do" value="note"><input type="hidden" name="id" value="<?= e($r['id']) ?>"><label class="form-label" for="note">Your own note. The guest never sees it</label><textarea class="form-control" id="note" name="note" rows="2" maxlength="2000"><?= e((string) $r['vendor_notes']) ?></textarea><button class="btn btn-secondary">Save note</button></form></section>
</div>
<?php if ($open): ?>
<details class="st-more"<?= $error !== '' ? ' open' : '' ?>><summary>Change the days or the guest’s details</summary>
  <form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="do" value="change"><input type="hidden" name="id" value="<?= e($r['id']) ?>">
    <div class="ws-three"><div><label class="form-label" for="c-in">Arriving</label><input class="form-control" type="date" id="c-in" name="check_in" value="<?= $old('check_in', $r['check_in_date']) ?>" required<?= $r['status'] === 'CHECKED_IN' ? ' readonly' : '' ?>></div><div><label class="form-label" for="c-out">Leaving</label><input class="form-control" type="date" id="c-out" name="check_out" value="<?= $old('check_out', $r['check_out_date']) ?>" required></div><div><label class="form-label" for="c-n">People</label><input class="form-control" type="number" id="c-n" name="adults" min="1" max="200" value="<?= $old('adults', $r['adults']) ?>" required></div></div>
    <div class="ws-three"><div><label class="form-label" for="c-name">Name</label><input class="form-control" id="c-name" name="guest_name" maxlength="120" value="<?= $old('guest_name', $r['guest_name']) ?>" required></div><div><label class="form-label" for="c-ph">Phone</label><input class="form-control" id="c-ph" name="guest_phone" type="tel" maxlength="60" value="<?= $old('guest_phone', $r['guest_phone']) ?>"></div><div><label class="form-label" for="c-em">Email</label><input class="form-control" id="c-em" name="guest_email" type="email" value="<?= $old('guest_email', $r['guest_email']) ?>"></div></div>
    <button class="btn btn-secondary">Save changes</button></form></details>
<?php if ($r['status'] === 'CHECKED_IN' && (int) $r['quantity'] === 1 && $ready): ?><details class="st-more"><summary>Move them to another room</summary><form method="post" class="st-in"><?= $csrf ?><input type="hidden" name="do" value="swap"><input type="hidden" name="id" value="<?= e($r['id']) ?>"><label class="sr-only" for="door2">New room</label><select class="form-control" id="door2" name="door"><?php foreach ($ready as $u): ?><option value="<?= e($u['id']) ?>"><?= e($u['unit_code']) ?></option><?php endforeach; ?></select><button class="btn btn-secondary">Move</button></form></details><?php endif; ?>
<?php if ($r['status'] === 'CONFIRMED'): ?><details class="st-more"><summary>Cancel this booking</summary><p><?= $r['online'] && (float) $r['amount_paid'] > 0 ? 'The guest gets all their money back, and the room goes on sale again.' : 'The room goes on sale again for those nights.' ?></p><?= $press('cancel', $r['id'], 'Cancel the booking', 'btn btn-secondary', 'Cancel ' . $r['guest_name'] . '’s booking? This cannot be undone.') ?></details><?php endif; ?>
<?php endif; ?><p class="st-ref">Booking <?= e($r['reservation_code']) ?><?= $r['online'] ? ', booked on Uthenga' : ', added by you' ?> on <?= e(uthenga_local_time((string) $r['created_at'], 'j F Y')) ?>.</p><?php endif; ?>

<?php elseif ($go === 'guests'): $find = $text('q'); $rows = stay_guests($places, $find); ?>
<form class="ws-filter" method="get"><input type="hidden" name="go" value="guests"><label class="sr-only" for="gq">Find a guest</label><input class="form-control" id="gq" type="search" name="q" value="<?= e($find) ?>" placeholder="Name, phone or email"><button class="btn btn-secondary">Find</button></form>
<?php if (!$rows): ?><p class="cx-none"><?= $find !== '' ? 'No guest matches that.' : 'Everyone who stays with you will be listed here, whether they book online, ring or walk in.' ?></p><?php else: ?>
<div class="ws-scroll"><table class="ws-table"><thead><tr><th>Name</th><th>Phone and email</th><th class="num">Stays</th><th class="num">Nights</th><th class="num">Paid</th><th>Last stay</th></tr></thead><tbody><?php foreach ($rows as $r): ?><tr><td><a href="<?= e($url('bookings', ['q' => $r['phone'] ?: ($r['email'] ?: $r['name'])])) ?>"><?= e($r['name']) ?></a></td><td><?php if ($r['phone']): ?><a href="tel:<?= e(preg_replace('/[^+\d]/', '', $r['phone'])) ?>"><?= e($r['phone']) ?></a><?php endif; ?><?php if ($r['email']): ?><small><a href="mailto:<?= e($r['email']) ?>"><?= e($r['email']) ?></a></small><?php endif; ?></td><td class="num"><?= (int) $r['stays'] ?></td><td class="num"><?= (int) $r['nights'] ?></td><td class="num"><?= formatMWK((float) $r['paid']) ?></td><td><?= date('j M Y', strtotime($r['last'])) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>

<?php elseif ($go === 'new'): $pick('new'); $rooms = stay_rooms((string) $place['id']); $walk = $text('now') === '1'; ?>
<?php if (!$rooms): ?><p class="cx-none">Add a room with a price first.</p><p><a class="btn btn-primary" href="<?= e($url('room', ['at' => $place['id']])) ?>">Add a room</a></p><?php else: ?>
<p>For guests who ring you or walk in. The room comes off the website for those nights, so nobody else can book it.</p>
<form method="post" class="ws-form st-form" data-quote="<?= e($self) ?>"><?= $csrf ?><input type="hidden" name="do" value="book">
  <div class="ws-three"><div><label class="form-label" for="b-in">Arriving</label><input class="form-control" type="date" id="b-in" name="check_in" min="<?= $today ?>" value="<?= $old('check_in', $text('from') ?: $today) ?>" required></div><div><label class="form-label" for="b-out">Leaving</label><input class="form-control" type="date" id="b-out" name="check_out" min="<?= date('Y-m-d', strtotime($today . ' +1 day')) ?>" value="<?= $old('check_out', date('Y-m-d', strtotime(($text('from') ?: $today) . ' +1 day'))) ?>" required></div><div><label class="form-label" for="b-p">People</label><input class="form-control" type="number" id="b-p" name="adults" min="1" max="200" value="<?= $old('adults', 1) ?>" required></div></div>
  <div class="ws-three"><div class="st-wide"><label class="form-label" for="b-room">Room</label><select class="form-control" id="b-room" name="room" required><?php foreach ($rooms as $r): ?><option value="<?= (int) $r['id'] ?>" data-by="<?= $r['sold_by'] ?>"<?= $old('room', $text('room')) === (string) $r['id'] ? ' selected' : '' ?>><?= e($r['room_name']) ?>, <?= $r['sold_by'] === 'bed' ? 'a bed' : 'sleeps ' . (int) $r['max_occupancy'] ?>, <?= e(strip_tags(formatMWK((float) $r['price']))) ?></option><?php endforeach; ?></select></div><div><label class="form-label" for="b-q" data-many>How many rooms</label><input class="form-control" type="number" id="b-q" name="quantity" min="1" max="100" value="<?= $old('quantity', 1) ?>" required></div></div>
  <p class="st-price" data-price role="status"></p>
  <div class="ws-three"><div><label class="form-label" for="b-name">Guest’s name</label><input class="form-control" id="b-name" name="guest_name" maxlength="120" value="<?= $old('guest_name') ?>" required autocomplete="off"></div><div><label class="form-label" for="b-ph">Phone</label><input class="form-control" id="b-ph" name="guest_phone" type="tel" maxlength="60" value="<?= $old('guest_phone') ?>" autocomplete="off"></div><div><label class="form-label" for="b-em">Email, if they have one</label><input class="form-control" id="b-em" name="guest_email" type="email" value="<?= $old('guest_email') ?>" autocomplete="off"></div></div>
  <div class="ws-three"><div><label class="form-label" for="b-paid">Paid you now (MK), if anything</label><input class="form-control" id="b-paid" name="paid" inputmode="decimal" value="<?= $old('paid') ?>"></div><div><label class="form-label" for="b-how">How</label><select class="form-control" id="b-how" name="how"><?php foreach (STAY_PAID_BY as $h): ?><option<?= $old('how') === $h ? ' selected' : '' ?>><?= $h ?></option><?php endforeach; ?></select></div></div>
  <label class="ut-check" data-here-now><input type="checkbox" name="here" value="1"<?= $walk || !empty($_POST['here']) ? ' checked' : '' ?>> They are here now, so check them in</label>
  <button class="btn btn-primary btn-lg">Save the booking</button>
</form><?php endif; ?>

<?php elseif ($go === 'calendar'): $pick('calendar'); $rooms = stay_rooms((string) $place['id']);
    $from = preg_match('/^\d{4}-\d\d-\d\d$/', $text('from')) && strtotime($text('from')) ? max($today, $text('from')) : $today; $days = 14; $grid = stay_nights((string) $place['id'], $from, $days);
    $step = static fn(int $n): string => $url('calendar', ['at' => $place['id'], 'from' => date('Y-m-d', strtotime("$from $n days"))]); ?>
<?php if (!$rooms): ?><p class="cx-none">Add a room first, and its nights show here.</p><p><a class="btn btn-primary" href="<?= e($url('room', ['at' => $place['id']])) ?>">Add a room</a></p><?php else: ?>
<div class="st-bar"><p>Press a night to change it. Press a second one to choose every night between them.</p><div><?php if ($from > $today): ?><a class="btn btn-secondary btn-sm" href="<?= e($step(-14)) ?>">Earlier</a><?php endif; ?><a class="btn btn-secondary btn-sm" href="<?= e($step(14)) ?>">Later</a><form method="get"><input type="hidden" name="go" value="calendar"><input type="hidden" name="at" value="<?= e($place['id']) ?>"><label class="sr-only" for="jump">Go to a date</label><input class="form-control" type="date" id="jump" name="from" min="<?= $today ?>" value="<?= $from ?>" data-go></form></div></div>
<div class="ws-scroll"><table class="fd-grid st-cal" data-cal><thead><tr><th>Room</th><?php for ($i = 0; $i < $days; $i++): $d = strtotime("$from +$i days"); ?><th<?= date('N', $d) >= 6 ? ' class="is-weekend"' : '' ?>><?= date('D', $d) ?><b><?= date('j', $d) ?></b><?= $i === 0 || date('j', $d) === '1' ? date('M', $d) : '' ?></th><?php endfor; ?></tr></thead><tbody>
<?php foreach ($rooms as $r): ?><tr><th><?= e($r['room_name']) ?><small><?= formatMWK((float) $r['price']) ?><?= $r['sold_by'] === 'bed' ? ' a bed' : '' ?></small></th><?php foreach ($grid[$r['id']] as $d => $n): $level = $n['closed'] ? 'shut' : ($n['free'] === 0 ? 'full' : ($n['free'] / max(1, $n['total']) < .34 ? 'low' : 'ok')); ?>
  <td class="is-<?= $level ?>"><button type="button" data-room="<?= (int) $r['id'] ?>" data-day="<?= $d ?>" data-cost="<?= (float) $n['price'] ?>" aria-label="<?= e($r['room_name'] . ', ' . date('l j F', strtotime($d)) . ': ' . ($n['closed'] ? 'not for sale' : ($n['free'] === 0 ? 'full' : $n['free'] . ' free')) . ', MK ' . number_format($n['price'])) ?>"><b><?= $n['closed'] ? 'Shut' : ($n['free'] === 0 ? 'Full' : $n['free']) ?></b><small<?= $n['own'] ? ' class="is-own"' : '' ?>><?= $n['price'] >= 1000 ? rtrim(rtrim(number_format($n['price'] / 1000, 1), '0'), '.') . 'k' : number_format($n['price']) ?></small></button></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
<p class="st-key"><span class="is-ok">Free</span><span class="is-low">Few left</span><span class="is-full">Full</span><span class="is-shut">Not for sale</span><span>Under it is the price in thousands of kwacha. A special price is in red.</span></p>
<section class="st-panel" id="change"><h2>Change some nights</h2>
  <form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="do" value="nights">
    <div class="ws-three"><div><label class="form-label" for="n-room">Room</label><select class="form-control" id="n-room" name="room"><?php if (count($rooms) > 1): ?><option value="all">Every room</option><?php endif; ?><?php foreach ($rooms as $r): ?><option value="<?= (int) $r['id'] ?>"<?= $old('room', $rooms[0]['id']) === (string) $r['id'] ? ' selected' : '' ?>><?= e($r['room_name']) ?></option><?php endforeach; ?></select></div><div><label class="form-label" for="n-from">First night</label><input class="form-control" type="date" id="n-from" name="from" min="<?= $today ?>" value="<?= $old('from', $from) ?>" required></div><div><label class="form-label" for="n-to">Last night</label><input class="form-control" type="date" id="n-to" name="to" min="<?= $today ?>" value="<?= $old('to', $from) ?>" required></div></div>
    <div class="st-what" role="radiogroup" aria-label="What to do"><?php foreach (['price' => 'Set a special price', 'normal' => 'Back to the normal price', 'stop' => 'Stop selling', 'sell' => 'Sell again'] as $k => $w): ?><label><input type="radio" name="what" value="<?= $k ?>"<?= $old('what', 'price') === $k ? ' checked' : '' ?>> <?= $w ?></label><?php endforeach; ?></div>
    <div data-cost-row><label class="form-label" for="n-price">Price for one night (MK)</label><input class="form-control" id="n-price" name="price" inputmode="decimal" value="<?= $old('price') ?>"></div>
    <button class="btn btn-primary">Save</button></form></section><?php endif; ?>

<?php elseif ($go === 'board'): $pick('board'); $doors = stay_doors((string) $place['id']); $tally = array_count_values(array_column($doors, 'state'));
    $words = ['ready' => 'Free and clean', 'guest' => 'Guest inside', 'dirty' => 'Needs cleaning', 'shut' => 'Closed']; $byKind = []; foreach ($doors as $u) $byKind[$u['room_name']][] = $u; ?>
<?php if (!$doors): ?><p class="cx-none">Add a room first. If you say you have 6 of them, 6 show here.</p><p><a class="btn btn-primary" href="<?= e($url('room', ['at' => $place['id']])) ?>">Add a room</a></p><?php else: ?>
<p class="st-tally"><?php foreach ($words as $k => $w): ?><span class="is-<?= $k ?>"><b><?= $tally[$k] ?? 0 ?></b> <?= ['ready' => 'free and clean', 'guest' => 'with a guest', 'dirty' => 'to clean', 'shut' => 'closed'][$k] ?></span><?php endforeach; ?></p>
<?php foreach ($byKind as $kind => $list): ?><h2><?= e($kind) ?></h2><ul class="st-board<?= $list[0]['sold_by'] === 'bed' ? ' st-board--beds' : '' ?>"><?php foreach ($list as $u): ?>
  <li class="is-<?= $u['state'] ?>"><div><strong><?= e($u['unit_code']) ?></strong><p><?= $u['state'] === 'guest' ? e($u['guest_name']) . ', until ' . $short($u['check_out_date']) : ($u['state'] === 'shut' ? 'Closed' . ($u['end_date'] ? ' until ' . $short(date('Y-m-d', strtotime($u['end_date'] . ' +1 day'))) : '') . ($u['why'] ? '. ' . e($u['why']) : '') : $words[$u['state']]) ?><?= $u['state'] !== 'shut' && $u['block_id'] ? '. Closes ' . $short($u['start_date']) : '' ?></p></div>
    <?php if ($u['state'] === 'dirty') echo $press('clean', $u['id'], 'It is clean', 'btn btn-primary btn-sm'); elseif ($u['state'] === 'shut') echo $press('open', $u['id'], 'Open it again'); elseif ($u['state'] === 'guest') echo '<a class="btn btn-secondary btn-sm" href="' . e($url('booking', ['id' => $u['stay_id']])) . '">See the guest</a>'; ?>
    <details><summary>More</summary>
      <?php if ($u['state'] === 'ready') echo $press('dirty', $u['id'], 'It needs cleaning'); ?><?php if ($u['state'] !== 'shut' && $u['block_id']) echo $press('open', $u['id'], 'Do not close it after all'); ?>
      <?php if (!$u['block_id'] && $u['state'] !== 'shut'): ?><form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="do" value="shut"><input type="hidden" name="id" value="<?= e($u['id']) ?>"><strong>Close it for repairs</strong><label>First night<input class="form-control" type="date" name="from" min="<?= $today ?>" value="<?= $u['check_out_date'] ?: $today ?>" required></label><label>Last night<input class="form-control" type="date" name="to" min="<?= $today ?>" value="<?= $u['check_out_date'] ?: $today ?>" required></label><label>Why<input class="form-control" name="why" maxlength="200" placeholder="Broken shower"></label><button class="btn btn-secondary btn-sm">Close this room</button></form><?php endif; ?>
      <form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="do" value="rename"><input type="hidden" name="id" value="<?= e($u['id']) ?>"><label>Name or number<input class="form-control" name="name" maxlength="60" value="<?= e($u['unit_code']) ?>" required></label><button class="btn btn-secondary btn-sm">Rename</button></form></details></li><?php endforeach; ?></ul><?php endforeach; endif; ?>

<?php elseif ($go === 'rooms'): $pick('rooms'); $rooms = stay_rooms((string) $place['id'], true); ?>
<?php if (!$rooms): ?><p class="cx-none">You have no rooms yet. Add each kind once, such as Double room or Girls dorm, and say how many you have.</p><p><a class="btn btn-primary" href="<?= e($url('room', ['at' => $place['id']])) ?>">Add your first room</a></p>
<?php else: ?><p class="st-tally"><span><b><?= e(stay_size(array_filter($rooms, static fn(array $r): bool => (bool) $r['is_active'])) ?: 'Nothing on sale') ?></b></span></p><ul class="st-rooms"><?php foreach ($rooms as $r): $pics = json_decode((string) $r['room_images'], true) ?: []; $has = array_filter(json_decode((string) $r['amenities'], true) ?: [], 'is_string'); ?>
  <li class="<?= $r['is_active'] ? '' : 'is-off' ?>"><img src="<?= e((string) ($pics[0] ?? $place['image'])) ?>" alt="" loading="lazy">
    <div><h2><?= e($r['room_name']) ?></h2><p class="st-cost"><?= formatMWK((float) $r['price']) ?> <?= $r['sold_by'] === 'bed' ? 'a bed, each night' : 'a night' ?></p><p><?= e(stay_about_room($r)) ?></p><?php if ($has): ?><p><?= e(implode(', ', $has)) ?></p><?php endif; ?><?php if (!$pics): ?><p class="st-hint">No photo of its own yet. Rooms with a photo are booked more.</p><?php endif; ?><?php if (!$r['is_active']): ?><p class="st-hint">Not on sale.</p><?php endif; ?></div>
    <div class="st-do"><a class="btn btn-secondary btn-sm" href="<?= e($url('room', ['at' => $place['id'], 'room' => $r['id']])) ?>">Change</a><?= $press('room_show', (string) $r['id'], $r['is_active'] ? 'Stop selling' : 'Sell again', 'ut-link', '', ['show' => $r['is_active'] ? 0 : 1]) ?></div></li><?php endforeach; ?></ul>
<p>For one weekend or a holiday, set a <a href="<?= e($url('calendar', ['at' => $place['id']])) ?>">special price for those nights</a> instead of changing the room.</p><?php endif; ?>

<?php elseif ($go === 'room'): $has = array_values(array_filter(json_decode((string) ($room['amenities'] ?? '[]'), true) ?: [], 'is_string')); $pics = array_values(array_filter(json_decode((string) ($room['room_images'] ?? '[]'), true) ?: [], 'is_string')); $extra = array_diff($has, STAY_ROOM_HAS);
    $price = $room ? (stay_rooms((string) $place['id'], true)[array_search($room['id'], array_column(stay_rooms((string) $place['id'], true), 'id'))]['price'] ?? $room['price_per_night']) : ''; ?>
<p><a href="<?= e($url('rooms', ['at' => $place['id']])) ?>">All rooms at <?= e($place['name']) ?></a></p>
<form method="post" enctype="multipart/form-data" class="ws-form st-form"><?= $csrf ?><input type="hidden" name="do" value="room"><input type="hidden" name="room" value="<?= (int) ($room['id'] ?? 0) ?>">
  <label class="form-label" for="r-name">What do you call it?</label><input class="form-control" id="r-name" name="name" maxlength="80" required placeholder="Double room, or Girls dorm" value="<?= $old('name', $room['room_name'] ?? '') ?>">
  <div class="st-what st-by" role="radiogroup" aria-label="How do you sell it?"><?php foreach (['room' => 'A private room', 'bed' => 'Beds in a dorm'] as $k => $w): ?><label><input type="radio" name="by" value="<?= $k ?>"<?= $old('by', $room['sold_by'] ?? ($place['property_type'] === 'HOSTEL' ? 'bed' : 'room')) === $k ? ' checked' : '' ?>> <?= $w ?></label><?php endforeach; ?></div>
  <div class="ws-three"><div><label class="form-label" for="r-price" data-by="room">Price for one night (MK)</label><label class="form-label" for="r-price" data-by="bed">Price for one bed, one night (MK)</label><input class="form-control" id="r-price" name="price" inputmode="decimal" required value="<?= $old('price', $price !== '' ? (float) $price : '') ?>"></div>
    <div data-by="room"><label class="form-label" for="r-total">How many of these rooms?</label><input class="form-control" id="r-total" name="total" type="number" min="1" max="500" required value="<?= $old('total', $room && $room['sold_by'] === 'room' ? $room['total_rooms'] : '') ?>"></div><div data-by="room"><label class="form-label" for="r-sleeps">People in one room</label><input class="form-control" id="r-sleeps" name="sleeps" type="number" min="1" max="50" required value="<?= $old('sleeps', $room && $room['sold_by'] === 'room' ? $room['max_occupancy'] : 2) ?>"></div>
    <div data-by="bed"><label class="form-label" for="r-dorms">How many of these dorms?</label><input class="form-control" id="r-dorms" name="dorms" type="number" min="1" max="100" required value="<?= $old('dorms', $room['dorms'] ?? 1) ?>"></div><div data-by="bed"><label class="form-label" for="r-beds">Beds in each dorm</label><input class="form-control" id="r-beds" name="beds" type="number" min="2" max="100" required value="<?= $old('beds', $room['beds_each'] ?? '') ?>"></div></div>
  <div data-by="bed"><p class="st-price" data-beds role="status"></p><div class="st-what" role="radiogroup" aria-label="Who sleeps there?"><?php foreach (['any' => 'Anyone', 'women' => 'Women only', 'men' => 'Men only'] as $k => $w): ?><label><input type="radio" name="who" value="<?= $k ?>"<?= $old('who', $room['sleeps_who'] ?? 'any') === $k ? ' checked' : '' ?>> <?= $w ?></label><?php endforeach; ?></div></div>
  <label class="form-label" for="r-nums">Their numbers or names, if they have them</label><input class="form-control" id="r-nums" name="numbers" maxlength="2000" placeholder="101, 102, 103" value="<?= $old('numbers', $room ? stay_numbers($room) : '') ?>"><small>Put commas between. Leave it empty and we number them for you.</small>
  <fieldset class="st-has"><legend>What is in it?</legend><div><?php foreach (STAY_ROOM_HAS as $h): ?><label><input type="checkbox" name="has[]" value="<?= e($h) ?>"<?= $ticked('has', $h, $has) ?>> <?= e($h) ?></label><?php endforeach; ?></div></fieldset>
  <label class="form-label" for="r-more">Anything else, with commas between</label><input class="form-control" id="r-more" name="more" maxlength="300" placeholder="Two single beds, garden door" value="<?= $old('more', implode(', ', $extra)) ?>">
  <label class="form-label" for="r-about">Say a little about it, if you like</label><textarea class="form-control" id="r-about" name="about" rows="2" maxlength="600"><?= $old('about', $room['description'] ?? '') ?></textarea>
  <?php if (!$room): ?><label class="form-label" for="r-pics">Photos of the room</label><input class="form-control" id="r-pics" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple data-shrink><?php endif; ?>
  <button class="btn btn-primary btn-lg"><?= $room ? 'Save' : 'Add this room' ?></button>
</form>
<?php if ($room): ?><section class="st-panel"><h2>Photos of this room</h2><?php $photosBox($pics, (int) $room['id']); ?></section><?php endif; ?>

<?php elseif ($go === 'place'): if (!$adding) $pick('place'); $meta = $place ? (json_decode((string) $place['meta'], true) ?: []) : [];
    $rules = $place ? (json_decode((string) ($place['guest_policy'] ?? ''), true) ?: []) : ['children_allowed' => true]; $free = $place ? (int) (dbQueryOne('SELECT free_cancel_hours FROM tie_accommodation_cancellation_policies WHERE property_id = ? AND is_active = 1 ORDER BY created_at LIMIT 1', [$place['id']])['free_cancel_hours'] ?? 24) : 24;
    $listed = array_values(array_filter((array) ($meta['amenities'] ?? []), 'is_string')); $same = static fn(string $w): string => preg_replace('/[^a-z]/', '', strtolower($w));
    $known = []; $extra = []; foreach ($listed as $w) { $k = null; foreach (STAY_HAS as $code => $label) if ($same($label) === $same($w) || $same($code) === $same($w)) $k = $code; $k ? $known[] = $k : $extra[] = $w; }
    $own = (string) (dbQueryOne('SELECT CONCAT(gps_lat, ", ", gps_lng) AS s FROM vendor_profiles WHERE vendor_id = ?', [$vendorId])['s'] ?? '');
    $spot = $place ? ($place['latitude'] !== null ? $place['latitude'] . ', ' . $place['longitude'] : '') : ($places ? '' : $own); $posted = $_SERVER['REQUEST_METHOD'] === 'POST'; ?>
<?php if ($place): ?>
<div class="st-now"><div><span class="tag tag-<?= $place['is_active'] ? 'upcoming' : 'closed' ?>"><?= $place['is_active'] ? 'On the website' : ($place['kinds'] ? 'Hidden' : 'Not on the website yet') ?></span><p class="st-days"><?= e($place['name']) ?></p><p><?= e((string) $place['location']) ?></p></div>
  <div class="st-do"><?php if ($place['is_active']): ?><a class="btn btn-secondary" href="<?= BASE_URL ?>event-details.php?type=property&amp;id=<?= rawurlencode((string) $place['listing_id']) ?>">See your page</a><?= $press('show', '', 'Hide from the website', 'ut-link', 'Hide ' . $place['name'] . '? Nobody new can book it until you show it again.', ['show' => 0]) ?><?php elseif ($place['kinds']): ?><?= $press('show', '', 'Show on the website', 'btn btn-primary', '', ['show' => 1]) ?><?php else: ?><a class="btn btn-primary" href="<?= e($url('room', ['at' => $place['id']])) ?>">Add your first room</a><?php endif; ?></div></div>
<section><h2>Photos</h2><?php $photosBox(stay_photos($place), 0); ?></section>
<?php else: ?><h2><?= $places ? 'Add another place' : 'Add your place' ?></h2><p>Fill this in once. Then you add your rooms, and people can book.</p><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="ws-form st-form"><?= $csrf ?><input type="hidden" name="do" value="place">
  <?php if ($place): ?><h2>What customers read</h2><?php endif; ?>
  <div class="ws-three"><div class="st-wide"><label class="form-label" for="p-name">Name of the place</label><input class="form-control" id="p-name" name="name" maxlength="120" required value="<?= $old('name', $place['name'] ?? ($places ? '' : uthenga_vendor_business_name($vendorId))) ?>"></div><div><label class="form-label" for="p-kind">Kind of place</label><select class="form-control" id="p-kind" name="kind"><?php foreach (STAY_KINDS as $k => $w): ?><option value="<?= $k ?>"<?= $old('kind', $place['property_type'] ?? 'LODGE') === $k ? ' selected' : '' ?>><?= e($w) ?></option><?php endforeach; ?></select></div></div>
  <div class="ws-three"><div><label class="form-label" for="city">Town or district</label><input class="form-control" id="city" name="city" maxlength="100" required list="towns" value="<?= $old('city', $place['city'] ?? '') ?>"><datalist id="towns"><?php require_once __DIR__ . '/../includes/malawi_locations.php'; foreach (uthenga_malawi_districts() as $d): ?><option value="<?= e($d['district']) ?>"><?php endforeach; ?></datalist></div><div class="st-wide"><label class="form-label" for="p-area">Area or street</label><input class="form-control" id="p-area" name="area" maxlength="180" placeholder="Cape Maclear, near the jetty" value="<?= $old('area', $place && $place['address'] !== $place['city'] ? $place['address'] : '') ?>"></div></div>
  <label class="form-label" for="p-about">About the place</label><textarea class="form-control" id="p-about" name="about" rows="4" maxlength="4000" required placeholder="A quiet lodge on the beach, ten minutes from town. We cook fresh chambo every evening."><?= $old('about', $place['description'] ?? '') ?></textarea>
  <?php if (!$place): ?><label class="form-label" for="p-pics">Photos. The first one is shown large</label><input class="form-control" id="p-pics" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required data-shrink><?php endif; ?>
  <fieldset class="st-has"><legend>What you have</legend><div><?php foreach (STAY_HAS as $k => $w): ?><label><input type="checkbox" name="has[]" value="<?= $k ?>"<?= $ticked('has', $k, $known) ?>> <?= e($w) ?></label><?php endforeach; ?></div></fieldset>
  <label class="form-label" for="p-more">Anything else, with commas between</label><input class="form-control" id="p-more" name="more" maxlength="400" placeholder="Boat trips, campfire, horse riding" value="<?= $old('more', implode(', ', $extra)) ?>">
  <h2>When people come</h2>
  <div class="ws-three"><div><label class="form-label" for="p-arr">Rooms are ready from</label><input class="form-control" type="time" id="p-arr" name="arrive" value="<?= $old('arrive', substr((string) ($place['check_in_time'] ?? '14:00'), 0, 5)) ?>" required></div><div><label class="form-label" for="p-lea">Guests leave by</label><input class="form-control" type="time" id="p-lea" name="leave" value="<?= $old('leave', substr((string) ($place['check_out_time'] ?? '10:00'), 0, 5)) ?>" required></div><div><label class="form-label" for="p-free">Cancel for free until</label><select class="form-control" id="p-free" name="free_cancel"><?php foreach ([0 => 'The day they arrive', 24 => '1 day before', 48 => '2 days before', 72 => '3 days before', 168 => '7 days before'] + (in_array($free, [0, 24, 48, 72, 168], true) ? [] : [24 => '1 day before']) as $h => $w): ?><option value="<?= $h ?>"<?= $old('free_cancel', $free) === (string) $h ? ' selected' : '' ?>><?= $w ?></option><?php endforeach; ?></select></div></div>
  <fieldset class="st-has"><legend>What is allowed</legend><div><?php foreach (['children' => 'Children', 'pets' => 'Pets', 'smoking' => 'Smoking inside', 'events' => 'Parties'] as $k => $w): ?><label><input type="checkbox" name="<?= $k ?>" value="1"<?= ($posted ? !empty($_POST[$k]) : !empty($rules[$k . '_allowed'])) ? ' checked' : '' ?>> <?= $w ?></label><?php endforeach; ?></div></fieldset>
  <label class="form-label" for="p-ph">Phone at the place</label><input class="form-control" id="p-ph" name="phone" type="tel" maxlength="60" value="<?= $old('phone', $place['phone'] ?? '') ?>">
  <h2>Where it is</h2>
  <?php require_once __DIR__ . '/../includes/papers.php'; ut_spot_field(html_entity_decode($old('spot', $spot), ENT_QUOTES), !$place); ?>
  <button class="btn btn-primary btn-lg"><?= $place ? 'Save' : 'Save and add a room' ?></button>
</form>
<?php if ($place): ?><p class="st-ref"><a href="<?= e($url('place', ['add' => 1])) ?>">Add another place</a> <a href="<?= BASE_URL ?>vendor/accommodation-control-center.php">Tools for large hotels: staff, offers, seasons and reports</a></p><?php endif; ?>
<?php endif;
renderDashboardChromeEnd();
