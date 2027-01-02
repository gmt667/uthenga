<?php
/** What the Uthenga office has waiting, for the menu counts and the two home screens. */
require_once __DIR__ . '/../../includes/money.php';

/** @return array<string,array{0:int,1:string,2:string,3:string}> key => count, sentence, button, page */
function office_queue(): array
{
    static $queue = null;
    if ($queue !== null) return $queue;
    $queue = [];
    $add = static function (string $key, string $permission, string $table, string $sql, string $one, string $many, string $verb, string $page) use (&$queue): void {
        if (!adminHasPermission($permission) || !uthenga_table_exists($table)) return;
        // A count is a convenience. If one cannot be read, the page still opens.
        try { $n = dbCount($sql); } catch (Throwable $e) { error_log('[Office] ' . $key . ': ' . $e->getMessage()); return; }
        if ($n > 0) $queue[$key] = [$n, $n === 1 ? $one : str_replace('#', number_format($n), $many), $verb, $page];
    };
    $add('vendors', 'vendors.view', 'vendor_profiles', "SELECT COUNT(*) FROM vendor_profiles p INNER JOIN users u ON u.id = p.vendor_id WHERE LOWER(p.approval_status) = 'pending'", 'One business wants to join', '# businesses want to join', 'Check them', 'admin/vendors.php?status=pending');
    $add('support', 'support.view', 'support_tickets', "SELECT COUNT(*) FROM support_tickets WHERE LOWER(status) IN ('open','in progress','in_progress') AND deleted_at IS NULL", 'One person is waiting for an answer', '# people are waiting for an answer', 'Answer', 'admin/support.php');
    $add('signups', 'support.view', 'account_verification_codes', "SELECT COUNT(DISTINCT u.id) FROM users u INNER JOIN account_verification_codes c ON c.user_id = u.id WHERE u.email_verified_at IS NULL AND u.phone_verified_at IS NULL AND u.role NOT LIKE '%dministrator' AND c.created_at BETWEEN NOW() - INTERVAL 7 DAY AND NOW() - INTERVAL 10 MINUTE AND u.email NOT REGEXP '@(.+[.])?(test|example[.]com)$|^(grace.banda@gmail|limbani@outlook|bookings@axacoach|safari@wildmalawi|events@lakemalawi|stay@kayamawa)'", 'One person never got their sign-up code', '# people never got their sign-up code', 'Phone and confirm', 'admin/signups.php');
    if (adminHasPermission('refunds.manage')) { require_once __DIR__ . '/../../includes/giveback.php'; try { if ($n = count(giveback_waiting())) $queue['refunds'] = [$n, $n === 1 ? 'One customer is waiting for their money back' : number_format($n) . ' customers are waiting for their money back', 'Give it back', 'admin/bookings.php?show=back']; } catch (Throwable $e) { error_log('[Office] refunds: ' . $e->getMessage()); } }
    $add('shop', 'shop.view', 'shop_orders', "SELECT COUNT(*) FROM shop_orders WHERE order_status IN ('pending','confirmed','preparing') AND (payment_method = 'cash_on_delivery' OR payment_status = 'paid')", 'One drinks order to pack', '# drinks orders to pack', 'See orders', 'admin/shop.php#orders');
    $add('rides', 'transport.view', 'airport_transfers', "SELECT COUNT(*) FROM bookings b WHERE b.id IN (SELECT booking_id FROM airport_transfers UNION SELECT booking_id FROM car_rental_bookings) AND LOWER(b.booking_status) = 'pending' AND LOWER(b.payment_status) <> 'paid' AND b.created_at >= NOW() - INTERVAL 60 DAY", 'One driver or car request to confirm', '# driver and car requests to confirm', 'Confirm', 'admin/rides.php');
    $add('posters', 'marketing.view', 'uthenga_poster_boosts', "SELECT COUNT(*) FROM uthenga_poster_boosts WHERE status = 'pending'", 'One poster to check for the home page', '# posters to check for the home page', 'Look at it', 'admin/money-terms.php');
    $add('papers', 'vendors.review', 'uthenga_vendor_papers', "SELECT COUNT(*) FROM vendor_profiles WHERE opened_itself = 1 AND papers_checked_at IS NULL AND approval_status = 'approved'", 'One new business opened. Look at its papers', '# new businesses opened. Look at their papers', 'Look', 'admin/vendors.php?status=papers');
    $add('pictures', 'marketing.view', 'uthenga_pictures', "SELECT COUNT(DISTINCT grp) FROM uthenga_pictures WHERE state = 'held'", 'One picture to check', '# pictures to check', 'Check', 'admin/pictures.php');
    $add('flagged', 'support.view', 'uthenga_reports', "SELECT COUNT(DISTINCT item_id) FROM uthenga_reports WHERE state = 'open'", 'One page was reported', '# pages were reported', 'Look', 'admin/flagged.php');
    $add('payouts', 'vendors.review', 'uthenga_payout_accounts', "SELECT COUNT(*) FROM uthenga_payout_accounts WHERE state = 'PENDING' AND removed_at IS NULL AND owner_id <> 'uthenga'", 'One withdrawal account to check', '# withdrawal accounts to check', 'Check them', 'admin/vendors.php#payout-details');
    $add('owed', 'settlements.review', 'tie_event_withdrawals', "SELECT COUNT(DISTINCT vendor_id) FROM tie_event_withdrawals WHERE status IN ('REQUESTED', 'PROCESSING')", 'One business asked for its money', '# businesses asked for their money', 'Pay them', 'admin/finance/settlements.php');
    $add('oddpay', 'payments.view', 'uthenga_payment_audit_log', "SELECT COUNT(DISTINCT a.intent_ref) FROM uthenga_payment_audit_log a WHERE a.action IN ('verify_amount_mismatch', 'paid_after_close') AND NOT EXISTS (SELECT 1 FROM uthenga_payment_audit_log d WHERE d.intent_ref = a.intent_ref AND d.action = 'dealt_with' AND d.id > a.id)", 'One payment needs a person to look at it', '# payments need a person to look at them', 'Look at them', 'admin/reconciliation.php#odd');
    $add('stock', 'shop.view', 'shop_products', "SELECT COUNT(*) FROM shop_products WHERE deleted_at IS NULL AND status IN ('active','out_of_stock') AND stock_quantity <= low_stock_threshold", 'One drink is running out', '# drinks are running out', 'Update stock', 'admin/shop-prices.php');
    if (uthenga_column_exists('shop_products', 'price_checked')) $add('prices', 'shop.view', 'shop_products', "SELECT COUNT(*) FROM shop_products WHERE deleted_at IS NULL AND status = 'active' AND price_checked = 0", 'One drink price has not been confirmed', '# drink prices have not been confirmed', 'Confirm them', 'admin/shop-prices.php');
    return $queue;
}

