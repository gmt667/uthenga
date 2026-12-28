<?php
require_once __DIR__ . '/config.php';

http_response_code(404);
if (isApiRequest()) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Not found.']);
    exit;
}

$pageTitle = 'Page not found';
$activeNav = '';
require_once __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container" style="max-width:640px;text-align:center;padding-block:4rem;">
    <h1 style="margin-bottom:0.75rem;">We can't find that page</h1>
    <p class="text-muted" style="margin-bottom:2rem;">The link may be old, or the item may no longer be available. Your bookings and tickets are safe in your account.</p>
    <div style="display:flex;gap:0.75rem;justify-content:center;flex-wrap:wrap;">
      <a class="btn btn-primary" href="<?= BASE_URL ?>">Go to the homepage</a>
      <a class="btn btn-secondary" href="<?= BASE_URL ?>support.php">Contact support</a>
    </div>
  </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
