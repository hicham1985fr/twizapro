{**
 * Delete Order – panel + Bootstrap modal (PS 1.7 back-office, Bootstrap 3)
 * Author: Ali Bouhtak
 *}

<div class="panel panel-default do-panel" id="deleteorders-panel">
    <div class="panel-heading">
        <i class="icon-trash"></i>&nbsp;{$do_l_danger_zone|escape:'html':'UTF-8'}
    </div>
    <div class="panel-body">

        {* ── Warnings ── *}
        {if $do_has_invoice}
        <div class="alert alert-warning do-alert-inline">
            <i class="icon-warning-sign"></i>&nbsp;{$do_l_invoice_warning|escape:'html':'UTF-8'}
        </div>
        {/if}

        {if $do_is_sensitive}
        <div class="alert alert-warning do-alert-inline">
            <i class="icon-warning-sign"></i>&nbsp;{$do_l_sensitive_warning|escape:'html':'UTF-8'}
        </div>
        {/if}

        {* ── Trigger button ── *}
        <button type="button"
                class="btn btn-danger"
                id="do-open-modal-btn"
                data-toggle="modal"
                data-target="#do-modal-delete-order">
            <i class="icon-trash"></i>&nbsp;{$do_l_delete_order|escape:'html':'UTF-8'}
        </button>

    </div>{* /.panel-body *}
</div>{* /.panel *}


{* ══════════════════════════ Bootstrap 3 Modal ══════════════════════════ *}
<div class="modal fade"
     id="do-modal-delete-order"
     tabindex="-1"
     role="dialog"
     aria-labelledby="do-modal-title"
     aria-hidden="true">

    <div class="modal-dialog" role="document">
        <div class="modal-content">

            {* Header *}
            <div class="modal-header do-modal-header-danger">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
                <h4 class="modal-title" id="do-modal-title">
                    <i class="icon-trash"></i>&nbsp;
                    {$do_l_modal_title|escape:'html':'UTF-8'}
                    &nbsp;<strong>#{$do_order_reference|escape:'html':'UTF-8'}</strong>
                </h4>
            </div>

            {* Body *}
            <div class="modal-body">
                <p>{$do_l_modal_body|escape:'html':'UTF-8'}</p>
                <ul class="do-delete-list">
                    <li><i class="icon-remove text-danger"></i>&nbsp;{$do_l_item_records|escape:'html':'UTF-8'}</li>
                    <li><i class="icon-remove text-danger"></i>&nbsp;{$do_l_item_cart|escape:'html':'UTF-8'}</li>
                    <li><i class="icon-ok text-success"></i>&nbsp;{$do_l_item_stock|escape:'html':'UTF-8'}</li>
                </ul>

                {* ── Customer deletion checkbox ── *}
                <div class="do-customer-row">
                    <div class="checkbox">
                        <label class="{if $do_customer_has_other_orders}text-muted{/if}">
                            <input type="checkbox"
                                   id="do-delete-customer-chk"
                                   {if $do_customer_has_other_orders}disabled="disabled"{/if}>
                            {$do_l_delete_customer|escape:'html':'UTF-8'}
                            {if $do_customer_name}
                                &nbsp;<span class="do-customer-info">
                                    ({$do_customer_name|escape:'html':'UTF-8'}
                                    &mdash;
                                    {$do_customer_email|escape:'html':'UTF-8'})
                                </span>
                            {/if}
                        </label>
                    </div>
                    {if $do_customer_has_other_orders}
                    <p class="help-block do-help-block">
                        <small><i class="icon-info-sign"></i>&nbsp;{$do_l_customer_has_orders|escape:'html':'UTF-8'}</small>
                    </p>
                    {/if}
                </div>

                {* ── Error message (hidden until failure) ── *}
                <div class="alert alert-danger do-error-msg" id="do-error-msg" style="display:none;">
                    <i class="icon-warning-sign"></i>&nbsp;{$do_l_error_generic|escape:'html':'UTF-8'}
                </div>
            </div>{* /.modal-body *}

            {* Footer *}
            <div class="modal-footer">
                <button type="button"
                        class="btn btn-default"
                        data-dismiss="modal">
                    {$do_l_cancel|escape:'html':'UTF-8'}
                </button>

                <button type="button"
                        class="btn btn-danger"
                        id="do-confirm-delete-btn"
                        data-order-id="{$do_id_order|intval}"
                        data-ajax-url="{$do_ajax_url|escape:'html':'UTF-8'}"
                        data-orders-url="{$do_orders_list_url|escape:'html':'UTF-8'}">
                    <i class="icon-trash" id="do-btn-icon"></i>
                    <span id="do-btn-label">{$do_l_confirm_delete|escape:'html':'UTF-8'}</span>
                </button>
            </div>{* /.modal-footer *}

        </div>{* /.modal-content *}
    </div>{* /.modal-dialog *}
</div>{* /#do-modal-delete-order *}
