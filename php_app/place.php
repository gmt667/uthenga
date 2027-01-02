<?php
/** One place in Malawi: a photo, something to read, how to get there, what can be booked and what visitors say. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/public_components.php';
require_once __DIR__ . '/includes/tourism_places.php';
require_once __DIR__ . '/includes/malawi_outline.php';
require_once __DIR__ . '/includes/amai_map.php';
require_once __DIR__ . '/includes/share_card.php';

$id = is_string($_GET['p'] ?? null) ? $_GET['p'] : '';
$p = uthenga_place($id);
if (!$p) { http_response_code(404); require __DIR__ . '/404.php'; exit; }
$here = BASE_URL . uthenga_place_url($id);
[$lat, $lon] = $p['at'];

// What visitors say. One each: writing again changes the first one.
$canSay = uthenga_table_exists('uthenga_place_reviews');
$me = isLoggedIn() ? (string) $_SESSION['user_id'] : '';
$error = ''; $in = ['rating' => 0, 'words' => ''];
if ($canSay && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = ['rating' => (int) ($_POST['rating'] ?? 0), 'words' => trim(is_string($_POST['words'] ?? null) ? $_POST['words'] : '')];
    if ($me === '') redirect(BASE_URL . 'login.php?redirect=' . rawurlencode(uthenga_place_url($id)));
    if (!validateCsrf()) $error = 'This page has been open a while. Please send it again.';
    elseif ($in['rating'] < 1 || $in['rating'] > 5) $error = 'Say how it was first.';
    elseif (mb_strlen($in['words']) < 10) $error = 'Write a few words more, so that it helps somebody.';
    elseif (mb_strlen($in['words']) > 1500) $error = 'Please keep it under 1,500 letters.';
    elseif (preg_match('~https?://|www\.|\b[\w-]+\.(?:com|net|org|mw|co|info)\b|(?:\+?\d[\s-]?){8,}~i', $in['words'])) $error = 'Leave out links and phone numbers, please.';
    elseif (dbCount('SELECT COUNT(*) FROM uthenga_place_reviews WHERE user_id = ? AND created_at > NOW() - INTERVAL 1 DAY', [$me]) >= 15) $error = 'You have written a lot today. Come back tomorrow for the rest.';
    else {
        $name = trim((string) ($_SESSION['user_name'] ?? '')) ?: 'A visitor';
        dbExecute('INSERT INTO uthenga_place_reviews (place, user_id, user_name, rating, words) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE user_name = VALUES(user_name), rating = VALUES(rating), words = VALUES(words), created_at = NOW()', [$id, $me, mb_substr($name, 0, 120), $in['rating'], $in['words']]);
        uthenga_office_notice('support.view', 'Somebody wrote about ' . $p['n'], mb_strimwidth($in['words'], 0, 160, '…'), 'admin/flagged.php#places');
        $_SESSION['place_said'] = $id;
        redirect($here . '#said');
    }
}
$said = $canSay ? dbQuery('SELECT user_id, user_name, rating, words, created_at FROM uthenga_place_reviews WHERE place = ? AND is_hidden = 0 ORDER BY created_at DESC LIMIT 40', [$id]) : [];
$mine = current(array_filter($said, static fn(array $r): bool => $r['user_id'] === $me)) ?: null;
if ($mine && $error === '') $in = ['rating' => (int) $mine['rating'], 'words' => (string) $mine['words']];
$thanks = ($_SESSION['place_said'] ?? '') === $id;
if ($thanks) unset($_SESSION['place_said']);
$score = $said ? array_sum(array_column($said, 'rating')) / count($said) : 0;

$sale = uthenga_places_for_sale([$id])[$id] ?? [];

// How far by road, from the three cities and measured on our own map. Islands and places we know only roughly are left out.
$ways = [];
if (empty($p['boat']) && empty($p['rough'])) foreach (['Lilongwe' => [-13.982, 33.775], 'Blantyre' => [-15.786, 35.006], 'Mzuzu' => [-11.458, 34.015]] as $city => [$la, $lo]) {
    if (uthenga_map_metres($la, $lo, $lat, $lon) < 6000) continue;
    try { if ($way = uthenga_map_way(['lat' => $la, 'lng' => $lo], ['lat' => $lat, 'lng' => $lon])) $ways[$city] = $way; } catch (Throwable $e) { error_log('[Place] ' . $e->getMessage()); break; }
}
$near = [];
foreach (UTHENGA_PLACES as $other => $o) if ($other !== $id) $near[$other] = uthenga_map_metres($lat, $lon, ...$o['at']);
asort($near); $near = array_slice($near, 0, 4, true);
$port = !empty($p['boat']) ? uthenga_place_named($p['boat']) : null;
$stay = $sale['accommodation'] ?? null;

$share = uthenga_share_for('place', $id);
$pageTitle = $p['n'] . ', Malawi';
$pageDescription = $p['line'] . ' What to do there, when to go and how to get there.';
$activeNav = 'tourism';
$pageStyles = ['assets/css/tourism.css'];
require __DIR__ . '/includes/header.php';
[$x, $y] = uthenga_outline_xy($lat, $lon);
?>
<div class="ut-wrap pl-top">
  <p class="pl-back"><a href="<?= BASE_URL ?>tourism.php#<?= e($id) ?>">All places</a></p>
  <figure><img src="<?= e(BASE_URL . uthenga_place_photo($id)) ?>" width="1200" height="800" alt="<?= e($p['photo'][0]) ?>" fetchpriority="high"><figcaption><?= uthenga_place_credit($p) ?></figcaption></figure>
  <div>
    <h1><?= e($p['n']) ?></h1>
    <p class="pl-line"><?= e($p['line']) ?></p>
    <dl class="pl-facts">
      <div><dt>Where</dt><dd><?= e($p['d']) ?> district, <?= ['North' => 'in the north', 'Centre' => 'in the centre', 'South' => 'in the south'][$p['r']] ?></dd></div>
      <div><dt>When to go</dt><dd><?= e($p['when']) ?></dd></div>
      <div id="pl-now" hidden><dt>Right now</dt><dd></dd></div>
      <?php if ($said): ?><div><dt>Visitors say</dt><dd><a href="#said"><?= number_format($score, 1) ?> out of 5</a>, from <?= count($said) === 1 ? 'one person' : count($said) . ' people' ?></dd></div><?php endif; ?>
    </dl>
    <p class="pl-do">
      <?php if ($stay): ?><a class="btn btn-primary" href="<?= BASE_URL ?>hotels.php?q=<?= rawurlencode($stay[1]) ?>"><?= $stay[0] === 1 ? 'See the place to stay' : 'See ' . $stay[0] . ' places to stay' ?></a><?php endif; ?>
      <?php if ($s = $sale['tour'] ?? null): ?><a class="btn btn-secondary" href="<?= BASE_URL ?>tours.php?q=<?= rawurlencode($s[1]) ?>"><?= $s[0] === 1 ? 'One tour' : $s[0] . ' tours' ?></a><?php endif; ?>
      <?php if ($s = $sale['event'] ?? null): ?><a class="btn btn-secondary" href="<?= BASE_URL ?>events.php?q=<?= rawurlencode($s[1]) ?>"><?= $s[0] === 1 ? 'One event' : $s[0] . ' events' ?></a><?php endif; ?>
      <a class="btn <?= $stay ? 'btn-secondary' : 'btn-primary' ?>" href="<?= BASE_URL ?>ai/chat.php?q=<?= rawurlencode('Plan a weekend in ' . $p['n'] . ' for two people') ?>">Plan a trip here</a>
    </p>
  </div>
</div>

<div class="ut-wrap pl-body">
  <div class="pl-text">
    <?php foreach ($p['about'] as $para): ?><p><?= e($para) ?></p><?php endforeach; ?>
    <h2>What to do</h2>
    <ul><?php foreach ($p['do'] as $do): ?><li><?= e($do) ?></li><?php endforeach; ?></ul>
    <?php $know = $p['know'] ?? []; foreach ($p['k'] as $k) if (UTHENGA_PLACE_KINDS[$k][1] !== '' && !($k === 'lake' && str_contains(implode(' ', $know), 'swim')) && !($k === 'mountain' && $id === 'zomba-botanic-garden')) $know[] = UTHENGA_PLACE_KINDS[$k][1]; if ($know): ?>
    <h2>Before you go</h2>
    <ul><?php foreach ($know as $line): ?><li><?= e($line) ?></li><?php endforeach; ?></ul><?php endif; ?>
  </div>
  <div class="pl-side">
    <h2>Getting there</h2>
    <div class="pl-where">
      <a href="<?= BASE_URL ?>tourism.php#<?= e($id) ?>" aria-label="See <?= e($p['n']) ?> on the map of Malawi"><svg viewBox="10 15 345 800" aria-hidden="true"><path class="tm-land" d="<?= UTHENGA_OUTLINE['land'] ?>"/><path class="tm-lake" d="<?= UTHENGA_OUTLINE['water'] ?>"/><circle class="tm-dot" cx="<?= $x ?>" cy="<?= $y ?>" r="17"/></svg></a>
      <div>
        <?php if ($port || !empty($p['boat'])): ?><p style="margin-top:0">You go by boat from <?= $port ? '<a href="' . e(BASE_URL . uthenga_place_url($port)) . '">' . e($p['boat']) . '</a>' : e($p['boat']) ?>. Ask the day before, because the lake decides.</p><?php endif; ?>
        <?php if ($ways): ?><ul><?php foreach ($ways as $city => $way): ?><li><strong>From <?= e($city) ?></strong><span>About <?= uthenga_map_time($way['minutes']) ?>, <?= uthenga_map_km($way['km']) ?></span></li><?php endforeach; ?></ul><p class="pl-small">Driving without stops<?= in_array('mountain', $p['k'], true) && preg_match('/Mountain|Peak|Mount /', $p['n']) ? ', to the foot of the mountain' : '' ?>. Earth roads take longer in the rains.</p><?php endif; ?>
        <p><a href="<?= BASE_URL ?>bus-tickets.php?to=<?= rawurlencode($p['bus']) ?>">Buses to <?= e($p['bus']) ?></a></p>
        <p><a href="<?= e(uthenga_google_place($p['n'] . ', ' . $p['d'] . ', Malawi')) ?>" target="_blank" rel="noopener">Open in Google Maps</a></p>
      </div>
    </div>
  </div>
</div>

<section class="ut-section pl-near"><div class="ut-wrap"><div class="ut-head"><h2>Near here</h2><a href="<?= BASE_URL ?>tourism.php">All places</a></div>
  <ul><?php foreach ($near as $other => $metres): $o = UTHENGA_PLACES[$other]; ?><li><a class="tm-card" href="<?= BASE_URL . uthenga_place_url($other) ?>"><img src="<?= e(BASE_URL . uthenga_place_photo($other, true)) ?>" width="540" height="360" alt="" loading="lazy"><strong><?= e($o['n']) ?></strong></a><small><?= uthenga_map_km($metres / 1000) ?> away in a straight line</small></li><?php endforeach; ?></ul></div></section>

<?php if ($canSay): ?><section class="ut-section" id="said"><div class="ut-wrap"><div class="pl-say">
  <h2>What visitors say</h2>
  <?php if ($thanks): ?><div class="alert alert-success" role="status">Thank you. Your words are on the page.</div><?php endif; ?>
  <?php if (!$said): ?><p>Nobody has written about <?= e($p['n']) ?> yet. Have you been?</p><?php endif; ?>
  <?php foreach ($said as $r): ?><blockquote><p><?= e($r['words']) ?></p><footer><?= e($r['user_name']) ?>, <?= (int) $r['rating'] ?> out of 5, <?= uthenga_local_time((string) $r['created_at'], 'j F Y') ?></footer></blockquote><?php endforeach; ?>
  <?php if ($me === ''): ?><p style="margin-top:1.2rem"><a class="btn btn-secondary" href="<?= BASE_URL ?>login.php?redirect=<?= rawurlencode(uthenga_place_url($id) . '#said') ?>">Sign in to write yours</a></p>
  <?php else: ?><form method="post" action="<?= e($here) ?>#said">
    <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
    <fieldset><legend><?= $mine ? 'Change what you wrote' : 'How was it?' ?></legend><?php foreach ([5 => 'Excellent', 4 => 'Good', 3 => 'Fine', 2 => 'Poor', 1 => 'Bad'] as $n => $word): ?><label><input type="radio" name="rating" value="<?= $n ?>" required<?= $in['rating'] === $n ? ' checked' : '' ?>> <?= $word ?></label><?php endforeach; ?></fieldset>
    <label for="pl-words">What should others know?</label><textarea id="pl-words" class="form-control" name="words" rows="4" minlength="10" maxlength="1500" required><?= e($in['words']) ?></textarea>
    <button class="btn btn-primary"><?= $mine ? 'Save' : 'Post' ?></button>
  </form><?php endif; ?>
</div></div></section><?php endif; ?>
<script>
// The weather is a nicety: without it the page is still complete.
fetch('https://api.open-meteo.com/v1/forecast?current=temperature_2m,precipitation,cloud_cover&timezone=Africa%2FBlantyre&latitude=<?= $lat ?>&longitude=<?= $lon ?>').then(function (r) { return r.json(); }).then(function (w) { var c = w.current, box = document.getElementById('pl-now'); box.querySelector('dd').textContent = Math.round(c.temperature_2m) + '°C and ' + (c.precipitation > 0 ? 'raining' : c.cloud_cover > 70 ? 'cloudy' : c.cloud_cover > 30 ? 'partly cloudy' : 'clear'); box.hidden = false; }).catch(function () {});
</script>
<?php require __DIR__ . '/includes/footer.php';
