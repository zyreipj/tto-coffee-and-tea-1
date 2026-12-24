/* T'TO staff order screen (docs/DEVELOPMENT-RULES.md): polls every 5 seconds while the tab is visible,
   shows new orders with a "Just in" cue and an optional sound, and sends actions without reloading.
   Every action is also a normal form, so the screen works without JavaScript (minus live updates). */
(function () {
  var board = document.querySelector('[data-board]');
  if (!board || !window.fetch || !window.FormData) return;
  var POLL_MS = 5000;
  var pollUrl = board.getAttribute('data-poll');
  var cursor = board.getAttribute('data-cursor') || '';
  var statusEl = document.querySelector('[data-board-status]');
  var live = document.querySelector('[data-board-live]');
  var baseTitle = document.title;
  var timer = null, inFlight = false, pending = null, failures = 0, lastPoll = 0;
  var known = {};
  board.querySelectorAll('[data-order]').forEach(function (c) { known[c.getAttribute('data-order')] = true; });

  var gone = {};
  board.querySelectorAll('[data-cancelled]').forEach(function (c) { gone[c.getAttribute('data-cancelled')] = true; });

  function say(msg) { if (!live) return; live.textContent = ''; setTimeout(function () { live.textContent = msg; }, 30); }
  function clock() { return new Date().toLocaleTimeString('en-PH', { hour: 'numeric', minute: '2-digit', second: '2-digit', timeZone: 'Asia/Manila' }); }
  function setStatus(msg, warn) { if (!statusEl) return; statusEl.textContent = msg; statusEl.classList.toggle('warn', !!warn); }
  function newCount() { return board.querySelectorAll('.ocard.new').length; }
  function setTitle() { var n = newCount(); document.title = (n ? '(' + n + ' new) ' : '') + baseTitle; }

  // ---- Replace the board, keeping open panels (sold-out list, a cancel form) open.
  function typing() {
    var a = document.activeElement;
    return a && board.contains(a) && (a.tagName === 'INPUT' && a.type !== 'radio' && a.type !== 'hidden' || a.tagName === 'TEXTAREA');
  }
  function apply(data) {
    if (typing() || board.querySelector('.cancel-box[open]')) { pending = data; return; }
    pending = null;
    var open = [];
    board.querySelectorAll('details[open][data-keep]').forEach(function (d) { open.push(d.getAttribute('data-keep')); });
    board.innerHTML = data.html;
    open.forEach(function (k) { var d = board.querySelector('details[data-keep="' + k + '"]'); if (d) d.open = true; });
    var fresh = [];
    (data.orders || []).forEach(function (o) {
      if (!known[o.id] && o.status === 'new' && !o.counter) fresh.push(o); // counter orders were made by the team
    });
    known = {};
    (data.orders || []).forEach(function (o) { known[o.id] = true; });
    fresh.forEach(function (o) {
      var card = board.querySelector('[data-order="' + o.id + '"]');
      if (!card) return;
      card.classList.add('just-in');
      var tag = card.querySelector('[data-tag]');
      if (tag) tag.innerHTML = ' <span class="tag-new">Just in</span>';
    });
    var news = fresh.map(function (o) { return 'New order ' + o.number + ' for ' + o.name + ', pickup ' + o.pickup + '.'; });
    (data.cancelled || []).forEach(function (c) {
      if (!gone[c.id]) news.push('Order ' + c.number + ' for ' + c.name + ' was cancelled by the customer.');
      gone[c.id] = true;
    });
    if (news.length) { window.TtoSound.beep(); say(news.join(' ')); }
    setTitle();
  }

  function schedule(ms) { clearTimeout(timer); timer = setTimeout(poll, ms); }
  function poll() {
    if (document.hidden) return; // polling stops while the tab is hidden; it resumes when shown
    if (inFlight) { schedule(POLL_MS); return; }
    var wait = 1100 - (Date.now() - lastPoll); // the server allows one poll a second
    if (wait > 0) { schedule(wait); return; }
    lastPoll = Date.now();
    if (pending && !typing() && !board.querySelector('.cancel-box[open]')) apply(pending);
    inFlight = true;
    fetch(pollUrl + '?since=' + encodeURIComponent(cursor), { credentials: 'same-origin', headers: { 'Accept': 'application/json' }, cache: 'no-store' })
      .then(function (r) {
        if (r.status === 429) return { retry: true };
        if (r.status === 401 || r.status === 403 || r.redirected) { location.reload(); return null; }
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
      })
      .then(function (data) {
        inFlight = false;
        if (!data) return;
        if (data.retry) { schedule(1500); return; }
        failures = 0;
        if (data.changed) { cursor = data.cursor; apply(data); }
        setStatus('Updates every 5 seconds. Last checked ' + clock() + '.');
        schedule(POLL_MS);
      })
      .catch(function () {
        inFlight = false; failures++;
        setStatus("Can't reach the server. Trying again… New orders may be missing until it reconnects.", true);
        schedule(Math.min(30000, POLL_MS * failures));
      });
  }
  document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); else clearTimeout(timer); });

  // ---- Actions without reloading (status changes, cancel, sold out, pause).
  board.addEventListener('change', function (ev) {
    var t = ev.target;
    if (t.name === 'reason') {
      var other = t.form.querySelector('.reason-other');
      if (other) { other.required = t.value === 'other'; if (t.value === 'other') other.focus(); }
    }
  });
  board.addEventListener('submit', function (ev) {
    var form = ev.target;
    if (!form.matches('form[data-staff-ajax]')) return;
    ev.preventDefault();
    if (form.reportValidity && !form.reportValidity()) return;
    var btn = form.querySelector('button[type="submit"]') || form.querySelector('button');
    if (btn) { btn.disabled = true; btn.setAttribute('aria-busy', 'true'); }
    var data = new FormData(form);
    data.append('_ajax', '1');
    fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (res) {
        var box = form.closest('details');
        if (box && box.classList.contains('cancel-box')) box.open = false;
        if (document.activeElement && board.contains(document.activeElement)) document.activeElement.blur();
        say(res.j.message || (res.ok ? 'Done.' : 'That didn\'t work. Try again.'));
        setStatus(res.j.message || '', !res.ok);
        cursor = ''; // fetch the board again straight away
        pending = null;
        inFlight = false;
        poll();
      })
      .catch(function () { form.submit(); });
  });

  setTitle();
  setStatus('Updates every 5 seconds.');
  schedule(POLL_MS);
})();
