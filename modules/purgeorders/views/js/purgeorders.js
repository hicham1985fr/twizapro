/**
 * Purge Orders – back-office interactions
 * @author Ali Bouhtak
 */

(function ($) {
    'use strict';

    var cfg       = window.purgeorders_cfg || {};
    var ajaxUrl   = cfg.ajax_url || '';
    var token     = cfg.token    || '';

    /* ── State ─────────────────────────────────────────────────────────── */
    var pendingIds  = [];   // id_order(s) queued for deletion
    var isBulk      = false;

    /* ── DOM refs (resolved after document ready) ────────────────────── */
    var $modal, $modalBody, $confirmBtn;
    var $alert, $alertMsg;
    var $toolbar, $toolbarCount;
    var $selectAll;

    /* ════════════════════════════════════════════════════════════════════
     * Init
     * ════════════════════════════════════════════════════════════════════ */
    $(document).ready(function () {
        $modal        = $('#purge-confirm-modal');
        $modalBody    = $('#purge-modal-body');
        $confirmBtn   = $('#purge-confirm-btn');
        $alert        = $('#purge-alert');
        $alertMsg     = $('#purge-alert-msg');
        $toolbar      = $('#purge-bulk-toolbar');
        $toolbarCount = $('#purge-bulk-count');
        $selectAll    = $('#purge-select-all');

        bindEvents();
    });

    /* ════════════════════════════════════════════════════════════════════
     * Event bindings
     * ════════════════════════════════════════════════════════════════════ */
    function bindEvents() {

        /* Select-all checkbox */
        $selectAll.on('change', function () {
            $('.purge-row-check').prop('checked', this.checked);
            updateToolbar();
        });

        /* Individual row checkboxes */
        $(document).on('change', '.purge-row-check', function () {
            var total    = $('.purge-row-check').length;
            var checked  = $('.purge-row-check:checked').length;
            $selectAll.prop('checked', total === checked);
            $selectAll.prop('indeterminate', checked > 0 && checked < total);
            updateToolbar();
        });

        /* Single-order delete button */
        $(document).on('click', '.btn-purge-delete', function (e) {
            e.preventDefault();
            var $btn = $(this);
            isBulk      = false;
            pendingIds  = [$btn.data('id')];
            var ref     = $btn.data('ref');
            showModal(
                'Delete order <strong>' + escHtml(ref) + '</strong>?<br>' +
                'This cannot be undone. Stock will be automatically restored.'
            );
        });

        /* Bulk delete button */
        $('#purge-bulk-delete-btn').on('click', function () {
            var ids = getCheckedIds();
            if (!ids.length) { return; }
            isBulk     = true;
            pendingIds = ids;
            showModal(
                'Permanently delete <strong>' + ids.length + ' order(s)</strong>?<br>' +
                'This cannot be undone. Stock will be automatically restored for each order.'
            );
        });

        /* Modal confirm */
        $confirmBtn.on('click', function () {
            $modal.modal('hide');
            if (isBulk) {
                executeBulkDelete(pendingIds);
            } else {
                executeSingleDelete(pendingIds[0]);
            }
        });
    }

    /* ════════════════════════════════════════════════════════════════════
     * AJAX – single delete
     * ════════════════════════════════════════════════════════════════════ */
    function executeSingleDelete(id_order) {
        setLoading(true);
        $.post(ajaxUrl, {
            ajax:     1,
            action:   'deleteOrder',
            id_order: id_order,
            token:    token
        })
        .done(function (resp) {
            if (resp && resp.success) {
                removeRow(id_order);
                showAlert('success', 'Order #' + id_order + ' deleted successfully.');
            } else {
                showAlert('error', 'Could not delete order #' + id_order + '. Please try again.');
            }
        })
        .fail(function () {
            showAlert('error', 'A network error occurred. Please try again.');
        })
        .always(function () {
            setLoading(false);
        });
    }

    /* ════════════════════════════════════════════════════════════════════
     * AJAX – bulk delete
     * ════════════════════════════════════════════════════════════════════ */
    function executeBulkDelete(ids) {
        setLoading(true);

        var data = {
            ajax:   1,
            action: 'bulkDeleteOrders',
            token:  token
        };
        ids.forEach(function (id, i) {
            data['id_orders[' + i + ']'] = id;
        });

        $.post(ajaxUrl, data)
        .done(function (resp) {
            if (resp && resp.success) {
                ids.forEach(function (id) { removeRow(id); });
                var msg = resp.deleted + ' order(s) deleted successfully.';
                if (resp.failed > 0) {
                    msg += ' ' + resp.failed + ' could not be deleted.';
                }
                showAlert(resp.failed > 0 ? 'error' : 'success', msg);
            } else {
                showAlert('error', 'Bulk delete failed. Please try again.');
            }
        })
        .fail(function () {
            showAlert('error', 'A network error occurred. Please try again.');
        })
        .always(function () {
            setLoading(false);
            updateToolbar();
        });
    }

    /* ════════════════════════════════════════════════════════════════════
     * DOM helpers
     * ════════════════════════════════════════════════════════════════════ */
    function removeRow(id_order) {
        $('tr[data-order-id="' + id_order + '"]').fadeOut(300, function () {
            $(this).remove();
            updateToolbar();
            /* Show empty state if no rows left */
            if ($('.purge-table tbody tr').length === 0) {
                $('.purge-table tbody').html(
                    '<tr><td colspan="8" class="purge-empty">' +
                    '<i class="material-icons">inbox</i>' +
                    'No orders found.</td></tr>'
                );
            }
        });
    }

    function getCheckedIds() {
        return $('.purge-row-check:checked').map(function () {
            return $(this).val();
        }).get();
    }

    function updateToolbar() {
        var count = getCheckedIds().length;
        if (count > 0) {
            $toolbarCount.text(count + ' order(s) selected');
            $toolbar.addClass('visible');
        } else {
            $toolbar.removeClass('visible');
        }
    }

    function showModal(bodyHtml) {
        $modalBody.html(bodyHtml);
        $modal.modal('show');
    }

    function showAlert(type, msg) {
        $alert
            .removeClass('purge-alert-success purge-alert-error visible')
            .addClass('purge-alert-' + type + ' visible');
        $alertMsg.text(msg);
        $('html, body').animate({ scrollTop: $alert.offset().top - 20 }, 300);
        setTimeout(function () {
            $alert.removeClass('visible');
        }, 6000);
    }

    function setLoading(on) {
        $confirmBtn.prop('disabled', on);
        $('#purge-bulk-delete-btn').prop('disabled', on);
    }

    function escHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

})(jQuery);
