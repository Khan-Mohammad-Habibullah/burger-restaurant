/* Menu page: drawings, filters, the item customiser and the order drawer. */
(function () {
  'use strict';

  var dataEl = document.getElementById('menu-data');
  if (!dataEl) return;
  var menu = JSON.parse(dataEl.textContent);
  var idx = Cart.index(menu);
  var cur = menu.currency;
  var money = function (v) { return Cart.money(v, cur); };
  var $ = function (sel, root) { return (root || document).querySelector(sel); };
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
  var esc = function (s) {
    return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
  };
  var PROTEIN = ['patty', 'plant', 'chicken', 'halloumi'];

  /* ---------- Drawings ---------- */
  BurgerArt.mountAll(document, menu);
  var hero = $('[data-art-hero]');
  if (hero && !hero.querySelector('img')) {
    var hp = hero.getAttribute('data-art-hero').split(':');
    hero.innerHTML = BurgerArt.forItem(menu, hp[0], parseInt(hp[1], 10), { labels: true, cls: 'art-labelled' });
  }

  /* ---------- Eat here / take away ---------- */
  function defaultService() {
    var c = Cart.get();
    if (c.service && menu.service[c.service]) return c.service;
    return menu.service.eat_in ? 'eat_in' : 'take_away';
  }
  function syncService() {
    var s = defaultService();
    $$('[data-service]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.getAttribute('data-service') === s)); });
  }
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-service]');
    if (!b) return;
    Cart.setService(b.getAttribute('data-service'));
    syncService();
  });
  syncService();

  /* ---------- Toast ---------- */
  var toast = $('[data-toast]'), toastTimer;
  function showToast(text, withButton) {
    toast.innerHTML = '<span>' + esc(text) + '</span>' + (withButton ? '<button type="button" data-open-cart>View order</button>' : '');
    toast.classList.add('is-visible');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { toast.classList.remove('is-visible'); }, 4200);
  }

  /* ---------- Filters ---------- */
  var filters = { diet: [], allergens: [] };
  function applyFilters() {
    var items = $$('.menu-list .item'), shown = 0;
    items.forEach(function (li) {
      var diet = (li.getAttribute('data-diet') || '').split(',');
      var all = (li.getAttribute('data-allergens') || '').split(',');
      var hide = false;
      filters.diet.forEach(function (d) {
        if (d === 'vegetarian' && diet.indexOf('vegetarian') === -1 && diet.indexOf('vegan') === -1) hide = true;
        if (d === 'vegan' && diet.indexOf('vegan') === -1) hide = true;
        if (d === 'gf' && all.indexOf('gluten') !== -1) hide = true;
      });
      filters.allergens.forEach(function (a) { if (all.indexOf(a) !== -1) hide = true; });
      li.hidden = hide;
      if (!hide) shown++;
    });
    $$('.menu-list').forEach(function (ul) {
      var any = $$('.item', ul).some(function (li) { return !li.hidden; });
      ul.hidden = !any;
      var prev = ul.previousElementSibling;
      if (prev && prev.classList.contains('group-title')) prev.hidden = !any;
    });
    var active = filters.diet.length + filters.allergens.length;
    var status = $('[data-filter-status]');
    status.hidden = !active;
    status.innerHTML = active ? 'Showing ' + shown + ' of ' + items.length + ' items. <button type="button" data-clear-filters>Clear filters</button>' : '';
    var cnt = $('[data-allergy-count]');
    if (cnt) cnt.textContent = filters.allergens.length ? ' (' + filters.allergens.length + ')' : '';
  }
  $$('[data-filter-diet]').forEach(function (b) {
    b.addEventListener('click', function () {
      var d = b.getAttribute('data-filter-diet');
      var on = b.getAttribute('aria-pressed') !== 'true';
      b.setAttribute('aria-pressed', String(on));
      filters.diet = filters.diet.filter(function (x) { return x !== d; });
      if (on) filters.diet.push(d);
      applyFilters();
    });
  });
  $$('[data-filter-allergen]').forEach(function (c) {
    c.addEventListener('change', function () {
      filters.allergens = $$('[data-filter-allergen]').filter(function (x) { return x.checked; }).map(function (x) { return x.value; });
      applyFilters();
    });
  });
  document.addEventListener('click', function (ev) {
    if (!ev.target.closest('[data-clear-filters]')) return;
    filters = { diet: [], allergens: [] };
    $$('[data-filter-diet]').forEach(function (b) { b.setAttribute('aria-pressed', 'false'); });
    $$('[data-filter-allergen]').forEach(function (c) { c.checked = false; });
    applyFilters();
  });
  document.addEventListener('click', function (ev) {
    var det = $('.allergy-filter');
    if (det && det.open && !ev.target.closest('.allergy-filter')) det.open = false;
  });

  /* ---------- Item customiser ---------- */
  var dlg = $('#item-dialog');
  var state = null;

  function firstChoice(kind) {
    var list = menu.addons.filter(function (a) { return a.kind === kind && a.available; });
    var free = list.filter(function (a) { return a.upcharge === 0; });
    return (free[0] || list[0] || {}).id || null;
  }

  function choiceList(kind, name, title) {
    var opts = menu.addons.filter(function (a) { return a.kind === kind && a.available; });
    if (!opts.length) return '';
    return '<fieldset class="opt-group" data-meal-only><legend>' + title + '</legend><div class="opt-choices">' +
      opts.map(function (a) {
        return '<label class="opt-choice"><input type="radio" name="' + name + '" value="' + a.id + '"><span class="opt-name">' + esc(a.name) +
          '</span><span class="opt-price">' + (a.upcharge ? '+' + money(a.upcharge) : 'Included') + '</span></label>';
      }).join('') + '</div></fieldset>';
  }

  function buildOptions() {
    var b = state.burger, html = '';
    if (state.meals.length) {
      html += '<fieldset class="opt-group"><legend>Burger or meal?</legend><div class="opt-choices">' +
        '<label class="opt-choice"><input type="radio" name="meal" value=""><span class="opt-name">Just the burger</span><span class="opt-price">' + money(b.price) + '</span></label>' +
        state.meals.map(function (m) {
          return '<label class="opt-choice"><input type="radio" name="meal" value="' + m.id + '"><span class="opt-name">' + esc(m.name) +
            '<small>with a side and a drink</small></span><span class="opt-price">' + money(m.price) + '</span></label>';
        }).join('') + '</div></fieldset>';
    }
    html += choiceList('side', 'side', 'Choose a side');
    html += choiceList('drink', 'drink', 'Choose a drink');

    var seen = {};
    var ings = b.ingredients.filter(function (n) { if (seen[n]) return false; seen[n] = 1; return true; });
    if (ings.length) {
      html += '<fieldset class="opt-group"><legend>What’s on it</legend><p class="opt-help">Tap anything you’d like left off.</p><div class="ing-list">' +
        ings.map(function (n) {
          var fixed = PROTEIN.indexOf(BurgerArt.layerType(n)) !== -1;
          return fixed
            ? '<span class="ing is-fixed">' + esc(n) + '</span>'
            : '<button type="button" class="ing" data-ing="' + esc(n) + '" aria-pressed="true">' + esc(n) + '</button>';
        }).join('') + '</div></fieldset>';
    }
    var extras = menu.addons.filter(function (a) { return (a.kind === 'topping' || a.kind === 'sauce') && a.available; });
    if (extras.length) {
      html += '<fieldset class="opt-group"><legend>Add extras</legend><div class="opt-choices opt-checks">' +
        extras.map(function (a) {
          return '<label class="opt-choice"><input type="checkbox" name="extra" value="' + a.id + '"><span class="opt-name">' + esc(a.name) +
            '</span><span class="opt-price">+' + money(a.price) + '</span></label>';
        }).join('') + '</div></fieldset>';
    }
    $('[data-item-options]', dlg).innerHTML = html;
    var mealInput = $('input[name="meal"][value="' + (state.mealId || '') + '"]', dlg);
    if (mealInput) mealInput.checked = true;
    var si = $('input[name="side"][value="' + state.side + '"]', dlg);
    if (si) si.checked = true;
    var di = $('input[name="drink"][value="' + state.drink + '"]', dlg);
    if (di) di.checked = true;
  }

  function unitPrice() {
    var p = state.mealId ? idx.meals[state.mealId].price : state.burger.price;
    if (state.mealId) {
      if (idx.addons[state.side]) p += idx.addons[state.side].upcharge;
      if (idx.addons[state.drink]) p += idx.addons[state.drink].upcharge;
    }
    state.extras.forEach(function (id) { p += idx.addons[id].price; });
    return p;
  }

  function refresh(animate) {
    var b = state.burger, meal = state.mealId ? idx.meals[state.mealId] : null;
    $('[data-item-title]', dlg).textContent = meal ? meal.name : b.name;
    $('[data-item-desc]', dlg).textContent = meal && meal.desc ? b.desc : b.desc;
    var parts = [b], allergens = {}, kcal = 0, co2 = 0, hasK = true, hasC = true;
    if (meal) { parts.push(idx.addons[state.side], idx.addons[state.drink]); }
    state.extras.forEach(function (id) { parts.push(idx.addons[id]); });
    parts.forEach(function (x) {
      if (!x) return;
      x.allergens.forEach(function (a) { allergens[a] = 1; });
      if (x.kcal == null) hasK = false; else kcal += x.kcal;
      if (x.co2e == null) hasC = false; else co2 += x.co2e;
    });
    var meta = [];
    if (hasK) meta.push(kcal + ' kcal');
    if (hasC) meta.push((Math.round(co2 / 100) / 10).toString().replace('.', ',') + ' kg CO₂e');
    var allNames = Object.keys(allergens).map(function (a) { return (menu.allergens[a] || a).toLowerCase(); });
    $('[data-item-meta]', dlg).innerHTML = meta.map(function (m) { return '<span>' + esc(m) + '</span>'; }).join('') +
      (allNames.length ? '<span class="item-sheet-allergens">Contains ' + esc(allNames.join(', ')) + '</span>' : '<span>No listed allergens</span>');

    $$('[data-meal-only]', dlg).forEach(function (fs) { fs.hidden = !state.mealId; });

    var art = $('[data-item-art]', dlg);
    var useImg = (meal && meal.image) || (!meal && b.image);
    if (useImg && !state.remove.length && !state.extras.length) {
      art.innerHTML = '<img src="' + esc(useImg) + '" alt="">';
    } else {
      art.innerHTML = BurgerArt.forItem(menu, meal ? 'meal' : 'burger', meal ? meal.id : b.id, {
        removed: state.remove,
        extras: state.extras.map(function (id) { return idx.addons[id].name; }),
        side: meal && idx.addons[state.side] ? idx.addons[state.side].name : null,
        drink: meal && idx.addons[state.drink] ? idx.addons[state.drink].name : null
      });
      if (animate) {
        var svg = art.querySelector('svg');
        if (svg) svg.classList.add('art-pop');
      }
    }
    $('[data-qty-value]', dlg).textContent = state.qty;
    var btn = $('[data-add-to-order]', dlg);
    btn.innerHTML = '<span>Add to order</span><span class="btn-price">' + money(unitPrice() * state.qty) + '</span>';
    btn.disabled = !menu.ordering;
    if (!menu.ordering) btn.innerHTML = '<span>Online ordering is closed</span>';
  }

  function openItem(kind, id) {
    if (kind === 'addon') {
      var a = idx.addons[id];
      if (!a || !a.available) return;
      Cart.add({ kind: 'addon', id: id, qty: 1 });
      showToast('Added ' + a.name, true);
      return;
    }
    var meal = kind === 'meal' ? idx.meals[id] : null;
    var burger = idx.burgers[meal ? meal.burger : id];
    if (!burger || !burger.available) return;
    state = {
      burger: burger,
      meals: (idx.mealsByBurger[burger.id] || []).filter(function (m) { return m.available; }),
      mealId: meal ? meal.id : null,
      side: firstChoice('side'),
      drink: firstChoice('drink'),
      remove: [], extras: [], qty: 1
    };
    buildOptions();
    refresh(false);
    if (typeof dlg.showModal === 'function') dlg.showModal(); else dlg.setAttribute('open', '');
    var body = $('.item-sheet-body', dlg);
    if (body) body.scrollTop = 0;
  }

  document.addEventListener('click', function (ev) {
    var t = ev.target.closest('[data-open-item]');
    if (!t) return;
    var parts = t.getAttribute('data-open-item').split(':');
    openItem(parts[0], parseInt(parts[1], 10));
  });

  dlg.addEventListener('change', function (ev) {
    var t = ev.target;
    if (t.name === 'meal') state.mealId = t.value ? parseInt(t.value, 10) : null;
    if (t.name === 'side') state.side = parseInt(t.value, 10);
    if (t.name === 'drink') state.drink = parseInt(t.value, 10);
    if (t.name === 'extra') {
      state.extras = $$('input[name="extra"]', dlg).filter(function (x) { return x.checked; }).map(function (x) { return parseInt(x.value, 10); });
    }
    refresh(true);
  });

  dlg.addEventListener('click', function (ev) {
    var ing = ev.target.closest('[data-ing]');
    if (ing) {
      var name = ing.getAttribute('data-ing');
      var on = ing.getAttribute('aria-pressed') === 'true';
      ing.setAttribute('aria-pressed', String(!on));
      state.remove = state.remove.filter(function (r) { return r !== name; });
      if (on) state.remove.push(name);
      refresh(true);
      return;
    }
    var q = ev.target.closest('[data-qty]');
    if (q) {
      state.qty = Math.max(1, Math.min(20, state.qty + parseInt(q.getAttribute('data-qty'), 10)));
      refresh(false);
      return;
    }
    if (ev.target === dlg) dlg.close(); // click on the backdrop
    if (ev.target.closest('[data-add-to-order]')) {
      var line = state.mealId
        ? { kind: 'meal', id: state.mealId, side: state.side, drink: state.drink }
        : { kind: 'burger', id: state.burger.id };
      line.remove = state.remove.slice();
      line.extras = state.extras.slice();
      line.qty = state.qty;
      Cart.add(line);
      var nm = state.mealId ? idx.meals[state.mealId].name : state.burger.name;
      dlg.close();
      showToast('Added ' + (state.qty > 1 ? state.qty + ' × ' : '') + nm, true);
    }
  });

  /* ---------- Order drawer ---------- */
  var cartDlg = $('#cart-dialog');

  function renderCart() {
    var s = Cart.summary(menu);
    $$('[data-cart-count]').forEach(function (el) { el.textContent = s.count; el.hidden = s.count === 0; });
    $$('[data-cart-total]').forEach(function (el) { el.textContent = s.count ? money(s.total) : ''; });
    var list = $('[data-cart-lines]', cartDlg);
    list.innerHTML = s.lines.map(function (x) {
      var l = x.line, d = x.info;
      return '<li class="ticket-line' + (d.available ? '' : ' is-unavailable') + '">' +
        '<div class="tl-main"><span class="tl-name">' + esc(d.name) + '</span>' +
        (d.notes ? '<span class="tl-notes">' + esc(d.notes) + '</span>' : '') +
        (d.available ? '' : '<span class="tl-warn">Not available right now. Remove it to continue.</span>') + '</div>' +
        '<div class="qty qty-small" role="group" aria-label="Quantity of ' + esc(d.name) + '">' +
        '<button type="button" data-line-qty="' + l.uid + '" data-step="-1" aria-label="One fewer ' + esc(d.name) + '">−</button>' +
        '<output>' + l.qty + '</output>' +
        '<button type="button" data-line-qty="' + l.uid + '" data-step="1" aria-label="One more ' + esc(d.name) + '">+</button></div>' +
        '<span class="tl-price">' + money(d.total) + '</span></li>';
    }).join('');
    $('[data-cart-empty]', cartDlg).hidden = s.lines.length > 0;
    $('[data-cart-summary]', cartDlg).hidden = s.lines.length === 0;
    $('[data-cart-sum]', cartDlg).textContent = money(s.total);
    var link = $('[data-checkout-link]', cartDlg);
    if (link) {
      var blocked = !s.lines.length || s.lines.some(function (x) { return !x.info.available; });
      link.classList.toggle('is-disabled', blocked);
      link.setAttribute('aria-disabled', String(blocked));
    }
  }

  document.addEventListener('click', function (ev) {
    if (ev.target.closest('[data-open-cart]')) {
      renderCart();
      if (typeof cartDlg.showModal === 'function') cartDlg.showModal(); else cartDlg.setAttribute('open', '');
      toast.classList.remove('is-visible');
      return;
    }
    var q = ev.target.closest('[data-line-qty]');
    if (q) {
      var c = Cart.get(), id = q.getAttribute('data-line-qty');
      c.lines.forEach(function (l) {
        if (l.uid === id) Cart.setQty(id, Math.max(0, Math.min(20, l.qty + parseInt(q.getAttribute('data-step'), 10))));
      });
    }
    var link = ev.target.closest('[data-checkout-link]');
    if (link && link.getAttribute('aria-disabled') === 'true') ev.preventDefault();
  });
  cartDlg.addEventListener('click', function (ev) { if (ev.target === cartDlg) cartDlg.close(); });

  Cart.onChange(function () { renderCart(); syncService(); });
  renderCart();
  // Coming from "Order the same again": show the refilled order straight away.
  if (/[?&]again=1/.test(window.location.search) && Cart.get().lines.length && typeof cartDlg.showModal === 'function') {
    cartDlg.showModal();
    if (window.history.replaceState) window.history.replaceState(null, '', window.location.pathname + '#burgers');
  }

  /* ---------- A recent order in progress ---------- */
  var recent = Cart.recentOrders().filter(function (o) { return Date.now() - o.at < 3 * 3600 * 1000; })[0];
  if (recent) {
    var bar = document.createElement('p');
    bar.className = 'recent-order';
    bar.innerHTML = 'You placed order ' + esc(recent.number) + ' earlier. <a href="track.php?t=' + encodeURIComponent(recent.token) + '">See its status</a>';
    var main = $('#main');
    main.insertBefore(bar, main.firstChild);
  }
})();
