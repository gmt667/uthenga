<?php
/** Uthenga's own accounts, and which companies move the money. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/financial_controls.php';
require_once __DIR__ . '/../includes/payment_services.php';
requireAdminPermission('finance.manage');
$pageTitle = 'Accounts and services'; $activeNav = 'admin-services'; $error = ''; $typed = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = array_map(static fn($v): string => is_string($v) ? $v : '', $_POST); $do = $in['do'] ?? '';
    try {
        if (!validateCsrf()) throw new RuntimeException('Your session has expired. Please try again.');
        requireRecentAdminReauthentication('finance');
        if ($do === 'add') { $a = payout_account_add('uthenga', $in); $said = payout_account_name($a) . ', ' . payout_account_end($a) . ', is saved' . ($a['is_main'] ? ' and Uthenga’s money goes there.' : '.'); }
        elseif (!empty($in['use'])) { $a = payout_account_choose('uthenga', (int) $in['use']); $said = 'Uthenga’s money now goes to ' . payout_account_name($a) . ', ' . payout_account_end($a) . '.'; }
        elseif (!empty($in['drop'])) { $a = payout_account_remove('uthenga', (int) $in['drop']); $said = payout_account_name($a) . ', ' . payout_account_end($a) . ', is off the list.'; }
        elseif ($do === 'sender') {
            $s = $in['service'] ?? ''; if ($s !== '' && (!isset(PAYMENT_SERVICES[$s]) || !service_state($s)['ready'])) throw new RuntimeException('That service cannot be used yet. ' . (isset(PAYMENT_SERVICES[$s]) ? service_state($s)['why'] : ''));
            setSetting('payout_service', $s, $_SESSION['user_id']); $said = $s === '' ? 'Businesses are paid by hand.' : 'Businesses are paid with ' . PAYMENT_SERVICES[$s] . ' from now on' . (service_state($s)['test'] ? ', as a test. No real money moves.' : '.');
        } elseif ($do === 'onekhusa') {
            if (!empty($in['on']) && !service_state('onekhusa')['ready']) throw new RuntimeException('OneKhusa’s keys are not on the server yet.');
            setSetting('onekhusa_in', !empty($in['on']) ? '1' : '0', $_SESSION['user_id']); $said = !empty($in['on']) ? 'Customers can choose OneKhusa as well.' : 'Customers no longer see OneKhusa.';
        } else throw new RuntimeException('Nothing was changed.');
        logAction('Payment accounts and services', $said); $_SESSION['admin_notice'] = $said; redirect(BASE_URL . 'admin/payment-services.php');
    } catch (RuntimeException $problem) { if ($problem instanceof PDOException) throw $problem; $error = $problem->getMessage(); if ($do === 'add') $typed = $in; }
}
$notice = $_SESSION['admin_notice'] ?? ''; unset($_SESSION['admin_notice']);
$chosen = service_for_payouts(); $live = uthenga_financial_callback_commit_allowed();
require __DIR__ . '/includes/admin_header.php';
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
$tag = static fn(string $tone, string $say): string => '<span class="tag tag-' . $tone . '">' . e($say) . '</span>';
?>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/payout.css?v=<?= uthenga_asset_version('assets/css/payout.css') ?>">
<?php if ($notice !== ''): ?><div class="alert alert-success" role="status"><?= e($notice) ?></div><?php endif; if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<section><h2>Where Uthenga’s own money goes</h2><p>The fees, boosts and drinks money Uthenga keeps. Businesses choose their own accounts in their dashboards.</p>
<?php $payoutOwner = 'uthenga'; $payoutAction = BASE_URL . 'admin/payment-services.php'; $payoutPass = false; require __DIR__ . '/../includes/payout_list.php'; ?></section>

<section><h2>Payment services</h2>
<div class="ws-scroll"><table class="ws-table ob-list"><thead><tr><th>Service</th><th>Keys</th><th>Customers pay with it</th><th>Sends to businesses</th></tr></thead><tbody><?php foreach (PAYMENT_SERVICES as $s => $name): $st = service_state($s); ?>
  <tr><td><strong><?= $name ?></strong><small><?= ['paychangu' => 'Airtel Money, TNM Mpamba, banks and cards', 'onekhusa' => 'Airtel Money, TNM Mpamba and banks', 'giantpay' => 'Mobile money, banks and cards, once it opens'][$s] ?></small></td>
    <td><?= $st['ready'] ? $tag($st['test'] ? 'unpaid' : 'upcoming', $st['test'] ? 'Test keys' : 'In place') : $tag('closed', $s === 'giantpay' ? 'Not open yet' : 'Missing') ?></td>
    <td><?= !$st['ready'] ? 'No' : (($s === 'paychangu' || service_onekhusa_in()) ? ($live ? 'Yes' : 'Ready, but online payment is off') : 'No') ?></td><td><?= $chosen === $s ? $tag($st['test'] ? 'unpaid' : 'upcoming', $st['test'] ? 'Yes, as a test' : 'Yes') : 'No' ?></td></tr><?php endforeach; ?></tbody></table></div>
<?php foreach (PAYMENT_SERVICES as $s => $name) if (($why = service_state($s)['why']) !== ''): ?><p><strong><?= $name ?>.</strong> <?= e($why) ?></p><?php endif; ?>
<p>Keys are never typed on this page. In the cPanel Terminal run <code>php scripts/set_payments.php</code> and it asks for them, without showing them.</p></section>

<section><h2>Who sends money to businesses?</h2><form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="do" value="sender">
  <?php foreach (['' => ['By hand', 'You send it at the bank or from a phone, then write it down.']] + array_map(static fn(string $n): array => [$n, ''], PAYMENT_SERVICES) as $s => [$name, $about]): $st = $s === '' ? null : service_state($s); ?><label class="ws-check"><input type="radio" name="service" value="<?= $s ?>"<?= $chosen === $s ? ' checked' : '' ?><?= $st && !$st['ready'] ? ' disabled' : '' ?>> <span><strong><?= $name ?></strong><?= $about !== '' ? '<br>' . $about : ($st['ready'] ? '<br>You press Send and the money goes straight to their phone or bank.' . ($st['test'] ? ' These are test keys, so no real money moves.' : '') : '<br>Not ready yet.') ?></span></label><?php endforeach; ?>
  <button class="btn btn-primary">Save</button></form></section>
<?php if (service_state('onekhusa')['ready']): ?><section><h2>Let customers pay with OneKhusa too?</h2><form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="do" value="onekhusa"><label class="ws-check"><input type="checkbox" name="on" value="1"<?= service_onekhusa_in() ? ' checked' : '' ?>> Show OneKhusa beside PayChangu when someone pays</label><p>Give OneKhusa this address for its messages: <code><?= e(PUBLIC_BASE_URL) ?>api/payment/webhook/onekhusa.php</code></p><button class="btn btn-secondary">Save</button></form></section><?php endif; ?>
<?php if (!$live): ?><p class="text-muted">Online payment by customers is still off for the whole website. It is switched on only after a real test payment.</p><?php endif; ?>
<script src="<?= BASE_URL ?>assets/js/payout.js?v=<?= uthenga_asset_version('assets/js/payout.js') ?>"></script>
<?php require __DIR__ . '/includes/admin_footer.php';
