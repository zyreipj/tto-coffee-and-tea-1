/* T'TO: phone menu button. Keyboard and screen-reader friendly; closes with Escape or on wider screens. */
(function () {
  var btn = document.querySelector('[data-menu-toggle]');
  var panel = document.querySelector('[data-menu]');
  if (!btn || !panel) return;

  var openLabel = btn.hasAttribute('data-unread') ? 'Open menu, you have unread messages' : 'Open menu';
  btn.setAttribute('aria-label', openLabel);
  function set(open) {
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    btn.setAttribute('aria-label', open ? 'Close menu' : openLabel);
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

/* T'TO invitations: copy or share the link. Without JavaScript it can be selected and copied by hand. */
(function () {
  var box = document.querySelector('[data-share]');
  if (!box) return;
  var copy = box.querySelector('[data-copy]'), send = box.querySelector('[data-send-link]');
  var input = document.getElementById(copy.getAttribute('data-copy'));
  var live = document.createElement('p');
  live.className = 'small mt no-mb';
  live.setAttribute('role', 'status');
  box.parentNode.insertBefore(live, box.nextSibling);
  function say(msg) { live.textContent = ''; setTimeout(function () { live.textContent = msg; }, 30); }
  function byHand() {
    input.focus();
    input.select();
    var ok = false;
    try { ok = document.execCommand('copy'); } catch (e) {}
    say(ok ? 'Copied. Paste it in a message to your friend.' : 'The link is selected. Copy it from here.');
  }
  copy.addEventListener('click', function () {
    if (!navigator.clipboard) { byHand(); return; }
    navigator.clipboard.writeText(input.value).then(function () { say('Copied. Paste it in a message to your friend.'); }, byHand);
  });
  if (navigator.share) {
    send.hidden = false;
    send.addEventListener('click', function () {
      navigator.share({ title: "T'TO Coffee and Tea", text: "Create an account at T'TO with my link, and we both get points.", url: input.value }).catch(function () {}); // closed without sharing
    });
  }
  box.hidden = false;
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

  // The number on the Order button goes up at once. Whoever opens the order before the server has
  // the item waits for that first, so it is really in there.
  // Every tap adds one, also while an earlier one is on its way.
  var adding = 0, next = null, most = 0;
  function added(form) {
    adding--;
    form.adding--;
    if (!form.adding) form.querySelector('[data-add]').removeAttribute('aria-busy');
    if (!adding && next) { location.href = next; next = null; }
  }
  document.addEventListener('click', function (ev) {
    var a = ev.target.closest('.cart-btn, .order-bar');
    if (!a || !adding || ev.ctrlKey || ev.metaKey || ev.shiftKey) return;
    ev.preventDefault();
    next = a.href;
  });
  window.addEventListener('pageshow', function (ev) { // back on a page that was left while adding
    if (!ev.persisted) return;
    adding = most = 0; next = null;
    document.querySelectorAll('[data-add][aria-busy]').forEach(function (b) { b.removeAttribute('aria-busy'); b.form.adding = 0; });
  });

  // Add simple items (beans, tea, pastries) from the menu without leaving the page.
  document.querySelectorAll('form[data-ajax-add]').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      if (!window.fetch || !window.FormData || !window.TtoNet) return;
      ev.preventDefault();
      var button = form.querySelector('[data-add]'), bad = form.querySelector('[data-no-answer]');
      button.setAttribute('aria-busy', 'true');
      if (bad) bad.remove();
      var data = new FormData(form);
      data.append('_ajax', '1');
      data.append('once', window.TtoNet.once());
      adding++;
      form.adding = (form.adding || 0) + 1;
      window.TtoNet.ask(form.action, { method: 'POST', body: data, keepalive: true }, function (r) {
        return /json/.test(r.headers.get('Content-Type') || '') ? r.json().then(function (j) { return { ok: r.ok, j: j }; }) : null;
      })
        .then(function (res) {
          if (!res) { form.submit(); return; } // the form expired: the page says so
          if (!res.ok || !res.j.ok) { say(res.j.error || 'That item could not be added.'); form.submit(); return; }
          most = Math.max(most, res.j.count); // answers can arrive in another order
          if (adding === 1) { // the last one: now the server's number is the number shown
            var count = most;
            most = 0;
            document.querySelectorAll('[data-count]').forEach(function (c) {
              c.textContent = count;
              c.setAttribute('aria-label', count + ' items in your order');
            });
            document.querySelectorAll('[data-count-text]').forEach(function (t) { t.textContent = count + (count === 1 ? ' item' : ' items'); });
          }
          var name = (form.querySelector('[data-add]') || {}).getAttribute ? form.querySelector('[data-add]').getAttribute('aria-label').replace(/^Add | to your order$/g, '') : 'Item';
          say(name + ' added. ' + res.j.count + ' in your order.');
          added(form);
        })
        // Not sent again by itself: it may be in the order already.
        .catch(function () {
          if (form.querySelector('[data-no-answer]')) { added(form); return; }
          var p = document.createElement('p');
          p.className = 'err-msg mt no-mb';
          p.setAttribute('role', 'alert');
          p.setAttribute('data-no-answer', '');
          p.textContent = "The answer didn't arrive. Look at your order before you add it again.";
          form.appendChild(p);
          added(form);
        });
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
    if (window.TtoNet) cfg.addEventListener('submit', function () {
      var tap = cfg.querySelector('[name="once"]') || cfg.appendChild(document.createElement('input'));
      tap.type = 'hidden'; tap.name = 'once'; tap.value = window.TtoNet.once();
    });
    if (window.TtoSendOnce) window.TtoSendOnce(cfg, 'No answer yet. Look at your order before you add it again.');
  }

  // Order page: checks the status every 10 seconds while the tab is visible (P2) and, when it
  // changes, swaps in the updated page and announces it. Stops once picked up or cancelled.
  var hero = document.querySelector('[data-order-status]');
  if (hero && window.fetch && window.DOMParser && window.TtoNet) {
    var STATUS_MS = 10000, statusTimer = null, lastCheck = 0, checking = false, checked = window.TtoNet.clock();
    // Shown while there is no connection, so nobody waits for "ready" on a page that stopped.
    var lost = document.createElement('p');
    lost.className = 'on-dark-text small mt no-mb';
    lost.setAttribute('role', 'status');
    hero.appendChild(lost);
    var statusUrl = hero.getAttribute('data-status-url');
    var current = hero.getAttribute('data-order-status');
    var updated = hero.getAttribute('data-updated');
    var wrap = hero.parentNode;
    var sound = wrap.querySelector('[data-sound-box]'); // its button is already set up by sound.js, so it stays the same one
    var stopped = hero.hasAttribute('data-final');
    var later = function (ms) { clearTimeout(statusTimer); if (!stopped) statusTimer = setTimeout(check, ms); };
    var refresh = function () {
      return window.TtoNet.ask(location.href, { headers: {} }, function (r) { return r.text(); })
        .then(function (html) {
          var doc = new DOMParser().parseFromString(html, 'text/html');
          var next = doc.querySelector('[data-order-status]');
          if (!next) return;
          var before = current, focused = sound && sound.contains(document.activeElement) ? document.activeElement : null;
          wrap.innerHTML = next.parentNode.innerHTML;
          document.title = doc.title;
          var place = wrap.querySelector('[data-sound-box]');
          if (place && sound) { place.replaceWith(sound); if (focused) focused.focus({ preventScroll: true }); }
          hero = wrap.querySelector('[data-order-status]');
          hero.appendChild(lost);
          current = hero.getAttribute('data-order-status');
          updated = hero.getAttribute('data-updated');
          stopped = hero.hasAttribute('data-final');
          if (current === 'ready' && before !== 'ready' && window.TtoSound) window.TtoSound.beep();
          var h = hero.querySelector('h1');
          if (h) say(h.textContent);
        });
    };
    var check = function () {
      if (document.hidden || stopped || checking) return;
      if (Date.now() - lastCheck < 1100) { later(1100); return; } // the server allows one check a second
      lastCheck = Date.now();
      checking = true;
      window.TtoNet.ask(statusUrl, {}, function (r) {
        if (r.status === 429) { later(2000); return null; }
        if (r.status === 404) { stopped = true; return null; }
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
      })
        .then(function (j) {
          if (!j) { checking = false; return; }
          var p = (j.status !== current || j.updated_at !== updated) ? refresh() : null;
          return Promise.resolve(p).then(function () { checking = false; checked = window.TtoNet.clock(); lost.textContent = ''; later(STATUS_MS); });
        })
        .catch(function () {
          checking = false;
          lost.textContent = "Can't reach the café. Last checked " + checked + '. Trying again…';
          later(window.TtoNet.RETRY_MS);
        });
    };
    document.addEventListener('visibilitychange', function () { if (!document.hidden) check(); else clearTimeout(statusTimer); });
    window.addEventListener('online', check);
    later(STATUS_MS);
  }

  // Send order: one press only (the server also refuses a second order for the same form).
  var checkout = document.querySelector('form[data-checkout]');
  if (checkout) {
    // After a refused send, take the person to the first problem (Test the site: on phones the
    // messages were a long scroll below the top of the page).
    var firstBad = checkout.querySelector('[aria-invalid="true"]');
    var formError = checkout.parentNode.querySelector('.notice.error');
    var target = firstBad || formError;
    if (target) {
      if (!firstBad) target.setAttribute('tabindex', '-1');
      // After load: the browser restores the scroll position of a re-shown form, which would undo an earlier scroll.
      var bring = function () {
        target.scrollIntoView({ block: 'center' });
        target.focus({ preventScroll: true });
        // Put the cursor after what was typed, so fixing a number adds to it (Test ordering end to end:
        // typing went in front of the kept text).
        if (typeof target.setSelectionRange === 'function') {
          try { var n = target.value.length; target.setSelectionRange(n, n); } catch (e) {} // some input types don't allow it
        }
      };
      if (document.readyState === 'complete') setTimeout(bring, 50);
      else window.addEventListener('load', function () { setTimeout(bring, 50); });
    }
    var send = checkout.querySelector('[data-send]'), sendTimer = null, noAnswer = null;
    var free = function () {
      clearTimeout(sendTimer);
      send.disabled = false;
      send.removeAttribute('aria-busy');
      send.textContent = 'Send order';
    };
    checkout.addEventListener('submit', function () {
      send.disabled = true;
      send.setAttribute('aria-busy', 'true');
      send.textContent = 'Sending…';
      if (noAnswer) noAnswer.textContent = '';
      sendTimer = setTimeout(function () {
        free();
        if (!noAnswer) {
          noAnswer = document.createElement('p');
          noAnswer.className = 'err-msg mt no-mb';
          noAnswer.setAttribute('role', 'alert');
          checkout.appendChild(noAnswer);
        }
        noAnswer.textContent = "No answer yet. You can send it again: you won't get a second order.";
      }, 15000);
    });
    window.addEventListener('pageshow', free); // after the Back button
  }
})();
