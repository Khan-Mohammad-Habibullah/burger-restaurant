/* Checkout: shows the order from the browser cart and sends it with the form. */
(function () {
  'use strict';
  var form = document.querySelector('[data-checkout-form]');
  var dataEl = document.getElementById('menu-data');
  if (!form || !dataEl) return;
  var menu = JSON.parse(dataEl.textContent);
  var money = function (v) { return Cart.money(v, menu.currency); };
  var esc = function (s) {
    return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
  };
  var hadErrors = !!document.querySelector('.form-errors');

  function service() {
    var r = form.querySelector('input[name="service"]:checked');
    return r ? r.value : 'eat_in';
  }

  function toggleFields() {
    var s = service();
    Array.prototype.forEach.call(form.querySelectorAll('[data-when]'), function (el) {
      var show = el.getAttribute('data-when') === s;
      el.hidden = !show;
      Array.prototype.forEach.call(el.querySelectorAll('input, select'), function (i) { i.disabled = !show; });
    });
  }

  function render() {
    var s = Cart.summary(menu);
    var list = document.querySelector('[data-summary-lines]');
    list.innerHTML = s.lines.map(function (x) {
      return '<li class="ticket-line' + (x.info.available ? '' : ' is-unavailable') + '"><div class="tl-main"><span class="tl-name">' +
        x.line.qty + ' × ' + esc(x.info.name) + '</span>' + (x.info.notes ? '<span class="tl-notes">' + esc(x.info.notes) + '</span>' : '') +
        (x.info.available ? '' : '<span class="tl-warn">Not available right now. Go back to the menu to remove it.</span>') +
        '</div><span class="tl-price">' + money(x.info.total) + '</span></li>';
    }).join('');
    document.querySelector('[data-summary-empty]').hidden = s.lines.length > 0;
    document.querySelector('[data-summary-total]').textContent = money(s.total);
    var rate = parseInt(form.getAttribute(service() === 'eat_in' ? 'data-vat-eat-in' : 'data-vat-take-away'), 10) || 0;
    var vat = Math.round(s.total - s.total * 10000 / (10000 + rate));
    document.querySelector('[data-summary-vat]').textContent = rate ? 'Includes ' + (rate / 100).toString().replace('.', ',') + '% VAT: ' + money(vat) : '';
    document.querySelector('[data-place-total]').textContent = s.lines.length ? money(s.total) : '';
    var btn = form.querySelector('[data-place-order]');
    if (!s.lines.length || s.lines.some(function (x) { return !x.info.available; })) btn.disabled = true;
  }

  var stored = Cart.get().service;
  if (!hadErrors && stored) {
    var r = form.querySelector('input[name="service"][value="' + stored + '"]');
    if (r) r.checked = true;
  }
  form.addEventListener('change', function (ev) {
    if (ev.target.name === 'service') {
      Cart.setService(ev.target.value);
      toggleFields();
      render();
    }
  });

  var sending = false;
  form.addEventListener('submit', function (ev) {
    var name = form.querySelector('#name');
    if (!name.value.trim()) {
      ev.preventDefault();
      name.setAttribute('aria-invalid', 'true');
      name.focus();
      return;
    }
    if (sending) { ev.preventDefault(); return; }
    sending = true;
    form.querySelector('[data-cart-field]').value = JSON.stringify(Cart.payload());
    var btn = form.querySelector('[data-place-order]');
    btn.setAttribute('aria-busy', 'true');
    btn.querySelector('span').textContent = 'Sending your order…';
  });

  // Coming back with the browser's back button: allow sending again.
  window.addEventListener('pageshow', function (ev) {
    if (!ev.persisted) return;
    sending = false;
    var btn = form.querySelector('[data-place-order]');
    btn.removeAttribute('aria-busy');
    btn.querySelector('span').textContent = 'Place order';
    render();
  });

  toggleFields();
  render();
})();
