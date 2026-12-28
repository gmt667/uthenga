<?php
/** Mobile money numbers and the bank account a customer pays from. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/auth_check.php';
requireCustomer();
require_once __DIR__ . '/includes/dashboard_shell.php';
renderDashboardChromeStart(['title' => 'Payment methods', 'active' => 'dashboard.php?tab=payments', 'scripts' => ['assets/js/payment-methods.js']]);
?>
<div class="ut-wrap cx-page" id="pm">
  <div class="cx-head"><h1>Payment methods</h1></div>
  <p>Saved here so buying a bus ticket takes one tap. We never keep card numbers or your PIN, and nothing is charged until you approve it on your phone.</p>
  <p role="status" id="pm-said"></p>
  <div class="pm-cols">
    <section><h2>Saved</h2><div id="pm-list"><p class="cx-none">Loading…</p></div></section>
    <section><h2>Add mobile money</h2>
      <form class="ws-form" id="pm-form"><div><label class="form-label" for="pm-op">Network</label><select class="form-control" id="pm-op" required><option value="">Loading…</option></select></div>
        <div><label class="form-label" for="pm-no">Phone number</label><input class="form-control" id="pm-no" type="tel" inputmode="tel" autocomplete="tel" maxlength="20" required></div>
        <button class="btn btn-primary">Save number</button></form>
      <h2>Bank transfer</h2><p>We open an account number that is only yours. Send money to it from any bank to pay.</p><button type="button" class="btn btn-secondary" id="pm-bank">Get my account number</button></section>
  </div>
</div>
<?php renderDashboardChromeEnd();
