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
