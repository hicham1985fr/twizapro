/**
 * OWP Boot - Reads config from #owp-config data attributes
 * and initializes enforcement + transition modules.
 * No inline scripts needed — CSP safe.
 */
(function () {
    'use strict';

    function boot() {
        var cfg = document.getElementById('owp-config');
        if (!cfg) return;

        var debugMode = cfg.getAttribute('data-debug-mode') === '1';
        var allowedRaw = cfg.getAttribute('data-allowed-states');
        var transitionUrl = cfg.getAttribute('data-transition-url');
        var modulePath = cfg.getAttribute('data-module-path');

        // Expose globals for other OWP scripts
        window.owpDebugMode = debugMode;
        window.owpTransitionUrl = transitionUrl || '';

        // Parse allowed states
        if (allowedRaw && allowedRaw !== 'null') {
            try {
                window.owpAllowedStates = JSON.parse(allowedRaw);
            } catch (e) {
                window.owpAllowedStates = null;
            }
        } else {
            window.owpAllowedStates = null;
        }

        // Hide native dropdown if not debug mode
        if (!debugMode && window.owpAllowedStates !== null) {
            // Non-superadmin: filter dropdown instead of hiding
            filterDropdown(window.owpAllowedStates);
        }

        // Load enforce script if needed (non-superadmin)
        if (window.owpAllowedStates !== null && modulePath) {
            loadScript(modulePath + 'views/js/owp-enforce.js?v=' + Date.now());
        }

        // Load transition script if we have a transition URL
        if (transitionUrl && modulePath) {
            loadScript(modulePath + 'views/js/owp-transition.js?v=' + Date.now());
        }
    }

    function filterDropdown(allowedIds) {
        var selects = document.querySelectorAll(
            'select[name="update_order_status[new_order_status_id]"], ' +
            '#update_order_status_new_order_status_id, ' +
            'select[name*="new_order_status"]'
        );

        selects.forEach(function (select) {
            var options = Array.from(select.querySelectorAll('option'));
            options.forEach(function (option) {
                var val = parseInt(option.value, 10);
                if (!val) return;
                if (allowedIds.indexOf(val) === -1) {
                    option.remove();
                }
            });
        });
    }

    function loadScript(src) {
        var s = document.createElement('script');
        s.src = src;
        s.defer = true;
        document.head.appendChild(s);
    }

    // Run after DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }

    // Retry for late-rendered Symfony content
    setTimeout(function () {
        if (window.owpAllowedStates !== null) {
            filterDropdown(window.owpAllowedStates);
        }
    }, 1000);
    setTimeout(function () {
        if (window.owpAllowedStates !== null) {
            filterDropdown(window.owpAllowedStates);
        }
    }, 2500);
})();