/** Things only the owner can finish. Empty when the site is fully set up. */
function office_setup(): array
{
    require_once __DIR__ . '/../../includes/financial_controls.php';
    $todo = [];
    if (uthenga_env('UTHENGA_SUPER_ADMIN_EMAIL', '') === '') $todo[] = ['Choose your own super admin and admin passwords.', 'The starter accounts are public on GitHub, so anyone could try them. Run scripts/set_staff.php in the cPanel Terminal.'];
    if (uthenga_env('UTHENGA_SMTP_HOST', '') === '') $todo[] = ['Set up email sending.', 'Sign-up codes go through the shared server, so some can land in spam and Outlook addresses are refused. Run scripts/set_mail.php in the cPanel Terminal.'];
    if (!uthenga_financial_callback_commit_allowed()) $todo[] = ['Online payment is off.', 'Customers can book, and shop orders are cash only. Test PayChangu first, then switch it on.'];
    require_once __DIR__ . '/../../includes/pictures.php';
    if (!ut_pictures_service()) $todo[] = ['Turn on the automatic picture check.', 'Until then every picture a business adds waits for you under Pictures to check. It is a free service. Run scripts/set_picture_check.php in the cPanel Terminal.'];
    if (uthenga_usd_rate() <= 0) $todo[] = ['Dollar prices are off.', 'Set how many kwacha a dollar costs under Charges and boosts.'];
    return $todo;
}

