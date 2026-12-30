/* Asking the server without waiting forever: after 10 seconds an answer counts as lost, and the screen
   says so and asks again. Wi-Fi without internet gives no error by itself, and the browser calls it online. */
window.TtoNet = (function () {
  var GIVE_UP_MS = 10000, leaving = false;
  window.addEventListener('pagehide', function () { leaving = true; });
  window.addEventListener('pageshow', function () { leaving = false; });
  return {
    GIVE_UP_MS: GIVE_UP_MS,
    RETRY_MS: 3000,
    /** `read` gets the response and returns what was in it. Fails when there is no complete answer in time (`wait`, for work that takes longer). */
    ask: function (url, opts, read, wait) {
      var stop = window.AbortController ? new AbortController() : null, timer;
      var late = new Promise(function (_, no) {
        timer = setTimeout(function () { no(new Error('No answer')); if (stop) stop.abort(); }, wait || GIVE_UP_MS);
      });
      var asked = fetch(url, Object.assign({ credentials: 'same-origin', headers: { 'Accept': 'application/json' }, cache: 'no-store' }, stop ? { signal: stop.signal } : {}, opts)).then(read);
      return Promise.race([asked, late]).then(function (d) { clearTimeout(timer); return d; }, function (e) {
        clearTimeout(timer);
        if (leaving) return new Promise(function () {}); // the browser stopped it for the next page
        throw e;
      });
    },
    /** A new number for every tap: the browser may send a tap twice by itself, and the server then counts it once. */
    once: function () {
      var n = new Uint8Array(8);
      crypto.getRandomValues(n);
      return Array.from(n, function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
    },
    clock: function () { return new Date().toLocaleTimeString('en-PH', { hour: 'numeric', minute: '2-digit', timeZone: 'Asia/Manila' }); }
  };
})();

/* Forms that load a page and are saved only once, however often they are sent. The button shows that
   something is happening. When no answer comes, it can be pressed again. */
window.TtoSendOnce = function (form, tell) {
  var timer = null, note = null;
  function free() {
    clearTimeout(timer);
    form.removeAttribute('data-sent');
    form.querySelectorAll('[aria-busy]').forEach(function (b) { b.removeAttribute('aria-busy'); });
  }
  form.addEventListener('submit', function (e) {
    if (e.defaultPrevented) return;
    if (form.getAttribute('data-sent')) { e.preventDefault(); return; }
    form.setAttribute('data-sent', '1');
    if (note) note.textContent = '';
    var b = e.submitter || form.querySelector('button[type="submit"]');
    if (b) b.setAttribute('aria-busy', 'true');
    timer = setTimeout(function () {
      free();
      if (!note) {
        note = document.createElement('p');
        note.className = 'err-msg mt no-mb';
        note.setAttribute('role', 'alert');
        form.appendChild(note);
      }
      note.textContent = tell;
    }, window.TtoNet.GIVE_UP_MS);
  });
  window.addEventListener('pageshow', free);
};
