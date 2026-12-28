<?php
/**
 * Signs in as every kind of user on the REHEARSAL copy and opens their pages.
 *   walk.php <php_app folder> <base address>
 * It gives those users a throwaway password, so it refuses any other database.
 */
if (PHP_SAPI !== 'cli') exit;
[, $app, $base] = $argv;
require $app . '/config.php';
require_once $app . '/db.php';
if (DB_NAME !== 'uthenga_rehearsal') exit("walk.php only runs on the rehearsal copy\n");
$pass = bin2hex(random_bytes(12)) . 'Aa1!';
$bad = $seen = 0;

function open(string $url, string $jar, ?array $post = null): array {
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 40, CURLOPT_USERAGENT => 'Uthenga rehearsal'] + ($post ? [CURLOPT_POSTFIELDS => http_build_query($post)] : []));
    $body = (string) curl_exec($c);
    return [(int) curl_getinfo($c, CURLINFO_RESPONSE_CODE), $body, (string) curl_getinfo($c, CURLINFO_EFFECTIVE_URL)];
}
$wrong = static fn(int $code, string $body): bool => $code >= 500 || (bool) preg_match('/Service temporarily unavailable|data-error="5|Fatal error|Uncaught |SQLSTATE|<b>Warning/', $body);

$vendor = ['vendor/portal.php', 'vendor/portal.php?tab=bookings', 'vendor/portal.php?tab=customers', 'vendor/portal.php?tab=money', 'vendor/portal.php?tab=reviews', 'vendor/tickets.php', 'vendor/scan-tickets.php', 'vendor/get-paid.php', 'vendor/boost.php', 'vendor/promo-codes.php', 'vendor/payment-settings.php', 'vendor/events-control-center.php', 'vendor/accommodation-control-center.php', 'vendor/bus-control-center.php', 'vendor/tours-control-center.php', 'vendor/taxi.php', 'profile.php', 'support.php'];
$customer = ['dashboard.php', 'dashboard.php?tab=payments', 'dashboard.php?tab=saved', 'shop-orders.php', 'shop-cart.php', 'profile.php', 'bookings.php', 'wishlist.php', 'vouchers.php', 'referral.php', 'payment-methods.php', 'support.php', 'ai/chat.php'];
preg_match_all("/'href' => '([^']+)'/", (string) file_get_contents($app . '/admin/includes/admin_sidebar.php'), $m);
$office = [...$m[1], 'admin/shop-prices.php', 'admin/notifications.php'];

// Pages anyone can open, with a real listing of each kind.
$public = ['', 'events.php', 'hotels.php', 'transport.php', 'bus-tickets.php', 'taxi.php', 'tours.php', 'tourism.php', 'shop.php', 'about.php', 'contact.php', 'ai/chat.php', 'ai/chat.php?q=Bus%20fare%20from%20Blantyre%20to%20Lilongwe', 'bus-tickets.php?from=Lilongwe&to=Mzuzu', 'events.php?group=sports', 'whats-on.php?id=coach-sososo', 'whats-on.php?id=coach-kwezy'];
foreach (dbQuery("SELECT listing_type AS t, MIN(id) AS id FROM listings WHERE is_active = 1 GROUP BY listing_type") as $l) {
    require_once $app . '/includes/catalog.php';
    $public[] = marketplace_detail_url(['type' => $l['t'], 'id' => $l['id']]);
}

$walk = static function (string $who, array $pages, string $jar) use ($base, $wrong, &$bad, &$seen): void {
    foreach ($pages as $page) {
        [$code, $body] = open($base . '/' . $page, $jar);
        $seen++;
        if ($wrong($code, $body)) { $bad++; echo "  BAD  $code  $who  /$page\n"; }
    }
};
$walk('visitor', $public, tempnam(sys_get_temp_dir(), 'uw'));

$people = [];
if ($u = dbQueryOne("SELECT u.id, u.email FROM users u WHERE u.role = 'Customer' ORDER BY (SELECT COUNT(*) FROM bookings b WHERE b.customer_id = u.id) DESC LIMIT 1")) $people[] = ['customer', $u, 'login.php', $customer];
foreach (dbQuery("SELECT l.listing_type AS t, MIN(l.vendor_id) AS id FROM listings l INNER JOIN users u ON u.id = l.vendor_id GROUP BY l.listing_type") as $l) {
    $people[] = [$l['t'] . ' business', dbQueryOne('SELECT id, email FROM users WHERE id = ?', [$l['id']]), 'login.php', $vendor];
}
if ($u = dbQueryOne("SELECT id, email FROM users WHERE role = 'Super Administrator' ORDER BY created_at LIMIT 1")) $people[] = ['super admin', $u, 'admin/super-login.php', $office];
if ($u = dbQueryOne("SELECT id, email FROM users WHERE role = 'Administrator' ORDER BY created_at LIMIT 1")) $people[] = ['admin', $u, 'admin/login.php', $office];
foreach ($people as [$who, $u, $door, $pages]) {
    dbExecute('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
    $jar = tempnam(sys_get_temp_dir(), 'uw');
    [, $form] = open($base . '/' . $door, $jar);
    $fields = [];
    if (preg_match_all('/<input[^>]*type="hidden"[^>]*>/i', $form, $h)) foreach ($h[0] as $tag) if (preg_match('/name="([^"]+)"/', $tag, $n) && preg_match('/value="([^"]*)"/', $tag, $v)) $fields[$n[1]] = html_entity_decode($v[1]);
    [$code, $body, $at] = open($base . '/' . $door, $jar, ['email' => $u['email'], 'password' => $pass] + $fields);
    if ($wrong($code, $body)) { $bad++; echo "  BAD  $code  $who  signing in\n"; }
    if (str_contains($at, 'login')) { $bad++; echo "  BAD  $who could not sign in\n"; continue; }
    $walk($who, $pages, $jar);
}
echo "Opened $seen pages as " . (count($people) + 1) . " kinds of user, $bad wrong\n";
exit($bad ? 1 : 0);
