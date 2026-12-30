/* POS and kitchen screens: connection notice, and asking before signing out a shared tablet. */
(function () {
  var bar = document.querySelector('[data-offline]:not([data-ask])'); // with data-ask it's the POS, see below
  function net() { if (bar) bar.hidden = navigator.onLine; }
  window.addEventListener('online', net);
  window.addEventListener('offline', net);
  net();

  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    var dlg = document.getElementById(form.getAttribute('data-confirm'));
    if (!dlg || !dlg.showModal) return; // older browsers: the form just submits
    form.addEventListener('submit', function (e) { e.preventDefault(); dlg.showModal(); });
    dlg.querySelector('[data-no]').addEventListener('click', function () { dlg.close(); });
    dlg.querySelector('[data-yes]').addEventListener('click', function (e) { e.target.setAttribute('aria-busy', 'true'); form.submit(); });
  });
})();

/* The counter: search, changing the order without reloading, cash and change, open orders.
   Everything is also a normal link or form. Prices and totals always come from the server. */
(function () {
  function peso(c) { return '₱' + (c / 100).toLocaleString('en-PH', { minimumFractionDigits: c % 100 ? 2 : 0 }); }

  // Without a connection nothing is sent, so nobody thinks an order was saved.
  var lost = false, contact = null; // contact: asks the server now
  document.addEventListener('submit', function (e) {
    if (navigator.onLine && !lost) return;
    e.preventDefault(); e.stopImmediatePropagation();
    alert('No connection, so nothing was sent. Try again when it is back.');
    if (contact) contact();
  }, true);

  document.querySelectorAll('form[data-once]').forEach(function (form) {
    window.TtoSendOnce(form, 'No answer yet. You can send it again: it is saved only once.');
  });

  document.querySelectorAll('[data-print]').forEach(function (b) { b.hidden = false; b.addEventListener('click', function () { window.print(); }); });

  // ---- Search
  var box = document.querySelector('[data-pos-search]');
  if (box) {
    box.hidden = false;
    var none = document.querySelector('[data-pos-none]');
    box.querySelector('input').addEventListener('input', function () {
      var q = this.value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f'’]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
      var any = false;
      document.querySelectorAll('[data-pos-group]').forEach(function (g) {
        var some = false;
        g.querySelectorAll('.pos-item').forEach(function (i) { i.hidden = i.getAttribute('data-name').indexOf(q) < 0; some = some || !i.hidden; });
        g.hidden = !some; any = any || some;
      });
      none.hidden = any;
    });
  }

  // ---- The order panel
  var panel = document.querySelector('[data-pos-panel]');
  var unsure = null; // shows the order as the server has it, after a change without an answer
  if (panel && window.fetch && window.FormData) {
    var say = document.querySelector('[data-pos-say]');
    var queue = Promise.resolve(); // one change at a time, in the order they were tapped
    var load = function (url, opts, isItem, quiet) {
      queue = queue.then(function () {
        panel.classList.add('is-busy');
        return window.TtoNet.ask(url, opts, function (r) {
          if (!/json/.test(r.headers.get('Content-Type') || '')) { location.reload(); return null; } // signed out or the tablet was revoked
          return r.json();
        })
          .then(function (d) {
            if (!d) return;
            unsure = null;
            var hadFocus = panel.contains(document.activeElement);
            panel.innerHTML = d.html;
            var h = panel.querySelector('#pos-order-h');
            if (isItem && window.innerWidth < 900) panel.scrollIntoView();
            if ((isItem || hadFocus) && h) { h.tabIndex = -1; h.focus({ preventScroll: true }); }
            var total = panel.querySelector('.total');
            if (say && d.ok && !isItem) say.textContent = total ? 'Order updated. ' + total.textContent.replace('Total', 'Total ') : 'The order is empty.';
          })
          .catch(function () {
            panel.querySelectorAll('[data-sent]').forEach(function (f) { f.removeAttribute('data-sent'); });
            if (quiet) return;
            unsure = function () { unsure = null; load(panel.getAttribute('data-pos-panel') + '?_ajax=1', {}, false, true); };
            if (contact) contact();
            alert("No answer from the server. Check the order before you go on: the last change may be missing.");
          })
          .then(function () { panel.classList.remove('is-busy'); });
      });
    };
    document.addEventListener('submit', function (e) {
      if (!e.target.matches('form[data-pos-form]')) return;
      e.preventDefault();
      if (e.target.contains(document.getElementById('pos-qty'))) { // a double tap is one drink, not two; the answer brings a new form
        if (e.target.getAttribute('data-sent')) return;
        e.target.setAttribute('data-sent', '1');
      }
      var data = new FormData(e.target);
      data.append('_ajax', '1');
      data.append('once', window.TtoNet.once());
      load(e.target.action, { method: 'POST', body: data }, false);
    });
    document.addEventListener('click', function (e) {
      var a = e.target.closest('a[data-pos-item]');
      if (!a) return;
      e.preventDefault();
      var u = new URL(a.href);
      u.searchParams.set('_ajax', '1'); u.hash = '';
      load(u.toString(), {}, true);
    });
  }

  // ---- Payment: only the chosen method's fields, and the change as a preview
  document.querySelectorAll('[data-pay]').forEach(function (pay) {
    var total = parseInt(pay.getAttribute('data-total'), 10);
    var cash = pay.querySelector('[name="cash_given"]');
    var change = pay.querySelector('[data-change]');
    function show() {
      var m = pay.querySelector('[name="method"]:checked');
      pay.querySelectorAll('[data-method]').forEach(function (d) { d.hidden = !m || d.getAttribute('data-method') !== m.value; });
      var v = cash.value.replace(/[₱,\s]/g, '');
      var ok = /^\d+(\.\d{1,2})?$/.test(v);
      var diff = ok ? Math.round(parseFloat(v) * 100) - total : 0;
      change.textContent = !ok ? '' : (diff < 0 ? peso(-diff) + ' short' : 'Change: ' + peso(diff));
    }
    pay.querySelector('[data-quick]').hidden = false;
    pay.addEventListener('click', function (e) {
      var b = e.target.closest('[data-cash]');
      if (b) { cash.value = b.getAttribute('data-cash'); show(); }
    });
    pay.addEventListener('input', show);
    pay.addEventListener('change', show);
    show();
  });

  // ---- Every 5 seconds while the screen is visible: whether the server answers, and the open orders.
  // The browser calls Wi-Fi without internet "online", so only an answer counts.
  var bar = document.querySelector('[data-offline][data-ask]');
  if (bar && window.fetch && window.TtoNet) {
    var list = document.querySelector('[data-pos-poll]');
    var note = document.querySelector('[data-poll-note]');
    var askUrl = bar.getAttribute('data-ask');
    var cursor = list ? list.getAttribute('data-cursor') : '';
    var checked = window.TtoNet.clock();
    var timer = null, asking = false, last = 0;
    var EVERY_MS = 5000;
    var next = function (ms) { clearTimeout(timer); timer = setTimeout(contact, ms); };
    var tell = function (yes) {
      lost = yes;
      bar.hidden = !yes;
      if (yes) bar.querySelector('span').textContent = "Can't reach the server. Last checked " + checked + '. Nothing can be saved until it reconnects.';
      if (note) note.textContent = yes ? 'Last checked ' + checked + '. This list may be out of date.' : 'Updates every 5 seconds.';
    };
    contact = function () {
      clearTimeout(timer);
      if (document.hidden || asking) return;
      var wait = 1100 - (Date.now() - last); // the server allows one a second
      if (wait > 0) { next(wait); return; }
      last = Date.now();
      asking = true;
      window.TtoNet.ask(askUrl + '?since=' + encodeURIComponent(cursor), {}, function (r) {
        if (r.status === 429) return { retry: true }; // another window of this tablet asked at the same moment
        if (r.redirected || r.status === 401 || r.status === 403) { // signed out, or the tablet was revoked: the page itself says which
          if (list) location.reload(); else location.href = askUrl.replace(/\/orders\.json$/, '');
          return null;
        }
        return r.ok ? r.json() : { failed: true };
      }).then(function (d) {
        asking = false;
        if (!d) return;
        if (d.retry) { next(1500); return; }
        if (d.failed) { if (note) note.textContent = 'Last checked ' + checked + '. This list may be out of date.'; next(EVERY_MS); return; }
        checked = window.TtoNet.clock();
        if (d.changed) { cursor = d.cursor; if (list) list.innerHTML = d.html; }
        tell(false);
        if (unsure) unsure();
        next(EVERY_MS);
      }).catch(function () { asking = false; tell(true); next(window.TtoNet.RETRY_MS); });
    };
    document.addEventListener('visibilitychange', function () { if (document.hidden) clearTimeout(timer); else contact(); });
    window.addEventListener('online', contact);
    window.addEventListener('offline', function () { tell(true); });
    if (note) note.textContent = 'Updates every 5 seconds.';
    next(EVERY_MS);
  }
})();
