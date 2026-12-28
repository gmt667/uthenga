<?php
/** Ask for news by email, confirm it from the email itself, or stop it. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/newsletter.php';

$said = '';
$error = '';
$person = static fn(string $token): ?array => preg_match('/^[a-f0-9]{16,64}$/', $token) ? (dbQueryOne('SELECT * FROM newsletter_subscribers WHERE token = ?', [$token]) ?: null) : null;
$topics = static fn(mixed $asked): array => array_values(array_intersect(array_keys(NEWS_TOPICS), is_array($asked) ? $asked : explode(',', (string) $asked)));

$stopToken = is_string($_GET['unsubscribe'] ?? null) ? $_GET['unsubscribe'] : '';
$confirmToken = is_string($_GET['confirm'] ?? null) ? $_GET['confirm'] : '';
$stopping = $stopToken !== '' ? $person($stopToken) : null;
if ($stopping && $_SERVER['REQUEST_METHOD'] === 'POST') { // The secret in the address is the proof, so the mail app's own "unsubscribe" button works too.
    dbExecute("UPDATE newsletter_subscribers SET status = 'unsubscribed', unsubscribed_at = NOW() WHERE id = ?", [$stopping['id']]);
    $said = 'Done. We will not send you news again.';
} elseif ($confirmToken !== '' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($new = $person($confirmToken)) {
        dbExecute("UPDATE newsletter_subscribers SET status = 'subscribed', preferences = ?, subscribed_at = NOW(), unsubscribed_at = NULL WHERE id = ?", [json_encode($topics((string) ($_GET['topics'] ?? '')) ?: array_keys(NEWS_TOPICS)), $new['id']]);
        $said = 'Thank you. You will get our news at ' . $new['email'] . '.';
    } else $error = 'That link does not work any more. Fill in the form again and we will send you a new one.';
} elseif ($stopToken === '' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $want = $topics($_POST['topics'] ?? []);
    $tries = array_filter((array) ($_SESSION['news_asks'] ?? []), static fn($at): bool => $at > time() - 3600);
    if (!validateCsrf()) $error = 'Your session has expired. Please try again.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 180) $error = 'Enter your email address, like name@example.com.';
    elseif (!$want) $error = 'Choose at least one kind of news.';
    elseif (count($tries) >= 5) $error = 'You have asked several times. Please wait an hour and try again.';
    else {
        $_SESSION['news_asks'] = [...$tries, time()];
        $row = dbQueryOne('SELECT id, token, updated_at < NOW() - INTERVAL 5 MINUTE AS rested FROM newsletter_subscribers WHERE email = ?', [$email]);
        if (!$row) {
            // Written down as "not yet" until they press the link, so nobody can sign up someone else.
            $row = ['token' => bin2hex(random_bytes(16)), 'rested' => 1];
            dbExecute("INSERT INTO newsletter_subscribers (user_id, email, preferences, status, token) VALUES (?, ?, ?, 'unsubscribed', ?)", [isLoggedIn() ? $_SESSION['user_id'] : null, $email, json_encode($want), $row['token']]);
        } elseif ($row['rested']) dbExecute('UPDATE newsletter_subscribers SET updated_at = NOW() WHERE id = ?', [$row['id']]);
        $link = news_page_url() . '?confirm=' . $row['token'] . '&topics=' . implode(',', $want);
        if ($row['rested'] && !uthenga_mail_deliver($email, 'Do you want news from Uthenga?', '<p>Someone asked for our news to come to this address. If it was you, press this link:</p><p><a href="' . e($link) . '">Yes, send me news</a></p><p>If it was not you, do nothing and you will not hear from us.</p>', "Someone asked for our news to come to this address. If it was you, open this link:\n{$link}\n\nIf it was not you, do nothing and you will not hear from us.")) $error = 'We could not send the email. Please try again in a few minutes.';
        else $said = 'Now check your email. We sent a link to ' . $email . '. Press it and you are on the list.';
    }
}
$pageTitle = 'News by email';
$pageDescription = 'Hear about events, places to stay and lower prices in Malawi by email.';
require_once __DIR__ . '/includes/header.php';
?>
<div class="ut-wrap news-page">
  <h1><?= $stopToken !== '' ? 'Stop the emails' : 'News by email' ?></h1>
  <?php if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <?php if ($said !== ''): ?><p class="news-page__said" role="status"><?= e($said) ?></p>
  <?php elseif ($stopToken !== ''): ?>
    <?php if (!$stopping): ?><p>That link does not work. If you still get our emails, write to <a href="mailto:<?= e(SUPPORT_EMAIL) ?>"><?= e(SUPPORT_EMAIL) ?></a> and we will stop them.</p>
    <?php else: ?><p>We will stop sending news to <strong><?= e($stopping['email']) ?></strong>. You will still get your tickets and receipts.</p><form method="post"><button class="btn btn-primary btn-lg">Stop the emails</button></form><?php endif; ?>
  <?php else: ?><p>A short email when there is something worth going to. You can stop it whenever you like.</p>
  <form method="post" action="<?= BASE_URL ?>newsletter.php"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
    <label class="form-label" for="ne">Your email</label><input class="form-control" id="ne" type="email" name="email" maxlength="180" autocomplete="email" required value="<?= e((string) ($_POST['email'] ?? $_SESSION['user_email'] ?? '')) ?>">
    <fieldset><legend>What do you want to hear about?</legend><?php foreach (NEWS_TOPICS as $key => $label): ?><label><input type="checkbox" name="topics[]" value="<?= $key ?>" <?= $_SERVER['REQUEST_METHOD'] !== 'POST' || in_array($key, (array) ($_POST['topics'] ?? []), true) ? 'checked' : '' ?>> <?= $label ?></label><?php endforeach; ?></fieldset>
    <button class="btn btn-primary btn-lg">Send me news</button></form><?php endif; ?>
</div>
<?php require_once __DIR__ . '/includes/footer.php';
