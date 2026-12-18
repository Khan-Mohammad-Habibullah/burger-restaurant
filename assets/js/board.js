/* In-restaurant order screen. Open board.php full-screen on a TV. */
(function () {
  'use strict';
  var lists = { preparing: document.querySelector('[data-list="preparing"]'), ready: document.querySelector('[data-list="ready"]') };
  var clock = document.querySelector('[data-clock]');
  var known = {};
  function render(data) {
    ['preparing', 'ready'].forEach(function (k) {
      lists[k].innerHTML = data[k].map(function (n) {
        var fresh = k === 'ready' && !known[n];
        return '<li' + (fresh ? ' class="is-new"' : '') + '>' + n + '</li>';
      }).join('');
    });
    known = {};
    data.ready.forEach(function (n) { known[n] = true; });
  }
  function poll() {
    fetch('api/board.php', { headers: { Accept: 'application/json' }, cache: 'no-store' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) { if (d) render(d); })
      .catch(function () {})
      .then(function () { setTimeout(poll, 4000); });
  }
  function tick() {
    var d = new Date();
    clock.textContent = String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
  }
  tick(); setInterval(tick, 10000);
  poll();
})();
