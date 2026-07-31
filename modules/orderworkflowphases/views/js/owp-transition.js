/**
 * OWP Chevron Transition Controller
 *
 * Wires click on .owp-chevron-next → Bootstrap 5 modal → AJAX transition.
 * The endpoint URL is injected by PHP as window.owpTransitionUrl.
 */
(function () {
    'use strict';

    /* ── state ── */
    var pending   = false;   // double-click guard
    var orderId   = 0;
    var fromId    = 0;
    var toId      = 0;
    var modalInst = null;

    /* ── DOM refs (resolved once) ── */
    var bar, modalEl, fromNameEl, toNameEl, confirmBtn, btnText, btnSpinner, errorBox, errorMsg;

    /* ── endpoint (injected by PHP via <script>window.owpTransitionUrl=...)</script>) ── */
    function getEndpoint() {
        return window.owpTransitionUrl || null;
    }

    /* ═══════════════════════════════════════════ */

    function init() {
        bar = document.querySelector('.owp-chevron-bar');
        if (!bar) return;                              // no bar on this page

        modalEl = document.getElementById('owpTransitionModal');
        if (!modalEl) return;                          // no modal rendered

        orderId     = parseInt(bar.dataset.orderId, 10) || 0;
        fromNameEl  = document.getElementById('owpFromName');
        toNameEl    = document.getElementById('owpToName');
        confirmBtn  = document.getElementById('owpConfirmTransition');
        btnText     = document.getElementById('owpConfirmBtnText');
        btnSpinner  = document.getElementById('owpConfirmBtnSpinner');
        errorBox    = document.getElementById('owpTransitionError');
        errorMsg    = document.getElementById('owpTransitionErrorMsg');

        // Resolve Bootstrap 5 modal instance
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            modalInst = new bootstrap.Modal(modalEl);
        }

        bindChevronClicks();
        bindConfirmButton();
        bindModalReset();
        applyDropdownVisibility();
    }

    /* ── 0. Native dropdown visibility ── */
    function applyDropdownVisibility() {
        var isDebug = window.owpDebugMode === true;

        if (isDebug) {
            // Debug mode: ensure the hide-style is removed (belt-and-suspenders)
            var hideStyle = document.getElementById('owp-hide-native-dropdown');
            if (hideStyle) hideStyle.remove();

            // Add a visible debug banner above the dropdown
            var forms = document.querySelectorAll(
                'form[name="update_order_status"], .js-update-status-card'
            );
            forms.forEach(function(el) {
                if (el.querySelector('.owp-debug-banner')) return; // already added
                var banner = document.createElement('div');
                banner.className = 'owp-debug-banner';
                banner.style.cssText = 'background:#fff3cd;border:1px solid #ffc107;color:#856404;'
                    + 'padding:6px 12px;margin-bottom:8px;border-radius:4px;font-size:12px;font-weight:600;';
                banner.innerHTML = '⚙ Debug mode — native dropdown visible (?workflow_debug=1). '
                    + 'Permissions remain active.';
                el.parentNode.insertBefore(banner, el);
            });
        } else {
            // Normal mode: JS fallback for browsers that don't support CSS :has()
            var selectors = [
                'form[name="update_order_status"]',
                '.js-update-status-card',
            ];
            selectors.forEach(function(sel) {
                document.querySelectorAll(sel).forEach(function(el) {
                    el.style.display = 'none';
                });
            });

            // Also walk up from the select to hide its containing card
            document.querySelectorAll(
                'select[name="update_order_status[new_order_status_id]"]'
            ).forEach(function(select) {
                var card = select.closest('.card');
                if (card) card.style.display = 'none';
            });
        }
    }

    /* ── 1. Chevron click → open modal ── */
    function bindChevronClicks() {
        bar.addEventListener('click', function (e) {
            var step = e.target.closest('.owp-chevron-next');
            if (!step) return;

            toId = parseInt(step.dataset.stageId, 10) || 0;
            var toName = step.dataset.stageName || '—';

            // Find current stage from data attribute on bar
            var currentStepEl = bar.querySelector('.owp-chevron-is-current');
            fromId = currentStepEl ? (parseInt(currentStepEl.dataset.stageId, 10) || 0) : 0;
            var fromName = bar.dataset.currentStageName || '—';

            // Populate modal
            fromNameEl.textContent = fromName;
            toNameEl.textContent   = toName;
            hideError();
            resetButton();

            // Show modal
            if (modalInst) {
                modalInst.show();
            } else {
                // Fallback: jQuery modal (PS 1.7 with BS4)
                try { $(modalEl).modal('show'); } catch (_) {}
            }
        });
    }

    /* ── 2. Confirm button → AJAX ── */
    function bindConfirmButton() {
        confirmBtn.addEventListener('click', function () {
            if (pending) return;          // double-click guard
            if (!orderId || !toId) return;

            var endpoint = getEndpoint();

            pending = true;
            setLoading(true);
            hideError();

            /* ── No endpoint configured ── */
            if (!endpoint) {
                setTimeout(function () {
                    showError('Endpoint not configured. Check module installation.');
                    setLoading(false);
                    pending = false;
                }, 300);
                return;
            }

            /* ── AJAX call ── */
            var xhr = new XMLHttpRequest();
            xhr.open('POST', endpoint, true);
            xhr.setRequestHeader('Content-Type', 'application/json');
            xhr.timeout = 15000;

            xhr.onload = function () {
                try {
                    var data = JSON.parse(xhr.responseText);
                    if (xhr.status === 200 && data.success) {
                        window.location.reload();      // success → reload
                        return;                        // pending stays true (page reloads)
                    }
                    showError(data.message || 'Unknown server error.');
                } catch (_) {
                    showError('Invalid server response (HTTP ' + xhr.status + ').');
                }
                setLoading(false);
                pending = false;
            };

            xhr.onerror = function () {
                showError('Network error. Check your connection.');
                setLoading(false);
                pending = false;
            };

            xhr.ontimeout = function () {
                showError('Request timed out. Please try again.');
                setLoading(false);
                pending = false;
            };

            xhr.send(JSON.stringify({
                id_order:       orderId,
                id_phase_from:  fromId,
                id_phase_to:    toId
            }));
        });
    }

    /* ── 3. Reset state when modal closes ── */
    function bindModalReset() {
        modalEl.addEventListener('hidden.bs.modal', function () {
            pending = false;
            setLoading(false);
            hideError();
        });
    }

    /* ── UI helpers ── */
    function setLoading(on) {
        confirmBtn.disabled = on;
        btnText.style.display    = on ? 'none' : '';
        btnSpinner.style.display = on ? 'inline-block' : 'none';
    }

    function resetButton() {
        confirmBtn.disabled = false;
        btnText.style.display    = '';
        btnSpinner.style.display = 'none';
    }

    function showError(msg) {
        errorMsg.textContent   = msg;
        errorBox.style.display = '';
    }

    function hideError() {
        errorBox.style.display = 'none';
        errorMsg.textContent   = '';
    }

    /* ── Boot ── */
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
