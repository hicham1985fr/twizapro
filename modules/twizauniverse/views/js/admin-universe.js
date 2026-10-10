/**
 * TWIZA Universe — the univers screen (ADR-331 step 2c).
 *
 * The place form shows the picker of the level chosen, and the two search
 * boxes (places, products) ask the screen as one types and put the chosen
 * result in the form. A product is added as soon as it is chosen; a place
 * waits for « Add ».
 *
 * 2026-10-09 (« تحسن احترافي »): the page's languages as tabs — one at a
 * time, a dot on a tab whose name is still empty, and the tab of a field the
 * browser refuses opened by itself; without JavaScript every language shows,
 * as before. And a new univers' code follows its name until someone types it.
 */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState !== 'loading') { fn(); } else { document.addEventListener('DOMContentLoaded', fn); }
  }

  /* « Tapis d’Azilal » → « tapis-d-azilal »: the rule of UniverseRules::isValidCode */
  function slug(s) {
    return s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
      .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 48).replace(/-+$/, '');
  }

  ready(function () {
    document.querySelectorAll('[data-ts-langtabs]').forEach(function (tabs) {
      var form = tabs.closest('form');
      var panes = form ? form.querySelectorAll('[data-ts-langpane]') : [];
      if (panes.length < 2) { return; }
      tabs.hidden = false;
      form.classList.add('ts-uv-tabbed');
      var show = function (id) {
        panes.forEach(function (p) { p.hidden = p.getAttribute('data-ts-langpane') !== id; });
        tabs.querySelectorAll('[data-ts-langtab]').forEach(function (a) {
          var on = a.getAttribute('data-ts-langtab') === id;
          a.parentNode.classList.toggle('active', on);
          a.setAttribute('aria-selected', on ? 'true' : 'false');
        });
      };
      tabs.addEventListener('click', function (e) {
        var a = e.target.closest('[data-ts-langtab]');
        if (!a) { return; }
        e.preventDefault();
        show(a.getAttribute('data-ts-langtab'));
      });
      form.addEventListener('invalid', function (e) {
        var pane = e.target.closest && e.target.closest('[data-ts-langpane]');
        if (pane && pane.hidden) { show(pane.getAttribute('data-ts-langpane')); }
      }, true);
      panes.forEach(function (p) {
        /* the field whose emptiness the dot shows: the name, or what a page marks */
        var name = p.querySelector('[data-ts-lang-watch]') || p.querySelector('input[name^="name_"]');
        var tab = tabs.querySelector('[data-ts-langtab="' + p.getAttribute('data-ts-langpane') + '"]');
        if (name && tab) {
          name.addEventListener('input', function () { tab.classList.toggle('is-empty', name.value.trim() === ''); });
        }
      });
      var first = form.querySelector('[data-ts-langpane][data-ts-default]') || panes[0];
      show(first.getAttribute('data-ts-langpane'));
    });

    document.querySelectorAll('[data-ts-code]').forEach(function (code) {
      var source = code.form && code.form.querySelector('[data-ts-code-source]');
      if (!source) { return; }
      var typed = code.value.trim() !== '';
      code.addEventListener('input', function () { typed = code.value.trim() !== ''; });
      source.addEventListener('input', function () {
        if (!typed) { code.value = slug(source.value); }
      });
    });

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
