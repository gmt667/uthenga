<?php
/** Contact form. A message becomes a request our team sees next to all the others. */
require_once __DIR__ . '/includes/info_page.php';
$sent = $error = '';
$in = ['name' => (string) ($_SESSION['user_name'] ?? ''), 'email' => (string) ($_SESSION['user_email'] ?? ''), 'subject' => ($_GET['about'] ?? '') === 'work' ? 'Working at Uthenga' : '', 'message' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['name' => 100, 'email' => 180, 'subject' => 150, 'message' => 4000] as $k => $max) $in[$k] = mb_substr(trim(is_string($_POST[$k] ?? null) ? $_POST[$k] : ''), 0, $max);
    $lately = array_filter((array) ($_SESSION['contact_sent'] ?? []), static fn($at): bool => $at > time() - 3600);
    if (!validateCsrf()) $error = 'This page has been open a while. Please send it again.';
    elseif ($in['name'] === '' || $in['subject'] === '' || $in['message'] === '') $error = 'Fill in your name, the subject and your message.';
    elseif (!filter_var($in['email'], FILTER_VALIDATE_EMAIL)) $error = 'Check your email address, so we can answer.';
    elseif (count($lately) >= 5) $error = 'You have sent several messages this hour. Please call us, or write again later.';
    else try {
        $id = 'MSG-' . strtoupper(bin2hex(random_bytes(4)));
        dbExecute("INSERT INTO support_tickets (id, customer_id, customer_name, customer_email, subject, message, category, status) VALUES (?, ?, ?, ?, ?, ?, 'Technical', 'open')",
            [$id, $_SESSION['user_id'] ?? null, $in['name'], $in['email'], '[Contact Form] ' . $in['subject'], "From: {$in['name']} ({$in['email']})\n\n" . $in['message']]);
        $_SESSION['contact_sent'] = [...$lately, time()];
        $sent = 'Your message is with us. We will answer by email. Your reference is ' . $id . '.';
        $in['subject'] = $in['message'] = '';
    } catch (Throwable $problem) { error_log('[Contact] ' . $problem->getMessage()); $error = 'Your message was not sent. Please try again, or call us.'; }
}
$call = static fn(string $n): string => '<a href="tel:' . e(preg_replace('/\(0\)|[^+\d]/', '', $n)) . '">' . e($n) . '</a>';
uthenga_info_start('Talk to us');
?>
<div class="in-two">
  <form method="post" class="in-form">
    <?php if ($sent): ?><div class="alert alert-success" role="status"><?= e($sent) ?></div><?php elseif ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
    <div><label class="form-label" for="c-name">Your name</label><input class="form-control" id="c-name" name="name" maxlength="100" autocomplete="name" value="<?= e($in['name']) ?>" required></div>
    <div><label class="form-label" for="c-email">Email</label><input class="form-control" id="c-email" type="email" name="email" maxlength="180" autocomplete="email" value="<?= e($in['email']) ?>" required></div>
    <div><label class="form-label" for="c-subject">What is it about?</label><input class="form-control" id="c-subject" name="subject" maxlength="150" value="<?= e($in['subject']) ?>" required></div>
    <div><label class="form-label" for="c-message">Message</label><textarea class="form-control" id="c-message" name="message" rows="6" maxlength="4000" required><?= e($in['message']) ?></textarea></div>
    <button class="btn btn-primary">Send message</button>
  </form>
  <aside>
    <section><h2>Call or write</h2><ul class="in-line"><li><?= $call(SUPPORT_CONTACT['phone']) ?></li><?php if (SUPPORT_CONTACT['phone_alt'] !== ''): ?><li><?= $call(SUPPORT_CONTACT['phone_alt']) ?></li><?php endif; ?><li><a href="mailto:<?= e(SUPPORT_CONTACT['email']) ?>"><?= e(SUPPORT_CONTACT['email']) ?></a></li><?php if (SUPPORT_CONTACT['email_alt'] !== ''): ?><li><a href="mailto:<?= e(SUPPORT_CONTACT['email_alt']) ?>"><?= e(SUPPORT_CONTACT['email_alt']) ?></a></li><?php endif; ?></ul></section>
    <section><h2>Follow us</h2><p><a class="ut-fb" href="<?= e(FACEBOOK_PAGE_URL) ?>" target="_blank" rel="noopener" aria-label="Uthenga on Facebook" title="Uthenga on Facebook"><img src="<?= BASE_URL ?>assets/images/facebook.svg" alt="" width="40" height="40"></a></p></section>
    <section><h2>Find us</h2><ul class="in-line"><?php foreach (SUPPORT_CONTACT['places'] as $place): ?><li><?= e($place) ?></li><?php endforeach; ?></ul></section>
    <section><h2>About a booking?</h2><p class="in-line">The <a href="<?= BASE_URL ?>support.php">help centre</a> is quicker, because we can see your booking there.</p></section>
  </aside>
</div>
<?php uthenga_info_end();
