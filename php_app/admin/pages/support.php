<?php
/** Questions people sent to the office, oldest first. An answer goes to them by email, and into their account if they have one. */
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/support_desk.php';
requireAdminPermission('support.view');
$pageTitle = 'Support';
$activeNav = 'admin-support';
$may = adminHasPermission('support.manage');
$error = '';
$groups = ['waiting' => ['Waiting', "LOWER(status) NOT IN ('resolved', 'closed')"], 'answered' => ['Answered', "LOWER(status) IN ('resolved', 'closed')"]];
$show = isset($groups[$_GET['show'] ?? '']) ? (string) $_GET['show'] : 'waiting';
$q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAdminPermission('support.manage');
    $id = trim((string) ($_POST['ticket_id'] ?? ''));
    try {
        if (!validateCsrf()) throw new RuntimeException('Your session has expired. Your answer is still in the box, so you can send it again.');
        if (($_POST['do'] ?? '') === 'close') {
            dbExecute("UPDATE support_tickets SET status = 'closed', closed_at = NOW() WHERE id = ?", [$id]);
            logAction('Question closed without an answer', $id);
            $said = 'Closed. Nothing was sent.';
        } else {
            $said = support_answer($id, mb_substr(trim((string) ($_POST['reply_message'] ?? '')), 0, 5000)) ? 'Your answer has been sent.' : 'Your answer is saved, but the email could not be sent. Please phone them.';
        }
        $_SESSION['admin_notice'] = $said;
        redirect(BASE_URL . 'admin/support.php?show=' . $show);
    } catch (PDOException $fault) { throw $fault;
    } catch (RuntimeException $problem) { $error = $problem->getMessage(); }
}
$notice = $_SESSION['admin_notice'] ?? ''; unset($_SESSION['admin_notice']);
$counts = array_map(static fn(array $g): int => dbCount("SELECT COUNT(*) FROM support_tickets WHERE deleted_at IS NULL AND {$g[1]}"), $groups);
$find = '%' . addcslashes($q, '%_\\') . '%';
$rows = $q !== ''
    ? dbQuery('SELECT * FROM support_tickets WHERE deleted_at IS NULL AND (customer_name LIKE ? OR customer_email LIKE ? OR subject LIKE ? OR message LIKE ? OR id LIKE ?) ORDER BY created_at DESC LIMIT 60', array_fill(0, 5, $find))
    : dbQuery("SELECT * FROM support_tickets WHERE deleted_at IS NULL AND {$groups[$show][1]} ORDER BY " . ($show === 'waiting' ? "priority = 'high' DESC, created_at ASC" : 'closed_at DESC') . ' LIMIT 60');
