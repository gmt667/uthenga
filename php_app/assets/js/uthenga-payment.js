/**
 * Uthenga Payment Engine — Client Subsystem & Modal Manager
 */

(function(window) {
  'use strict';

  // The app may live at the domain root or in a sub-folder.
  function uthengaBase() {
    var meta = document.querySelector('meta[name="base-url"]');
    return (meta && meta.content) || '/';
  }

  var UthengaPay = {
    currentIntent: null,
    selectedMethod: 'airtel',
    pollInterval: null,
    onSuccessCallback: null,

    /**
     * Start a payment session for any service (Accommodation, Events, Tours, Transport, Shop)
     */
    initiate: function(params, onSuccess) {
      this.onSuccessCallback = onSuccess || null;
      var title = params.title || 'Uthenga Service Booking';
      var sub   = params.sub   || 'Lilongwe, Malawi';
      var gross = parseFloat(params.amount || 0);

      if (gross <= 0) {
        alert('Invalid payment amount.');
        return;
      }

      // Customer pays exactly the service's own price — Uthenga's commission is
      // deducted from this amount on the backend, never added on top of it.
      document.getElementById('uth-pay-item-title').textContent = title;
      document.getElementById('uth-pay-item-sub').textContent   = sub;
      document.getElementById('uth-pay-amount-total').textContent = 'MK ' + gross.toLocaleString();

      this.showStep(1);
      document.getElementById('uth-pay-overlay').classList.add('active');

      var csrf = document.querySelector('meta[name="csrf-token"]');
      csrf = csrf ? csrf.content : '';

      // Create Intent via API
      var self = this;
      fetch(uthengaBase() + 'api/payment/process.php?action=create_intent', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          service_type: params.serviceType || '',
          booking_id: params.bookingId || '',
          csrf_token: csrf
        })
      })
      .then(function(res) { return res.json(); })
      .then(function(data) {
        if (!data.success) {
          self.showProblem(data.error || 'Unable to start payment. Please try again.');
          return;
        }
        self.currentIntent = data.intent;
        // The server owns the price; show exactly what will be charged.
        document.getElementById('uth-pay-amount-total').textContent = self.money(data.intent.gross_amount);
        if (data.payments_available === false) {
          self.showProblem('Online payment is temporarily unavailable. You have not been charged. Please try again later or contact support.');
        }
      })
      .catch(function(err) {
        self.showProblem('We could not reach the payment service. Check your connection and try again. You have not been charged.');
      });
    },

    selectMethodTile: function(el) {
      var cards = document.querySelectorAll('.uth-pay-method-card');
      cards.forEach(function(c) { c.classList.remove('selected'); });
      el.classList.add('selected');
      this.selectedMethod = el.getAttribute('data-method') || 'airtel';
    },

    money: function(amount) {
      return 'MK ' + parseFloat(amount || 0).toLocaleString();
    },

    /** One place for every "payment did not start" message, inside the dialog. */
    showProblem: function(message) {
      document.getElementById('uth-pay-failed-reason').textContent = message;
      this.showStep('failed');
    },

    post: function(action, body) {
      var csrf = document.querySelector('meta[name="csrf-token"]');
      body.csrf_token = csrf ? csrf.content : '';
      return fetch(uthengaBase() + 'api/payment/process.php?action=' + action, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body)
      }).then(function(res) { return res.json(); });
    },

    proceedToDetails: function() {
      if (!this.currentIntent) return; // still being created
      if (this.selectedMethod === 'bank') {
        this.requestBankAccount();
      } else {
        var label = (this.selectedMethod === 'mpamba' ? 'TNM Mpamba' : 'Airtel Money') + ' Payment';
        document.getElementById('uth-pay-phone-title').textContent = label;
        var input = document.getElementById('uth-pay-phone-input');
        input.value = '';
        document.getElementById('uth-pay-phone-feedback').textContent = '';
        this.showStep('phone');
        input.focus();
      }
    },

    // The account is issued by the payment provider for this one payment. It is
    // never a fixed number: money sent to a wrong account cannot be recovered.
    requestBankAccount: function() {
      var self = this;
      var ref = this.currentIntent.intent_ref;
      this.post('select_method', { intent_ref: ref, method: 'bank', phone: '' }).then(function(data) {
        var bank = (data.charge_details && data.charge_details.data) || {};
        if (!data.success || !bank.account_number) {
          self.showProblem(data.error || 'Bank transfer is not available right now. Please choose another method.');
          return;
        }
        document.getElementById('uth-pay-bank-name').textContent = bank.bank_name || '';
        document.getElementById('uth-pay-bank-holder').textContent = bank.account_name || '';
        document.getElementById('uth-pay-bank-account').textContent = bank.account_number;
        document.getElementById('uth-pay-bank-ref').textContent = ref;
        document.getElementById('uth-pay-bank-expiry').textContent = bank.expires_at
          ? 'Account valid until ' + new Date(bank.expires_at * 1000).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
          : '';
        self.showStep('bank');
      }).catch(function() {
        self.showProblem('We could not reach the payment service. You have not been charged.');
      });
    },

    // Real-time feedback as the customer types — never blocks typing, just
    // tells them whether what they've entered so far is a valid Airtel
    // (099/098) or TNM Mpamba (088/089) number, with or without +265.
    onPhoneInput: function() {
      var input = document.getElementById('uth-pay-phone-input');
      var feedback = document.getElementById('uth-pay-phone-feedback');
      var raw = input.value.trim();

      if (!raw || typeof UthengaPhone === 'undefined') {
        feedback.textContent = '';
        return;
      }

      var result = UthengaPhone.validate(raw);
      if (result.valid) {
        feedback.style.color = '#10b981';
        feedback.textContent = '✓ ' + result.message;
        if (result.network !== this.selectedMethod && (result.network === 'airtel' || result.network === 'tnm')) {
          var expected = this.selectedMethod === 'mpamba' ? 'tnm' : this.selectedMethod;
          if (result.network !== expected) {
            feedback.style.color = '#f59e0b';
            feedback.textContent = '⚠ This looks like a ' + (result.network === 'airtel' ? 'Airtel Money' : 'TNM Mpamba') + ' number, not ' + (this.selectedMethod === 'mpamba' ? 'TNM Mpamba' : 'Airtel Money') + '.';
          }
        }
      } else {
        feedback.style.color = '#e63946';
        feedback.textContent = raw.length >= 7 ? result.message : '';
      }
    },

    submitPhonePayment: function() {
      var input = document.getElementById('uth-pay-phone-input');
      var raw = input.value.trim();
      var result = (typeof UthengaPhone !== 'undefined') ? UthengaPhone.validate(raw) : { valid: !!raw, normalized: raw };

      if (!result.valid) {
        var feedback = document.getElementById('uth-pay-phone-feedback');
        feedback.style.color = '#e63946';
        feedback.textContent = result.message || 'Please enter a valid mobile number.';
        input.focus();
        return;
      }
      var phone = result.normalized;

      if (!this.currentIntent) return;
      var self = this;
      var ref = this.currentIntent.intent_ref;
      document.getElementById('uth-pay-waiting-ref').textContent = ref;
      this.showStep('waiting');

      // Wait for the request to be accepted before telling anyone to check
      // their phone; a refused charge would otherwise spin forever.
      this.post('select_method', { intent_ref: ref, method: self.selectedMethod, phone: phone }).then(function(data) {
        if (!data.success) {
          self.showProblem(data.error || 'The payment request could not be sent. You have not been charged.');
          return;
        }
        self.startPolling(ref);
      }).catch(function() {
        // The request may have reached the provider, so keep checking.
        self.startPolling(ref);
      });
    },

    startPolling: function(intentRef) {
      var self = this;
      if (this.pollInterval) clearInterval(this.pollInterval);

      this.pollInterval = setInterval(function() {
        fetch(uthengaBase() + 'api/payment/process.php?action=check_status&intent_ref=' + encodeURIComponent(intentRef))
        .then(function(r) { return r.json(); })
        .then(function(data) {
          if (data.success && (data.intent.status === 'CONFIRMED' || data.intent.status === 'SETTLED')) {
            clearInterval(self.pollInterval);
            self.showSuccessState(data.receipt_number || 'UTH-RCP-' + intentRef, data.intent.gross_amount);
          } else if (data.success === false && !data.pending) {
            // A genuine terminal outcome (FAILED/EXPIRED/CANCELLED) — stop
            // polling and tell the customer, rather than spinning forever.
            // "pending" (still waiting on the customer's phone) keeps polling.
            clearInterval(self.pollInterval);
            self.showFailedState(data);
          }
        })
        .catch(function(e){});
      }, 3000);
    },

    simulateSandboxSuccess: function() {
      if (this.pollInterval) clearInterval(this.pollInterval);
      if (!this.currentIntent) return;
      var self = this;
      this.post('demo_simulate', { intent_ref: this.currentIntent.intent_ref }).then(function(data) {
        if (data.success) {
          self.showSuccessState(data.receipt_number, data.intent.gross_amount);
        } else {
          self.showProblem(data.error || 'Simulation failed.');
        }
      }).catch(function() {
        self.showProblem('Simulation failed.');
      });
    },

    // "I Have Made the Transfer" — this can only ever tell Uthenga the customer
    // BELIEVES they paid. It must never confirm the booking itself; confirmation
    // comes only from a real verified backend state (check_status / the webhook).
    checkStatusNow: function() {
      var ref = this.currentIntent ? this.currentIntent.intent_ref : '';
      if (!ref) return;

      var self = this;
      fetch(uthengaBase() + 'api/payment/process.php?action=check_status&intent_ref=' + encodeURIComponent(ref))
        .then(function(r) { return r.json(); })
        .then(function(data) {
          if (data.success && (data.intent.status === 'CONFIRMED' || data.intent.status === 'SETTLED')) {
            self.showSuccessState(data.receipt_number || 'UTH-RCP-' + ref, data.intent.gross_amount);
          } else if (data.success === false && !data.pending) {
            self.showFailedState(data);
          } else {
            document.getElementById('uth-pay-waiting-ref').textContent = ref;
            self.showStep('waiting');
            self.startPolling(ref);
          }
        })
        .catch(function() {
          document.getElementById('uth-pay-waiting-ref').textContent = ref;
          self.showStep('waiting');
          self.startPolling(ref);
        });
    },

    showFailedState: function(data) {
      var reason = 'Your booking has not been charged.';
      if (data && data.expired) {
        reason = 'This payment session expired before it was completed. Your booking has not been charged.';
      } else if (data && data.intent && data.intent.status === 'CANCELLED') {
        reason = 'This payment was cancelled. Your booking has not been charged.';
      }
      document.getElementById('uth-pay-failed-reason').textContent = reason;
      this.showStep('failed');
    },

    // Both "Try Again" and "Choose Another Method" restart from a clean
    // hold — the underlying intent is already terminal (FAILED/EXPIRED/
    // CANCELLED) and its hold/inventory has already been released, so
    // resuming it in place would risk selling something no longer held.
    // Reloading sends the customer back through the page's own booking
    // flow, which acquires a fresh hold and a fresh intent.
    retryPayment: function() {
      this.closeModal(true);
    },

    showSuccessState: function(receiptNo, amount) {
      document.getElementById('uth-pay-receipt-no').textContent = receiptNo;
      document.getElementById('uth-pay-paid-amount').textContent = 'MK ' + parseFloat(amount || 0).toLocaleString();
      this.showStep('success');

      if (typeof this.onSuccessCallback === 'function') {
        this.onSuccessCallback(receiptNo, this.currentIntent);
      }
    },

    downloadReceipt: function() {
      var receiptNo = document.getElementById('uth-pay-receipt-no').textContent;
      window.open(uthengaBase() + 'payments/receipt.php?receipt=' + encodeURIComponent(receiptNo), '_blank');
    },

    showStep: function(step) {
      ['1', 'phone', 'bank', 'waiting', 'failed', 'success'].forEach(function(s) {
        var el = document.getElementById('uth-pay-step-' + s);
        if (el) el.style.display = (String(s) === String(step)) ? 'block' : 'none';
      });
    },

    closeModal: function(reloadPage) {
      if (this.pollInterval) clearInterval(this.pollInterval);

      // Closing without a reload means the customer walked away before paying
      // (the success screen's own close button always passes reloadPage=true) —
      // tell the engine so the hold/inventory this intent reserved is released
      // now, instead of sitting orphaned until it lazily expires.
      if (!reloadPage && this.currentIntent && this.currentIntent.intent_ref) {
        var csrf = document.querySelector('meta[name="csrf-token"]');
        csrf = csrf ? csrf.content : '';
        fetch(uthengaBase() + 'api/payment/process.php?action=cancel_intent', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ intent_ref: this.currentIntent.intent_ref, csrf_token: csrf })
        }).catch(function(e){});
        this.currentIntent = null;
      }

      document.getElementById('uth-pay-overlay').classList.remove('active');
      if (reloadPage) {
        window.location.reload();
      }
    }
  };

  window.UthengaPay = UthengaPay;
})(window);
