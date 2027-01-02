<?php
/** One drink in the shop. Only what customers see, and what the shop needs to keep it in stock. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/shop_helpers.php';
require_once __DIR__ . '/../includes/image_upload.php';
requireAdminPermission('shop.view');

$id = (int) ($_GET['id'] ?? 0);
$drink = $id > 0 ? dbQueryOne('SELECT * FROM shop_products WHERE id = ?', [$id]) : null;
$pageTitle = $drink ? (string) $drink['name'] : 'Drink not found';
$activeNav = 'admin-shop';
if (!$drink) {
    http_response_code(404);
    require_once __DIR__ . '/includes/admin_header.php';
    echo '<h1>Drink not found</h1><p><a href="', BASE_URL, 'admin/shop.php?section=products">All drinks</a></p>';
    require_once __DIR__ . '/includes/admin_footer.php';
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAdminPermission('shop.manage');
    try {
        if (!validateCsrf()) throw new RuntimeException('Your session has expired. Please try again.');
        $text = static fn(string $key, int $max): ?string => mb_substr(trim((string) ($_POST[$key] ?? '')), 0, $max) ?: null;
        $name = $text('name', 220) ?? throw new RuntimeException('Enter the name of the drink.');
        $price = str_replace([',', ' '], '', trim((string) ($_POST['price'] ?? '')));
        $stock = (string) ($_POST['stock'] ?? '');
        $on = !empty($_POST['on_sale']);
        if (($on || $price !== '') && (!is_numeric($price) || (float) $price <= 0)) throw new RuntimeException('Enter the price as a number, like 3500.');
        if (!ctype_digit($stock)) throw new RuntimeException('Enter how many you have as a whole number.');
        if (!dbQueryOne('SELECT id FROM shop_categories WHERE id = ?', [(int) ($_POST['category_id'] ?? 0)])) throw new RuntimeException('Choose what kind of drink it is.');
        $set = ['name = ?', 'category_id = ?', 'brand = ?', 'unit_label = ?', 'price = ?', 'low_stock_threshold = ?', 'description = ?', 'requires_age_verification = ?'];
        $args = [$name, (int) $_POST['category_id'], $text('brand', 120), $text('size', 80), round((float) $price, 2), max(0, (int) ($_POST['low'] ?? 0)), $text('description', 4000), empty($_POST['adult']) ? 0 : 1];
        // Write the stock only if it was edited, so a sale made while this page was open is not undone.
        $left = $stock === (string) ($_POST['was'] ?? '') ? (int) $drink['stock_quantity'] : (int) $stock;
        if ($left !== (int) $drink['stock_quantity']) { $set[] = 'stock_quantity = ?'; $args[] = $left; }
        $set[] = 'status = ?';
        $args[] = !$on ? 'draft' : ($left > 0 ? 'active' : 'out_of_stock');
        if (($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) { $set[] = 'image_note = NULL, primary_image_url = ?'; $args[] = uthenga_store_image($_FILES['image'], 'shop'); }
        if (round((float) $price, 2) !== (float) $drink['price']) $set[] = 'price_source = NULL';
        if (uthenga_column_exists('shop_products', 'price_checked')) { $set[] = 'price_checked = ?'; $args[] = empty($_POST['checked']) ? 0 : 1; }
        dbExecute('UPDATE shop_products SET ' . implode(', ', $set) . ' WHERE id = ?', [...$args, $id]);
        logAction('Drink changed', $name);
        $_SESSION['admin_notice'] = 'Saved.';
        redirect(BASE_URL . 'admin/shop-product.php?id=' . $id);
    } catch (PDOException $fault) { throw $fault;
    } catch (RuntimeException $problem) { $error = $problem->getMessage(); }
}
$notice = $_SESSION['admin_notice'] ?? ''; unset($_SESSION['admin_notice']);
$v = static fn(string $post, string $col): string => e((string) ($_POST[$post] ?? $drink[$col] ?? ''));
$tick = static fn(string $post, bool $now): string => ($_POST ? !empty($_POST[$post]) : $now) ? 'checked' : '';
$photo = uthenga_shop_product_image_urls($drink, false)[0] ?? '';
$may = adminHasPermission('shop.manage');
$sold = dbQueryOne("SELECT COALESCE(SUM(i.quantity), 0) AS n FROM shop_order_items i INNER JOIN shop_orders o ON o.id = i.order_id WHERE i.product_id = ? AND o.order_status = 'delivered'", [$id]);
require_once __DIR__ . '/includes/admin_header.php';
?>
<div class="page-header"><div><h1 class="page-title"><?= e($drink['name']) ?></h1><p class="text-muted"><?= number_format((int) $sold['n']) ?> sold so far</p></div>
  <div><a class="btn btn-secondary btn-sm" href="<?= BASE_URL ?>admin/shop.php?section=products">All drinks</a> <?php if ($drink['status'] !== 'draft' && !$drink['deleted_at']): ?><a class="btn btn-secondary btn-sm" href="<?= PUBLIC_BASE_URL ?>shop.php?product=<?= rawurlencode((string) $drink['slug']) ?>" target="_blank" rel="noopener">See it in the shop</a><?php endif; ?></div></div>
<?php if ($notice !== ''): ?><div class="alert alert-success" role="status"><?= e($notice) ?></div><?php endif; if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if ($drink['deleted_at']): ?><div class="alert alert-warning">This drink is off the shop. Put it back from the end of the drinks list.</div><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="shop-drink"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><input type="hidden" name="was" value="<?= (int) $drink['stock_quantity'] ?>">
  <div class="shop-drink__photo"><?php if ($photo): ?><img src="<?= e($photo) ?>" alt="<?= e($drink['name']) ?>"><?php else: ?><p class="text-muted">No picture yet</p><?php endif; ?>
    <label class="form-label" for="pi"><?= $photo ? 'Change the picture' : 'Add a picture' ?></label><input class="form-control" id="pi" type="file" name="image" accept="image/jpeg,image/png,image/webp"></div>
  <fieldset class="ws-form" <?= $may ? '' : 'disabled' ?>>
    <label class="form-label" for="pn">Name</label><input class="form-control" id="pn" name="name" maxlength="220" required value="<?= $v('name', 'name') ?>">
    <div class="ws-three"><div><label class="form-label" for="ps">Size</label><input class="form-control" id="ps" name="size" maxlength="80" value="<?= $v('size', 'unit_label') ?>"></div>
      <div><label class="form-label" for="pk">Kind</label><select class="form-control" id="pk" name="category_id" required><option value="">Choose</option><?php foreach (dbQuery('SELECT id, name FROM shop_categories ORDER BY sort_order, name') as $k): ?><option value="<?= (int) $k['id'] ?>" <?= $v('category_id', 'category_id') === (string) $k['id'] ? 'selected' : '' ?>><?= e($k['name']) ?></option><?php endforeach; ?></select></div>
      <div><label class="form-label" for="pb">Brand</label><input class="form-control" id="pb" name="brand" maxlength="120" value="<?= $v('brand', 'brand') ?>"></div></div>
    <div class="ws-three"><div><label class="form-label" for="pp">Price in kwacha</label><input class="form-control" id="pp" name="price" inputmode="decimal" value="<?= isset($_POST['price']) ? e((string) $_POST['price']) : ((float) $drink['price'] > 0 ? e((string) (float) $drink['price']) : '') ?>"></div>
      <div><label class="form-label" for="pq">How many you have</label><input class="form-control" id="pq" type="number" min="0" name="stock" required value="<?= $v('stock', 'stock_quantity') ?>"></div>
      <div><label class="form-label" for="pl">Warn me at</label><input class="form-control" id="pl" type="number" min="0" name="low" value="<?= $v('low', 'low_stock_threshold') ?>"></div></div>
    <label class="form-label" for="pd">About it</label><textarea class="form-control" id="pd" name="description" rows="4" maxlength="4000"><?= e((string) ($_POST['description'] ?? $drink['description'] ?: $drink['short_description'])) ?></textarea>
    <label class="adm-check"><input type="checkbox" name="on_sale" value="1" <?= $tick('on_sale', $drink['status'] !== 'draft') ?>> On sale in the shop</label>
    <label class="adm-check"><input type="checkbox" name="checked" value="1" <?= $tick('checked', !empty($drink['price_checked'])) ?>> The price is confirmed</label>
    <label class="adm-check"><input type="checkbox" name="adult" value="1" <?= $tick('adult', !empty($drink['requires_age_verification'])) ?>> Only for people over 18</label>
    <?php if ($may): ?><button class="btn btn-primary">Save</button><?php endif; ?></fieldset>
</form>
<?php require_once __DIR__ . '/includes/admin_footer.php';
