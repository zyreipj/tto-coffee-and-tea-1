/* POS and kitchen screens: connection notice, and asking before signing out a shared tablet. */
(function () {
  var bar = document.querySelector('[data-offline]');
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
  document.addEventListener('submit', function (e) {
    if (navigator.onLine) return;
    e.preventDefault(); e.stopImmediatePropagation();
    alert('No connection. Nothing was saved. Try again when it is back.');
  }, true);

  document.querySelectorAll('form[data-once]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      if (form.getAttribute('data-sent')) { e.preventDefault(); return; }
      form.setAttribute('data-sent', '1');
    });
    window.addEventListener('pageshow', function () { form.removeAttribute('data-sent'); });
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
  if (panel && window.fetch && window.FormData) {
    var say = document.querySelector('[data-pos-say]');
    var queue = Promise.resolve(); // one change at a time, in the order they were tapped
    var load = function (url, opts, isItem) {
      queue = queue.then(function () {
        panel.classList.add('is-busy');
        return fetch(url, Object.assign({ credentials: 'same-origin', headers: { 'Accept': 'application/json' }, cache: 'no-store' }, opts))
          .then(function (r) {
            if (!/json/.test(r.headers.get('Content-Type') || '')) { location.reload(); return null; } // signed out or the tablet was revoked
            return r.json();
          })
          .then(function (d) {
            if (!d) return;
            var hadFocus = panel.contains(document.activeElement);
            panel.innerHTML = d.html;
            var h = panel.querySelector('#pos-order-h');
            if (isItem && window.innerWidth < 900) panel.scrollIntoView();
            if ((isItem || hadFocus) && h) { h.tabIndex = -1; h.focus({ preventScroll: true }); }
            var total = panel.querySelector('.total');
            if (say && d.ok && !isItem) say.textContent = total ? 'Order updated. ' + total.textContent.replace('Total', 'Total ') : 'The order is empty.';
          })
          .catch(function () { alert('No connection. The order was not changed.'); })
          .then(function () { panel.classList.remove('is-busy'); });
      });
    };
    document.addEventListener('submit', function (e) {
      if (!e.target.matches('form[data-pos-form]')) return;
      e.preventDefault();
      var data = new FormData(e.target);
      data.append('_ajax', '1');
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

  // ---- Open orders, every 5 seconds while the screen is visible
  var list = document.querySelector('[data-pos-poll]');
  if (list && window.fetch) {
    var note = document.querySelector('[data-poll-note]');
    var cursor = list.getAttribute('data-cursor');
    note.textContent = 'Updates every 5 seconds.';
    setInterval(function () {
      if (document.hidden) return;
      fetch(list.getAttribute('data-pos-poll') + '?since=' + encodeURIComponent(cursor), { credentials: 'same-origin', headers: { 'Accept': 'application/json' }, cache: 'no-store' })
        .then(function (r) {
          if (r.status === 429) return null;
          if (r.redirected || r.status === 403) { location.reload(); return null; }
          if (!r.ok) throw new Error(r.status);
          return r.json();
        })
        .then(function (d) {
          if (!d) return;
          if (note.textContent !== 'Updates every 5 seconds.') note.textContent = 'Updates every 5 seconds.';
          if (d.changed) { cursor = d.cursor; list.innerHTML = d.html; }
        })
        .catch(function () { note.textContent = "Can't reach the server. This list may be out of date."; });
    }, 5000);
  }
})();
