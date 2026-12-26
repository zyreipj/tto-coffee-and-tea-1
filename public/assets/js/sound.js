/* The sound for new orders on the orders and kitchen screens, and for "ready" on a customer's order page.
   Browsers only allow sound after a tap on the page, so people turn it on with one tap. The button's
   data-sound names where the choice is kept; data-off and data-on are its words, for staff when left out. */
window.TtoSound = (function () {
  var AC = window.AudioContext || window.webkitAudioContext;
  var btn = document.querySelector('[data-sound]');
  var label = document.querySelector('[data-sound-label]');
  var key = (btn && btn.getAttribute('data-sound')) || 'tto-sound';
  var box = document.querySelector('[data-sound-box]');
  var offText = (btn && btn.getAttribute('data-off')) || 'Turn on sound for new orders';
  var onText = (btn && btn.getAttribute('data-on')) || 'Sound on for new orders';
  var ctx = null, on = false;
  function store(v) { try { localStorage.setItem(key, v ? '1' : '0'); } catch (e) {} }
  function stored() { try { return localStorage.getItem(key) === '1'; } catch (e) { return false; } }
  function unlock() {
    if (!ctx) ctx = new AC();
    if (ctx.state === 'suspended') ctx.resume();
  }
  function show() {
    btn.setAttribute('aria-pressed', on ? 'true' : 'false');
    var blocked = on && (!ctx || ctx.state !== 'running');
    label.textContent = !on ? offText : (blocked ? 'Sound on: tap anywhere to allow it' : onText);
  }
  function beep() {
    if (!on || !ctx || ctx.state !== 'running') return;
    [[880, 0], [1320, 0.16]].forEach(function (n) {
      var o = ctx.createOscillator(), g = ctx.createGain(), t = ctx.currentTime + n[1];
      o.frequency.value = n[0]; o.type = 'sine';
      g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.18, t + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t + 0.14);
      o.connect(g); g.connect(ctx.destination); o.start(t); o.stop(t + 0.15);
    });
  }
  if (AC && btn && label) {
    btn.hidden = false;
    if (box) box.hidden = false;
    on = stored();
    btn.addEventListener('click', function () {
      on = !on; store(on);
      if (on) { unlock(); setTimeout(function () { beep(); show(); }, 60); }
      show();
    });
    document.addEventListener('pointerdown', function () { if (on) { unlock(); setTimeout(show, 60); } }, true);
    show();
  }
  return { beep: beep };
})();
