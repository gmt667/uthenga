/* Uthenga — Dashboard Console (Events Control Center)
 * Authentic live-data organizer command centre. Pulls from api/tie/vendor/events/dashboard.php.
 * Mirrors the exact layout of the Uthenga Events Dashboard.
 */
window.DashboardConsole = (function () {
  'use strict';

  var evDoc = document.getElementById('events-workspace');
  if (!evDoc) return {};
  var base = evDoc.dataset.baseUrl || '';
  var api  = base + 'api/tie/vendor/events/dashboard.php';

  var state = { booted: false, loading: false, data: {} };
  var ROOT  = null;

  /* ── helpers ──────────────────────────────────────────────────────── */

  function esc(s) {
    return window.tkEsc ? tkEsc(s) : String(s == null ? '' : s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
  }
  function money(n) {
    return window.tkMoney ? tkMoney(n) : ('MK ' + Number(n||0).toLocaleString());
  }
  function fmt(n) { return Number(n||0).toLocaleString(); }

  function ic(name, sz) {
    sz = sz || 14;
    var paths = {
      revenue:   '<line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
      ticket:    '<path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v2z"/>',
      calendar:  '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/>',
      checkin:   '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/>',
      messages:  '<path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/>',
      live:      '<polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/>',
      star:      '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
      trending:  '<polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/>',
      rocket:    '<path d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 0 0-2.91-.09z"/><path d="M12 15l-3-3a22 22 0 0 1 2-3.95A12.88 12.88 0 0 1 22 2c0 2.72-.78 7.5-6 11a22.35 22.35 0 0 1-4 2z"/>',
      mail:      '<path d="M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/><polyline points="22,6 12,13 2,6"/>',
      sparkle:   '<path d="M12 3l1.9 5.7L20 10l-5.7 1.9L12 18l-1.9-6.1L4 10l6.1-1.3z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/>',
      lightning: '<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>',
      chart:     '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
      pin:       '<path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/>',
      clock:     '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
      user:      '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
      check:     '<polyline points="20 6 9 17 4 12"/>',
      plus:      '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
      scan:      '<path d="M3 7V5a2 2 0 0 1 2-2h2"/><path d="M17 3h2a2 2 0 0 1 2 2v2"/><path d="M21 17v2a2 2 0 0 1-2 2h-2"/><path d="M7 21H5a2 2 0 0 1-2-2v-2"/>',
      download:  '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
      send:      '<line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/>',
      cog:       '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
      chevron:   '<polyline points="9 18 15 12 9 6"/>',
    };
    var p = paths[name] || '';
    return '<svg viewBox="0 0 24 24" width="' + sz + '" height="' + sz + '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-0.15em;flex:none;">' + p + '</svg>';
  }

  function get(action, params) {
    var p = Object.assign({ action: action }, params || {});
    var qs = Object.keys(p).map(function(k) { return encodeURIComponent(k) + '=' + encodeURIComponent(p[k]); }).join('&');
    return fetch(api + '?' + qs, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then(function(r) { return r.json(); })
      .then(function(j) {
        if (!j || j.success !== true) throw new Error((j && j.error && j.error.message) || 'Failed');
        return j.dashboard_result;
      });
  }

  /* ── greeting ─────────────────────────────────────────────────────── */

  function greeting() {
    var h = new Date().getHours();
    if (h < 12) return 'Good morning';
    if (h < 17) return 'Good afternoon';
    return 'Good evening';
  }

  /* ── shared pieces ────────────────────────────────────────────────── */

  // Every figure below is what the API returned. Zero is shown as zero and an
  // empty list says it is empty: organisers make decisions from this screen.
  function empty(text) { return '<p class="dsh-empty">' + esc(text) + '</p>'; }

  function change(p, period) {
    if (p == null || p === 0) return '<span class="dsh-delta neu">Same as ' + period + '</span>';
    return '<span class="dsh-delta ' + (p > 0 ? 'pos' : 'neg') + '">' + (p > 0 ? 'Up ' : 'Down ') + Math.abs(p) + '% on ' + period + '</span>';
  }

  function sparkLine(points, color) {
    if (!points || points.length < 2 || !points.some(function (v) { return v > 0; })) return '';
    var w = 110, h = 26, max = Math.max.apply(null, points);
    var line = points.map(function (v, i) { return (i / (points.length - 1) * w).toFixed(1) + ',' + (h - 3 - (v / max) * (h - 6)).toFixed(1); }).join(' ');
    return '<svg viewBox="0 0 ' + w + ' ' + h + '" width="110" height="26" role="img" aria-label="Revenue, last 7 days"><polyline points="' + line + '" fill="none" stroke="' + color + '" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
  }

  function kpi(label, value, note, icon, color, module, chart) {
    return '<div class="dsh-kpi" role="button" tabindex="0" onclick="switchEccModule(\'' + module + '\')" style="cursor:pointer;">' +
      '<div class="dsh-kpi-top"><div class="dsh-kpi-ic" style="background:color-mix(in srgb,' + color + ' 14%,transparent);color:' + color + ';">' + ic(icon, 16) + '</div><span class="dsh-kpi-label">' + esc(label) + '</span></div>' +
      '<div class="dsh-kpi-val">' + esc(value) + '</div><div class="dsh-kpi-sub">' + note + '</div><div class="dsh-kpi-spark">' + (chart || '') + '</div></div>';
  }

  function renderKpis(ov, spark) {
    function plain(text) { return '<span class="dsh-delta neu">' + esc(text) + '</span>'; }
    return '<div class="dsh-kpis">' +
      kpi('Revenue today', ov.revenue_today_fmt || money(0), change(ov.revenue_pct, 'yesterday'), 'revenue', '#7c3aed', 'finance', sparkLine(spark, '#7c3aed')) +
      kpi('Tickets sold today', fmt(ov.tickets_today), change(ov.tickets_pct, 'yesterday'), 'ticket', '#10b981', 'tickets') +
      kpi('Active events', fmt(ov.active_events), plain(fmt(ov.live_count) + ' live, ' + fmt(ov.upcoming_count) + ' upcoming'), 'calendar', '#3b82f6', 'events') +
      kpi('Check-ins today', fmt(ov.checkins_today), plain((ov.checkin_pct || 0) + '% of tickets sold'), 'checkin', '#f59e0b', 'check-in') +
      kpi('Unread messages', fmt(ov.pending_messages), plain(ov.pending_messages ? 'Waiting for a reply' : 'All answered'), 'messages', '#f43f5e', 'messages') +
      '</div>';
  }

  function renderLiveEvent(ev) {
    var body = empty('No event is running today.');
    if (ev && ev.title) {
      var pct = ev.tickets_sold ? Math.min(100, Math.round(ev.checkins / ev.tickets_sold * 100)) : 0;
      body = '<div class="dsh-live-box">' + (ev.cover ? '<div class="dsh-live-thumb-wrap"><img src="' + esc(ev.cover) + '" alt=""><span class="dsh-live-badge-tag">Live now</span></div>' : '') +
        '<div class="dsh-live-details"><div class="dsh-live-title"><span class="dsh-live-title-dot"></span> ' + esc(ev.title) + '</div>' +
        '<div class="dsh-live-venue">' + ic('pin', 12) + ' ' + esc(ev.venue || 'No venue set') + '</div>' +
        '<div class="dsh-live-progress-info"><span>' + fmt(ev.checkins) + ' of ' + fmt(ev.tickets_sold) + ' checked in</span><span>' + esc(ev.revenue_fmt) + '</span></div>' +
        '<div class="dsh-progress-track"><div class="dsh-progress-fill" style="width:' + pct + '%;"></div></div>' +
        '<button class="dsh-ai-btn" onclick="switchEccModule(\'check-in\')">Open check-in</button></div></div>';
    }
    return '<div class="dsh-card"><div class="dsh-card-head"><h3>Happening today</h3></div>' + body + '</div>';
  }

  function renderUpcoming(events) {
    if (!events || !events.length) return empty('No upcoming events. Create one to start selling tickets.');
    return events.map(function (ev) {
      return '<div class="dsh-upcoming-row" role="button" tabindex="0" onclick="switchEccModule(\'events\')" style="cursor:pointer;">' +
        '<div class="dsh-uc-thumb">' + (ev.cover ? '<img src="' + esc(ev.cover) + '" alt="">' : '') + '</div>' +
        '<div class="dsh-uc-info"><strong>' + esc(ev.title) + '</strong><span>' + esc(ev.start_date) + (ev.venue ? ', ' + esc(ev.venue) : '') + '</span></div>' +
        '<span class="dsh-uc-badge">' + esc(ev.days_label) + '</span>' + ic('chevron', 14) + '</div>';
    }).join('');
  }

  function renderSchedule(items) {
    if (!items || !items.length) return empty('Nothing is scheduled for today.');
    var labels = { completed: ['done', 'green', 'Finished'], live: ['live', 'rose', 'Now'], upcoming: ['upcoming', 'amber-outline', 'Later'] };
    return items.map(function (it) {
      var l = labels[it.status] || labels.upcoming;
      return '<div class="dsh-sched-row"><div class="dsh-sched-time">' + esc(it.start_time) + '</div><div class="dsh-sched-dot ' + l[0] + '"></div>' +
        '<div class="dsh-sched-info"><strong>' + esc(it.title) + '</strong><small>' + esc(it.location) + '</small></div><span class="dsh-pill ' + l[1] + '">' + l[2] + '</span></div>';
    }).join('');
  }

  function renderBookings(rows) {
    if (!rows || !rows.length) return empty('No bookings yet.');
    return '<table class="dsh-table"><thead><tr><th>Attendee</th><th>Event</th><th>Ticket</th><th>Amount</th><th>Payment</th></tr></thead><tbody>' + rows.map(function (r) {
      return '<tr><td><strong>' + esc(r.customer) + '</strong></td><td>' + esc(r.event) + '</td><td>' + esc(r.ticket_type || '-') + '</td><td>' + esc(r.amount_fmt) + '</td><td><span class="dsh-pill ' + (r.status === 'Paid' ? 'green' : 'amber') + '">' + esc(r.status) + '</span></td></tr>';
    }).join('') + '</tbody></table>';
  }

  function renderWeekOverview(w) {
    w = w || {};
    return '<div class="dsh-week-grid">' + [
      ['Total revenue', w.revenue_ytd_fmt || money(0), 'revenue'], ['Total tickets sold', fmt(w.tickets_ytd), 'ticket'], ['Events this month', fmt(w.events_month), 'calendar'],
      ['Check-in rate', (w.checkin_rate || 0) + '%', 'check'], ['Average rating', w.avg_rating ? w.avg_rating + ' out of 5' : 'No reviews yet', 'star']
    ].map(function (it) {
      return '<div class="dsh-week-item"><div class="dsh-week-ic">' + ic(it[2], 15) + '</div><div class="dsh-week-main"><div class="dsh-week-label">' + esc(it[0]) + '</div><div class="dsh-week-val">' + esc(it[1]) + '</div></div></div>';
    }).join('') + '</div>';
  }

  function renderInsights(items) {
    if (!items || !items.length) return empty('Nothing needs your attention.');
    return items.map(function (it) {
      return '<div class="dsh-ai-card"><div class="dsh-ai-content"><div class="dsh-ai-title">' + esc(it.title) + '</div><div class="dsh-ai-body">' + esc(it.body) + '</div></div>' +
        '<button class="dsh-ai-btn" onclick="switchEccModule(\'' + esc(it.action_mod) + '\')">' + esc(it.action) + '</button></div>';
    }).join('');
  }

  function renderQuickActions() {
    var actions = [
      { label: 'Create Ticket Type', mod: 'tickets', icon: 'plus' },
      { label: 'Scan Ticket', mod: 'check-in', icon: 'scan' },
      { label: 'View Check-in LIVE', mod: 'check-in', icon: 'chart' },
      { label: 'Send Event Reminder', mod: 'messages', icon: 'send' },
      { label: 'Download Sales Report', mod: 'finance', icon: 'download' },
    ];

    return '<div class="dsh-qa-list">' + actions.map(function(a) {
      return '<button class="dsh-qa-row" onclick="switchEccModule(\'' + a.mod + '\')">' +
        '<div class="dsh-qa-ic">' + ic(a.icon, 14) + '</div>' +
        '<span>' + esc(a.label) + '</span>' +
        (a.badge ? '<span class="dsh-live-badge-tag" style="position:static;margin-left:auto;padding:0.15rem 0.5rem;font-size:0.55rem;">' + a.badge + '</span>' : '') +
      '</button>';
    }).join('') + '</div>';
  }

  /* ── main render ──────────────────────────────────────────────────── */

  function render() {
    if (!ROOT) ROOT = document.getElementById('mod-dashboard');
    if (!ROOT) return;

    var d = state.data;
    var ov = d.overview || {};
    var spark = d.spark || [];
    var live = d.live || null;
    var upcoming = d.upcoming || [];
    var sched = d.schedule || [];
    var bookings = d.bookings || [];
    var week = d.week || {};
    var insights = d.insights || [];

    var h = new Date().getHours();
    var emoji = h < 12 ? '☀️' : h < 17 ? '👋' : '🌙';

    var name = window.__eccUserName || '';

    ROOT.innerHTML =
      '<div class="dsh-root">' +
        /* ── Main Column ── */
        '<div class="dsh-main-col">' +

          /* Header */
          '<div class="dsh-header">' +
            '<div class="dsh-header-left">' +
              '<h1 class="dsh-greeting">' + greeting() + ', <span class="dsh-greeting-name">' + esc(name) + '</span> ' + emoji + '</h1>' +
              '<p class="dsh-subtitle">Here\'s what\'s happening with your events today.</p>' +
            '</div>' +
          '</div>' +

          /* Top KPI Cards */
          renderKpis(ov, spark) +

          /* Mid Row: Live Operations & Upcoming */
          '<div class="dsh-mid-row">' +
            renderLiveEvent(live) +
            '<div class="dsh-card">' +
              '<div class="dsh-card-head"><h3>Upcoming events</h3><button class="dsh-card-link" onclick="switchEccModule(\'events\')">View All</button></div>' +
              '<div class="dsh-upcoming-list">' + renderUpcoming(upcoming) + '</div>' +
            '</div>' +
          '</div>' +

          (insights.length ? '<div class="dsh-card"><div class="dsh-card-head"><h3>Needs attention</h3></div>' + renderInsights(insights) + '</div>' : '') +

          /* Lower Middle Row: Schedule & Bookings */
          '<div class="dsh-bottom-row">' +
            '<div class="dsh-card">' +
              '<div class="dsh-card-head"><h3>Today\'s Schedule</h3><button class="dsh-card-link" onclick="switchEccModule(\'events\')">Full Schedule</button></div>' +
              '<div class="dsh-sched-list">' + renderSchedule(sched) + '</div>' +
            '</div>' +
            '<div class="dsh-card">' +
              '<div class="dsh-card-head"><h3>Recent Bookings</h3><button class="dsh-card-link" onclick="switchEccModule(\'attendees\')">View All</button></div>' +
              renderBookings(bookings) +
            '</div>' +
          '</div>' +

          /* Week Overview */
          '<div class="dsh-card">' +
            '<div class="dsh-card-head"><h3>All time</h3></div>' +
            renderWeekOverview(week) +
          '</div>' +

        '</div>' + /* end dsh-main-col */
      '</div>';
  }

  /* ── data fetch ───────────────────────────────────────────────────── */

  function loadAll() {
    if (state.loading) return;
    state.loading = true;

    var existingName = document.querySelector('#mod-dashboard .ecc-hero-greeting h1, .acc-user-name');
    if (existingName) {
      var raw = existingName.textContent.trim();
      var parts = raw.split(',');
      if (parts[1]) window.__eccUserName = parts[1].trim().replace(/[^a-zA-Z\s]/g,'').trim();
      else if (raw) window.__eccUserName = raw.split(' ')[0];
    }

    Promise.all([
      get('overview'),
      get('spark'),
      get('live'),
      get('upcoming', { limit: 3 }),
      get('schedule', { limit: 5 }),
      get('bookings', { limit: 6 }),
      get('week'),
      get('insights'),
    ]).then(function(results) {
      state.data = {
        overview: results[0],
        spark:    results[1].data || results[1],
        live:     results[2].data !== undefined ? results[2].data : results[2],
        upcoming: results[3].data || results[3],
        schedule: results[4].data || results[4],
        bookings: results[5].data || results[5],
        week:     results[6],
        insights: results[7].data || results[7],
      };
      if (Array.isArray(results[1])) state.data.spark = results[1];
      state.loading = false;
      state.booted  = true;
      render();
    }).catch(function(err) {
      state.loading = false;
      console.warn('[Dashboard] load error:', err);
      if (ROOT) ROOT.innerHTML = '<div class="dsh-card"><h3>Your dashboard could not load</h3><p>Check your connection, then try again. Your events and sales are not affected.</p><button class="dsh-ai-btn" onclick="DashboardConsole.refresh()">Try again</button></div>';
    });
  }

  /* ── public API ───────────────────────────────────────────────────── */

  return {
    init: function() {
      ROOT = document.getElementById('mod-dashboard');
      if (!ROOT) return;
      loadAll();
    },
    refresh: function() {
      state.booted = false;
      loadAll();
    },
  };
})();
