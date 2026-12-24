/* The kitchen screen: checks every 5 seconds while visible, and sends taps without reloading. Every
   answer brings the tickets as the server has them now, so the screen never guesses. A tap is never
   kept for later: without a connection the buttons are off. */
(function () {
  var board = document.querySelector('[data-kds]');
  if (!board || !window.fetch || !window.FormData || !window.AbortController) return;
  var POLL_MS = 5000, MAX_WAIT_MS = 15000, GIVE_UP_MS = 10000;
  var pollUrl = board.getAttribute('data-poll');
  var cursor = board.getAttribute('data-cursor');
  var time = board.getAttribute('data-time');
  var statusEl = document.querySelector('[data-kds-status]');
  var notice = document.querySelector('[data-kds-notice]');
  var live = document.querySelector('[data-kds-live]');
  var bar = document.querySelector('[data-offline]');
  var known = {}, gone = {}, first = true;
  var timer = null, polling = false, failures = 0, lastPoll = 0;
  var taps = 0, tapped = 0, queue = Promise.resolve(); // taps are sent one at a time, in order

  function say(m) { live.textContent = ''; setTimeout(function () { live.textContent = m; }, 30); }
  function tell(m, bad) {
    notice.hidden = false;
    notice.className = 'notice mb ' + (bad ? 'error' : 'ok');
    notice.firstElementChild.textContent = m;
  }
  function off(yes) {
    board.classList.toggle('is-off', yes);
    board.querySelectorAll('button').forEach(function (b) { b.disabled = yes; });
    bar.hidden = !yes;
    if (yes) bar.querySelector('span').textContent = "Can't reach the server. Last updated " + time + '. The buttons are off until it reconnects.';
    statusEl.textContent = yes ? 'Trying again…' : 'Checks every 5 seconds. Last checked ' + time + '.';
  }

  function apply(d) {
    time = d.time;
    if (!d.changed) return;
    cursor = d.cursor;
    var a = document.activeElement, key = a && board.contains(a) ? a.getAttribute('data-key') : null;
    board.innerHTML = d.html;
    if (key) {
      var again = board.querySelector('[data-key="' + key + '"]');
      if (again) again.focus({ preventScroll: true });
    }
    var news = [];
    d.orders.forEach(function (o) {
      if (!known[o.id]) {
        known[o.id] = first ? 1 : Date.now(); // 1: it was here before this page
        if (!first && o.status === 'new') news.push('New order ' + o.number + '.');
      }
      var card = board.querySelector('[data-order="' + o.id + '"] [data-tag]');
      if (card && o.status === 'new' && Date.now() - known[o.id] < 60000) card.innerHTML = '<b class="tag-new">Just in</b> ';
    });
    d.cancelled.forEach(function (o) {
      if (!gone[o.id] && !first) news.push('Order ' + o.number + ' was cancelled. Stop making it.');
      gone[o.id] = true;
    });
    first = false;
    if (news.length) { window.TtoSound.beep(); say(news.join(' ')); }
  }

  function get(url, opts) {
    var c = new AbortController();
    var t = setTimeout(function () { c.abort(); }, GIVE_UP_MS);
    return fetch(url, Object.assign({ credentials: 'same-origin', headers: { 'Accept': 'application/json' }, cache: 'no-store', signal: c.signal }, opts || {})).then(function (r) {
      if (r.status === 429) return { retry: true };
      // Signed out, the device was revoked, or the form expired: the page itself says which.
      if (r.redirected || r.status === 401 || r.status === 403) { location.reload(); return new Promise(function () {}); }
      if (!r.ok && r.status !== 409) throw new Error('HTTP ' + r.status);
      return r.json();
    }).finally(function () { clearTimeout(t); });
  }

  function schedule(ms) { clearTimeout(timer); timer = setTimeout(poll, ms); }
  function lost() { failures++; off(true); schedule(Math.min(MAX_WAIT_MS, POLL_MS * failures)); }
  function poll() {
    clearTimeout(timer);
    if (document.hidden || polling) return;
    if (taps) { schedule(POLL_MS); return; } // the tap's own answer is newer
    var wait = 1100 - (Date.now() - lastPoll); // the server allows one a second
    if (wait > 0) { schedule(wait); return; }
    lastPoll = Date.now();
    polling = true;
    var before = tapped;
    get(pollUrl + '&since=' + encodeURIComponent(first || failures ? '' : cursor)).then(function (d) {
      polling = false;
      if (d.retry) { schedule(1500); return; }
      failures = 0;
      if (before === tapped) apply(d); // else a tap was answered meanwhile, with newer tickets
      off(false);
      schedule(POLL_MS);
    }).catch(function () { polling = false; lost(); });
  }

  board.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form.matches('form[data-kds-form]')) return;
    e.preventDefault();
    var btn = form.querySelector('button');
    if (btn.getAttribute('aria-busy') || board.classList.contains('is-off')) return;
    btn.setAttribute('aria-busy', 'true');
    var data = new FormData(form);
    data.append('_ajax', '1');
    taps++; tapped++;
    queue = queue.then(function () {
      return get(form.action, { method: 'POST', body: data }).then(function (d) {
        tapped++;
        failures = 0;
        apply(d);
        off(false);
        if (d.ok) { notice.hidden = true; say(d.message); } else { tell(d.message, true); }
      }).catch(function () {
        tell("The answer didn't arrive. Check the item once the screen reconnects.", true);
        lost();
      }).then(function () { taps--; });
    });
  });

  document.addEventListener('visibilitychange', function () { if (document.hidden) clearTimeout(timer); else poll(); });
  window.addEventListener('online', function () { failures = Math.max(failures, 1); poll(); });
  window.addEventListener('offline', function () { failures = Math.max(failures, 1); off(true); });
  poll();
})();
