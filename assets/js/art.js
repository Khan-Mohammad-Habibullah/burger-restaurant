/*
 * Burger cross-section drawings built from each item's ingredient list.
 * Ingredients are listed top to bottom; the buns are always added.
 * Removing an ingredient in the customiser removes that layer from the drawing.
 */
(function () {
  'use strict';

  var INK = '#4A0F1B';
  var SW = 2.4;
  var C = {
    bun: '#E0973F', bunLight: '#F6C983', seed: '#FFF4DA',
    patty: '#6B3A22', pattyDark: '#45230F', plant: '#76502F', plantDark: '#55371D',
    chicken: '#C77A2C', chickenDark: '#8E5216', cheese: '#F4B630',
    lettuce: '#7AAD40', lettuceDark: '#527C25', tomato: '#DA3A2C', tomatoLight: '#F2836B',
    onion: '#F6EBD2', redonion: '#9C3F7E', redonionLight: '#EFD2E4',
    pickle: '#819D3A', pickleLight: '#C3D27A', jalapeno: '#4E8B2C',
    bacon: '#B9473A', baconFat: '#F2B9A6', egg: '#FFF9EE', yolk: '#F5AE00',
    halloumi: '#F4E6C4', grill: '#8A5326', avocado: '#A6C552', avocadoDark: '#5D7F27',
    mushroom: '#AC845D', pineapple: '#F6CF4B', crispy: '#C98A2B', other: '#D9C09D',
    red: '#C8281E', fries: '#F3BF3E', sweet: '#E5802F', paper: '#FBEDE8', white: '#FFFDF8',
    sauce: { cream: '#F7E8C6', pink: '#F2A68A', red: '#C8281E', orange: '#E4642B', yellow: '#EAB627', bbq: '#6E2F17' }
  };

  var W = 240, L = 22, R = 218, CX = 120;

  function f(n) { return Math.round(n * 10) / 10; }

  function rng(seed) {
    var h = 1779033703 ^ seed.length;
    for (var i = 0; i < seed.length; i++) {
      h = Math.imul(h ^ seed.charCodeAt(i), 3432918353);
      h = (h << 13) | (h >>> 19);
    }
    return function () {
      h = Math.imul(h ^ (h >>> 16), 2246822507);
      h = Math.imul(h ^ (h >>> 13), 3266489909);
      h ^= h >>> 16;
      return (h >>> 0) / 4294967296;
    };
  }

  function p(d, fill, extra) {
    return '<path d="' + d + '" fill="' + fill + '" stroke="' + INK + '" stroke-width="' + SW +
      '" stroke-linejoin="round" stroke-linecap="round"' + (extra || '') + '/>';
  }
  function line(d, color, width) {
    return '<path d="' + d + '" fill="none" stroke="' + color + '" stroke-width="' + width + '" stroke-linecap="round"/>';
  }
  function ellipse(cx, cy, rx, ry, fill, stroke, sw, rot) {
    return '<ellipse cx="' + f(cx) + '" cy="' + f(cy) + '" rx="' + f(rx) + '" ry="' + f(ry) + '" fill="' + fill +
      '" stroke="' + (stroke || INK) + '" stroke-width="' + (sw || SW) + '"' +
      (rot ? ' transform="rotate(' + f(rot) + ' ' + f(cx) + ' ' + f(cy) + ')"' : '') + '/>';
  }

  /* An uneven edge from x0 to x1 around height y. */
  function wobble(x0, x1, y, amp, n, r) {
    var s = '', step = (x1 - x0) / n;
    for (var i = 1; i <= n; i++) {
      var x = x0 + step * i;
      var cy = y + (r() * 2 - 1) * amp;
      var ey = i < n ? y + (r() * 2 - 1) * amp * 0.4 : y;
      s += ' Q ' + f(x - step / 2) + ' ' + f(cy) + ' ' + f(x) + ' ' + f(ey);
    }
    return s;
  }

  /* Which kind of layer an ingredient name describes. */
  function layerType(name) {
    var n = name.toLowerCase();
    if (/\bbun\b|bread|bröd/.test(n)) return null;
    if (/halloumi/.test(n)) return 'halloumi';
    if (/chees|cheddar|\bost\b|jack|american|gouda|brie|västerbotten|mozzarella|feta/.test(n)) return 'cheese';
    if (/sauce|mayo|aioli|dressing|\bdip\b|sås|ketchup|mustard|senap|bbq|sriracha|chipotle|relish/.test(n)) {
      if (/bbq|barbecue/.test(n)) return 'sauce-bbq';
      if (/ketchup/.test(n)) return 'sauce-red';
      if (/sriracha|chipotle|hot|harissa|chili/.test(n)) return 'sauce-orange';
      if (/mustard|senap/.test(n)) return 'sauce-yellow';
      if (/house|burger|special|original/.test(n)) return 'sauce-pink';
      return 'sauce-cream';
    }
    if (/plant|beyond|oumph|vegan patty|veggie|vego|bean/.test(n)) return 'plant';
    if (/chicken|kyckling|fish|fisk|\bcod\b|torsk|tofu/.test(n)) return 'chicken';
    if (/patty|beef|nöt|smash|biff|wagyu|lamb|lamm/.test(n)) return 'patty';
    if (/bacon/.test(n)) return 'bacon';
    if (/crispy onion|fried onion|onion ring|lökring|rostad lök/.test(n)) return 'crispy';
    if (/red onion|rödlök|pickled onion/.test(n)) return 'redonion';
    if (/onion|lök/.test(n)) return 'onion';
    if (/lettuce|salad|sallad|rocket|arugula|ruccola|spinach|leaves/.test(n)) return 'lettuce';
    if (/tomat/.test(n)) return 'tomato';
    if (/pickle|gherkin|gurka|cucumber/.test(n)) return 'pickles';
    if (/jalape|chili|chilli|pepper/.test(n)) return 'jalapeno';
    if (/\begg\b|ägg/.test(n)) return 'egg';
    if (/avocado|guac/.test(n)) return 'avocado';
    if (/mushroom|svamp/.test(n)) return 'mushroom';
    if (/pineapple|ananas/.test(n)) return 'pineapple';
    return 'other';
  }

  var HEIGHT = {
    patty: 27, plant: 27, chicken: 30, halloumi: 20, cheese: 9, bacon: 13, crispy: 12,
    redonion: 10, onion: 9, lettuce: 15, tomato: 14, pickles: 10, jalapeno: 9, egg: 15,
    avocado: 12, mushroom: 11, pineapple: 12, other: 10, sauce: 8
  };

  function drawLayer(type, y, h, r) {
    var s = '', i, x;
    if (type === 'patty' || type === 'plant' || type === 'chicken') {
      var amp = type === 'chicken' ? 3.4 : 2.2;
      var fill = type === 'patty' ? C.patty : type === 'plant' ? C.plant : C.chicken;
      var dark = type === 'patty' ? C.pattyDark : type === 'plant' ? C.plantDark : C.chickenDark;
      var d = 'M ' + (L - 6) + ' ' + f(y + h / 2) + ' Q ' + (L - 8) + ' ' + y + ' ' + (L + 4) + ' ' + y +
        wobble(L + 4, R - 4, y, amp, 9, r) +
        ' Q ' + (R + 8) + ' ' + y + ' ' + (R + 6) + ' ' + f(y + h / 2) +
        ' Q ' + (R + 8) + ' ' + (y + h) + ' ' + (R - 4) + ' ' + (y + h) +
        wobble(R - 4, L + 4, y + h, amp, 9, r) +
        ' Q ' + (L - 8) + ' ' + (y + h) + ' ' + (L - 6) + ' ' + f(y + h / 2) + ' Z';
      s += p(d, fill);
      for (i = 0; i < 8; i++) {
        x = L + 14 + r() * (R - L - 28);
        var yy = y + 6 + r() * (h - 12);
        s += type === 'chicken'
          ? line('M ' + f(x) + ' ' + f(yy) + ' q 4 -4 8 0', dark, 2)
          : line('M ' + f(x) + ' ' + f(yy) + ' l ' + f(4 + r() * 6) + ' ' + f(r() * 2 - 1), dark, 2.2);
      }
      return s;
    }
    if (type === 'halloumi') {
      s += p('M ' + (L + 6) + ' ' + (y + 4) + ' Q ' + (L + 6) + ' ' + y + ' ' + (L + 10) + ' ' + y + ' H ' + (R - 10) +
        ' Q ' + (R - 6) + ' ' + y + ' ' + (R - 6) + ' ' + (y + 4) + ' V ' + (y + h - 4) + ' Q ' + (R - 6) + ' ' + (y + h) + ' ' + (R - 10) + ' ' + (y + h) +
        ' H ' + (L + 10) + ' Q ' + (L + 6) + ' ' + (y + h) + ' ' + (L + 6) + ' ' + (y + h - 4) + ' Z', C.halloumi);
      for (i = 0; i < 5; i++) {
        x = L + 34 + i * 34;
        s += line('M ' + x + ' ' + (y + h - 4) + ' l 14 ' + (-(h - 8)), C.grill, 3);
      }
      return s;
    }
    if (type === 'cheese') {
      var dd = 'M ' + (L - 6) + ' ' + y + ' H ' + (R + 6) + ' V ' + (y + h) + ' L ' + (R + 2) + ' ' + (y + h + 9) + ' L ' + (R - 6) + ' ' + (y + h);
      var drips = [R - 40 - r() * 20, CX + 10 - r() * 30, L + 40 + r() * 20];
      drips.forEach(function (dx) {
        var len = 7 + r() * 9;
        dd += ' L ' + f(dx + 7) + ' ' + (y + h) + ' Q ' + f(dx + 6) + ' ' + f(y + h + len) + ' ' + f(dx) + ' ' + f(y + h + len) +
          ' Q ' + f(dx - 6) + ' ' + f(y + h + len) + ' ' + f(dx - 7) + ' ' + (y + h);
      });
      dd += ' L ' + (L + 6) + ' ' + (y + h) + ' L ' + (L - 2) + ' ' + (y + h + 9) + ' L ' + (L - 6) + ' ' + (y + h) + ' Z';
      return p(dd, C.cheese);
    }
    if (type === 'lettuce') {
      var dl = 'M ' + (L - 8) + ' ' + (y + 3) + wobble(L - 8, R + 8, y + 3, 1.5, 6, r);
      var n = 11, step = (R + 8 - (L - 8)) / n;
      for (i = 0; i < n; i++) {
        var x1 = R + 8 - step * (i + 1);
        dl += ' Q ' + f(x1 + step / 2) + ' ' + f(y + h + 4 + r() * 3) + ' ' + f(x1) + ' ' + f(y + h - 2 + r() * 2);
      }
      dl += ' Z';
      s += p(dl, C.lettuce);
      for (i = 0; i < 4; i++) {
        x = L + 20 + i * 48 + r() * 10;
        s += line('M ' + f(x) + ' ' + (y + 5) + ' q 6 3 10 1', C.lettuceDark, 2);
      }
      return s;
    }
    if (type === 'tomato') {
      [[CX - 6, R - 4], [L + 4, CX + 6]].forEach(function (seg) {
        s += p('M ' + seg[0] + ' ' + (y + h / 2) + ' Q ' + seg[0] + ' ' + y + ' ' + (seg[0] + 10) + ' ' + y + ' H ' + (seg[1] - 10) +
          ' Q ' + seg[1] + ' ' + y + ' ' + seg[1] + ' ' + (y + h / 2) + ' Q ' + seg[1] + ' ' + (y + h) + ' ' + (seg[1] - 10) + ' ' + (y + h) +
          ' H ' + (seg[0] + 10) + ' Q ' + seg[0] + ' ' + (y + h) + ' ' + seg[0] + ' ' + (y + h / 2) + ' Z', C.tomato);
        for (var k = 0; k < 3; k++) {
          var sx = seg[0] + 18 + k * ((seg[1] - seg[0] - 36) / 2);
          s += ellipse(sx, y + h / 2, 6, 2.4, C.tomatoLight, C.tomatoLight, 1);
        }
      });
      return s;
    }
    if (type === 'redonion') {
      for (i = 0; i < 4; i++) {
        x = L + 26 + i * 50 + (r() * 8 - 4);
        s += ellipse(x, y + h / 2, 24, h / 2, C.redonionLight, C.redonion, 2.6);
        s += ellipse(x, y + h / 2, 14, h / 2 - 2, 'none', C.redonion, 1.6);
      }
      return s;
    }
    if (type === 'onion') {
      for (i = 0; i < 14; i++) {
        x = L + 8 + r() * (R - L - 16);
        s += '<rect x="' + f(x) + '" y="' + f(y + r() * (h - 4)) + '" width="5" height="5" rx="1" fill="' + C.onion +
          '" stroke="' + INK + '" stroke-width="1.2" transform="rotate(' + f(r() * 90) + ' ' + f(x + 2.5) + ' ' + f(y + h / 2) + ')"/>';
      }
      return s;
    }
    if (type === 'crispy') {
      for (i = 0; i < 12; i++) {
        x = L + 6 + r() * (R - L - 22);
        s += line('M ' + f(x) + ' ' + f(y + 2 + r() * (h - 4)) + ' q 4 -5 8 0 t 8 0', C.crispy, 3.2);
      }
      return s;
    }
    if (type === 'pickles' || type === 'jalapeno') {
      var count = type === 'pickles' ? 4 : 6;
      var rx = type === 'pickles' ? 19 : 10;
      for (i = 0; i < count; i++) {
        x = L + rx + 4 + i * ((R - L - 2 * rx - 8) / (count - 1)) + (r() * 6 - 3);
        s += ellipse(x, y + h / 2, rx, h / 2, type === 'pickles' ? C.pickle : C.jalapeno);
        s += ellipse(x, y + h / 2, rx * 0.6, h / 2 - 2, C.pickleLight, C.pickleLight, 1);
      }
      return s;
    }
    if (type === 'bacon') {
      for (var b = 0; b < 2; b++) {
        var top = y + b * (h / 2 - 1), bh = h / 2 + 1;
        var x0 = b ? L + 10 : L - 2, x2 = b ? R + 4 : R - 14;
        var wave = '', segs = 6, st = (x2 - x0) / segs;
        for (i = 1; i <= segs; i++) wave += ' Q ' + f(x0 + st * i - st / 2) + ' ' + f(top + (i % 2 ? -3 : 3)) + ' ' + f(x0 + st * i) + ' ' + top;
        var back = '';
        for (i = segs - 1; i >= 0; i--) back += ' Q ' + f(x0 + st * i + st / 2) + ' ' + f(top + bh + (i % 2 ? 3 : -3)) + ' ' + f(x0 + st * i) + ' ' + f(top + bh);
        s += p('M ' + f(x0) + ' ' + top + wave + ' L ' + f(x2) + ' ' + f(top + bh) + back + ' Z', C.bacon);
        s += line('M ' + f(x0 + 6) + ' ' + f(top + bh / 2) + ' H ' + f(x2 - 6), C.baconFat, 2);
      }
      return s;
    }
    if (type === 'egg') {
      s += p('M ' + (L - 4) + ' ' + f(y + h / 2) + ' Q ' + (L - 2) + ' ' + y + ' ' + (L + 30) + ' ' + (y + 1) + wobble(L + 30, R - 20, y + 1, 2.5, 5, r) +
        ' Q ' + (R + 6) + ' ' + y + ' ' + (R + 4) + ' ' + f(y + h / 2) + ' Q ' + (R + 2) + ' ' + (y + h) + ' ' + (R - 20) + ' ' + (y + h) +
        wobble(R - 20, L + 20, y + h, 1.5, 5, r) + ' Q ' + (L - 6) + ' ' + (y + h) + ' ' + (L - 4) + ' ' + f(y + h / 2) + ' Z', C.egg);
      s += ellipse(CX + 20 - r() * 40, y + h / 2, 22, h / 2 - 1.5, C.yolk);
      return s;
    }
    if (type === 'avocado' || type === 'mushroom' || type === 'pineapple') {
      var col = type === 'avocado' ? C.avocado : type === 'mushroom' ? C.mushroom : C.pineapple;
      for (i = 0; i < 3; i++) {
        x = L + 34 + i * 64 + (r() * 8 - 4);
        s += ellipse(x, y + h / 2, 34, h / 2, col);
        if (type === 'avocado') s += ellipse(x, y + h / 2, 26, h / 2 - 2.5, 'none', C.avocadoDark, 1.4);
      }
      return s;
    }
    if (type.indexOf('sauce') === 0) {
      var sc = C.sauce[type.split('-')[1]] || C.sauce.cream;
      var ds = 'M ' + (L - 4) + ' ' + y + wobble(L - 4, R + 4, y, 1.2, 6, r) + ' V ' + (y + h);
      var pts = [R - 22 - r() * 12, CX + 30 - r() * 20, CX - 26 - r() * 16, L + 22 + r() * 10];
      pts.forEach(function (dx) {
        var len = 5 + r() * 8;
        ds += ' L ' + f(dx + 4) + ' ' + (y + h) + ' Q ' + f(dx + 4) + ' ' + f(y + h + len) + ' ' + f(dx) + ' ' + f(y + h + len) +
          ' Q ' + f(dx - 4) + ' ' + f(y + h + len) + ' ' + f(dx - 4) + ' ' + (y + h);
      });
      ds += ' L ' + (L - 4) + ' ' + (y + h) + ' Z';
      return p(ds, sc);
    }
    return p('M ' + (L + 2) + ' ' + y + ' H ' + (R - 2) + ' Q ' + (R + 2) + ' ' + y + ' ' + (R + 2) + ' ' + f(y + h / 2) + ' Q ' + (R + 2) + ' ' + (y + h) + ' ' + (R - 2) + ' ' + (y + h) +
      ' H ' + (L + 2) + ' Q ' + (L - 2) + ' ' + (y + h) + ' ' + (L - 2) + ' ' + f(y + h / 2) + ' Q ' + (L - 2) + ' ' + y + ' ' + (L + 2) + ' ' + y + ' Z', C.other);
  }

  function topBun(y, h, r) {
    var s = p('M ' + (L - 3) + ' ' + (y + h) + ' C ' + (L - 3) + ' ' + f(y + h * 0.22) + ' ' + f(L + 196 * 0.2) + ' ' + y + ' ' + CX + ' ' + y +
      ' C ' + f(R - 196 * 0.2) + ' ' + y + ' ' + (R + 3) + ' ' + f(y + h * 0.22) + ' ' + (R + 3) + ' ' + (y + h) +
      ' Q ' + CX + ' ' + (y + h + 5) + ' ' + (L - 3) + ' ' + (y + h) + ' Z', C.bun);
    s += line('M ' + (L + 20) + ' ' + f(y + h * 0.6) + ' C ' + (L + 24) + ' ' + f(y + h * 0.28) + ' ' + (CX - 34) + ' ' + f(y + h * 0.13) + ' ' + (CX - 2) + ' ' + f(y + h * 0.13), C.bunLight, 5);
    var seeds = [[-58, 0.42], [-30, 0.26], [4, 0.2], [36, 0.3], [64, 0.5], [-74, 0.7], [-16, 0.55], [22, 0.6], [80, 0.75], [-44, 0.85], [50, 0.82]];
    seeds.forEach(function (sd) {
      s += ellipse(CX + sd[0] + (r() * 6 - 3), y + h * sd[1] + (r() * 3 - 1.5), 3.4, 1.8, C.seed, INK, 1.1, r() * 60 - 30);
    });
    return s;
  }

  function bottomBun(y, h) {
    var s = p('M ' + L + ' ' + y + ' H ' + R + ' V ' + (y + h - 12) + ' Q ' + R + ' ' + (y + h) + ' ' + (R - 14) + ' ' + (y + h) +
      ' H ' + (L + 14) + ' Q ' + L + ' ' + (y + h) + ' ' + L + ' ' + (y + h - 12) + ' Z', C.bun);
    s += '<rect x="' + (L + 1.3) + '" y="' + (y + 1.3) + '" width="' + (R - L - 2.6) + '" height="7" fill="' + C.bunLight + '"/>';
    return s;
  }

  /* Build layers from ingredient names. Returns { body, height, layers } with layer centre lines for labels. */
  function stack(names, seedKey) {
    var r = rng(seedKey || names.join('|'));
    var layers = [], y = 8, OVER = 2;
    layers.push({ name: 'Bun', type: 'bun-top', y: y, h: 52 });
    y += 52 - OVER;
    names.forEach(function (name) {
      var t = layerType(name);
      if (!t) return;
      var h = HEIGHT[t.indexOf('sauce') === 0 ? 'sauce' : t] || 8;
      layers.push({ name: name, type: t, y: y, h: h });
      y += h - OVER;
    });
    layers.push({ name: 'Bun', type: 'bun-bottom', y: y, h: 30 });
    y += 30;
    var body = '<ellipse cx="' + CX + '" cy="' + (y + 6) + '" rx="' + 104 + '" ry="6" fill="' + INK + '" opacity=".14"/>';
    for (var i = layers.length - 1; i >= 0; i--) {
      var ly = layers[i];
      if (ly.type === 'bun-top') body += topBun(ly.y, ly.h, r);
      else if (ly.type === 'bun-bottom') body += bottomBun(ly.y, ly.h);
      else body += drawLayer(ly.type, ly.y, ly.h, r);
    }
    return { body: body, height: y + 14, layers: layers };
  }

  function wrap(body, w, h, cls) {
    return '<svg class="art-svg ' + (cls || '') + '" viewBox="0 0 ' + w + ' ' + f(h) + '" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">' + body + '</svg>';
  }

  function escapeXml(s) {
    return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
  }

  /* Burger with optional labels on the right (used in the hero). */
  function burger(names, opts) {
    opts = opts || {};
    var st = stack(names, opts.seed);
    if (!opts.labels) return wrap(st.body, W, st.height, opts.cls);
    var seen = {}, labels = [];
    st.layers.forEach(function (ly) {
      if (ly.type.indexOf('bun') === 0) return;
      var key = ly.name.toLowerCase();
      if (seen[key]) { seen[key].count++; return; }
      seen[key] = { name: ly.name, cy: ly.y + ly.h / 2, count: 1 };
      labels.push(seen[key]);
    });
    if (labels.length) {
      var first = labels[0].cy, last = labels[labels.length - 1].cy;
      var gap = labels.length > 1 ? Math.min(30, Math.max(19, (last - first + 40) / (labels.length - 1))) : 0;
      var start = (first + last) / 2 - gap * (labels.length - 1) / 2;
      labels.forEach(function (lb, i) { lb.ty = Math.max(14, start + i * gap); });
    }
    var lastY = labels.length ? labels[labels.length - 1].ty : 0;
    var out = st.body;
    labels.forEach(function (lb) {
      out += '<path d="M ' + (R + 12) + ' ' + f(lb.cy) + ' C ' + (R + 26) + ' ' + f(lb.cy) + ' ' + (R + 22) + ' ' + f(lb.ty) + ' ' + (R + 36) + ' ' + f(lb.ty) +
        '" fill="none" stroke="' + INK + '" stroke-width="1.2" stroke-dasharray="2 3"/>';
      out += '<text class="art-label" x="' + (R + 42) + '" y="' + f(lb.ty + 4.5) + '">' + escapeXml(lb.name + (lb.count > 1 ? ' ×' + lb.count : '')) + '</text>';
    });
    var h = Math.max(st.height, lastY + 20);
    return wrap(out, 400, h, opts.cls);
  }

  /* ---------- Sides, drinks and desserts (240 × 200 canvas) ---------- */

  function fries(color) {
    var s = '';
    var sticks = [[92, 34, -8], [106, 22, -3], [120, 28, 2], [134, 18, 6], [148, 32, 10], [100, 46, -12], [140, 44, 12], [126, 40, 0], [113, 36, -5]];
    sticks.forEach(function (k) {
      s += '<rect x="' + k[0] + '" y="' + k[1] + '" width="11" height="80" rx="2" fill="' + color + '" stroke="' + INK + '" stroke-width="' + SW + '" transform="rotate(' + k[2] + ' ' + (k[0] + 5) + ' ' + (k[1] + 60) + ')"/>';
    });
    s += p('M 72 86 Q 120 100 168 86 L 158 186 Q 120 192 82 186 Z', C.red);
    s += line('M 84 116 Q 120 126 156 116', C.white, 3);
    s += '<path d="M120 136 122.6 145.4 132 148 122.6 150.6 120 160 117.4 150.6 108 148 117.4 145.4Z" fill="' + C.white + '"/>';
    return s;
  }

  function ring(cx, cy, rx, ry, w, fill) {
    var irx = rx - w, iry = ry - w * 0.45;
    var d = 'M ' + (cx - rx) + ' ' + cy + ' a ' + rx + ' ' + ry + ' 0 1 0 ' + (2 * rx) + ' 0 a ' + rx + ' ' + ry + ' 0 1 0 ' + (-2 * rx) + ' 0 Z ' +
      'M ' + (cx - irx) + ' ' + cy + ' a ' + irx + ' ' + iry + ' 0 1 1 ' + (2 * irx) + ' 0 a ' + irx + ' ' + iry + ' 0 1 1 ' + (-2 * irx) + ' 0 Z';
    return p(d, fill, ' fill-rule="evenodd"');
  }

  function onionRings() {
    return ring(120, 156, 74, 26, 22, C.crispy) + ring(112, 120, 66, 23, 20, '#D99A3A') + ring(126, 86, 58, 21, 19, C.crispy);
  }

  function salad() {
    var s = '', r = rng('salad');
    for (var i = 0; i < 9; i++) {
      var x = 62 + i * 15, y = 86 + r() * 16;
      s += ellipse(x, y, 20, 13, i % 3 === 0 ? C.lettuceDark : C.lettuce, INK, 2, r() * 60 - 30);
    }
    s += ellipse(96, 92, 9, 7, C.tomato) + ellipse(146, 88, 9, 7, C.tomato);
    s += p('M 44 104 H 196 Q 192 176 120 180 Q 48 176 44 104 Z', C.white);
    s += line('M 62 128 Q 120 140 178 128', C.red, 3);
    return s;
  }

  function drink(name) {
    var n = name.toLowerCase();
    var shake = /shake|milk/.test(n);
    var fill = shake ? '#F7E6D2' : /lingon|lemonade|berry|juice/.test(n) ? '#C8364A' : /water|vatten/.test(n) ? '#CFE6EE' : C.red;
    var s = '';
    s += p('M 138 52 L 156 6 L 166 10 L 150 54 Z', C.white);
    s += line('M 141 44 L 145 35 M 147 29 L 151 20 M 153 14 L 156 8', C.red, 3.2);
    if (shake) {
      s += p('M 80 58 Q 80 30 104 30 Q 108 14 124 18 Q 146 18 144 34 Q 162 38 160 58 Z', C.white);
      s += ellipse(122, 20, 6, 6, C.red);
    }
    s += p('M 78 58 H 162 L 150 188 Q 120 194 90 188 Z', fill);
    s += p('M 74 52 H 166 Q 170 52 170 57 Q 170 62 166 62 H 74 Q 70 62 70 57 Q 70 52 74 52 Z', shake ? C.white : C.paper);
    if (!shake) s += '<path d="M120 108 123.2 119.8 135 123 123.2 126.2 120 138 116.8 126.2 105 123 116.8 119.8Z" fill="' + C.white + '"/>';
    return s;
  }

  function dessert(name) {
    var s = '';
    s += p('M 92 120 L 148 120 L 136 184 Q 120 188 104 184 Z', C.white);
    s += line('M 98 140 H 142', C.red, 3);
    s += p('M 82 122 Q 78 98 104 96 Q 102 76 122 72 Q 118 52 134 46 Q 140 62 138 72 Q 158 78 154 98 Q 166 104 158 122 Z', C.white);
    s += line('M 96 104 Q 110 112 126 104 T 150 106', C.crispy, 4);
    s += line('M 110 84 Q 122 90 136 84', C.crispy, 3.5);
    return s;
  }

  function dip(name) {
    var t = layerType(name + ' sauce');
    var col = C.sauce[(t || 'sauce-cream').split('-')[1]] || C.sauce.cream;
    return p('M 60 110 H 180 L 168 176 Q 120 186 72 176 Z', C.white) +
      ellipse(120, 110, 60, 16, col) + line('M 92 108 q 12 -6 26 0 t 26 0', '#FFFFFF', 2.4);
  }

  function sideArt(addon) {
    var n = addon.name.toLowerCase();
    var body;
    if (addon.kind === 'drink') body = drink(addon.name);
    else if (addon.kind === 'dessert') body = dessert(addon.name);
    else if (addon.kind === 'sauce') body = dip(addon.name);
    else if (/ring/.test(n)) body = onionRings();
    else if (/salad|sallad/.test(n)) body = salad();
    else if (/sweet/.test(n)) body = fries(C.sweet);
    else if (/fries|pommes|chips|wedges/.test(n)) body = fries(C.fries);
    else if (addon.kind === 'topping') {
      var st = stack([addon.name], addon.name);
      return wrap(st.body, W, st.height);
    } else body = fries(C.fries);
    return wrap('<ellipse cx="120" cy="190" rx="70" ry="6" fill="' + INK + '" opacity=".14"/>' + body, W, 200);
  }

  function mealArt(names, sideName, drinkName, seed) {
    var st = stack(names, seed);
    var scale = Math.min(0.7, 132 / st.height);
    var drinkBody = drink(drinkName || 'soft drink');
    var sideBody = /ring/i.test(sideName || '') ? onionRings() : /salad/i.test(sideName || '') ? salad() : fries(/sweet/i.test(sideName || '') ? C.sweet : C.fries);
    var bh = st.height * scale;
    var body = '<ellipse cx="130" cy="192" rx="110" ry="6" fill="' + INK + '" opacity=".14"/>' +
      '<g transform="translate(128 6) scale(.72)">' + drinkBody + '</g>' +
      '<g transform="translate(62 30) scale(.74)">' + sideBody + '</g>' +
      '<g transform="translate(-6 ' + f(194 - bh) + ') scale(' + f(scale) + ')">' + st.body + '</g>';
    return wrap(body, 260, 200);
  }

  /* Drawing for any menu entry. opts: { removed: [], extras: [names], side: name, drink: name, labels, cls } */
  function forItem(menu, kind, id, opts) {
    opts = opts || {};
    var find = function (list) { for (var i = 0; i < list.length; i++) if (list[i].id === id) return list[i]; return null; };
    if (kind === 'addon') {
      var a = find(menu.addons);
      return a ? sideArt(a) : '';
    }
    var burgerItem, meal = null;
    if (kind === 'meal') {
      meal = find(menu.meals);
      if (!meal) return '';
      for (var j = 0; j < menu.burgers.length; j++) if (menu.burgers[j].id === meal.burger) burgerItem = menu.burgers[j];
    } else {
      burgerItem = find(menu.burgers);
    }
    if (!burgerItem) return '';
    var removed = opts.removed || [];
    var names = burgerItem.ingredients.filter(function (n) { return removed.indexOf(n) === -1; });
    (opts.extras || []).forEach(function (x) {
      var t = layerType(x);
      if (!t) return;
      if (t.indexOf('sauce') === 0) { names.unshift(x); return; }
      var at = -1;
      for (var k = 0; k < names.length; k++) {
        var lt = layerType(names[k]);
        if (lt === 'patty' || lt === 'plant' || lt === 'chicken' || lt === 'halloumi') { at = k; break; }
      }
      if (at === -1) names.push(x); else names.splice(at, 0, x);
    });
    var seed = burgerItem.name;
    if (kind === 'meal' && !opts.burgerOnly) {
      var side = opts.side, dr = opts.drink;
      if (!side || !dr) {
        menu.addons.forEach(function (ad) {
          if (!side && ad.kind === 'side' && ad.available) side = ad.name;
          if (!dr && ad.kind === 'drink' && ad.available) dr = ad.name;
        });
      }
      return mealArt(names, side, dr, seed);
    }
    return burger(names, { labels: opts.labels, seed: seed, cls: opts.cls });
  }

  /* Fill every element with data-art="kind:id" that has no photo. */
  function mountAll(root, menu) {
    var els = root.querySelectorAll('[data-art]');
    for (var i = 0; i < els.length; i++) {
      var el = els[i];
      if (el.querySelector('img')) continue;
      var parts = el.getAttribute('data-art').split(':');
      el.innerHTML = forItem(menu, parts[0], parseInt(parts[1], 10));
    }
  }

  window.BurgerArt = { burger: burger, forItem: forItem, mountAll: mountAll, layerType: layerType, sideArt: sideArt };
})();
