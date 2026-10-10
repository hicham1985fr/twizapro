/**
 * TWIZA Universe — the geography screen's filter (2026-10-10, « تحسن احترافي »).
 *
 * One filter narrows the provinces, the cities and the localities together.
 * Here, only its two lists are kept in step before it is sent: a region
 * leaves only its own provinces to choose from (and lets go of a province
 * of another region); a province chosen alone brings its region with it.
 * Without JavaScript the filter still works, with every province offered.
 */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState !== 'loading') { fn(); } else { document.addEventListener('DOMContentLoaded', fn); }
  }

  ready(function () {
    document.querySelectorAll('[data-ts-geo-filter]').forEach(function (form) {
      var region = form.querySelector('[data-ts-geo-region]');
      var province = form.querySelector('[data-ts-geo-province]');
      if (!region || !province) { return; }

      var narrow = function () {
        var r = region.value;
        Array.prototype.forEach.call(province.options, function (o) {
          var mine = !o.getAttribute('data-region') || r === '0' || o.getAttribute('data-region') === r;
          o.hidden = !mine;
          o.disabled = !mine;
        });
        if (province.selectedOptions.length && province.selectedOptions[0].disabled) { province.value = '0'; }
      };

      region.addEventListener('change', narrow);
      province.addEventListener('change', function () {
        var o = province.selectedOptions[0];
        if (o && o.getAttribute('data-region') && region.value === '0') {
          region.value = o.getAttribute('data-region');
          narrow();
        }
      });
      narrow();
    });
  });
})();
