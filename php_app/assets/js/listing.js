/* The page for one event, stay or tour: choose, see the total, book, then pay on pay.php. */
(function () {
  'use strict';
  var page = document.querySelector('.ld');
  if (!page) return;
  var base = document.querySelector('meta[name="base-url"]').content;
  var token = function () { return document.querySelector('meta[name="csrf-token"]').content; };
  var id = page.dataset.listing;
  var kind = page.dataset.kind;
  var kwacha = function (n) { return n > 0 ? 'MK ' + Math.round(n).toLocaleString('en-US') : 'Free'; };
  var say = function (near, text, good) {
    var box = near.querySelector('.ld-say') || near.parentElement.querySelector('.ld-say');
    box.textContent = text; box.classList.toggle('is-good', !!good);
  };
  var post = function (url, fields) {
    var body = new FormData();
    Object.keys(fields).forEach(function (k) { body.append(k, fields[k]); });
    body.append('csrf_token', token());
    return fetch(base + url, { method: 'POST', body: body, credentials: 'same-origin' }).then(function (r) { return r.json(); });
  };
  var lost = 'We could not reach Uthenga. Check your connection and try again.';

  page.querySelectorAll('[data-picture]').forEach(function (button) {
    button.addEventListener('click', function () {
      document.getElementById('ld-main').src = button.dataset.picture;
      page.querySelectorAll('[data-picture]').forEach(function (b) { b.setAttribute('aria-pressed', String(b === button)); });
    });
  });

  var book = page.querySelector('[data-book]');
  var rooms = page.querySelector('[data-rooms]');
  var total = function () {
    var pick = book.querySelector('input[type=radio]:checked');
    var out = book.querySelector('[data-total]');
    if (!pick || !out) return;
    var many = book.elements.quantity;
    if (many) {
      many.min = pick.dataset.min; many.max = pick.dataset.max;
      if (+many.value > +many.max) many.value = many.max;
      if (many.value !== '' && +many.value < +many.min) many.value = many.min;
    }
    out.textContent = kwacha(pick.dataset.price * (many ? +many.value || 1 : 1));
  };
  if (book) {
    book.addEventListener('change', total);
    book.addEventListener('input', function (e) { if (e.target.type === 'number' && e.target.value !== '') total(); });
    total();
    book.addEventListener('submit', function (event) {
      event.preventDefault();
      var button = book.querySelector('button.ld-go');
      if (!button || button.disabled) return;
      var pick = book.querySelector('input[type=radio]:checked');
      if (!pick) { say(book, 'Choose one first.'); return; }
      var fields = { listing_id: id };
      var stay = kind === 'accommodation';
      if (stay) {
        fields.action = 'hold'; fields.room_type_id = pick.value; fields.quantity = rooms.elements.quantity.value;
        fields.check_in_date = rooms.elements.check_in.value; fields.check_out_date = rooms.elements.check_out.value;
      } else {
        fields.action = 'create_booking'; fields.listing_type = kind; fields.quantity = book.elements.quantity.value;
        if (kind === 'event') { fields.ticket_type_id = pick.value; fields.ticket_type = pick.dataset.name; } else fields.tour_date = pick.value;
        if (book.elements.coupon_code && book.elements.coupon_code.value.trim()) fields.coupon_code = book.elements.coupon_code.value.trim();
      }
      button.disabled = true; say(book, 'Booking…', true);
      post(stay ? 'api/accommodation/checkout.php' : 'request_api.php', fields).then(function (data) {
        var ref = data.booking_id || (data.booking && data.booking.id);
        if (!data.success || !ref) { button.disabled = false; say(book, data.message || data.error || 'That did not work. Please try again.'); if (window.UthengaLeft) window.UthengaLeft(); return; }
        if (data.booking && data.booking.requires_payment === false) { location.href = base + 'tickets/ticket.php?id=' + encodeURIComponent(ref); return; }
        location.href = base + 'pay.php?type=' + kind + '&id=' + encodeURIComponent(ref);
      }).catch(function () { button.disabled = false; say(book, lost); });
    });
  }

  /* When the count changes while someone is choosing, so do the limits. */
  document.addEventListener('uthenga:left', function (event) {
    var left = event.detail[id];
    if (!left || !book || kind === 'accommodation') return;
    book.querySelectorAll('input[type=radio]').forEach(function (input) {
      var mark = input.closest('label').querySelector('[data-left]');
      if (!mark) return;
      var n = +left[mark.dataset.left.split(':').pop()];
      if (isNaN(n)) return;
      input.dataset.max = Math.max(1, Math.min(n, 20, +input.dataset.cap || 20));
      input.disabled = n < +input.dataset.min;
      input.closest('label').classList.toggle('is-shut', input.disabled);
      if (input.disabled) input.checked = false;
    });
    if (!book.querySelector('input[type=radio]:checked')) { var next = book.querySelector('input[type=radio]:not(:disabled)'); if (next) next.checked = true; }
    var go = book.querySelector('button.ld-go'); if (go) go.disabled = !book.querySelector('input[type=radio]:checked');
    total();
  });

  if (rooms) {
    var arrive = rooms.elements.check_in, leave = rooms.elements.check_out;
    arrive.addEventListener('change', function () {
      if (!arrive.value) return;
      var next = new Date(arrive.value + 'T12:00:00Z'); next.setUTCDate(next.getUTCDate() + 1);
      leave.min = next.toISOString().slice(0, 10);
      if (!leave.value || leave.value < leave.min) leave.value = leave.min;
    });
    rooms.addEventListener('input', function () { book.hidden = true; });
    rooms.addEventListener('submit', function (event) {
      event.preventDefault();
      say(rooms, 'Checking…', true); book.hidden = true;
      fetch(base + 'api/room-availability.php?' + new URLSearchParams({ listing_id: id, check_in: arrive.value, check_out: leave.value, quantity: rooms.elements.quantity.value }), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); }).then(function (data) {
          if (!data.success) { say(rooms, data.message || 'We could not check those dates.'); return; }
          var many = +rooms.elements.quantity.value || 1;
          var nights = Math.round((Date.parse(leave.value) - Date.parse(arrive.value)) / 864e5);
          var list = book.querySelector('[data-room-list]');
          list.querySelectorAll('label').forEach(function (l) { l.remove(); });
          var open = 0;
          (data.rooms || []).forEach(function (room) {
            var left = room.sellable_rooms == null ? (room.available_units == null ? many : +room.available_units) : +room.sellable_rooms;
            var ok = room.available !== false && left >= many;
            var stay = (room.stay_total != null ? +room.stay_total : room.price_per_night * nights) * many;
            var now = (room.deposit_required != null ? +room.deposit_required * many : stay);
            var label = document.createElement('label'); label.className = 'ld-pick' + (ok ? '' : ' is-shut');
            var input = document.createElement('input'); input.type = 'radio'; input.name = 'room'; input.value = room.room_id || room.id; input.dataset.price = now; input.disabled = !ok; input.checked = ok && open === 0;
            var text = document.createElement('span'), name = document.createElement('strong'), small = document.createElement('small'), price = document.createElement('b');
            name.textContent = room.room_name;
            small.textContent = !ok ? (left > 0 && room.available !== false ? 'Only ' + left + ' free on those dates' : (room.reason && !/unavailable on/.test(room.reason) ? room.reason : 'Full on those dates')) : (room.sold_by === 'bed' ? 'Beds in a dorm' + ({ women: ', women only', men: ', men only' }[room.sleeps_who] || '') + ', ' : 'Sleeps ' + room.max_occupancy + ', ') + left + (room.sold_by === 'bed' ? ' bed' : ' room') + (left === 1 ? '' : 's') + ' free' + (now < stay ? '. Pay ' + kwacha(now) + ' now, ' + kwacha(stay - now) + ' later' : '');
            price.textContent = ok ? kwacha(stay) : '';
            text.append(name, small); label.append(input, text, price); list.append(label);
            if (ok) open++;
          });
          book.hidden = false;
          book.querySelector('.ld-total').hidden = !open;
          var go = book.querySelector('button.ld-go'); if (go) go.hidden = !open;
          book.querySelector('[data-nights]').textContent = 'To pay for ' + nights + (nights === 1 ? ' night' : ' nights');
          say(rooms, open ? '' : 'Nothing is free on those dates. Try others.');
          total();
        }).catch(function () { say(rooms, lost); });
    });
    if (arrive.value && leave.value) rooms.requestSubmit();
  }

  var save = document.getElementById('ld-save');
  if (save) save.addEventListener('click', function () {
    post('request_api.php', { action: 'toggle_wishlist', listing_id: id }).then(function (data) {
      if (data.success) { save.setAttribute('aria-pressed', String(!!data.added)); save.textContent = data.added ? 'Saved' : 'Save for later'; }
    });
  });
  var share = document.getElementById('ld-share');
  share.addEventListener('click', function () {
    if (navigator.share) { navigator.share({ title: document.title, url: location.href }).catch(function () {}); return; }
    if (navigator.clipboard) navigator.clipboard.writeText(location.href).then(function () { share.textContent = 'Link copied'; });
  });

  var review = page.querySelector('[data-review]');
  if (review) review.addEventListener('submit', function (event) {
    event.preventDefault();
    var fields = { reference_id: id, title: '' };
    new FormData(review).forEach(function (v, k) { fields[k] = v; });
    post('api/submit-review.php', fields).then(function (data) {
      if (data.success) { location.hash = 'reviews'; location.reload(); } else say(review, data.message);
    }).catch(function () { say(review, lost); });
  });

  if (kind === 'event' && navigator.sendBeacon) navigator.sendBeacon(base + 'api/track_event_view.php', new URLSearchParams({ event_id: id, metric: 'view' }));
})();

/* The bar at the bottom of a phone hides while the booking panel is in view. */
(function () {
  var bar = document.querySelector('.ld-jump'), panel = document.getElementById('book');
  if (bar && panel && 'IntersectionObserver' in window) new IntersectionObserver(function (seen) { bar.classList.toggle('is-away', seen[0].isIntersecting); }).observe(panel);
})();
