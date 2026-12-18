/* Order status page: checks for updates every few seconds. */
(function () {
  'use strict';
  var main = document.querySelector('[data-track]');
  if (!main) return;
  var token = main.getAttribute('data-track');
  var number = main.getAttribute('data-number');
  var status = main.getAttribute('data-status');
  var order = ['new', 'preparing', 'ready', 'completed'];

  if (main.getAttribute('data-new') === '1') {
    Cart.clear();
    Cart.rememberOrder({ token: token, number: Number(number), at: Date.now() });
    if (window.history.replaceState) window.history.replaceState(null, '', 'track.php?t=' + token);
  }

  var reorder = document.querySelector('[data-reorder]');
  if (reorder) {
    reorder.addEventListener('click', function () {
      try {
        var lines = JSON.parse(document.getElementById('reorder-data').textContent);
        Cart.replaceLines(lines);
      } catch (e) { /* ignore */ }
      window.location.href = './?again=1#burgers';
    });
  }

  function update(s) {
    if (s === status) return;
    var wasReady = status === 'ready';
    status = s;
    if (s === 'completed' || s === 'cancelled' || (s === 'ready' && !wasReady)) {
      // Reload to show the new state in full (rating form, messages).
      if (s === 'ready' && navigator.vibrate) navigator.vibrate([200, 100, 200]);
      if (s === 'ready') document.title = 'Ready! Order ' + number;
      window.location.reload();
      return;
    }
    var i = order.indexOf(s);
    Array.prototype.forEach.call(document.querySelectorAll('.step'), function (el, n) {
      el.classList.toggle('is-done', n < i);
      el.classList.toggle('is-current', n === i);
    });
  }

  function poll() {
    if (status === 'completed' || status === 'cancelled') return;
    fetch('api/order-status.php?t=' + encodeURIComponent(token), { headers: { Accept: 'application/json' }, cache: 'no-store' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) { if (d && d.status) update(d.status); })
      .catch(function () { /* offline for a moment; try again */ })
      .then(function () { setTimeout(poll, document.hidden ? 15000 : 5000); });
  }
  setTimeout(poll, 5000);
})();
