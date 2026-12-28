<?php
/** Staff accounts: who works in the office and what each person looks after. Only the super admin can change them. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/predefined_staff.php';
require_once __DIR__ . '/../includes/mailer.php';
requireAdminPermission('admins.view');
$pageTitle = 'Staff accounts';
$activeNav = 'admin-users';
$owner = currentRole() === ROLE_SUPER_ADMIN;
$me = (string) $_SESSION['user_id'];
$error = '';

// What a person can look after: rights to see it, and rights to change it.
const STAFF_WORK = [
    'bookings' => ['Bookings', ['bookings.view'], []],
    'vendors' => ['Businesses', ['vendors.view'], ['vendors.review', 'vendors.manage']],
    'support' => ['Support and sign-up codes', ['support.view'], ['support.manage']],
    'events' => ['Events and tours', ['events.view'], ['events.manage']],
    'stays' => ['Accommodation', ['stays.view'], ['stays.manage']],
    'transport' => ['Buses, taxis, drivers and cars', ['transport.view', 'quick_taxi.view'], ['transport.manage', 'quick_taxi.manage']],
    'shop' => ['Drinks shop', ['shop.view'], ['shop.manage']],
    'website' => ['Posters, teams, notice and email news', ['marketing.view'], ['marketing.manage']],
    'reports' => ['Reports', ['reports.view'], []],
    'payments' => ['Payments', ['payments.view'], []],
];
const STAFF_CARE = [
    'refunds.manage' => ['Give customers their money back', ['bookings.view']], 'settlements.review' => ['Pay businesses, and set the dollar rate and boost price', ['payments.view', 'marketing.view']],
    'finance.manage' => ['Write down money that has been banked', ['payments.view']], 'security.manage' => ['Security and the audit log', ['security.view', 'audit.view', 'platform_health.view']], 'settings.manage' => ['Settings, discount codes and business sign-up', ['settings.view']],
];
$rightsFrom = static function (array $post): array {
    $rights = ['overview.view'];
    foreach (STAFF_WORK as $key => [, $see, $change]) {
        $may = !empty($post['change'][$key]);
        if ($may || !empty($post['see'][$key])) array_push($rights, ...$see);
        if ($may) array_push($rights, ...$change);
    }
    foreach (STAFF_CARE as $key => [, $with]) if (!empty($post['care'][str_replace('.', '_', $key)])) array_push($rights, $key, ...$with);
    return array_values(array_unique($rights));
};
$newPassword = static function (): string {
    $letters = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
    $out = '';
    for ($i = 0; $i < 14; $i++) $out .= ($i && $i % 5 === 0 ? '-' : '') . $letters[random_int(0, strlen($letters) - 1)];
    return $out;
};
/** Only staff can be touched here, never a customer or a business. */
$find = static function (string $id) use ($me): array {
    $person = dbQueryOne('SELECT id, name, email, phone, role, is_approved FROM users WHERE id = ? AND role IN (?, ?)', [$id, ROLE_ADMIN, ROLE_SUPER_ADMIN]);
    if (!$person) throw new RuntimeException('That person is not on the staff.');
    if ($person['id'] === $me) throw new RuntimeException('You cannot change your own account here. Use My profile.');
    return $person;
};
$otherOwners = static fn(string $id): int => dbCount('SELECT COUNT(*) FROM users WHERE role = ? AND is_approved = 1 AND id <> ?', [ROLE_SUPER_ADMIN, $id]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireSuperAdmin();
    try {
        if (!validateCsrf()) throw new RuntimeException('Your session has expired. Please try again.');
        requireRecentAdminReauthentication('admin_access');
        $do = (string) ($_POST['do'] ?? '');
        $id = (string) ($_POST['id'] ?? '');
        if ($do === 'save') {
            $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 120);
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $phone = mb_substr(trim((string) ($_POST['phone'] ?? '')), 0, 30);
            $role = ($_POST['role'] ?? '') === 'owner' ? ROLE_SUPER_ADMIN : ROLE_ADMIN;
            if ($name === '') throw new RuntimeException('Enter their name.');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter their email address.');
            if ($phone !== '' && !preg_match('/^[0-9+()\-\s]{7,30}$/', $phone)) throw new RuntimeException('Check the phone number.');
            $person = $id !== '' ? $find($id) : null;
            $taken = dbQueryOne('SELECT role FROM users WHERE email = ? AND id <> ?', [$email, $id]);
            if ($taken) throw new RuntimeException(in_array($taken['role'], ADMIN_ROLES, true) ? 'Someone on the staff already uses that email.' : 'That email belongs to a customer or business account. Use another email for their office work.');
            $rights = $rightsFrom($_POST);
            if ($role === ROLE_ADMIN && count($rights) < 2) throw new RuntimeException('Tick at least one thing they look after.');
            if ($person) {
                if (UthengaPredefinedStaff::has((string) $person['email']) && ($email !== strtolower((string) $person['email']) || $role !== $person['role'])) throw new RuntimeException('This person’s email and rank are set on the server. Run scripts/set_staff.php there to change them.');
                if ($person['role'] === ROLE_SUPER_ADMIN && $role !== ROLE_SUPER_ADMIN && $otherOwners($id) < 1) throw new RuntimeException('There must always be one super admin.');
                dbExecute('UPDATE users SET name = ?, email = ?, phone = ?, role = ? WHERE id = ?', [$name, $email, $phone ?: null, $role, $id]);
                $said = 'Saved.';
            } else {
                $id = generateId('A');
                $password = $newPassword();
                dbExecute('INSERT INTO users (id, name, email, phone, password_hash, role, is_approved, must_change_pw, email_verified_at, joined_date) VALUES (?, ?, ?, ?, ?, ?, 1, 1, NOW(), CURDATE())', [$id, $name, $email, $phone ?: null, password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]), $role]);
                $_SESSION['staff_password'] = [$name, $email, $password, $role];
                $said = $name . ' is on the staff.';
            }
            dbExecute('INSERT INTO admin_permissions (user_id, permissions) VALUES (?, ?) ON DUPLICATE KEY UPDATE permissions = VALUES(permissions)', [$id, json_encode($rights)]);
            logAction($person ? 'Staff account changed' : 'Staff account made', $name . ', ' . $email . ($role === ROLE_SUPER_ADMIN ? ', super admin' : ', admin'));
        } else {
            $person = $find($id);
            $set = UthengaPredefinedStaff::has((string) $person['email']);
            if ($do === 'password') {
                if ($set) throw new RuntimeException('This person’s password is set on the server. Run scripts/set_staff.php there to change it.');
                $password = $newPassword();
                dbExecute('UPDATE users SET password_hash = ?, must_change_pw = 1 WHERE id = ?', [password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]), $id]);
                if (uthenga_table_exists('device_sessions')) dbExecute('DELETE FROM device_sessions WHERE user_id = ?', [$id]);
                $_SESSION['staff_password'] = [$person['name'], $person['email'], $password, $person['role']];
                logAction('Staff password changed', $person['email']);
                $said = 'The old password has stopped working.';
            } elseif ($do === 'pause') {
                if ($person['is_approved'] && $person['role'] === ROLE_SUPER_ADMIN && $otherOwners($id) < 1) throw new RuntimeException('There must always be one super admin who can sign in.');
                dbExecute('UPDATE users SET is_approved = 1 - is_approved WHERE id = ?', [$id]);
                logAction($person['is_approved'] ? 'Staff account paused' : 'Staff account opened again', $person['email']);
                $said = $person['is_approved'] ? $person['name'] . ' can no longer sign in, and is signed out now.' : $person['name'] . ' can sign in again.';
            } elseif ($do === 'delete') {
                if ($set) throw new RuntimeException('This person is set on the server and would come back at the next sign-in. Pause the account instead.');
                if ($person['role'] === ROLE_SUPER_ADMIN && $otherOwners($id) < 1) throw new RuntimeException('There must always be one super admin.');
                dbExecute('DELETE FROM users WHERE id = ? AND role IN (?, ?)', [$id, ROLE_ADMIN, ROLE_SUPER_ADMIN]);
                logAction('Staff account deleted', $person['name'] . ', ' . $person['email']);
                $said = $person['name'] . ' is deleted.';
            } else throw new RuntimeException('That did not work. Please try again.');
        }
        $_SESSION['admin_notice'] = $said;
        redirect(BASE_URL . 'admin/users.php');
    } catch (PDOException $fault) { throw $fault;
    } catch (RuntimeException $problem) { $error = $problem->getMessage(); }
}
$notice = $_SESSION['admin_notice'] ?? ''; unset($_SESSION['admin_notice']);
$fresh = $_SESSION['staff_password'] ?? null; unset($_SESSION['staff_password']); // shown once
$staff = dbQuery("SELECT u.id, u.name, u.email, u.phone, u.role, u.is_approved, u.must_change_pw, p.permissions, (SELECT MAX(a.created_at) FROM audit_logs a WHERE a.user_id = u.id AND a.action = 'Admin Login') AS last_in
    FROM users u LEFT JOIN admin_permissions p ON p.user_id = u.id WHERE u.role IN (?, ?) ORDER BY u.role = ? DESC, u.name", [ROLE_ADMIN, ROLE_SUPER_ADMIN, ROLE_SUPER_ADMIN]);
$rightsOf = static fn(array $u): array => adminNormalizePermissionList(json_decode((string) ($u['permissions'] ?? ''), true) ?: []);
$work = static function (array $rights): string {
    $has = static fn(array $need): bool => $need && !array_diff($need, $rights);
    $words = [];
    foreach (STAFF_WORK as [$label, $see, $change]) if ($has($see)) $words[] = $label . ($change && !$has($change) ? ' (only looking)' : '');
    foreach (STAFF_CARE as $key => [$label]) if (in_array($key, $rights, true)) $words[] = $label;
    return implode(', ', $words);
};
$open = $owner && ($error !== '' && ($_POST['do'] ?? '') === 'save' || isset($_GET['edit']) || isset($_GET['add']));
$editId = (string) ($_POST['id'] ?? $_GET['edit'] ?? '');
$edit = null;
foreach ($staff as $u) if ($u['id'] === $editId && $u['id'] !== $me) $edit = $u;
$have = $error !== '' && ($_POST['do'] ?? '') === 'save' ? $rightsFrom($_POST) : ($edit ? $rightsOf($edit) : UthengaPredefinedStaff::DAILY_WORK);
$all = static fn(array $need): string => $need && !array_diff($need, $have) ? 'checked' : '';
$v = static fn(string $key): string => e((string) ($_POST[$key] ?? $edit[$key] ?? ''));
$isOwner = $error !== '' ? ($_POST['role'] ?? '') === 'owner' : ($edit['role'] ?? '') === ROLE_SUPER_ADMIN;
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
require_once __DIR__ . '/includes/admin_header.php';
?>
<div class="page-header"><div><h1 class="page-title">Staff accounts</h1><p class="text-muted">Who works in this office and what each person looks after.</p></div><?php if ($owner && !$open): ?><div><a class="btn btn-primary" href="?add=1#person">Add a person</a></div><?php endif; ?></div>
<?php if ($notice !== ''): ?><div class="alert alert-success" role="status"><?= e($notice) ?></div><?php endif; if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if ($fresh): [$fName, $fEmail, $fPass, $fRole] = $fresh; ?><section class="staff-pass"><h2>Give this to <?= e($fName) ?></h2><p>It is shown only once. They choose their own password when they first sign in.</p><dl class="ws-facts"><dt>Sign in at</dt><dd><?= e(PUBLIC_BASE_URL . 'admin/' . ($fRole === ROLE_SUPER_ADMIN ? 'super-login.php' : 'login.php')) ?></dd><dt>Email</dt><dd><?= e($fEmail) ?></dd><dt>Password</dt><dd><code><?= e($fPass) ?></code></dd></dl></section><?php endif; ?>
<?php foreach ($staff as $u): $boss = $u['role'] === ROLE_SUPER_ADMIN; $rights = $rightsOf($u); $does = $work($rights); ?>
<article class="staff"><div><h2><?= e($u['name']) ?></h2><p><span class="badge <?= !$u['is_approved'] ? 'badge-cancelled' : ($boss ? 'badge-active' : 'badge-approved') ?>"><?= !$u['is_approved'] ? 'Paused' : ($boss ? 'Super admin' : 'Admin') ?></span></p></div>
  <div><p><a href="mailto:<?= e($u['email']) ?>"><?= e($u['email']) ?></a><?= $u['phone'] ? '<br>' . e($u['phone']) : '' ?></p><p class="text-muted"><?= $u['last_in'] ? 'Last signed in ' . e(office_when($u['last_in'])) : 'Has not signed in yet' ?></p></div>
  <div><p><?= $boss ? 'Can see and change everything.' : ($does !== '' ? e($does) . '.' : '<strong>Looks after nothing yet, so they can only open the first page.</strong>') ?></p>
    <?php if ($u['id'] === $me): ?><p class="text-muted">This is you. <a href="<?= BASE_URL ?>admin/profile.php">My profile</a></p>
    <?php elseif ($owner): $set = UthengaPredefinedStaff::has((string) $u['email']); ?><div class="staff__do"><a class="btn btn-secondary btn-sm" href="?edit=<?= rawurlencode((string) $u['id']) ?>#person">Change</a>
      <form method="post"><?= $csrf ?><input type="hidden" name="id" value="<?= e($u['id']) ?>"><?php if (!$set): ?><button class="btn btn-secondary btn-sm" name="do" value="password" onclick="return confirm('Give <?= e(addslashes((string) $u['name'])) ?> a new password? The old one stops working now.')">New password</button> <?php endif; ?><button class="btn btn-secondary btn-sm" name="do" value="pause"><?= $u['is_approved'] ? 'Pause' : 'Let them back in' ?></button><?php if (!$set): ?> <button class="btn btn-danger btn-sm" name="do" value="delete" onclick="return confirm('Delete <?= e(addslashes((string) $u['name'])) ?> for good? If they may come back, pause the account instead.')">Delete</button><?php endif; ?></form></div>
      <?php if ($set): ?><p class="text-muted">Email and password are set on the server.</p><?php endif; endif; ?></div></article><?php endforeach; ?>
<?php if ($open): ?><section><h2 id="person"><?= $edit ? 'Change ' . e($edit['name']) : 'Add a person' ?></h2>
<form method="post" action="users.php" class="ws-form staff-form"><?= $csrf ?><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= $edit ? e($edit['id']) : '' ?>">
  <div class="ws-three"><div><label class="form-label" for="sn">Name</label><input class="form-control" id="sn" name="name" maxlength="120" required value="<?= $v('name') ?>"></div><div><label class="form-label" for="se">Email</label><input class="form-control" id="se" type="email" name="email" maxlength="180" required value="<?= $v('email') ?>"></div><div><label class="form-label" for="sp">Phone</label><input class="form-control" id="sp" type="tel" name="phone" maxlength="30" value="<?= $v('phone') ?>"></div></div>
  <fieldset><legend>Rank</legend><label class="adm-check"><input type="radio" name="role" value="admin" <?= $isOwner ? '' : 'checked' ?>> Admin. Sees only the work ticked below</label><label class="adm-check"><input type="radio" name="role" value="owner" <?= $isOwner ? 'checked' : '' ?>> Super admin. Sees and changes everything, including this page</label></fieldset>
  <fieldset data-staff-work><legend>What they look after</legend><table class="ws-table staff-work"><thead><tr><th>Work</th><th>Look</th><th>Change</th></tr></thead><tbody><?php foreach (STAFF_WORK as $key => [$label, $see, $change]): ?><tr><td><?= $label ?></td><td><input type="checkbox" name="see[<?= $key ?>]" value="1" aria-label="Look at <?= e(lcfirst($label)) ?>" <?= $all($see) ?>></td><td><?php if ($change): ?><input type="checkbox" name="change[<?= $key ?>]" value="1" aria-label="Change <?= e(lcfirst($label)) ?>" <?= $all($change) ?>><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></fieldset>
  <fieldset data-staff-work><legend>Money and safety</legend><p class="text-muted">Tick these only for people you trust with them.</p><?php foreach (STAFF_CARE as $key => [$label]): ?><label class="adm-check"><input type="checkbox" name="care[<?= str_replace('.', '_', $key) ?>]" value="1" <?= $all([$key]) ?>> <?= $label ?></label><?php endforeach; ?></fieldset>
  <p><button class="btn btn-primary"><?= $edit ? 'Save' : 'Add them' ?></button> <a class="btn btn-secondary" href="users.php">Cancel</a></p></form>
<script>
(() => {
  const form = document.querySelector('.staff-form'), work = form.querySelectorAll('[data-staff-work]');
  const rank = () => work.forEach((part) => { part.hidden = form.role.value === 'owner'; });
  form.querySelectorAll('[name="role"]').forEach((r) => r.addEventListener('change', rank)); rank();
  // Changing something means seeing it, and not seeing it means not changing it.
  form.querySelectorAll('.staff-work tr').forEach((row) => { const [see, change] = row.querySelectorAll('input'); if (!change) return; change.addEventListener('change', () => { if (change.checked) see.checked = true; }); see.addEventListener('change', () => { if (!see.checked) change.checked = false; }); });
})();
</script></section><?php endif; ?>
<?php require_once __DIR__ . '/includes/admin_footer.php';