/** Menu entry => the queue items it answers. */
const OFFICE_MENU_COUNTS = ['admin-bookings' => ['refunds'], 'admin-vendors' => ['vendors', 'papers', 'payouts'], 'admin-pictures' => ['pictures'], 'admin-flagged' => ['flagged'], 'admin-support' => ['support'], 'admin-signups' => ['signups'], 'admin-shop' => ['shop'], 'admin-rides' => ['rides'], 'admin-settlements' => ['owed'], 'admin-terms' => ['posters'], 'admin-reconciliation' => ['oddpay']];

/** One name per page, so the menu, the heading and the tab agree. Pages about one record keep their own heading. */
const OFFICE_TITLES = [
    'dashboard.php' => 'Overview', 'bookings.php' => 'Bookings', 'vendors.php' => 'Businesses', 'pictures.php' => 'Pictures to check', 'flagged.php' => 'Reported pages', 'support.php' => 'Support', 'uthenga-ai.php' => 'Uthenga AI', 'signups.php' => 'Waiting for a code', 'stays.php' => 'Accommodation', 'transport.php' => 'Transport',
    'rides.php' => 'Drivers and cars', 'shop.php' => 'Shop', 'shop-prices.php' => 'Prices, stock and photos', 'popup_manager.php' => 'Home page notice', 'marketing.php' => 'News by email', 'whats-on.php' => 'Home page posters', 'teams.php' => 'Teams and logos', 'payment-services.php' => 'Accounts and services', 'payments.php' => 'Payments', 'transactions.php' => 'Transactions',
    'income.php' => 'Income', 'money-terms.php' => 'Charges and boosts', 'settlements.php' => 'Paying businesses', 'reconciliation.php' => 'Reconciliation', 'reports.php' => 'Reports', 'transaction-stats.php' => 'Transaction figures',
    'event-organizer-analytics.php' => 'Event figures', 'users.php' => 'Staff accounts', 'security.php' => 'Security', 'system-monitor.php' => 'Health', 'logs.php' => 'Audit log', 'audit-logs.php' => 'Audit log',
    'settings.php' => 'Settings', 'profile.php' => 'My profile', 'notifications.php' => 'Alerts', 'analytics.php' => 'Site figures', 'announcements.php' => 'Announcements', 'blog.php' => 'Travel stories', 'advertisements.php' => 'Adverts',
];

/** A download starts clean: nothing of the page may be in the file. */
function office_drop_page(): void
{
    while (ob_get_level() > 0) ob_end_clean();
}

/** One set of money figures, so every page of the office says the same. @return array<string,float> */
function office_money(): array
{
    static $m = null;
    if ($m !== null) return $m;
    $sum = static fn(string $sql): float => (float) (dbQueryOne($sql)['v'] ?? 0);
    $ledger = uthenga_table_exists('uthenga_vendor_payable_ledger');
    $charges = uthenga_charge_totals();
    return $m = [
        'bookings' => $sum("SELECT COALESCE(SUM(total_price), 0) AS v FROM bookings WHERE LOWER(payment_status) = 'paid' AND LOWER(booking_status) <> 'cancelled'"),
        'shop' => $sum("SELECT COALESCE(SUM(total_amount), 0) AS v FROM shop_orders WHERE payment_status = 'paid'"),
        'online' => $sum("SELECT COALESCE(SUM(amount), 0) AS v FROM transactions WHERE LOWER(status) IN ('success', 'paid')"),
        'fee' => $charges['fee'], 'tax' => $charges['tax'],
        'owed' => $ledger ? $sum("SELECT COALESCE(SUM(m), 0) AS v FROM (SELECT GREATEST(SUM(net_payable), 0) AS m FROM uthenga_vendor_payable_ledger WHERE payout_status = 'PENDING' GROUP BY vendor_id) x") : 0.0,
        'sent' => $ledger ? $sum("SELECT COALESCE(SUM(net_payable), 0) AS v FROM uthenga_vendor_payable_ledger WHERE payout_status <> 'PENDING'") : 0.0,
    ];
}

