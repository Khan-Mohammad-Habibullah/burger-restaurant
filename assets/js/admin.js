/* Admin helpers: confirm before deleting, print, and drawing previews. */
(function () {
  'use strict';
  // Ask before destructive actions (buttons with data-confirm).
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-confirm]');
    if (b && !window.confirm(b.getAttribute('data-confirm'))) {
      ev.preventDefault();
      ev.stopImmediatePropagation();
    }
    if (ev.target.closest('[data-print]')) window.print();
  }, true);

  if (!window.BurgerArt) return;
  var dataEl = document.getElementById('menu-data');
  var menu = dataEl ? JSON.parse(dataEl.textContent) : null;
  if (menu) {
    window.BurgerArt.mountAll(document, menu);
  }

  // Live preview while editing a burger's ingredients.
  var ta = document.querySelector('[data-art-ingredients]');
  var out = document.querySelector('[data-art-preview]');
  if (ta && out) {
    var draw = function () {
      var names = ta.value.split('\n').map(function (s) { return s.trim(); }).filter(Boolean);
      var nm = document.querySelector('[data-art-name]');
      out.innerHTML = window.BurgerArt.burger(names, { labels: true, seed: nm ? nm.value : 'preview', cls: 'art-labelled' });
    };
    ta.addEventListener('input', draw);
    draw();
  }
})();
