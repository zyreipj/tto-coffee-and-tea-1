/* Registers the app shell (offline page and installing). The site works the same without it. */
(function () {
  if (!('serviceWorker' in navigator)) return;
  window.addEventListener('load', function () { navigator.serviceWorker.register('/sw.js').catch(function () {}); });
})();
