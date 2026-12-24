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
