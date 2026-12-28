<?php
/** The drinks shop: orders first, then what is on sale, the kinds of drink, the riders and the rules. One part at a time. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/shop_helpers.php';
require_once __DIR__ . '/../includes/image_upload.php';
requireAdminPermission('shop.view');

$owner = currentRole() === ROLE_SUPER_ADMIN;
$may = adminHasPermission('shop.manage');
$parts = ['orders' => 'Orders', 'products' => 'Drinks', 'categories' => 'Kinds', 'riders' => 'Riders', 'carts' => 'Carts'] + ($owner ? ['settings' => 'Delivery and payment'] : []);
$section = isset($parts[$_GET['section'] ?? '']) ? (string) $_GET['section'] : 'orders';
$error = '';
$text = static fn(string $key, int $max): ?string => mb_substr(trim((string) ($_POST[$key] ?? '')), 0, $max) ?: null;
$money = static function (string $key, bool $needed = false): ?float {
    $typed = str_replace([',', ' '], '', trim((string) ($_POST[$key] ?? '')));
    if ($typed === '' && !$needed) return null;
    if (!is_numeric($typed) || (float) $typed < 0 || ($needed && (float) $typed <= 0)) throw new RuntimeException('Enter the price as a number, like 3500.');
    return round((float) $typed, 2);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAdminPermission('shop.manage');
    $do = (string) ($_POST['do'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    try {
        if (!validateCsrf()) throw new RuntimeException('Your session has expired. Please try again.');
        if ($do === 'move') {
            uthenga_shop_move_order($id, (string) ($_POST['status'] ?? ''), (int) ($_POST['rider'] ?? 0) ?: null, !empty($_POST['cash_collected']), (string) $_SESSION['user_id']);
            $said = 'Saved. The customer has been told.';
        } elseif ($do === 'product') {
            $name = $text('name', 220) ?? throw new RuntimeException('Enter the name of the drink.');
            $kind = (int) ($_POST['category_id'] ?? 0);
            if (!dbQueryOne('SELECT id FROM shop_categories WHERE id = ?', [$kind])) throw new RuntimeException('Choose what kind of drink it is.');
            $price = $money('price', true);
            $picture = ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? null : uthenga_store_image($_FILES['image'], 'shop');
            dbExecute(
                'INSERT INTO shop_products (category_id, sku, name, slug, short_description, brand, unit_label, price, stock_quantity, low_stock_threshold, primary_image_url, requires_age_verification, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$kind, 'SKU-' . strtoupper(bin2hex(random_bytes(3))), $name, uthenga_shop_unique_slug('shop_products', uthenga_shop_slugify($name)), $text('about', 300), $text('brand', 120), $text('size', 80), $price,
                    max(0, (int) ($_POST['stock'] ?? 0)), max(0, (int) ($_POST['low'] ?? 5)), $picture, empty($_POST['adult']) ? 0 : 1, (int) ($_POST['stock'] ?? 0) > 0 ? 'active' : 'out_of_stock', $_SESSION['user_id']]
            );
            $new = (int) dbLastId();
            if (uthenga_column_exists('shop_products', 'price_checked')) dbExecute('UPDATE shop_products SET price_checked = 1 WHERE id = ?', [$new]);
            logAction('Drink added to the shop', $name);
            $said = $name . ' is in the shop.';
        } elseif ($do === 'product-off') {
            dbExecute("UPDATE shop_products SET deleted_at = NOW(), status = 'archived' WHERE id = ? AND deleted_at IS NULL", [$id]);
            logAction('Drink taken off the shop', 'Product ' . $id);
            $said = 'Taken off the shop. You can put it back at the end of the list.';
        } elseif ($do === 'product-on') {
            dbExecute("UPDATE shop_products SET deleted_at = NULL, status = IF(stock_quantity > 0, 'active', 'out_of_stock') WHERE id = ?", [$id]);
            logAction('Drink put back in the shop', 'Product ' . $id);
            $said = 'Back in the shop.';
        } elseif ($do === 'category') {
            $name = $text('name', 160) ?? throw new RuntimeException('Enter a name, like Beer.');
            $set = [$name, max(0, (int) ($_POST['sort_order'] ?? 0)), empty($_POST['is_active']) ? 0 : 1];
            if ($id) dbExecute('UPDATE shop_categories SET name = ?, sort_order = ?, is_active = ? WHERE id = ?', [...$set, $id]);
            else dbExecute('INSERT INTO shop_categories (name, sort_order, is_active, slug, created_by) VALUES (?, ?, ?, ?, ?)', [...$set, uthenga_shop_unique_slug('shop_categories', uthenga_shop_slugify($name)), $_SESSION['user_id']]);
            $said = $id ? 'Saved.' : $name . ' is added.';
        } elseif ($do === 'rider') {
            $name = $text('name', 180) ?? throw new RuntimeException('Enter the rider’s name.');
            $phone = $text('phone', 30);
            if (!$phone || !preg_match('/^[0-9+()\-\s]{7,30}$/', $phone)) throw new RuntimeException('Enter the rider’s phone number.');
            $state = (string) ($_POST['availability'] ?? 'available');
            $works = $state !== 'left';
            $free = $state === 'off' ? 'offline' : 'available';
            if ($id) {
                dbExecute("UPDATE delivery_riders SET name = ?, phone_number = ?, bike_registration = ?, status = ?, availability = IF(? = BINARY 'available' AND (SELECT COUNT(*) FROM shop_orders WHERE assigned_rider_id = ? AND order_status IN ('assigned_to_rider', 'out_for_delivery')) > 0, BINARY 'busy', ?) WHERE id = ?",
                    [$name, $phone, $text('bike', 60), $works ? 'active' : 'inactive', $free, $id, $free, $id]);
            } else {
                dbExecute("INSERT INTO delivery_riders (rider_code, name, phone_number, bike_registration, availability, status) VALUES (?, ?, ?, ?, ?, 'active')", ['RDR-' . strtoupper(bin2hex(random_bytes(4))), $name, $phone, $text('bike', 60), $free]);
            }
            $said = $id ? 'Saved.' : $name . ' is added.';
        } elseif ($do === 'settings' && $owner) {
            $tax = (float) ($_POST['tax_rate_percent'] ?? 0);
            if ($tax < 0 || $tax > 100) throw new RuntimeException('Tax must be between 0 and 100.');
            $fields = ['delivery_fee_mwk' => ['number', $money('delivery_fee_mwk') ?? 0], 'free_delivery_threshold_mwk' => ['number', $money('free_delivery_threshold_mwk') ?? 0], 'tax_rate_percent' => ['number', $tax],
                'shop_name' => ['string', $text('shop_name', 120) ?? 'Uthenga Shop'], 'shop_tagline' => ['string', $text('shop_tagline', 200) ?? '']];
            foreach (['cod', 'bank_transfer', 'tnm_mpamba', 'airtel_money', 'paychangu'] as $way) $fields[$way . '_enabled'] = ['boolean', empty($_POST[$way . '_enabled']) ? 0 : 1];
            foreach ($fields as $key => [$type, $value]) {
                dbExecute('INSERT INTO shop_settings (setting_key, setting_value, value_type, updated_by) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), value_type = VALUES(value_type), updated_by = VALUES(updated_by)', [$key, (string) $value, $type, $_SESSION['user_id']]);
            }
            logAction('Shop settings changed', '');
            $said = 'Saved.';
        } else throw new RuntimeException('That did not work. Please try again.');
        $_SESSION['admin_notice'] = $said;
        redirect(BASE_URL . 'admin/shop.php?' . http_build_query(array_filter(['section' => $section, 'show' => (string) ($_GET['show'] ?? ''), 'q' => (string) ($_GET['q'] ?? '')])));
    } catch (PDOException $fault) { throw $fault; // never shown to staff: it is logged and they see a plain page
    } catch (RuntimeException $problem) { $error = $problem->getMessage(); }
}

$notice = $_SESSION['admin_notice'] ?? ''; unset($_SESSION['admin_notice']);
$pageTitle = 'Shop';
$activeNav = 'admin-shop';
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
$q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
$again = static fn(string $key, string $default = ''): string => e((string) ($_POST[$key] ?? $default));
require_once __DIR__ . '/includes/admin_header.php';
?>
<div class="page-header"><div><h1 class="page-title">Shop</h1><p class="text-muted">Pack and send orders, and look after the drinks.</p></div>
  <div><a class="btn btn-secondary btn-sm" href="<?= BASE_URL ?>admin/shop-prices.php">Prices, stock and photos</a> <a class="btn btn-secondary btn-sm" href="<?= PUBLIC_BASE_URL ?>shop.php" target="_blank" rel="noopener">See the shop</a></div></div>
<nav class="adm-tabs" aria-label="Parts of the shop"><?php foreach ($parts as $key => $label): ?><a href="?section=<?= $key ?>" <?= $section === $key ? 'aria-current="page"' : '' ?>><?= $label ?></a><?php endforeach; ?></nav>
<?php if ($notice !== ''): ?><div class="alert alert-success" role="status"><?= e($notice) ?></div><?php endif; if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>

<?php if ($section === 'orders'):
    $groups = ['open' => ['To pack', "order_status IN ('pending','confirmed','preparing')"], 'road' => ['On the way', "order_status IN ('assigned_to_rider','out_for_delivery')"], 'done' => ['Delivered', "order_status = 'delivered'"], 'cancelled' => ['Cancelled', "order_status = 'cancelled'"]];
    $show = isset($groups[$_GET['show'] ?? '']) ? (string) $_GET['show'] : 'open';
    $counts = array_map(static fn(array $g): int => dbCount("SELECT COUNT(*) FROM shop_orders WHERE {$g[1]}"), $groups);
    $find = '%' . addcslashes($q, '%_\\') . '%';
    // Searching looks through every order, whatever state it is in.
    $orders = $q !== ''
        ? dbQuery('SELECT * FROM shop_orders WHERE order_number LIKE ? OR customer_name LIKE ? OR customer_phone LIKE ? ORDER BY placed_at DESC LIMIT 100', [$find, $find, $find])
        : dbQuery("SELECT * FROM shop_orders WHERE {$groups[$show][1]} ORDER BY placed_at " . ($show === 'open' || $show === 'road' ? 'ASC' : 'DESC') . ' LIMIT 100');
    $inside = [];
    if ($orders) foreach (dbQuery('SELECT order_id, product_name, quantity FROM shop_order_items WHERE order_id IN (' . implode(',', array_map(static fn($o) => (int) $o['id'], $orders)) . ') ORDER BY id') as $i) $inside[(int) $i['order_id']][] = (int) $i['quantity'] . ' × ' . $i['product_name'];
    $riders = dbQuery("SELECT id, name, availability FROM delivery_riders WHERE status = 'active' ORDER BY FIELD(availability, 'available', 'busy', 'offline', 'inactive'), name");
    $riderName = array_column(dbQuery('SELECT id, name FROM delivery_riders'), 'name', 'id');
    $tags = ['pending' => 'badge-pending', 'delivered' => 'badge-approved', 'cancelled' => 'badge-cancelled'];
    ?>
  <div class="shop-bar"><p class="shop-show"><?php foreach ($groups as $key => [$label]): ?><a href="?section=orders&amp;show=<?= $key ?>" <?= $q === '' && $show === $key ? 'aria-current="true"' : '' ?>><?= $label ?> <b><?= number_format($counts[$key]) ?></b></a><?php endforeach; ?></p>
    <form method="get" class="ws-filter"><input type="hidden" name="section" value="orders"><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Order number, name or phone" aria-label="Find an order"><button class="btn btn-secondary">Find</button></form></div>
  <?php if (!$orders): ?><p class="cx-none"><?= $q !== '' ? 'No order matches “' . e($q) . '”.' : ['open' => 'Nothing to pack. New orders show up here.', 'road' => 'No order is on the way.', 'done' => 'Nothing has been delivered yet.', 'cancelled' => 'No order has been cancelled.'][$show] ?></p><?php endif; ?>
  <?php foreach ($orders as $o): $state = (string) $o['order_status']; $paid = $o['payment_status'] === 'paid'; $cash = $o['payment_method'] === 'cash_on_delivery'; ?>
  <article class="shop-order">
    <div><h2><a href="<?= BASE_URL ?>admin/shop-order.php?id=<?= (int) $o['id'] ?>"><?= e($o['order_number']) ?></a></h2>
      <p class="text-muted"><?= e(office_when($o['placed_at'])) ?></p>
      <p><span class="badge <?= $tags[$state] ?? 'badge-active' ?>"><?= e(['pending' => 'New', 'confirmed' => 'Confirmed', 'preparing' => 'Being packed', 'assigned_to_rider' => 'With the rider', 'out_for_delivery' => 'On the way', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled'][$state] ?? $state) ?></span></p></div>
    <div><ul><?php foreach ($inside[(int) $o['id']] ?? [] as $line): ?><li><?= e($line) ?></li><?php endforeach; ?></ul>
      <p><strong><?= uthenga_shop_money((float) $o['total_amount']) ?></strong> <?= $paid ? 'paid' : ($state === 'cancelled' ? 'not paid' : ($cash ? 'to collect in cash' : 'not paid yet')) ?></p></div>
    <div><strong><?= e($o['customer_name']) ?></strong><br><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string) $o['customer_phone'])) ?>"><?= e($o['customer_phone']) ?></a><br><?= e($o['delivery_address']) ?>
      <?php if ($o['delivery_instructions']): ?><br><span class="text-muted"><?= e($o['delivery_instructions']) ?></span><?php endif; if ($o['assigned_rider_id']): ?><br>Rider: <?= e($riderName[$o['assigned_rider_id']] ?? '') ?><?php endif; ?></div>
    <div><?php if ($may && !$paid && !$cash && !in_array($state, ['cancelled', 'delivered'], true)): ?><p class="text-muted">Wait for the payment before you pack it.</p>
      <?php elseif ($may && in_array($state, ['pending', 'confirmed'], true)): $next = $state === 'pending' ? ['confirmed', 'Confirm'] : ['preparing', 'Start packing']; ?>
        <form method="post"><?= $csrf ?><input type="hidden" name="do" value="move"><input type="hidden" name="id" value="<?= (int) $o['id'] ?>"><button class="btn btn-primary" name="status" value="<?= $next[0] ?>"><?= $next[1] ?></button></form>
      <?php elseif ($may && in_array($state, ['preparing', 'assigned_to_rider'], true)): ?>
        <?php if (!$riders): ?><p><a href="?section=riders">Add a rider</a> to send it.</p><?php else: ?>
        <form method="post"><?= $csrf ?><input type="hidden" name="do" value="move"><input type="hidden" name="id" value="<?= (int) $o['id'] ?>"><label class="form-label" for="r<?= (int) $o['id'] ?>">Who is taking it?</label><select class="form-control" id="r<?= (int) $o['id'] ?>" name="rider" required><option value="">Choose a rider</option><?php foreach ($riders as $r): ?><option value="<?= (int) $r['id'] ?>" <?= (int) $r['id'] === (int) $o['assigned_rider_id'] ? 'selected' : '' ?>><?= e($r['name'] . ['available' => '', 'busy' => ', on a delivery', 'offline' => ', off work'][$r['availability']] ?? '') ?></option><?php endforeach; ?></select><button class="btn btn-primary" name="status" value="out_for_delivery">Send it out</button></form><?php endif; ?>
      <?php elseif ($may && $state === 'out_for_delivery'): ?>
        <form method="post"><?= $csrf ?><input type="hidden" name="do" value="move"><input type="hidden" name="id" value="<?= (int) $o['id'] ?>"><input type="hidden" name="rider" value="<?= (int) $o['assigned_rider_id'] ?>"><?php if (!$paid): ?><label class="adm-check"><input type="checkbox" name="cash_collected" value="1" required> The rider brought <?= uthenga_shop_money((float) $o['total_amount']) ?></label><?php endif; ?><button class="btn btn-primary" name="status" value="delivered">It is delivered</button></form>
      <?php endif; ?></div>
  </article><?php endforeach; ?>

<?php elseif ($section === 'products'):
    $low = ($_GET['show'] ?? '') === 'low';
    $where = 'p.deleted_at IS NULL'; $args = [];
    if ($low) $where .= ' AND p.stock_quantity <= p.low_stock_threshold';
    if ($q !== '') { $where .= ' AND (p.name LIKE ? OR p.brand LIKE ? OR c.name LIKE ?)'; $find = '%' . addcslashes($q, '%_\\') . '%'; $args = [$find, $find, $find]; }
    $products = dbQuery("SELECT p.id, p.name, p.unit_label, p.price, p.stock_quantity, p.low_stock_threshold, p.status, p.primary_image_url, c.name AS kind FROM shop_products p LEFT JOIN shop_categories c ON c.id = p.category_id WHERE {$where} ORDER BY c.sort_order, c.name, p.name", $args);
    $off = dbQuery('SELECT id, name, unit_label, deleted_at FROM shop_products WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC LIMIT 100');
    $kinds = dbQuery('SELECT id, name FROM shop_categories ORDER BY sort_order, name');
    ?>
  <div class="shop-bar"><p class="shop-show"><a href="?section=products" <?= $low ? '' : 'aria-current="true"' ?>>All drinks</a><a href="?section=products&amp;show=low" <?= $low ? 'aria-current="true"' : '' ?>>Running out <b><?= dbCount("SELECT COUNT(*) FROM shop_products WHERE deleted_at IS NULL AND stock_quantity <= low_stock_threshold") ?></b></a></p>
    <form method="get" class="ws-filter"><input type="hidden" name="section" value="products"><?php if ($low): ?><input type="hidden" name="show" value="low"><?php endif; ?><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Name, brand or kind" aria-label="Find a drink"><button class="btn btn-secondary">Find</button></form></div>
  <?php if (!$products): ?><p class="cx-none"><?= $q !== '' ? 'No drink matches “' . e($q) . '”.' : ($low ? 'Every drink has enough stock.' : 'There are no drinks in the shop. Add the first one below.') ?></p><?php else: ?>
  <div class="ws-scroll"><table class="ws-table shop-drinks"><thead><tr><th>Drink</th><th>Kind</th><th class="num">Price</th><th class="num">Left</th><th><span class="sr-only">Change it</span></th></tr></thead><tbody>
    <?php foreach ($products as $p): ?><tr>
      <td><div class="shop-pic"><?php if ($p['primary_image_url']): ?><img src="<?= e(uthenga_shop_asset_url((string) $p['primary_image_url'])) ?>" alt="" loading="lazy" width="44" height="56"><?php else: ?><span></span><?php endif; ?><div><strong><?= e($p['name']) ?></strong><small><?= e((string) $p['unit_label']) ?></small></div></div></td>
      <td><?= e((string) ($p['kind'] ?? 'None')) ?></td><td class="num"><?= (float) $p['price'] > 0 ? uthenga_shop_money((float) $p['price']) : 'No price' ?></td>
      <td class="num"><?php if ($p['status'] === 'draft'): ?><span class="badge badge-pending">Not on sale</span><?php elseif ((int) $p['stock_quantity'] <= (int) $p['low_stock_threshold']): ?><span class="badge badge-pending"><?= (int) $p['stock_quantity'] ?: 'None' ?></span><?php else: ?><?= number_format((int) $p['stock_quantity']) ?><?php endif; ?></td>
      <td class="adm-do"><a class="btn btn-secondary btn-sm" href="<?= BASE_URL ?>admin/shop-product.php?id=<?= (int) $p['id'] ?>">Change</a><?php if ($may): ?> <form method="post"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><button class="btn btn-secondary btn-sm" name="do" value="product-off">Take off</button></form><?php endif; ?></td>
    </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
  <?php if ($may): ?><section><h2 id="add">Add a drink</h2>
  <form method="post" enctype="multipart/form-data" class="glass-panel adm-car"><?= $csrf ?><input type="hidden" name="do" value="product">
    <label>Name<input class="form-control" name="name" maxlength="220" required placeholder="Carlsberg Green" value="<?= $again('name') ?>"></label>
    <label>Size<input class="form-control" name="size" maxlength="80" placeholder="330 ml bottle" value="<?= $again('size') ?>"></label>
    <label>Kind<select class="form-control" name="category_id" required><option value="">Choose</option><?php foreach ($kinds as $k): ?><option value="<?= (int) $k['id'] ?>" <?= $again('category_id') === (string) $k['id'] ? 'selected' : '' ?>><?= e($k['name']) ?></option><?php endforeach; ?></select></label>
    <label>Brand, if it has one<input class="form-control" name="brand" maxlength="120" value="<?= $again('brand') ?>"></label>
    <label>Price in kwacha<input class="form-control" name="price" inputmode="decimal" required value="<?= $again('price') ?>"></label>
    <label>How many you have<input class="form-control" type="number" min="0" name="stock" required value="<?= $again('stock') ?>"></label>
    <label>Warn me when this many are left<input class="form-control" type="number" min="0" name="low" value="<?= $again('low', '5') ?>"></label>
    <label>Picture<input class="form-control" type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
    <label>A few words about it<input class="form-control" name="about" maxlength="300" value="<?= $again('about') ?>"></label>
    <label class="adm-check"><input type="checkbox" name="adult" value="1" <?= !$_POST || !empty($_POST['adult']) ? 'checked' : '' ?>> Only for people over 18</label>
    <button class="btn btn-primary">Add it to the shop</button></form></section><?php endif; ?>
  <?php if ($off): ?><section><h2>Taken off the shop</h2><ul class="shop-off"><?php foreach ($off as $p): ?><li><span><strong><?= e($p['name']) ?></strong> <?= e((string) $p['unit_label']) ?><small><?= e(office_when($p['deleted_at'])) ?></small></span><?php if ($may): ?><form method="post"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><button class="btn btn-secondary btn-sm" name="do" value="product-on">Put it back</button></form><?php endif; ?></li><?php endforeach; ?></ul></section><?php endif; ?>

<?php elseif ($section === 'categories'): ?>
  <p>Customers see these along the top of the shop, lowest number first. Untick one to hide it.</p>
  <?php foreach ([...dbQuery('SELECT c.*, (SELECT COUNT(*) FROM shop_products p WHERE p.category_id = c.id AND p.deleted_at IS NULL) AS n FROM shop_categories c ORDER BY c.sort_order, c.name'), ...($may ? [['id' => 0, 'name' => '', 'sort_order' => '', 'is_active' => 1, 'n' => null]] : [])] as $c): $row = 'k' . (int) $c['id']; ?>
  <?php if (!$c['id']): ?><h2>Add a kind</h2><?php endif; ?>
  <form method="post" class="shop-row"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
    <label>Name<input class="form-control" name="name" maxlength="160" required value="<?= e((string) $c['name']) ?>" <?= $may ? '' : 'disabled' ?>></label><label class="shop-row__n">Place<input class="form-control" type="number" min="0" name="sort_order" value="<?= e((string) $c['sort_order']) ?>" <?= $may ? '' : 'disabled' ?>></label>
    <label class="adm-check"><input type="checkbox" name="is_active" value="1" <?= $c['is_active'] ? 'checked' : '' ?> <?= $may ? '' : 'disabled' ?>> In the shop</label><span class="text-muted"><?= $c['n'] === null ? '' : (int) $c['n'] . ((int) $c['n'] === 1 ? ' drink' : ' drinks') ?></span>
    <?php if ($may): ?><button class="btn <?= $c['id'] ? 'btn-secondary' : 'btn-primary' ?>" name="do" value="category"><?= $c['id'] ? 'Save' : 'Add' ?></button><?php endif; ?></form><?php endforeach; ?>

<?php elseif ($section === 'riders'): ?>
  <?php foreach ([...dbQuery("SELECT r.*, (SELECT COUNT(*) FROM shop_orders o WHERE o.assigned_rider_id = r.id AND o.order_status = 'delivered') AS n FROM delivery_riders r ORDER BY r.status = 'active' DESC, r.name"), ...($may ? [['id' => 0, 'name' => '', 'phone_number' => '', 'bike_registration' => '', 'availability' => 'available', 'status' => 'active', 'n' => null]] : [])] as $r): $now = $r['status'] !== 'active' ? 'left' : (in_array($r['availability'], ['offline', 'inactive'], true) ? 'off' : 'available'); ?>
  <?php if (!$r['id']): ?><h2>Add a rider</h2><?php endif; ?>
  <form method="post" class="shop-row"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
    <label>Name<input class="form-control" name="name" maxlength="180" required value="<?= e($r['name']) ?>" <?= $may ? '' : 'disabled' ?>></label><label>Phone<input class="form-control" type="tel" name="phone" maxlength="30" required value="<?= e($r['phone_number']) ?>" <?= $may ? '' : 'disabled' ?>></label><label>Bike number<input class="form-control" name="bike" maxlength="60" value="<?= e((string) $r['bike_registration']) ?>" <?= $may ? '' : 'disabled' ?>></label>
    <label>Today<select class="form-control" name="availability" <?= $may ? '' : 'disabled' ?>><option value="available"><?= $r['availability'] === 'busy' ? 'On a delivery' : 'Working' ?></option><option value="off" <?= $now === 'off' ? 'selected' : '' ?>>Off work</option><?php if ($r['id']): ?><option value="left" <?= $now === 'left' ? 'selected' : '' ?>>Left the job</option><?php endif; ?></select></label>
    <span class="text-muted"><?= $r['n'] === null ? '' : number_format((int) $r['n']) . ' delivered' ?></span>
    <?php if ($may): ?><button class="btn <?= $r['id'] ? 'btn-secondary' : 'btn-primary' ?>" name="do" value="rider"><?= $r['id'] ? 'Save' : 'Add' ?></button><?php endif; ?></form><?php endforeach; ?>

<?php elseif ($section === 'carts'):
    $carts = dbQuery('SELECT p.name, p.unit_label, p.stock_quantity, SUM(c.quantity) AS n, COUNT(DISTINCT COALESCE(c.user_id, c.session_token)) AS people, MAX(c.updated_at) AS last FROM shop_cart_items c INNER JOIN shop_products p ON p.id = c.product_id GROUP BY p.id ORDER BY n DESC LIMIT 100'); ?>
  <p>Drinks people have put in a cart but not ordered yet. It shows what to keep in stock.</p>
  <?php if (!$carts): ?><p class="cx-none">Every cart is empty.</p><?php else: ?><div class="ws-scroll"><table class="ws-table"><thead><tr><th>Drink</th><th class="num">In carts</th><th class="num">People</th><th class="num">You have</th><th>Last added</th></tr></thead><tbody><?php foreach ($carts as $c): ?><tr><td><strong><?= e($c['name']) ?></strong><small><?= e((string) $c['unit_label']) ?></small></td><td class="num"><?= number_format((int) $c['n']) ?></td><td class="num"><?= number_format((int) $c['people']) ?></td><td class="num"><?= number_format((int) $c['stock_quantity']) ?></td><td><?= e(office_when($c['last'])) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>

<?php else: $s = uthenga_shop_settings(); ?>
  <form method="post" class="ws-form shop-rules"><?= $csrf ?><input type="hidden" name="do" value="settings">
    <label class="form-label" for="sf">Delivery, in kwacha</label><input class="form-control" id="sf" name="delivery_fee_mwk" inputmode="decimal" value="<?= e((string) (float) $s['delivery_fee_mwk']) ?>">
    <label class="form-label" for="st">Free delivery from this total</label><input class="form-control" id="st" name="free_delivery_threshold_mwk" inputmode="decimal" value="<?= e((string) (float) $s['free_delivery_threshold_mwk']) ?>">
    <label class="form-label" for="sx">Tax added to an order, %</label><input class="form-control" id="sx" type="number" step="0.01" min="0" max="100" name="tax_rate_percent" value="<?= e((string) (float) $s['tax_rate_percent']) ?>">
    <fieldset><legend>Ways to pay</legend><?php foreach (['cod' => 'Cash when it arrives', 'bank_transfer' => 'Bank transfer', 'tnm_mpamba' => 'TNM Mpamba', 'airtel_money' => 'Airtel Money', 'paychangu' => 'PayChangu'] as $way => $label): ?><label class="adm-check"><input type="checkbox" name="<?= $way ?>_enabled" value="1" <?= !empty($s[$way . '_enabled']) ? 'checked' : '' ?>> <?= $label ?></label><?php endforeach; ?></fieldset>
    <label class="form-label" for="sn">Name of the shop</label><input class="form-control" id="sn" name="shop_name" maxlength="120" value="<?= e($s['shop_name']) ?>">
    <label class="form-label" for="sg">Line under the name</label><input class="form-control" id="sg" name="shop_tagline" maxlength="200" value="<?= e($s['shop_tagline']) ?>">
    <button class="btn btn-primary">Save</button></form>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/admin_footer.php';
