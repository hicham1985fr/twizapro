/**
 * OWP Grid Filter — filters the status dropdown on the orders list page.
 *
 * Reads window.owpGridAllowedStates (injected by PHP via Media::addJsDef)
 * and removes any <option> whose value is not in the allowed list.
 *
 * Targets the <select> with name="order[filters][osname]" used by
 * PrestaShop 8.x Grid system on the orders index page.
 */
(function () {
    'use strict';

    var allowed = window.owpGridAllowedStates;

    // If null/undefined/not-array → no filtering needed (SuperAdmin or permissions disabled)
    if (!Array.isArray(allowed)) {
        return;
    }

    function filterSelect(select) {
        if (!select || select.dataset.owpFiltered) {
            return;
        }
        var options = select.querySelectorAll('option');
        options.forEach(function (opt) {
            // Keep the empty/placeholder option (value "" or no value)
            if (!opt.value && opt.value !== '0') {
                return;
            }
            var stateId = parseInt(opt.value, 10);
            if (isNaN(stateId) || allowed.indexOf(stateId) === -1) {
                opt.parentNode.removeChild(opt);
            }
        });
        select.dataset.owpFiltered = '1';
    }

    function findAndFilter() {
        // PS 8 grid: select name="order[filters][osname]"
        var selects = document.querySelectorAll(
            'select[name="order[filters][osname]"], ' +
            'select[name*="[osname]"]'
        );
        selects.forEach(filterSelect);
    }

    // Run on DOMContentLoaded
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', findAndFilter);
    } else {
        findAndFilter();
    }

    // Retry for late-rendered Symfony content
    setTimeout(findAndFilter, 500);
    setTimeout(findAndFilter, 1500);

    // MutationObserver for dynamically added selects
    var observer = new MutationObserver(function () {
        findAndFilter();
    });
    observer.observe(document.body, { childList: true, subtree: true });

    // Stop observing after 10s to avoid performance overhead
    setTimeout(function () {
        observer.disconnect();
    }, 10000);
})();
