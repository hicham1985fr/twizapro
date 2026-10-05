/**
 * TWIZA Universe — the univers screen (ADR-331 step 2c).
 *
 * Two small things only: the place form shows the picker of the level
 * chosen, and the two search boxes (places, products) ask the screen as
 * one types and put the chosen result in the form. A product is added as
 * soon as it is chosen; a place waits for « Add ».
 */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState !== 'loading') { fn(); } else { document.addEventListener('DOMContentLoaded', fn); }
  }

  ready(function () {
    document.querySelectorAll('[data-ts-place-form]').forEach(function (form) {
      var level = form.querySelector('[data-ts-level]');
      var sync = function () {
        form.querySelectorAll('[data-ts-for]').forEach(function (el) {
          el.hidden = el.getAttribute('data-ts-for') !== level.value;
        });
      };
      level.addEventListener('change', sync);
      sync();
    });

    document.querySelectorAll('[data-ts-search]').forEach(function (input) {
      var box = input.parentNode;
      var list = box.querySelector('[data-ts-results]');
      var picked = box.querySelector('[data-ts-picked-id]');
      var form = input.closest('form');
      var timer = null;
      var asked = 0;

      input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); }
      });

      input.addEventListener('input', function () {
        clearTimeout(timer);
        picked.value = '';
        var q = input.value.trim();
        if (q.length < 2) { list.innerHTML = ''; return; }
        timer = setTimeout(function () {
          var mine = ++asked;
          fetch(input.getAttribute('data-ts-search') + '&q=' + encodeURIComponent(q), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (rows) {
              if (mine !== asked) { return; }
              list.innerHTML = '';
              rows.forEach(function (row) {
                var li = document.createElement('li');
                var b = document.createElement('button');
                b.type = 'button';
                b.className = 'btn btn-link';
                b.textContent = row.label;
                b.addEventListener('click', function () {
                  picked.value = row.level ? row.level + ':' + row.id : row.id;
                  input.value = row.label;
                  list.innerHTML = '';
                  if (input.hasAttribute('data-ts-go')) { window.location = input.getAttribute('data-ts-go') + encodeURIComponent(row.id); return; }
                  if (form && form.hasAttribute('data-ts-product-form')) { form.submit(); }
                });
                li.appendChild(b);
                list.appendChild(li);
              });
              if (!rows.length) {
                var none = document.createElement('li');
                none.className = 'ts-muted';
                none.textContent = '—';
                list.appendChild(none);
              }
            })
            .catch(function () { list.innerHTML = ''; });
        }, 250);
      });
    });
  });
})();
