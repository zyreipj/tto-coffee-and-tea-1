/* Sending news by email: asks for one group after another while the page is open. Without this file, each press sends one group. */
(function () {
  'use strict';
  var form = document.querySelector('[data-send-news]');
  if (!form || !window.fetch) return;
  var button = form.querySelector('button[type="submit"]');
  var pause = form.querySelector('[data-pause]');
  var status = document.querySelector('[data-send-status]');
  var going = false;
  button.textContent = 'Start sending';

  // The numbers come from the page itself, so they are always the saved ones.
  var refresh = function () {
    return fetch(location.href, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.text(); }).then(function (html) {
      var now = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-counts]');
      var here = document.querySelector('[data-counts]');
      if (now && here) here.replaceWith(now);
    }).catch(function () {});
  };
  var stop = function (text, again) {
    going = false;
    status.textContent = text;
    if (again && document.activeElement === pause) button.focus();
    if (!again) status.focus(); // the buttons go away
    pause.hidden = true;
    button.disabled = false;
    button.hidden = !again;
    button.textContent = 'Go on sending';
  };
  var next = function () {
    var data = new FormData(form);
    data.append('json', '1');
    fetch(form.action, { method: 'POST', body: new URLSearchParams(data), credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) {
        if (!r.ok || (r.headers.get('Content-Type') || '').indexOf('json') < 0) throw new Error('HTTP ' + r.status);
        return r.json();
      })
      .then(function (j) {
        refresh().then(function () {
          if (!j.more) { stop(j.message, j.left > 0); return; }
          if (!going) { stop('Paused. ' + j.message, true); return; }
          status.textContent = j.message;
          next();
        });
      })
      .catch(function () { stop('The page lost its connection. Load it again to see what was sent, then go on.', true); });
  };
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (going || button.disabled) return;
    going = true;
    button.disabled = true;
    button.textContent = 'Sending…';
    pause.hidden = false;
    pause.disabled = false;
    status.textContent = 'Sending the first group…';
    next();
  });
  pause.addEventListener('click', function () {
    going = false;
    pause.disabled = true;
    status.textContent = 'Pausing after this group…';
  });
})();
