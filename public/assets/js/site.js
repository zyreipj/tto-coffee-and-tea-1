/* T'TO: phone menu button. Keyboard and screen-reader friendly; closes with Escape or on wider screens. */
(function () {
  var btn = document.querySelector('[data-menu-toggle]');
  var panel = document.querySelector('[data-menu]');
  if (!btn || !panel) return;

  function set(open) {
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    btn.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
    panel.hidden = !open;
  }

  btn.addEventListener('click', function () { set(panel.hidden); });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && !panel.hidden) { set(false); btn.focus(); }
  });
  if (window.matchMedia) {
    var wide = window.matchMedia('(min-width: 768px)');
    var onChange = function () { if (wide.matches) set(false); };
    if (wide.addEventListener) wide.addEventListener('change', onChange); else if (wide.addListener) wide.addListener(onChange);
  }
})();

/* T'TO ordering: progressive enhancement only. Every form also works without JavaScript.
   Prices shown here are a preview; the server always recalculates them from the menu. */
(function () {
  var live = document.createElement('div');
  live.className = 'sr';
  live.setAttribute('aria-live', 'polite');
  document.body.appendChild(live);
  function say(msg) { live.textContent = ''; setTimeout(function () { live.textContent = msg; }, 30); }
  function peso(n) { return '₱' + Number(n).toLocaleString('en-PH'); }

  // Add simple items (beans, tea, pastries) from the menu without leaving the page.
  document.querySelectorAll('form[data-ajax-add]').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      if (!window.fetch || !window.FormData) return;
      ev.preventDefault();
      var data = new FormData(form);
      data.append('_ajax', '1');
      fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
        .then(function (res) {
          if (!res.ok || !res.j.ok) { say(res.j.error || 'That item could not be added.'); form.submit(); return; }
          document.querySelectorAll('[data-count]').forEach(function (c) {
            c.textContent = res.j.count;
            c.setAttribute('aria-label', res.j.count + ' items in your order');
          });
          document.querySelectorAll('[data-count-text]').forEach(function (t) { t.textContent = res.j.count + (res.j.count === 1 ? ' item' : ' items'); });
          var name = (form.querySelector('[data-add]') || {}).getAttribute ? form.querySelector('[data-add]').getAttribute('aria-label').replace(/^Add | to your order$/g, '') : 'Item';
          say(name + ' added. ' + res.j.count + ' in your order.');
        })
        .catch(function () { form.submit(); });
    });
  });

  // Options form: quantity stepper and the price on the Add button.
  var cfg = document.querySelector('[data-configure]');
  if (cfg) {
    var qty = cfg.querySelector('input[name="quantity"]');
    var label = cfg.querySelector('[data-add-label]');
    var base = parseInt(cfg.getAttribute('data-base'), 10) || 0;
    var update = function () {
      var q = Math.max(1, Math.min(20, parseInt(qty.value, 10) || 1));
      var unit = base;
      cfg.querySelectorAll('input[name="extras[]"]:checked').forEach(function (x) { unit += parseInt(x.getAttribute('data-price'), 10) || 0; });
      if (label) label.textContent = 'Add to order, ' + peso(unit * q);
    };
    cfg.querySelectorAll('[data-step]').forEach(function (b) {
      b.addEventListener('click', function () {
        var q = (parseInt(qty.value, 10) || 1) + parseInt(b.getAttribute('data-step'), 10);
        qty.value = Math.max(1, Math.min(20, q));
        update();
      });
    });
    cfg.addEventListener('change', update);
    qty.addEventListener('input', update);
    update();
  }

  // Send order: one press only (the server also refuses a second order for the same form).
  var checkout = document.querySelector('form[data-checkout]');
  if (checkout) {
    checkout.addEventListener('submit', function () {
      var b = checkout.querySelector('[data-send]');
      if (b) { b.disabled = true; b.setAttribute('aria-busy', 'true'); b.textContent = 'Sending…'; }
    });
  }
})();
