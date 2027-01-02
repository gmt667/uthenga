<?php /** Checkout dialog, included once by the footer. Behaviour: assets/js/uthenga-payment.js */ ?>
<div class="uth-pay-overlay" id="uth-pay-overlay">
  <div class="uth-pay-modal" id="uth-pay-modal" role="dialog" aria-modal="true" aria-labelledby="uth-pay-item-title">
    <button type="button" class="uth-pay-close" onclick="UthengaPay.closeModal()" aria-label="Close">
      <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
    </button>

    <div id="uth-pay-step-1">
      <h2 id="uth-pay-item-title"></h2>
      <p id="uth-pay-item-sub"></p>
      <p class="uth-pay-amount" id="uth-pay-amount-total"></p>
      <fieldset class="uth-pay-methods">
        <legend>Pay with</legend>
        <button type="button" class="uth-pay-method-card selected" aria-pressed="true" data-method="airtel" onclick="UthengaPay.selectMethodTile(this)">Airtel Money</button>
        <button type="button" class="uth-pay-method-card" aria-pressed="false" data-method="mpamba" onclick="UthengaPay.selectMethodTile(this)">TNM Mpamba</button>
        <button type="button" class="uth-pay-method-card" aria-pressed="false" data-method="bank" onclick="UthengaPay.selectMethodTile(this)">Bank transfer</button>
        <button type="button" class="uth-pay-method-card" aria-pressed="false" data-method="card" onclick="UthengaPay.selectMethodTile(this)">Bank card</button>
        <?php require_once __DIR__ . '/payment_services.php'; if (service_onekhusa_in()): ?><button type="button" class="uth-pay-method-card" aria-pressed="false" data-method="onekhusa" onclick="UthengaPay.selectMethodTile(this)">OneKhusa</button><?php endif; ?>
        <?php if (function_exists('uthenga_usd_rate') && uthenga_usd_rate() > 0): ?><button type="button" class="uth-pay-method-card" aria-pressed="false" data-method="card" data-currency="USD" data-rate="<?= e((string) uthenga_usd_rate()) ?>" id="uth-pay-usd" onclick="UthengaPay.selectMethodTile(this)">Card in US dollars</button><?php endif; ?>
      </fieldset>
      <button type="button" class="btn btn-primary" onclick="UthengaPay.proceedToDetails()">Continue</button>
      <button type="button" class="uth-pay-alt uth-pay-wide" onclick="UthengaPay.showPhoneCode()">Scan to pay on your phone</button>
    </div>

    <div id="uth-pay-step-scan" hidden>
      <h2>Scan to pay</h2>
      <p>Point your phone camera at this code and sign in with the same account. This page updates when you have paid.</p>
      <div class="uth-pay-qr" id="uth-pay-qr" role="img" aria-label="Payment code"></div>
      <button type="button" class="uth-pay-alt" onclick="UthengaPay.showStep(1)">Pay here instead</button>
    </div>

    <div id="uth-pay-step-phone" hidden>
      <h2 id="uth-pay-phone-title">Airtel Money</h2>
      <p>We send a payment request to this number. You approve it with your PIN on your phone.</p>
      <label class="form-label" for="uth-pay-phone-input">Phone number</label>
      <input class="form-control" type="tel" id="uth-pay-phone-input" autocomplete="tel" placeholder="099 123 4567" oninput="UthengaPay.onPhoneInput()" aria-describedby="uth-pay-phone-feedback">
      <p id="uth-pay-phone-feedback" class="uth-pay-hint" role="status"></p>
      <button type="button" class="btn btn-primary" id="uth-pay-phone-submit" onclick="UthengaPay.submitPhonePayment()">Send request to my phone</button>
      <button type="button" class="uth-pay-alt" onclick="UthengaPay.showStep(1)">Choose another way to pay</button>
    </div>

    <div id="uth-pay-step-bank" hidden>
      <h2>Bank transfer</h2>
      <p>Send exactly the amount shown to this account. It was opened for this payment only.</p>
      <dl class="uth-pay-facts">
        <dt>Bank</dt><dd id="uth-pay-bank-name"></dd>
        <dt>Account name</dt><dd id="uth-pay-bank-holder"></dd>
        <dt>Account number</dt><dd id="uth-pay-bank-account"></dd>
        <dt>Reference</dt><dd id="uth-pay-bank-ref"></dd>
      </dl>
      <p class="uth-pay-hint" id="uth-pay-bank-expiry"></p>
      <button type="button" class="btn btn-primary" onclick="UthengaPay.checkStatusNow()">I have sent the money</button>
    </div>

    <div id="uth-pay-step-waiting" hidden>
      <div class="uth-pay-spinner" aria-hidden="true"></div>
      <h2>Check your phone</h2>
      <p>Approve the payment with your PIN. This page updates by itself, usually within a minute.</p>
      <p class="uth-pay-hint">Reference <span id="uth-pay-waiting-ref"></span></p>
      <?php if (APP_ENV === 'development'): ?><button type="button" class="btn btn-secondary" onclick="UthengaPay.simulateSandboxSuccess()">Simulate approval (development only)</button><?php endif; ?>
    </div>

    <div id="uth-pay-step-failed" hidden>
      <h2>Payment not completed</h2>
      <p id="uth-pay-failed-reason">You have not been charged.</p>
      <button type="button" class="btn btn-primary" onclick="UthengaPay.retryPayment()">Try again</button>
    </div>

    <div id="uth-pay-step-success" hidden>
      <h2>Paid</h2>
      <p class="uth-pay-amount" id="uth-pay-paid-amount"></p>
      <p>Your payment is confirmed. Receipt <strong id="uth-pay-receipt-no"></strong></p>
      <button type="button" class="btn btn-primary" onclick="UthengaPay.closeModal(true)">Done</button>
      <button type="button" class="uth-pay-alt" onclick="UthengaPay.downloadReceipt()">Open receipt</button>
    </div>
  </div>
</div>
<script src="<?= BASE_URL ?>assets/js/phone-validate.js?v=<?= uthenga_asset_version('assets/js/phone-validate.js') ?>"></script>
<script>window.UTHENGA_QR_LIB = <?= json_encode(BASE_URL . 'assets/js/qrcode-generator.js?v=' . uthenga_asset_version('assets/js/qrcode-generator.js')) ?>;</script>
<script src="<?= BASE_URL ?>assets/js/uthenga-payment.js?v=<?= uthenga_asset_version('assets/js/uthenga-payment.js') ?>"></script>
