<?php
/** My profile: a member of staff's own details, password and sign-in code. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/totp_helper.php';
require_once __DIR__ . '/../includes/predefined_staff.php';
require_once __DIR__ . '/../includes/account_verification.php';
requireAdmin();
$pageTitle = 'My profile';
$activeNav = 'admin-profile';
$me = (string) $_SESSION['user_id'];
$user = dbQueryOne('SELECT * FROM users WHERE id = ?', [$me]);
$set = UthengaPredefinedStaff::has((string) $user['email']);
$error = ''; $where = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $where = (string) ($_POST['do'] ?? '');
    $mine = static function (string $field) use ($user, $me): void {
        if (UthengaAuthThrottle::blocked('again:' . $me)) throw new RuntimeException('Too many wrong passwords. Please wait ' . UthengaAuthThrottle::WINDOW_MINUTES . ' minutes.');
        if (password_verify((string) ($_POST[$field] ?? ''), (string) $user['password_hash'])) { UthengaAuthThrottle::clear('again:' . $me); return; }
        UthengaAuthThrottle::fail('again:' . $me);
        throw new RuntimeException('That is not your current password.');
    };
    try {
        if (!validateCsrf()) throw new RuntimeException('Your session has expired. Please try again.');
        if ($where === 'details') {
            $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 120);
            $phone = mb_substr(trim((string) ($_POST['phone'] ?? '')), 0, 30);
            $email = $set ? (string) $user['email'] : strtolower(trim((string) ($_POST['email'] ?? '')));
            if (mb_strlen($name) < 2) throw new RuntimeException('Enter your name.');
            if (!preg_match('/^[0-9+()\-\s]{7,30}$/', $phone)) throw new RuntimeException('Enter your phone number.');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter your email address.');
            if ($email !== strtolower((string) $user['email'])) {
                $mine('proof'); // whoever owns the email can ask for a new password, so this needs yours
                if (dbQueryOne('SELECT id FROM users WHERE email = ? AND id <> ?', [$email, $me])) throw new RuntimeException('Another account already uses that email.');
            }
            dbExecute('UPDATE users SET name = ?, email = ?, phone = ? WHERE id = ?', [$name, $email, $phone, $me]);
            [$_SESSION['user_name'], $_SESSION['user_email']] = [$name, $email];
            logAction('Own details changed', $email !== strtolower((string) $user['email']) ? 'New email ' . $email : '');
            $said = 'Saved.';
        } elseif ($where === 'password') {
            if ($set) throw new RuntimeException('Your password is set on the server. Run scripts/set_staff.php there to change it.');
            $new = (string) ($_POST['password'] ?? '');
            $mine('current');
            if (strlen($new) < 10) throw new RuntimeException('Use at least 10 characters for a staff password.');
            if ($new !== (string) ($_POST['password2'] ?? '')) throw new RuntimeException('The two new passwords are different.');
            if ($new === (string) $_POST['current']) throw new RuntimeException('That is the password you have now.');
            dbExecute('UPDATE users SET password_hash = ?, must_change_pw = 0 WHERE id = ?', [password_hash($new, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]), $me]);
            if (uthenga_table_exists('device_sessions')) dbExecute('DELETE FROM device_sessions WHERE user_id = ? AND session_token <> ?', [$me, (string) ($_SESSION['device_session_token'] ?? '')]);
            logAction('Password Changed', 'Own password');
            $said = 'Your password is changed. You are signed out everywhere else.';
        } elseif ($where === 'code_on') {
            $secret = (string) ($_SESSION['2fa_draft_secret'] ?? '');
            $mine('proof');
            if ($secret === '' || !TotpHelper::verifyCode($secret, preg_replace('/\D/', '', (string) ($_POST['code'] ?? '')))) throw new RuntimeException('That code is not right. Type the one your app shows now.');
            $spare = [];
            for ($i = 0; $i < 8; $i++) $spare[] = strtoupper(bin2hex(random_bytes(4)));
            dbExecute('INSERT INTO two_factor_auth (user_id, secret, backup_codes, enabled_at) VALUES (?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE secret = VALUES(secret), backup_codes = VALUES(backup_codes), enabled_at = NOW()', [$me, $secret, json_encode(array_map(static fn(string $c): string => password_hash($c, PASSWORD_BCRYPT), $spare))]);
            dbExecute('UPDATE users SET two_factor_enabled = 1 WHERE id = ?', [$me]);
            unset($_SESSION['2fa_draft_secret']);
            $_SESSION['staff_spare'] = $spare;
            logAction('2FA Enabled', '');
            $said = 'From now on we ask for a code when you sign in.';
        } elseif ($where === 'code_off') {
            $mine('proof');
            dbExecute('DELETE FROM two_factor_auth WHERE user_id = ?', [$me]);
            dbExecute('UPDATE users SET two_factor_enabled = 0 WHERE id = ?', [$me]);
            logAction('2FA Disabled', '');
            $said = 'Your password alone is enough to sign in again.';
        } elseif ($where === 'device') {
            dbExecute('DELETE FROM device_sessions WHERE id = ? AND user_id = ? AND session_token <> ?', [(int) ($_POST['id'] ?? 0), $me, (string) ($_SESSION['device_session_token'] ?? '')]);
            $said = 'That device is signed out.';
        } else throw new RuntimeException('That did not work. Please try again.');
        $_SESSION['admin_notice'] = $said;
        redirect(BASE_URL . 'admin/profile.php');
    } catch (PDOException $fault) { throw $fault;
    } catch (RuntimeException $problem) { $error = $problem->getMessage(); }
}
$notice = $_SESSION['admin_notice'] ?? ''; unset($_SESSION['admin_notice']);
$spare = $_SESSION['staff_spare'] ?? []; unset($_SESSION['staff_spare']); // shown once
$canCode = uthenga_table_exists('two_factor_auth') && array_key_exists('two_factor_enabled', $user);
if ($canCode && empty($user['two_factor_enabled']) && empty($_SESSION['2fa_draft_secret'])) $_SESSION['2fa_draft_secret'] = TotpHelper::generateSecret();
$secret = (string) ($_SESSION['2fa_draft_secret'] ?? '');
$devices = uthenga_table_exists('device_sessions') ? dbQuery('SELECT id, browser, os, last_active_at, (session_token = ?) AS here FROM device_sessions WHERE user_id = ? ORDER BY here DESC, last_active_at DESC LIMIT 8', [(string) ($_SESSION['device_session_token'] ?? ''), $me]) : [];
$did = dbQuery("SELECT action, details, created_at FROM audit_logs WHERE user_id = ? AND action NOT IN ('Admin Access Denied', 'Admin Reauthenticated') ORDER BY id DESC LIMIT 8", [$me]);
$v = static fn(string $k): string => e((string) ($where === 'details' && $error !== '' && isset($_POST[$k]) ? $_POST[$k] : ($user[$k] ?? '')));
$say = static fn(string $part): string => $error !== '' && $where === $part ? '<div class="alert alert-error" role="alert">' . e($error) . '</div>' : '';
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
require_once __DIR__ . '/includes/admin_header.php';
?>
<div class="page-header"><div><h1 class="page-title">My profile</h1><p class="text-muted"><?= e(office_role((string) $user['role'])) ?>, on the staff since <?= e(uthenga_local_time((string) ($user['created_at'] ?? $user['joined_date']), 'j F Y')) ?>.</p></div></div>
<?php if ($notice !== ''): ?><div class="alert alert-success" role="status"><?= e($notice) ?></div><?php endif; ?>
<?php if ($spare): ?><section class="staff-pass"><h2>Keep these spare codes</h2><p>Each one works once, for a day when you do not have your phone. Write them down now, because they are not shown again.</p><ul class="ac-backup"><?php foreach ($spare as $c): ?><li><code><?= e($c) ?></code></li><?php endforeach; ?></ul></section><?php endif; ?>
<div class="vw-split vw-split--even"><div>
  <section><h2>Your details</h2><?= $say('details') ?><form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="do" value="details">
    <label class="form-label" for="pn">Name</label><input class="form-control" id="pn" name="name" maxlength="120" autocomplete="name" required value="<?= $v('name') ?>">
    <label class="form-label" for="pp">Phone</label><input class="form-control" id="pp" type="tel" name="phone" maxlength="30" autocomplete="tel" required value="<?= $v('phone') ?>">
    <label class="form-label" for="pe">Email</label><input class="form-control" id="pe" type="email" name="email" maxlength="180" autocomplete="email" required <?= $set ? 'readonly' : '' ?> value="<?= $v('email') ?>" data-now="<?= e(strtolower((string) $user['email'])) ?>">
    <?php if ($set): ?><p class="text-muted" style="margin:0">Your email and password are set on the server.</p><?php else: ?><div data-proof hidden><label class="form-label" for="pw">Your password, to change the email</label><input class="form-control" id="pw" type="password" name="proof" autocomplete="current-password"></div><?php endif; ?>
    <p><button class="btn btn-primary">Save</button></p></form></section>
  <?php if (!$set): ?><section><h2>Password</h2><?= $say('password') ?><form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="do" value="password">
    <label class="form-label" for="p0">Password you have now</label><input class="form-control" id="p0" type="password" name="current" autocomplete="current-password" required>
    <label class="form-label" for="p1">New password, 10 characters or more</label><input class="form-control" id="p1" type="password" name="password" minlength="10" autocomplete="new-password" required>
    <label class="form-label" for="p2">New password again</label><input class="form-control" id="p2" type="password" name="password2" minlength="10" autocomplete="new-password" required>
    <p><button class="btn btn-secondary">Change password</button></p></form></section><?php endif; ?>
</div><div>
  <?php if ($canCode): ?><section><h2 id="code">A code when you sign in</h2><?= $say('code_on') . $say('code_off') ?>
    <?php if (!empty($user['two_factor_enabled'])): ?><p>On. Someone who finds out your password still cannot get in without your phone.</p><details <?= $where === 'code_off' && $error !== '' ? 'open' : '' ?>><summary>Turn it off</summary><form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="do" value="code_off"><label class="form-label" for="o1">Your password</label><input class="form-control" id="o1" type="password" name="proof" autocomplete="current-password" required><p><button class="btn btn-secondary">Turn off</button></p></form></details>
    <?php else: ?><p>Off. Turn it on and nobody can get into the office with only your password. You need an app such as Google Authenticator on your phone.</p><details class="ac-2fa" <?= $where === 'code_on' && $error !== '' ? 'open' : '' ?>><summary>Turn it on</summary>
      <p>Scan this with the app, then type the six numbers it shows.</p><div class="qr-code ac-qr" data-qr="<?= e(TotpHelper::otpauthUrl((string) $user['email'], $secret)) ?>" role="img" aria-label="Setup code"></div><p>On your phone now? Type this into the app instead: <strong><?= e(implode(' ', str_split($secret, 4))) ?></strong></p>
      <form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="do" value="code_on"><label class="form-label" for="c1">Six numbers from the app</label><input class="form-control" id="c1" name="code" inputmode="numeric" maxlength="7" autocomplete="one-time-code" required><label class="form-label" for="c2">Your password</label><input class="form-control" id="c2" type="password" name="proof" autocomplete="current-password" required><p><button class="btn btn-primary">Turn on</button></p></form></details><?php endif; ?></section><?php endif; ?>
  <?php if ($devices): ?><section><h2>Where you are signed in</h2><ul class="vw-latest"><?php foreach ($devices as $d): ?><li><div><strong><?= e($d['browser'] . ' on ' . $d['os']) ?></strong><span class="cx-none"> <?= e(uthenga_local_time((string) $d['last_active_at'], 'j M, H:i')) ?></span></div><?php if ($d['here']): ?><span>This device</span><?php else: ?><form method="post"><?= $csrf ?><input type="hidden" name="do" value="device"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>"><button class="ut-link">Sign out</button></form><?php endif; ?></li><?php endforeach; ?></ul></section><?php endif; ?>
  <?php if ($did): ?><section><h2>What you did last</h2><ul class="vw-latest"><?php foreach ($did as $a): ?><li><div><strong><?= e(office_action((string) $a['action'])) ?></strong><span class="cx-none"> <?= e(office_detail((string) $a['details'])) ?></span></div><span><?= e(uthenga_local_time((string) $a['created_at'], 'j M, H:i')) ?></span></li><?php endforeach; ?></ul></section><?php endif; ?>
</div></div>
<script src="<?= BASE_URL ?>assets/js/qrcode-generator.js?v=<?= uthenga_asset_version('assets/js/qrcode-generator.js') ?>"></script>
<script>(() => { const mail = document.getElementById('pe'), proof = document.querySelector('[data-proof]'); if (!proof) return; const show = () => { proof.hidden = mail.value.trim().toLowerCase() === mail.dataset.now; proof.querySelector('input').required = !proof.hidden; }; mail.addEventListener('input', show); show(); })();</script>
<?php require_once __DIR__ . '/includes/admin_footer.php';