$people = $phones = $said = [];
if ($rows) {
    $marks = implode(',', array_fill(0, count($rows), '?'));
    foreach (dbQuery("SELECT ticket_id, sender, message, created_at FROM ticket_responses WHERE ticket_id IN ({$marks}) ORDER BY id", array_column($rows, 'id')) as $r) $said[$r['ticket_id']][] = $r;
    if ($ids = array_values(array_unique(array_filter(array_column($rows, 'customer_id'))))) foreach (dbQuery('SELECT id, phone, role FROM users WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $u) $people[$u['id']] = $u;
}
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
require_once __DIR__ . '/../includes/admin_header.php';
?>
<div class="page-header"><div><h1 class="page-title">Support</h1><p class="text-muted">Your answer goes to the person by email, and into their account if they have one.</p></div></div>
<?php if ($notice !== ''): ?><div class="alert alert-success" role="status"><?= e($notice) ?></div><?php endif; if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<div class="shop-bar"><p class="shop-show"><?php foreach ($groups as $key => [$label]): ?><a href="?show=<?= $key ?>" <?= $q === '' && $show === $key ? 'aria-current="true"' : '' ?>><?= $label ?> <b><?= number_format($counts[$key]) ?></b></a><?php endforeach; ?></p>
  <form method="get" class="ws-filter"><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Name, email or words" aria-label="Find a question"><button class="btn btn-secondary">Find</button></form></div>
<?php if (!$rows): ?><p class="cx-none"><?= $q !== '' ? 'Nothing matches “' . e($q) . '”.' : ($show === 'waiting' ? 'Nobody is waiting for an answer.' : 'Nothing has been answered yet.') ?></p><?php endif; ?>
<?php foreach ($rows as $t): $waits = !in_array(strtolower((string) $t['status']), ['resolved', 'closed'], true); $u = $people[$t['customer_id']] ?? null; $booking = preg_match('/\b((?:BKG|AP|CR|ACC|TRP|TUR|BUS|QT)[A-Z0-9-]{4,})\b/', $t['subject'] . ' ' . $t['message'], $m) ? $m[1] : ''; ?>
<article class="desk" id="<?= e($t['id']) ?>">
  <div class="desk__who"><strong><?= e($t['customer_name']) ?></strong><br><?= $u ? (in_array($u['role'], VENDOR_ROLES, true) ? 'Business' : 'Customer') : 'Visitor, no account' ?>
    <?php if ($t['customer_email']): ?><br><a href="mailto:<?= e($t['customer_email']) ?>"><?= e($t['customer_email']) ?></a><?php endif; if (!empty($u['phone'])): ?><br><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string) $u['phone'])) ?>"><?= e($u['phone']) ?></a><?php endif; ?>
    <?php if ($booking !== '' && adminHasPermission('bookings.view')): ?><br><a href="<?= BASE_URL ?>admin/bookings.php?id=<?= rawurlencode($booking) ?>">See booking <?= e($booking) ?></a><?php endif; ?></div>
  <div><h2><?= e(support_subject($t)) ?></h2><p class="text-muted"><?= e(office_when($t['created_at'])) ?> <span class="badge <?= $waits ? 'badge-pending' : 'badge-approved' ?>"><?= $waits ? (empty($said[$t['id']]) ? 'Waiting' : 'Wrote again') : (strtolower((string) $t['status']) === 'closed' ? 'Closed' : 'Answered') ?></span></p>
    <p><?= nl2br(e(support_words($t))) ?></p>
    <?php foreach ($said[$t['id']] ?? [] as $r): $us = in_array($r['sender'], ['System Administrator', 'Support'], true); ?><div class="desk__say <?= $us ? 'is-us' : '' ?>"><b><?= $us ? 'Uthenga' : e($t['customer_name']) ?></b> <span class="text-muted"><?= e(office_when($r['created_at'])) ?></span><p><?= nl2br(e($r['message'])) ?></p></div><?php endforeach; ?>
    <?php if ($may): $keep = $error !== '' && ($_POST['ticket_id'] ?? '') === $t['id'] ? (string) ($_POST['reply_message'] ?? '') : ''; if (!$waits && $keep === ''): ?><details><summary>Write again</summary><?php endif; ?>
    <form method="post" action="support.php?show=<?= $show ?>"><?= $csrf ?><input type="hidden" name="ticket_id" value="<?= e($t['id']) ?>"><label class="sr-only" for="a<?= e($t['id']) ?>">Your answer to <?= e($t['customer_name']) ?></label><textarea class="form-control" id="a<?= e($t['id']) ?>" name="reply_message" rows="4" maxlength="5000" required placeholder="Write your answer"><?= e($keep) ?></textarea>
      <p><button class="btn btn-primary">Send the answer</button><?php if ($waits): ?> <button class="btn btn-secondary" name="do" value="close" formnovalidate onclick="return confirm('Close this without an answer? The person is not told.')">Close without an answer</button><?php endif; ?></p></form><?php if (!$waits && $keep === ''): ?></details><?php endif; endif; ?></div>
</article><?php endforeach; ?>
<?php require_once __DIR__ . '/../includes/admin_footer.php';