/** Log details in words instead of codes. */
function office_detail(string $detail): string
{
    $words = ['result=success' => 'Signed in', 'reason=account_not_found' => 'No such account', 'reason=invalid_credentials' => 'Wrong password', 'reason=non_admin_role' => 'Not a staff account', 'reason=account_disabled' => 'Account is paused', 'reason=authentication_service_error' => 'Sign-in was not working',
        'permission=reauthentication_failed' => 'Typed a wrong password when asked again', 'Successful login for ' => 'Signed in as ', 'Successful two-factor authentication.' => 'Typed the code from their phone', 'New vendor application submitted for ' => 'Wants to join: ', 'result=challenge_issued' => 'Password was right, waiting for the code'];
    $detail = strtr($detail, $words);
    $detail = preg_replace_callback('/permission=([a-z_.]+)/', static fn(array $m): string => 'Tried something they may not do: ' . lcfirst(adminPermissionRegistry()[$m[1]]['label'] ?? str_replace(['.', '_'], ' ', $m[1])), $detail);
    $detail = preg_replace('/^category=\w+$/', 'Typed their password again', $detail);
    // Older entries carry account numbers. The person who did it is already named beside them.
    $detail = ucfirst(preg_replace(['/^Admin(istrator)? \([^)]*\) /', '/ for vendor: [A-Za-z0-9_-]+\.?/', '/ (and verified )?vendor: ([A-Za-z0-9_-]+)/', '/settlement destination/'], ['', ' of a business.', '$1 a business.', 'payout details'], $detail));
    return trim(preg_replace('/\s*\bip[=:] ?([0-9a-f.:]+)/i', ', from $1', $detail), ' ,');
}

/** What was done, in the words the office uses now. Older entries keep their meaning. */
function office_action(string $action): string
{
    return ['Admin Login' => 'Signed in', 'Admin Logout' => 'Signed out', 'User Login' => 'Signed in', 'Failed Admin Login' => 'Wrong password', 'Admin Login Failed' => 'Could not sign in', 'Admin Login Denied' => 'Could not sign in', 'Admin Access Denied' => 'Not allowed', 'Admin Reauthenticated' => 'Password typed again', 'Admin 2FA Challenge' => 'Asked for the code', 'Vendor Payment Profile Verified' => 'Payout details agreed', 'Vendor Payment Profile Rejected' => 'Payout details refused', '2FA Authenticated' => 'Code accepted', '2FA Backup Code Used' => 'Spare code used',
        '2FA Enabled' => 'Turned on sign-in codes', '2FA Disabled' => 'Turned off sign-in codes', 'Vendor Registration' => 'Business signed up', 'Customer Registration' => 'Customer signed up', 'Vendor Rejected' => 'Business refused', 'Vendor Approved' => 'Business approved', 'Admin Booking Update' => 'Booking changed', 'Cancelled Booking' => 'Booking cancelled',
        'Created Support Ticket' => 'Asked for help', 'Resolved Support Ticket' => 'Question closed'][$action] ?? ucfirst(strtolower(str_replace('_', ' ', $action)));
}

function office_role(string $role): string
{
    return [ROLE_SUPER_ADMIN => 'Super admin', ROLE_ADMIN => 'Admin', 'Guest' => 'Not signed in', 'System' => 'The website', 'Hotel/Lodge Manager' => 'Lodge', 'Transport Provider' => 'Transport business', 'Event Organizer' => 'Event organiser', 'Tour Operator' => 'Tour operator', 'Vendor' => 'Business'][$role] ?? $role;
}

/** A stored time as Malawi clock time. */
function office_when(mixed $utc, string $empty = 'Not yet'): string
{
    return $utc ? uthenga_local_time((string) $utc, 'j M Y, H:i') : $empty;
}
