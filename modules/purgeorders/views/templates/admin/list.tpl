{*
 * Purge Orders – Back-office configuration page
 * @author Ali Bouhtak
 *}

<div class="container-fluid">

    {* ── Page header ──────────────────────────────────────────────────── *}
    <div class="purge-header">
        <span class="purge-icon material-icons">delete_forever</span>
        <h2>{l s='Purge Orders' mod='purgeorders'}</h2>
    </div>

    {* ── Alert banner ─────────────────────────────────────────────────── *}
    <div id="purge-alert" class="purge-alert" role="alert">
        <i class="material-icons" style="font-size:1.1rem;">info</i>
        <span id="purge-alert-msg"></span>
    </div>

    {* ── Filters ──────────────────────────────────────────────────────── *}
    <div class="purge-filters">
        <form method="get" action="{$page_url|escape:'html':'UTF-8'}" id="purge-filter-form">
            <div class="form-row row">
                <div class="col-md-2 col-sm-6">
                    <label for="pf-date-from">{l s='Date from' mod='purgeorders'}</label>
                    <input type="date" id="pf-date-from" name="date_from"
                           class="form-control form-control-sm"
                           value="{$filter_date_from|escape:'html':'UTF-8'}">
                </div>
                <div class="col-md-2 col-sm-6">
                    <label for="pf-date-to">{l s='Date to' mod='purgeorders'}</label>
                    <input type="date" id="pf-date-to" name="date_to"
                           class="form-control form-control-sm"
                           value="{$filter_date_to|escape:'html':'UTF-8'}">
                </div>
                <div class="col-md-2 col-sm-6">
                    <label for="pf-state">{l s='Status' mod='purgeorders'}</label>
                    <select id="pf-state" name="id_order_state" class="form-control form-control-sm">
                        <option value="0">{l s='— All statuses —' mod='purgeorders'}</option>
                        {foreach $order_states as $state}
                            <option value="{$state.id_order_state|intval}"
                                {if $filter_state == $state.id_order_state}selected="selected"{/if}>
                                {$state.name|escape:'html':'UTF-8'}
                            </option>
                        {/foreach}
                    </select>
                </div>
                <div class="col-md-3 col-sm-6">
                    <label for="pf-q">{l s='Search (ref. or customer)' mod='purgeorders'}</label>
                    <input type="text" id="pf-q" name="q"
                           class="form-control form-control-sm"
                           placeholder="{l s='Reference or customer name' mod='purgeorders'}"
                           value="{$filter_q|escape:'html':'UTF-8'}">
                </div>
                <div class="col-md-3 col-sm-12 d-flex align-items-end" style="gap:6px;">
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="material-icons" style="font-size:1rem;vertical-align:middle;">search</i>
                        {l s='Filter' mod='purgeorders'}
                    </button>
                    <a href="{$page_url|escape:'html':'UTF-8'}" class="btn btn-outline-secondary btn-sm">
                        {l s='Reset' mod='purgeorders'}
                    </a>
                </div>
            </div>
            {* Preserve page param only when not resetting *}
            <input type="hidden" name="controller" value="AdminPurgeOrders">
        </form>
    </div>

    {* ── Bulk toolbar ─────────────────────────────────────────────────── *}
    <div id="purge-bulk-toolbar">
        <span id="purge-bulk-count"></span>
        <button id="purge-bulk-delete-btn" class="btn btn-danger btn-sm">
            <i class="material-icons" style="font-size:1rem;vertical-align:middle;">delete_forever</i>
            {l s='Delete selected' mod='purgeorders'}
        </button>
    </div>

    {* ── Results summary ──────────────────────────────────────────────── *}
    <div style="margin-bottom:8px;font-size:0.85rem;color:#666;">
        {if $total_orders == 0}
            {l s='No orders found.' mod='purgeorders'}
        {elseif $total_orders == 1}
            {l s='1 order found.' mod='purgeorders'}
        {else}
            {$total_orders|intval} {l s='orders found.' mod='purgeorders'}
        {/if}
    </div>

    {* ── Orders table ─────────────────────────────────────────────────── *}
    <div class="purge-table-wrap">
        <div class="table-responsive">
            <table class="purge-table table table-hover">
                <thead>
                    <tr>
                        <th style="width:36px;">
                            <input type="checkbox" id="purge-select-all" title="{l s='Select all' mod='purgeorders'}">
                        </th>
                        <th>{l s='ID' mod='purgeorders'}</th>
                        <th>{l s='Reference' mod='purgeorders'}</th>
                        <th>{l s='Date' mod='purgeorders'}</th>
                        <th>{l s='Customer' mod='purgeorders'}</th>
                        <th>{l s='Total (tax incl.)' mod='purgeorders'}</th>
                        <th>{l s='Status' mod='purgeorders'}</th>
                        <th style="width:90px;">{l s='Action' mod='purgeorders'}</th>
                    </tr>
                </thead>
                <tbody>
                    {if $orders|@count > 0}
                        {foreach $orders as $order}
                            <tr data-order-id="{$order.id_order|intval}">
                                <td>
                                    <input type="checkbox"
                                           class="purge-row-check"
                                           value="{$order.id_order|intval}">
                                </td>
                                <td>#{$order.id_order|intval}</td>
                                <td><strong>{$order.reference|escape:'html':'UTF-8'}</strong></td>
                                <td>{$order.date_add|escape:'html':'UTF-8'}</td>
                                <td>{$order.customer_name|escape:'html':'UTF-8'}</td>
                                <td>
                                    {$order.total_paid_tax_incl|string_format:'%.2f'}
                                    {$currency_sign|default:''}
                                </td>
                                <td>
                                    <span class="status-badge"
                                          style="background:{$order.state_color|default:'#888'|escape:'html':'UTF-8'};">
                                        {$order.state_name|escape:'html':'UTF-8'}
                                    </span>
                                </td>
                                <td>
                                    <button class="btn-purge-delete"
                                            data-id="{$order.id_order|intval}"
                                            data-ref="{$order.reference|escape:'html':'UTF-8'}">
                                        <i class="material-icons" style="font-size:0.95rem;vertical-align:middle;">delete</i>
                                        {l s='Delete' mod='purgeorders'}
                                    </button>
                                </td>
                            </tr>
                        {/foreach}
                    {else}
                        <tr>
                            <td colspan="8" class="purge-empty">
                                <i class="material-icons">inbox</i>
                                {l s='No orders found.' mod='purgeorders'}
                            </td>
                        </tr>
                    {/if}
                </tbody>
            </table>
        </div>

        {* ── Pagination ──────────────────────────────────────────────── *}
        {if $total_pages > 1}
            {assign var='base_url' value=$page_url}
            {if $filter_date_from neq ''}
                {assign var='base_url' value="{$base_url}&date_from={$filter_date_from|urlencode}"}
            {/if}
            {if $filter_date_to neq ''}
                {assign var='base_url' value="{$base_url}&date_to={$filter_date_to|urlencode}"}
            {/if}
            {if $filter_state > 0}
                {assign var='base_url' value="{$base_url}&id_order_state={$filter_state|intval}"}
            {/if}
            {if $filter_q neq ''}
                {assign var='base_url' value="{$base_url}&q={$filter_q|urlencode}"}
            {/if}

            <nav class="purge-pagination" aria-label="{l s='Pagination' mod='purgeorders'}">
                {if $current_page > 1}
                    <a href="{$base_url}&page={$current_page-1}">&laquo;</a>
                {else}
                    <span class="disabled">&laquo;</span>
                {/if}

                {section name='pn' start=1 loop=$total_pages+1 step=1}
                    {assign var='pn' value=$smarty.section.pn.index}
                    {if $pn >= $current_page-3 && $pn <= $current_page+3}
                        {if $pn == $current_page}
                            <span class="current">{$pn}</span>
                        {else}
                            <a href="{$base_url}&page={$pn}">{$pn}</a>
                        {/if}
                    {/if}
                {/section}

                {if $current_page < $total_pages}
                    <a href="{$base_url}&page={$current_page+1}">&raquo;</a>
                {else}
                    <span class="disabled">&raquo;</span>
                {/if}
            </nav>
        {/if}

    </div>{* /.purge-table-wrap *}

</div>{* /.container-fluid *}

{* ── Confirmation modal ─────────────────────────────────────────────── *}
<div class="modal fade" id="purge-confirm-modal" tabindex="-1" role="dialog"
     aria-labelledby="purge-modal-label" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="purge-modal-label">
                    <i class="material-icons" style="vertical-align:middle;margin-right:6px;">warning</i>
                    {l s='Permanent Deletion' mod='purgeorders'}
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body" id="purge-modal-body">
                {* Filled dynamically by JS *}
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                    {l s='Cancel' mod='purgeorders'}
                </button>
                <button type="button" class="btn btn-danger" id="purge-confirm-btn">
                    <i class="material-icons" style="font-size:1rem;vertical-align:middle;">delete_forever</i>
                    {l s='Delete Permanently' mod='purgeorders'}
                </button>
            </div>
        </div>
    </div>
</div>
