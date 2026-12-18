/* Kitchen screen: live orders with one-tap status changes. */
(function () {
  'use strict';
  var base = document.body.getAttribute('data-base') || '/';
  var csrf = document.body.getAttribute('data-csrf');
  var api = base + 'admin/api/orders.php';
  var statusEl = document.querySelector('[data-live-status]');
  var soundBtn = document.querySelector('[data-sound]');
  var pauseBtn = document.querySelector('[data-accepting]');
  var seen = null, soundOn = false, audio = null;
  var esc = function (s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
  };

  var NEXT = {
    new: [['preparing', 'Start making', 'primary'], ['cancelled', 'Cancel', 'danger']],
    preparing: [['ready', 'Mark ready', 'primary'], ['new', 'Back to new', 'ghost']],
    ready: [['completed', 'Collected', 'primary'], ['preparing', 'Back', 'ghost']]
  };

  function chime() {
    if (!soundOn) return;
    try {
      audio = audio || new (window.AudioContext || window.webkitAudioContext)();
      [0, 0.18].forEach(function (t, i) {
        var o = audio.createOscillator(), g = audio.createGain();
        o.frequency.value = i ? 1046 : 784;
        g.gain.setValueAtTime(0.0001, audio.currentTime + t);
        g.gain.exponentialRampToValueAtTime(0.3, audio.currentTime + t + 0.02);
        g.gain.exponentialRampToValueAtTime(0.0001, audio.currentTime + t + 0.35);
        o.connect(g); g.connect(audio.destination);
        o.start(audio.currentTime + t); o.stop(audio.currentTime + t + 0.4);
      });
    } catch (e) { /* no audio */ }
  }

  function ticket(o) {
    var where = o.service === 'eat_in'
      ? '<span class="svc svc-in">Eat here' + (o.table ? ', table ' + esc(o.table) : ', counter') + '</span>'
      : '<span class="svc svc-out">Take away' + (o.pickup ? ' at ' + esc(o.pickup) : ', now') + '</span>';
    var late = o.age >= 15 && o.status !== 'ready';
    return '<article class="kt' + (late ? ' is-late' : '') + '" data-id="' + o.id + '">' +
      '<header><span class="kt-num">' + o.number + '</span>' + where +
      '<span class="kt-age">' + esc(o.placed) + ' (' + o.age + ' min)</span></header>' +
      '<p class="kt-name">' + esc(o.name) + (o.phone ? ' <a href="tel:' + esc(o.phone.replace(/[^\d+]/g, '')) + '">' + esc(o.phone) + '</a>' : '') + '</p>' +
      '<ul class="kt-items">' + o.items.map(function (it) {
        return '<li><strong>' + it.qty + ' ×</strong> ' + esc(it.name) + (it.notes ? '<span>' + esc(it.notes) + '</span>' : '') + '</li>';
      }).join('') + '</ul>' +
      (o.notes ? '<p class="kt-note">' + esc(o.notes) + '</p>' : '') +
      '<footer><span class="kt-total">' + esc(o.total) + '</span>' +
      (NEXT[o.status] || []).map(function (n) {
        return '<button type="button" class="btn btn-' + n[2] + ' btn-small" data-set="' + n[0] + '"' +
          (n[0] === 'cancelled' ? ' data-confirm="Cancel order ' + o.number + '?"' : '') + '>' + n[1] + '</button>';
      }).join('') +
      '<a class="btn btn-ghost btn-small" href="' + base + 'admin/order.php?id=' + o.id + '">Details</a></footer></article>';
  }

  function render(data) {
    var lanes = { new: [], preparing: [], ready: [] };
    data.orders.forEach(function (o) { if (lanes[o.status]) lanes[o.status].push(o); });
    Object.keys(lanes).forEach(function (k) {
      var lane = document.querySelector('[data-lane="' + k + '"] .lane-list');
      lane.innerHTML = lanes[k].length ? lanes[k].map(ticket).join('') : '<p class="lane-empty">Nothing here.</p>';
      document.querySelector('[data-count="' + k + '"]').textContent = lanes[k].length ? '(' + lanes[k].length + ')' : '';
    });
    var ids = data.orders.filter(function (o) { return o.status === 'new'; }).map(function (o) { return o.id; });
    if (seen && ids.some(function (id) { return seen.indexOf(id) === -1; })) chime();
    seen = data.orders.map(function (o) { return o.id; });
    statusEl.textContent = 'Updated ' + data.time + (data.accepting ? '' : '. Online ordering is paused.');
    setPause(data.accepting);
  }

  function setPause(accepting) {
    pauseBtn.setAttribute('data-accepting', accepting ? '1' : '0');
    pauseBtn.textContent = accepting ? 'Pause online orders' : 'Online orders paused: resume';
    pauseBtn.className = 'btn ' + (accepting ? 'btn-outline' : 'btn-danger');
  }

  function send(payload) {
    return fetch(api, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf, Accept: 'application/json' },
      body: JSON.stringify(payload),
      credentials: 'same-origin'
    }).then(function (r) {
      if (r.status === 401) window.location.href = base + 'admin/login.php';
      return r.json();
    });
  }

  var timer;
  function load() {
    clearTimeout(timer);
    fetch(api, { headers: { Accept: 'application/json' }, cache: 'no-store', credentials: 'same-origin' })
      .then(function (r) {
        if (r.status === 401) { window.location.href = base + 'admin/login.php'; return null; }
        return r.json();
      })
      .then(function (d) { if (d && d.orders) render(d); })
      .catch(function () { statusEl.textContent = 'Connection lost. Retrying…'; })
      .then(function () { timer = setTimeout(load, 6000); });
  }

  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-set]');
    if (b) {
      var msg = b.getAttribute('data-confirm');
      if (msg && !window.confirm(msg)) return;
      var id = parseInt(b.closest('[data-id]').getAttribute('data-id'), 10);
      b.disabled = true;
      send({ action: 'status', id: id, status: b.getAttribute('data-set') }).then(load, load);
    }
  });
  pauseBtn.addEventListener('click', function () {
    var accepting = pauseBtn.getAttribute('data-accepting') === '1';
    send({ action: 'accepting', value: accepting ? 0 : 1 }).then(function (d) { if (d) setPause(d.accepting); });
  });
  soundBtn.addEventListener('click', function () {
    soundOn = !soundOn;
    soundBtn.setAttribute('aria-pressed', String(soundOn));
    soundBtn.textContent = soundOn ? 'Sound is on' : 'Turn on sound for new orders';
    chime();
  });
  load();
})();
