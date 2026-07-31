/**
 * deleteorders.js
 *
 * Handles two entry points:
 *   1. Order detail page  — Bootstrap modal → AJAX → redirect
 *   2. Orders list page   — Bulk action injection for BOTH:
 *        • PS 8.x Symfony grid  (button.js-bulk-action-submit-btn inside .js-bulk-actions-btn dropdown)
 *        • PS 1.7 classic grid  (<select name="bulk_action_select">)
 *
 * PS 8 exact selectors (verified from PS 8.2 source templates):
 *   Dropdown toggle button : .js-bulk-actions-btn
 *   Dropdown menu          : .js-bulk-actions-btn ~ .dropdown-menu  (or next sibling)
 *   Row checkboxes         : input.js-bulk-action-checkbox
 *   Select-all checkbox    : input.js-bulk-action-select-all  (excluded from ID collection)
 *
 * Author: Ali Bouhtak
 */

/* global deleteorders_config, $ */

$(document).ready(function () {
    'use strict';

    var cfg = (typeof deleteorders_config !== 'undefined') ? deleteorders_config : null;
    if (!cfg) { return; }

    /* ══════════════════════════════════════════════════════════════
     * 1. ORDER DETAIL PAGE — modal + AJAX delete
     * ══════════════════════════════════════════════════════════════ */

    var $confirmBtn = $('#do-confirm-delete-btn');

    if ($confirmBtn.length) {

        var originalLabel = $('#do-btn-label').text();

        $confirmBtn.on('click', function () {
            var id_order   = $confirmBtn.data('order-id');
            var ajax_url   = $confirmBtn.data('ajax-url');
            var orders_url = $confirmBtn.data('orders-url');
            var del_cust   = $('#do-delete-customer-chk').is(':checked') ? 1 : 0;

            $confirmBtn.prop('disabled', true);
            $('#do-btn-icon').removeClass('icon-trash').addClass('icon-spinner icon-spin');
            $('#do-btn-label').text(cfg.i18n.deleting);
            $('#do-error-msg').hide();

            $.ajax({
                url     : ajax_url,
                method  : 'POST',
                dataType: 'json',
                data    : {
                    action         : 'deleteOrder',
                    ajax           : 1,
                    id_order       : id_order,
                    delete_customer: del_cust,
                    token          : cfg.token
                },
                success: function (res) {
                    if (res && res.success) {
                        window.location.href = orders_url + '&do_deleted=1';
                    } else {
                        restoreConfirmBtn();
                    }
                },
                error: function () {
                    restoreConfirmBtn();
                }
            });
        });

        function restoreConfirmBtn() {
            $confirmBtn.prop('disabled', false);
            $('#do-btn-icon').removeClass('icon-spinner icon-spin').addClass('icon-trash');
            $('#do-btn-label').text(originalLabel);
            $('#do-error-msg').fadeIn(200);
        }
    }

    /* ══════════════════════════════════════════════════════════════
     * 2a. ORDERS LIST — PS 8.x Symfony grid
     *
     *  The toggle button carries class "js-bulk-actions-btn".
     *  Its next sibling is the ".dropdown-menu".
     *  We inject a <button class="dropdown-item"> into that menu.
     * ══════════════════════════════════════════════════════════════ */

    var $ps8Toggle = $('.js-bulk-actions-btn');

    if ($ps8Toggle.length && !$('#do-ps8-bulk-btn').length) {

        /* Inject our item into the dropdown menu */
        $ps8Toggle.next('.dropdown-menu').append(
            '<button type="button" ' +
                'class="dropdown-item" ' +
                'id="do-ps8-bulk-btn">' +
                '<i class="material-icons" ' +
                   'style="font-size:16px;vertical-align:middle;margin-right:4px;color:#c00;">delete_forever</i>' +
                cfg.i18n.bulk_action_label +
            '</button>'
        );

        $(document).on('click', '#do-ps8-bulk-btn', function (e) {
            e.preventDefault();
            e.stopPropagation();

            var ids = collectOrderIds();
            if (ids.length === 0) { alert(cfg.i18n.no_selection); return; }
            if (!confirm(cfg.i18n.bulk_confirm)) { return; }

            doBulkDelete(ids);
        });
    }

    /* ══════════════════════════════════════════════════════════════
     * 2b. ORDERS LIST — PS 1.7 classic grid
     *     (<select name="bulk_action_select">)
     * ══════════════════════════════════════════════════════════════ */

    var $bulkSelect = $('[name="bulk_action_select"]');

    if ($bulkSelect.length) {
        $bulkSelect.append(
            $('<option>', {
                value: 'delete_orders_permanently',
                text : cfg.i18n.bulk_action_label
            })
        );

        var ourActionChosen = false;

        $bulkSelect.on('change', function () {
            ourActionChosen = ($(this).val() === 'delete_orders_permanently');
        });

        $(document).on('submit', 'form', function (e) {
            if (!ourActionChosen) { return; }
            e.preventDefault();

            var ids = collectOrderIds();
            if (ids.length === 0) { alert(cfg.i18n.no_selection); return; }
            if (!confirm(cfg.i18n.bulk_confirm)) { return; }

            doBulkDelete(ids);
        });
    }

    /* ══════════════════════════════════════════════════════════════
     * Shared helpers
     * ══════════════════════════════════════════════════════════════ */

    /**
     * Collect checked order IDs.
     *
     * PS 8:  input.js-bulk-action-checkbox  (excludes .js-bulk-action-select-all)
     * PS 1.7: input[name*="orderBox"]
     *
     * Filters out non-positive / NaN values.
     */
    function collectOrderIds() {
        var ids = [];
        $(
            'input[type="checkbox"].js-bulk-action-checkbox:checked, ' +
            'input[type="checkbox"][name*="orderBox"]:checked'
        ).each(function () {
            var v = parseInt($(this).val(), 10);
            if (v > 0) { ids.push(v); }
        });
        return ids;
    }

    /** POST id_orders[] to AdminDeleteOrdersController and reload on success. */
    function doBulkDelete(ids) {
        $.ajax({
            url     : cfg.ajax_url,
            method  : 'POST',
            dataType: 'json',
            data    : {
                action   : 'bulkDeleteOrders',
                ajax     : 1,
                id_orders: ids,
                token    : cfg.token
            },
            success: function (res) {
                if (res && res.success !== false) {
                    var msg = res.deleted + ' ' + cfg.i18n.bulk_success;
                    if (res.failed > 0) {
                        msg += '  —  ' + res.failed + ' ' + cfg.i18n.bulk_failed;
                    }
                    showBanner(msg, res.failed > 0 ? 'warning' : 'success');
                    setTimeout(function () { location.reload(); }, 2200);
                } else {
                    alert(cfg.i18n.error_generic);
                }
            },
            error: function () {
                alert(cfg.i18n.error_generic);
            }
        });
    }

    /**
     * Inject a dismissible Bootstrap alert above the orders table.
     * Tries PS 8 (#main-div) and PS 1.7 (.content-div, #content) wrappers.
     */
    function showBanner(message, type) {
        var $banner = $(
            '<div class="alert alert-' + type + ' alert-dismissible do-list-banner" role="alert">' +
            '<button type="button" class="close" data-dismiss="alert" aria-label="Close">' +
            '<span aria-hidden="true">&times;</span></button>' +
            message +
            '</div>'
        );
        var $target = $('#main-div, .content-div, #content').first();
        ($target.length ? $target : $('body')).prepend($banner.hide().fadeIn(300));
    }

    /* ══════════════════════════════════════════════════════════════
     * 3. Show success banner after single-order delete redirect
     * ══════════════════════════════════════════════════════════════ */

    if (window.location.href.indexOf('do_deleted=1') !== -1) {
        setTimeout(function () {
            showBanner('1 ' + cfg.i18n.bulk_success, 'success');
        }, 400);
    }

});
