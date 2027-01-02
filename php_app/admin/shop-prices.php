<?php
/** Prices, stock and photos for the whole shop on one screen, so a price round does not take one page per bottle. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/shop_helpers.php';
require_once __DIR__ . '/../includes/image_upload.php';

$pageTitle = 'Shop prices and stock';
$activeNav = 'admin-shop';
require_once __DIR__ . '/includes/admin_header.php';

$message = '';
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAdminPermission('shop.manage');
    if (!validateCsrf()) {
        $errors[] = 'Please refresh the page and try again.';
    } else {
        $saved = 0;
        foreach (dbQuery('SELECT id, name, price, stock_quantity, price_checked, status FROM shop_products WHERE deleted_at IS NULL') as $p) {
            $row = $_POST['p'][$p['id']] ?? null;
            if (!is_array($row)) continue;
            $price = (string) ($row['price'] ?? '');
            $stock = (string) ($row['stock'] ?? '');
            $waiting = $p['status'] === 'draft' && (float) $p['price'] <= 0;
            if ($waiting && trim($price) === '') continue; // still no price: it stays out of the shop
            if (!is_numeric($price) || (float) $price <= 0 || !ctype_digit($stock)) { $errors[] = $p['name'] . ': the price must be above zero and the stock a whole number.'; continue; }
            $checked = empty($row['checked']) ? 0 : 1;
            $set = [];
            $args = [];
            if ((float) $price !== (float) $p['price']) { $set[] = 'price = ?, price_source = NULL'; $args[] = (float) $price; }
            // Only write stock that was actually edited, so a sale made while this page was open is not undone.
            if ((int) $stock !== (int) ($row['was'] ?? $p['stock_quantity'])) { $set[] = 'stock_quantity = ?'; $args[] = (int) $stock; }
            if ((int) $stock > 0 && ($p['status'] === 'out_of_stock' || $waiting)) { $set[] = "status = 'active'"; }
            if ($checked !== (int) $p['price_checked']) { $set[] = 'price_checked = ?'; $args[] = $checked; }
            if (($_FILES['photo']['error'][$p['id']] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                try {
                    $file = array_combine(['name', 'type', 'tmp_name', 'error', 'size'], array_map(static fn($k) => $_FILES['photo'][$k][$p['id']], ['name', 'type', 'tmp_name', 'error', 'size']));
                    $set[] = 'image_note = NULL, primary_image_url = ?';
                    $args[] = uthenga_store_image($file, 'shop');
                } catch (RuntimeException $problem) { $errors[] = $p['name'] . ': ' . $problem->getMessage(); }
            }
            if (!$set) continue;
            $args[] = $p['id'];
            dbExecute('UPDATE shop_products SET ' . implode(', ', $set) . ' WHERE id = ?', $args);
            $saved++;
        }
        $message = $saved ? 'Saved ' . $saved . ($saved === 1 ? ' product.' : ' products.') : 'Nothing had changed.';
        if ($saved) logAction('Shop prices updated', 'Products changed: ' . $saved);
    }
}

$products = dbQuery('SELECT p.id, p.name, p.unit_label, p.price, p.stock_quantity, p.price_checked, p.price_source, p.status, p.primary_image_url, c.name AS category FROM shop_products p LEFT JOIN shop_categories c ON c.id = p.category_id WHERE p.deleted_at IS NULL ORDER BY c.sort_order, c.name, p.name');
$unchecked = count(array_filter($products, static fn($p) => !(int) $p['price_checked']));
$canEdit = adminHasPermission('shop.manage');
?>
<div class="container dashboard-content-frame" style="padding-block:2rem 3rem">
  <h1 class="page-title">Shop prices and stock</h1>
  <p><a href="<?= BASE_URL ?>admin/shop.php">Back to the shop</a></p>
  <?php if ($message !== ''): ?><div class="alert alert-success" role="status"><?= e($message) ?></div><?php endif; ?>
  <?php foreach ($errors as $problem): ?><div class="alert alert-error" role="alert"><?= e($problem) ?></div><?php endforeach; ?>
  <?php if ($unchecked): ?><div class="alert alert-warning"><?= $unchecked ?> of <?= count($products) ?> prices have not been confirmed against what you charge. Check each one, then tick it.</div><?php endif; ?>
  <form method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
    <div style="overflow-x:auto"><table class="data-table" style="width:100%">
      <thead><tr><th>Product</th><th>Price, MK</th><th>In stock</th><th>Price confirmed</th><th>New photo</th></tr></thead>
      <tbody>
      <?php $category = null; foreach ($products as $p): $id = (int) $p['id'];
          if ($p['category'] !== $category): $category = $p['category']; ?><tr><th colspan="5" style="text-align:left"><?= e((string) ($category ?? 'No category')) ?></th></tr><?php endif; ?>
        <tr>
          <td style="min-width:180px"><?= e($p['name']) ?> <span class="text-muted"><?= e((string) $p['unit_label']) ?></span><?php if ($p['status'] === 'draft' && (float) $p['price'] <= 0): ?><br><small>Not in the shop yet. Give it a price and a stock number to start selling it.</small><?php endif; ?></td>
          <td><input class="form-control" style="width:120px" type="number" step="1" min="1" name="p[<?= $id ?>][price]" value="<?= (float) $p['price'] > 0 ? e((string) (float) $p['price']) : '' ?>" aria-label="Price of <?= e($p['name']) ?>" <?= (float) $p['price'] > 0 ? 'required' : 'placeholder="No price"' ?>><?php if ($p['price_source']): ?><br><small class="text-muted" style="display:block;max-width:230px"><?= e((string) $p['price_source']) ?></small><?php endif; ?></td>
          <td><input class="form-control" style="width:90px" type="number" min="0" name="p[<?= $id ?>][stock]" value="<?= (int) $p['stock_quantity'] ?>" aria-label="Stock of <?= e($p['name']) ?>" required><input type="hidden" name="p[<?= $id ?>][was]" value="<?= (int) $p['stock_quantity'] ?>"></td>
          <td><input type="checkbox" name="p[<?= $id ?>][checked]" value="1" <?= (int) $p['price_checked'] ? 'checked' : '' ?> aria-label="Price of <?= e($p['name']) ?> is confirmed"></td>
          <td><?php if ($p['primary_image_url']): ?><a href="<?= e(uthenga_shop_asset_url((string) $p['primary_image_url'])) ?>" target="_blank" rel="noopener">See photo</a><?php endif; ?><input type="file" name="photo[<?= $id ?>]" accept="image/jpeg,image/png,image/webp" aria-label="New photo of <?= e($p['name']) ?>"></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php if ($canEdit): ?><p><button class="btn btn-primary">Save prices and stock</button></p><?php endif; ?>
  </form>
</div>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
