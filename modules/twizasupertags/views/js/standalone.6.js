/**
 * TWIZA Super Tags — the facets' accordion, for a theme that does not carry
 * it (ThemeSupport::aware() false). twiza.pro's theme does this in
 * custom.4.js; this file is never loaded there, so a click is never handled
 * twice (which would open and close at once).
 *
 * A facet's title is a <button aria-controls>; its list closes with the
 * `hidden` attribute (standalone.N.css says it must win). Delegated, so it
 * survives the shop's ajax re-render of #search_filters.
 *
 * And the bar's place: drawn first in #wrapper, it must sit right under the
 * header fixed at the top of the screen, whatever that header's height on
 * this page (twiza.ma's product page has a 56px one of its own, the others
 * the 76px one). standalone.N.css places it for the usual pages; here the
 * header is measured and the bar moved by the difference — what follows
 * keeps its place (the bar's bottom margin takes the opposite amount).
 */
(function () {
  'use strict';

  document.addEventListener('click', function (e) {
    var btn = e.target.closest && e.target.closest('#search_filters .tw-facet__toggle');
    if (!btn) return;
    var section = btn.closest('.tw-facet');
    var list = document.getElementById(btn.getAttribute('aria-controls'));
    if (!section || !list) return;
    var open = !section.classList.contains('is-open');
    section.classList.toggle('is-open', open);
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) list.removeAttribute('hidden'); else list.setAttribute('hidden', '');
  });

  function fixedTop() {
    var stack = document.elementsFromPoint ? document.elementsFromPoint(window.innerWidth / 2, 1) : [];
    for (var i = 0; i < stack.length; i++) {
      for (var el = stack[i]; el && el !== document.body; el = el.parentElement) {
        var pos = getComputedStyle(el).position;
        if (pos === 'fixed' || pos === 'sticky') return el;
      }
    }
    return null;
  }

  var watched = null;

  function placeBar() {
    var bar = document.querySelector('#wrapper > .tw-catbar');
    if (!bar) return;
    /* classic draws the « notifications » block before displayWrapperTop, and
       the theme puts a category's photo band in that block: the bar would come
       AFTER the band. It goes first, so it sits under the header and the
       band under it */
    var wrapper = bar.parentElement;
    if (wrapper.firstElementChild !== bar) wrapper.insertBefore(bar, wrapper.firstElementChild);
    bar.style.marginTop = '';
    bar.style.marginBottom = '';
    var head = fixedTop();
    if (!head || head === bar || bar.contains(head)) return;
    /* a header drawn by its own script (twiza.ma's product page) can still be
       growing when this runs: place the bar again whenever its height changes */
    if (window.ResizeObserver && watched !== head) {
      watched = head;
      new ResizeObserver(placeBar).observe(head);
    }
    /* its place in the layout, not on screen: twiza.ma's product-page header
       (landingpagecod) slides in with a transform, and a measure taken during
       the slide put the bar under a header that was not there yet */
    var want = head.offsetTop + head.offsetHeight;
    var top = bar.getBoundingClientRect().top + window.scrollY;
    var delta = Math.round(want - top);
    if (Math.abs(delta) <= 1) return;   /* the header's own 1px border: nothing to move */
    var cs = getComputedStyle(bar);
    bar.style.marginTop = (parseFloat(cs.marginTop) + delta) + 'px';
    bar.style.marginBottom = (parseFloat(cs.marginBottom) - delta) + 'px';
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', placeBar); else placeBar();
  window.addEventListener('load', placeBar);
  window.addEventListener('resize', placeBar);
})();
