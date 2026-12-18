/*
 * The cart, kept in the browser (localStorage). The server prices every order again,
 * so these prices are only for display.
 */
(function () {
  'use strict';

  var KEY = 'burger_cart_v1';
  var RECENT = 'burger_recent_v1';
  var memory = { service: null, lines: [] };
  var listeners = [];

  function read() {
    try {
      var c = JSON.parse(window.localStorage.getItem(KEY) || 'null');
      if (c && Array.isArray(c.lines)) return c;
    } catch (e) { /* private mode or broken data */ }
    return { service: memory.service, lines: memory.lines.slice() };
  }

  function write(c) {
    memory = c;
    try { window.localStorage.setItem(KEY, JSON.stringify(c)); } catch (e) { /* ignore */ }
    listeners.forEach(function (fn) { fn(c); });
  }

  function uid() {
    return Date.now().toString(36) + Math.random().toString(36).slice(2, 8);
  }

  function index(menu) {
    var idx = { burgers: {}, meals: {}, addons: {}, mealsByBurger: {} };
    menu.burgers.forEach(function (b) { idx.burgers[b.id] = b; });
    menu.addons.forEach(function (a) { idx.addons[a.id] = a; });
    menu.meals.forEach(function (m) {
      idx.meals[m.id] = m;
      (idx.mealsByBurger[m.burger] = idx.mealsByBurger[m.burger] || []).push(m);
    });
    return idx;
  }

  /* Price and describe one line. Returns null if the item no longer exists. */
  function describe(line, idx) {
    var unit, name, notes = [], burger = null, ok = true;
    if (line.kind === 'addon') {
      var a = idx.addons[line.id];
      if (!a) return null;
      unit = a.price; name = a.name; ok = a.available && a.alone;
    } else {
      var meal = line.kind === 'meal' ? idx.meals[line.id] : null;
      if (line.kind === 'meal' && !meal) return null;
      burger = idx.burgers[meal ? meal.burger : line.id];
      if (!burger) return null;
      unit = meal ? meal.price : burger.price;
      name = meal ? meal.name : burger.name;
      ok = burger.available && (!meal || meal.available);
      if (meal) {
        var side = idx.addons[line.side], drink = idx.addons[line.drink];
        if (!side || !drink) return null;
        unit += side.upcharge + drink.upcharge;
        notes.push(side.name + ', ' + drink.name);
        ok = ok && side.available && drink.available;
      }
      var removed = (line.remove || []).filter(function (r) { return burger.ingredients.indexOf(r) !== -1; });
      if (removed.length) notes.push('No ' + removed.map(function (r) { return r.toLowerCase(); }).join(', no '));
      var extras = (line.extras || []).map(function (id) { return idx.addons[id]; }).filter(Boolean);
      extras.forEach(function (x) { unit += x.price; });
      if (extras.length) notes.push('+ ' + extras.map(function (x) { return x.name; }).join(', + '));
    }
    return { name: name, notes: notes.join('; '), unit: unit, total: unit * line.qty, available: ok };
  }

  function summary(menu) {
    var idx = index(menu), c = read(), count = 0, total = 0, lines = [];
    c.lines.forEach(function (l) {
      var d = describe(l, idx);
      if (!d) return;
      count += l.qty; total += d.total;
      lines.push({ line: l, info: d });
    });
    return { count: count, total: total, lines: lines, service: c.service };
  }

  function money(minor, cur) {
    var neg = minor < 0;
    minor = Math.abs(Math.round(minor));
    var whole = Math.floor(minor / 100), frac = minor % 100;
    var txt = String(whole).replace(/\B(?=(\d{3})+(?!\d))/g, '\u00A0');
    if (frac) txt += ',' + (frac < 10 ? '0' : '') + frac;
    return (neg ? '−' : '') + txt + '\u00A0' + (cur || 'kr');
  }

  function sameLine(a, b) {
    var norm = function (l) {
      return JSON.stringify([l.kind, l.id, l.side || null, l.drink || null, (l.remove || []).slice().sort(), (l.extras || []).slice().sort()]);
    };
    return norm(a) === norm(b);
  }

  var Cart = {
    get: read,
    index: index,
    describe: describe,
    summary: summary,
    money: money,
    onChange: function (fn) { listeners.push(fn); },
    add: function (line) {
      var c = read();
      line.qty = Math.max(1, Math.min(20, line.qty || 1));
      for (var i = 0; i < c.lines.length; i++) {
        if (sameLine(c.lines[i], line)) {
          c.lines[i].qty = Math.min(20, c.lines[i].qty + line.qty);
          write(c);
          return;
        }
      }
      line.uid = uid();
      c.lines.push(line);
      write(c);
    },
    setQty: function (lineUid, qty) {
      var c = read();
      c.lines = c.lines.map(function (l) {
        if (l.uid === lineUid) l.qty = qty;
        return l;
      }).filter(function (l) { return l.qty > 0; });
      write(c);
    },
    remove: function (lineUid) { Cart.setQty(lineUid, 0); },
    clear: function () { var c = read(); c.lines = []; write(c); },
    setService: function (s) { var c = read(); c.service = s; write(c); },
    /* Only the fields the server needs. */
    payload: function () {
      return read().lines.map(function (l) {
        return { kind: l.kind, id: l.id, qty: l.qty, side: l.side || null, drink: l.drink || null, remove: l.remove || [], extras: l.extras || [] };
      });
    },
    replaceLines: function (lines) {
      var c = read();
      c.lines = lines.map(function (l) { l.uid = uid(); return l; });
      write(c);
    },
    rememberOrder: function (o) {
      try {
        var list = JSON.parse(localStorage.getItem(RECENT) || '[]').filter(function (x) { return x.token !== o.token; });
        list.unshift(o);
        localStorage.setItem(RECENT, JSON.stringify(list.slice(0, 5)));
      } catch (e) { /* ignore */ }
    },
    recentOrders: function () {
      try { return JSON.parse(localStorage.getItem(RECENT) || '[]'); } catch (e) { return []; }
    }
  };

  window.addEventListener('storage', function (ev) {
    if (ev.key === KEY) listeners.forEach(function (fn) { fn(read()); });
  });

  window.Cart = Cart;
})();
