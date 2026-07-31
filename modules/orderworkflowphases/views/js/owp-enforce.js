/**
 * OWP - Order Status Enforcement (client-side)
 * THREE layers of protection:
 * 1) Remove unauthorized options from the dropdown
 * 2) Disable the submit button if forbidden state selected
 * 3) Intercept form submission and block if unauthorized
 */
(function() {
    'use strict';

    if (typeof owpAllowedStates === 'undefined' || owpAllowedStates === null) {
        return;
    }

    var allowedIds = owpAllowedStates.map(function(id) { return parseInt(id, 10); });
    var hasNoPermissions = (allowedIds.length === 0);

    function filterDropdown() {
        var selects = document.querySelectorAll(
            'select[name="update_order_status[new_order_status_id]"], ' +
            '#update_order_status_new_order_status_id, ' +
            'select[name*="new_order_status"]'
        );

        selects.forEach(function(select) {
            var firstAllowed = null;
            var options = Array.from(select.querySelectorAll('option'));

            options.forEach(function(option) {
                var val = parseInt(option.value, 10);
                if (!val) return;

                if (allowedIds.indexOf(val) === -1) {
                    option.remove();
                } else if (!firstAllowed) {
                    firstAllowed = option;
                }
            });

            if (firstAllowed && !select.querySelector('option[value="' + select.value + '"]')) {
                select.value = firstAllowed.value;
            }
        });
    }

    function blockSubmitButtons() {
        if (!hasNoPermissions) return;

        var buttons = document.querySelectorAll(
            'button[name="update_order_status_action_btn"], ' +
            'button.js-update-status-btn, ' +
            'form[action*="update-status"] button[type="submit"]'
        );

        buttons.forEach(function(btn) {
            btn.disabled = true;
            btn.style.opacity = '0.5';
            btn.style.cursor = 'not-allowed';
            btn.title = 'You do not have permission to change the status';
        });
    }

    function interceptFormSubmission() {
        document.addEventListener('submit', function(e) {
            var form = e.target;
            if (!form || form.tagName !== 'FORM') return;

            var statusSelect = form.querySelector(
                'select[name="update_order_status[new_order_status_id]"], ' +
                'select[name*="new_order_status"]'
            );

            if (!statusSelect) return;

            var selectedVal = parseInt(statusSelect.value, 10);

            if (hasNoPermissions || (selectedVal && allowedIds.indexOf(selectedVal) === -1)) {
                e.preventDefault();
                e.stopPropagation();
                e.stopImmediatePropagation();
                alert('Access denied: Your role does not allow changing to this status.');
                return false;
            }
        }, true);
    }

    function applyEnforcement() {
        filterDropdown();
        blockSubmitButtons();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function() {
            applyEnforcement();
            interceptFormSubmission();
        });
    } else {
        applyEnforcement();
        interceptFormSubmission();
    }

    setTimeout(applyEnforcement, 300);
    setTimeout(applyEnforcement, 1000);
    setTimeout(applyEnforcement, 2500);

    if (typeof MutationObserver !== 'undefined') {
        var timer;
        var observer = new MutationObserver(function() {
            clearTimeout(timer);
            timer = setTimeout(applyEnforcement, 150);
        });
        var target = document.getElementById('content') || document.querySelector('main') || document.body;
        if (target) observer.observe(target, { childList: true, subtree: true });
    }
})();
