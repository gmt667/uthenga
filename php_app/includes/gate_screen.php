<?php
/**
 * The scanning screen, shared by a business owner and the people they invite.
 * $doors decides what may be checked here; the same list guards every scan.
 */
require_once __DIR__ . '/gate.php';
require_once __DIR__ . '/dashboard_shell.php';

function uthenga_gate_screen(string $vendorId, array $doors, array $shell, array $keep = []): void
{
    $allowed = array_column($doors, 'id');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Content-Type: application/json');
        if (!validateCsrf()) { http_response_code(403); echo json_encode(['error' => 'Your session has expired. Refresh the page.']); exit; }
        $door = (string) ($_POST['door'] ?? '');
        if ($door !== '' && !in_array($door, $allowed, true)) { http_response_code(403); echo json_encode(['error' => 'You cannot check tickets for this any more. Refresh the page.']); exit; }
        try {
            echo json_encode(UthengaGate::scan($vendorId, $door, mb_substr((string) ($_POST['code'] ?? ''), 0, 400), trim((string) ($_POST['gate'] ?? '')) ?: 'Main gate', ($_POST['practice'] ?? '') === '1'));
        } catch (Throwable $error) {
            error_log('[Gate] ' . $error->getMessage());
            http_response_code(500);
            echo json_encode(['error' => 'The ticket could not be checked. Try again before letting anyone in.']);
        }
        exit;
    }
    $chosen = (string) ($_GET['door'] ?? ($doors[0]['id'] ?? ''));
    if (!in_array($chosen, $allowed, true)) $chosen = $allowed[0] ?? '';
    if (isset($_GET['count'])) { header('Content-Type: application/json'); echo json_encode($chosen !== '' ? UthengaGate::count($chosen) : ['sold' => 0, 'in' => 0]); exit; }
    $count = $doors ? UthengaGate::count($chosen) : ['sold' => 0, 'in' => 0];
    renderDashboardChromeStart($shell + ['title' => in_array((string) ($_SESSION['user_role'] ?? ''), VENDOR_ROLES, true) ? dashboard_vendor_words(dashboard_vendor_kind((string) $_SESSION['user_id'], (string) $_SESSION['user_role']))[3] : 'Scan at the gate', 'scripts' => ['assets/js/vendor/jsQR.min.js', 'assets/js/gate.js']]);
    $website = !in_array((string) ($_SESSION['user_role'] ?? ''), VENDOR_ROLES, true);
    if ($website) echo '<div class="ut-wrap cx-page"><div class="cx-head"><h1>' . e((string) ($shell['title'] ?? 'Scan at the gate')) . '</h1>' . ($shell['actions'] ?? '') . '</div>';
    if (!$doors): ?><p class="cx-none">There is nothing to check in at the moment. Events, tours, stays and bus trips you sell tickets for will appear here.</p>
<?php else: ?>
<form class="gt" id="gate" method="post" autocomplete="off">
  <?php foreach ($keep as $name => $value): ?><input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
  <div class="gt-bar">
    <div><label class="form-label" for="g-door">Checking tickets for</label>
      <select class="form-control" id="g-door" name="door"><?php foreach ($doors as $d): ?><option value="<?= e($d['id']) ?>" data-open="<?= $d['open'] ? 1 : 0 ?>" <?= $d['id'] === $chosen ? 'selected' : '' ?>><?= e(($d['open'] ? 'Today: ' : date('j M: ', strtotime($d['when']))) . $d['title']) ?></option><?php endforeach; ?></select></div>
    <div><label class="form-label" for="g-gate">Your gate</label><input class="form-control" id="g-gate" name="gate" maxlength="40" value="Main gate"></div>
    <label class="ut-check"><input type="checkbox" id="g-practice" name="practice" value="1">Practice, do not use up tickets</label>
  </div>
  <div class="gt-main">
    <div class="sc-view" id="g-view"><video id="g-video" playsinline muted hidden></video><button type="button" class="btn btn-primary" id="g-start">Open camera</button></div>
    <div>
      <div class="gt-answer" id="g-answer" role="status" aria-live="assertive"><strong>Ready</strong><p>Scan a ticket, or type its number.</p></div>
      <p class="gt-count"><b id="g-in"><?= $count['in'] ?></b> in, of <b id="g-sold"><?= $count['sold'] ?></b> sold</p>
      <div class="gt-meter"><i id="g-meter" style="width:<?= $count['sold'] ? round($count['in'] / $count['sold'] * 100) : 0 ?>%"></i></div>
      <label class="form-label" for="g-code">Ticket number</label>
      <div class="gt-type"><input class="form-control" id="g-code" name="code" autocapitalize="characters" spellcheck="false"><button class="btn btn-secondary">Check</button></div>
      <h2>Last checked</h2><ol class="gt-log" id="g-log"></ol>
    </div>
  </div>
</form>
<?php endif;
    if ($website) echo '</div>';
    renderDashboardChromeEnd();
}
