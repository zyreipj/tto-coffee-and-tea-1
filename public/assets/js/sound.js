/* The new-order sound on the orders and kitchen screens. Browsers only allow sound after a tap on the
   page, so staff turn it on with one tap. The button's data-sound names where the choice is kept. */
window.TtoSound = (function () {
  var AC = window.AudioContext || window.webkitAudioContext;
  var btn = document.querySelector('[data-sound]');
  var label = document.querySelector('[data-sound-label]');
  var key = (btn && btn.getAttribute('data-sound')) || 'tto-sound';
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
    label.textContent = !on ? 'Turn on sound for new orders' : (blocked ? 'Sound on: tap anywhere to allow it' : 'Sound on for new orders');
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
