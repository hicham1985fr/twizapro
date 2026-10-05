/**
 * TWIZA Universe — the map of Morocco on /univers (ADR-331 step 5).
 *
 * Progressive: every region is already a link with a title and an
 * aria-label. This only adds a small tooltip that follows the pointer (and
 * the keyboard focus), and ties the map and the list: pointing at a region
 * in one lights it in the other.
 */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState !== 'loading') { fn(); } else { document.addEventListener('DOMContentLoaded', fn); }
  }

  ready(function () {
    var figure = document.querySelector('[data-tw-map]');
    if (!figure) { return; }
    var tip = figure.querySelector('.tw-map__tip');
    var section = figure.closest('.tw-explore') || document;

    function light(code, on) {
      section.querySelectorAll('[data-region="' + code + '"]').forEach(function (el) {
        el.classList.toggle('is-hover', on);
      });
    }

    function show(link, x, y) {
      if (!tip) { return; }
      tip.textContent = '';
      var name = document.createElement('strong');
      name.textContent = link.getAttribute('data-tw-name') || '';
      var info = document.createElement('span');
      info.textContent = link.getAttribute('data-tw-info') || '';
      tip.appendChild(name);
      tip.appendChild(info);
      var box = figure.getBoundingClientRect();
      tip.hidden = false;
      var left = Math.min(Math.max(x - box.left + 14, 0), box.width - tip.offsetWidth);
      tip.style.left = left + 'px';
      tip.style.top = Math.max(y - box.top - tip.offsetHeight - 12, 0) + 'px';
    }

    function hide() { if (tip) { tip.hidden = true; } }

    figure.querySelectorAll('a.tw-map__link').forEach(function (link) {
      var code = link.getAttribute('data-region');
      link.addEventListener('pointermove', function (e) { show(link, e.clientX, e.clientY); });
      link.addEventListener('pointerenter', function () { light(code, true); });
      link.addEventListener('pointerleave', function () { light(code, false); hide(); });
      link.addEventListener('focus', function () {
        var r = link.getBoundingClientRect();
        show(link, r.left + r.width / 2, r.top + r.height / 2);
        light(code, true);
      });
      link.addEventListener('blur', function () { light(code, false); hide(); });
    });

    section.querySelectorAll('.tw-explore__region').forEach(function (item) {
      var code = item.getAttribute('data-region');
      item.addEventListener('pointerenter', function () { light(code, true); });
      item.addEventListener('pointerleave', function () { light(code, false); });
    });
  });
})();
