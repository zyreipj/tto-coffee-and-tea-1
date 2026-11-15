/* T'TO page designs: small, purposeful motion. No libraries. */
(function () {
  var root = document.documentElement;
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // One orchestrated load moment for the hero (CSS handles the stagger).
  function ready() { root.classList.add('ready'); }
  if (reduce) { ready(); }
  else { requestAnimationFrame(function () { requestAnimationFrame(ready); }); setTimeout(ready, 120); }

  // Add -> Added, and the order count answers the tap.
  var counts = document.querySelectorAll('[data-count]');
  var countTexts = document.querySelectorAll('[data-count-text]');
  document.addEventListener('click', function (ev) {
    var btn = ev.target.closest('[data-add]');
    if (!btn) return;
    btn.classList.add('added');
    clearTimeout(btn._t);
    btn._t = setTimeout(function () { btn.classList.remove('added'); }, 1600);
    counts.forEach(function (c) {
      var n = (parseInt(c.textContent, 10) || 0) + 1;
      c.textContent = n;
      c.setAttribute('aria-label', n + ' items in your order');
      c.classList.remove('bump'); void c.offsetWidth; if (!reduce) c.classList.add('bump');
    });
    countTexts.forEach(function (t) { t.textContent = (parseInt(t.textContent, 10) || 0) + 1 + ' items'; });
  });

  // Menu category pills follow the section in view.
  var pills = document.querySelectorAll('.cat-nav a');
  if (pills.length && 'IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (!en.isIntersecting) return;
        pills.forEach(function (p) { p.classList.toggle('on', p.getAttribute('href') === '#' + en.target.id); });
      });
    }, { rootMargin: '-40% 0px -55% 0px' });
    var started = false;
    window.addEventListener('scroll', function () {
      if (started) return; started = true;
      document.querySelectorAll('.menu-cat').forEach(function (s) { io.observe(s); });
    }, { passive: true });
  }
})();
