{*
 * TWIZA Solidarity — cooperative product offers.
 *
 * An offer is a SUPPLY ARRANGEMENT, not stock and not a customer-facing price.
 * There is no delete control: removal is archiving.
 *
 * @license Proprietary
 *}

<div class="panel">
  <div class="panel-heading">
    <i class="icon-tags"></i> {l s='Cooperative offers' d='Modules.Twizasolidarity.Admin'}
    <span class="badge">{$ts_count|intval}</span>
  </div>

  <p class="help-block">
    {l s='An offer records that a cooperative can supply a catalogue product on given acquisition, preparation and eligibility terms. It holds no stock quantity and no customer-facing price.' d='Modules.Twizasolidarity.Admin'}
  </p>

  <form method="get" action="{$ts_link|escape:'html':'UTF-8'}" class="form-inline ts-filters">
    <input type="hidden" name="controller" value="AdminTsCooperativeOffers" />
    <input type="hidden" name="token" value="{$smarty.get.token|escape:'html':'UTF-8'}" />

    <input type="text" class="form-control" name="ts_search" placeholder="{l s='Code, cooperative or product' d='Modules.Twizasolidarity.Admin'}"
           value="{$ts_filters.search|escape:'html':'UTF-8'}" />

    <select class="form-control" name="ts_cooperative">
      <option value="">{l s='Any cooperative' d='Modules.Twizasolidarity.Admin'}</option>
      {foreach from=$ts_cooperatives item=c}
        <option value="{$c.id_ts_cooperative|intval}"{if $ts_filters.cooperative == $c.id_ts_cooperative} selected="selected"{/if}>{$c.legal_name|escape:'html':'UTF-8'}</option>
      {/foreach}
    </select>

    <select class="form-control" name="ts_supply_mode">
      <option value="">{l s='Any supply mode' d='Modules.Twizasolidarity.Admin'}</option>
      {foreach from=$ts_supply_modes item=m}
        <option value="{$m.value|escape:'html':'UTF-8'}"{if $ts_filters.supply_mode == $m.value} selected="selected"{/if}>{$m.label|escape:'html':'UTF-8'}</option>
      {/foreach}
    </select>

    <select class="form-control" name="ts_status">
      <option value="">{l s='Any status' d='Modules.Twizasolidarity.Admin'}</option>
      {foreach from=$ts_statuses item=s}
        <option value="{$s.value|escape:'html':'UTF-8'}"{if $ts_filters.status == $s.value} selected="selected"{/if}>{$s.label|escape:'html':'UTF-8'}</option>
      {/foreach}
    </select>

    <select class="form-control" name="ts_eligibility">
      <option value="">{l s='Any eligibility' d='Modules.Twizasolidarity.Admin'}</option>
      {foreach from=$ts_eligibilities item=e}
        <option value="{$e.value|escape:'html':'UTF-8'}"{if $ts_filters.eligibility == $e.value} selected="selected"{/if}>{$e.label|escape:'html':'UTF-8'}</option>
      {/foreach}
    </select>

    <select class="form-control" name="ts_active">
      <option value="">{l s='Active and inactive' d='Modules.Twizasolidarity.Admin'}</option>
      <option value="1"{if $ts_filters.active === '1'} selected="selected"{/if}>{l s='Active only' d='Modules.Twizasolidarity.Admin'}</option>
      <option value="0"{if $ts_filters.active === '0'} selected="selected"{/if}>{l s='Inactive only' d='Modules.Twizasolidarity.Admin'}</option>
    </select>

    <label class="ts-checkbox">
      <input type="checkbox" name="ts_missing_product" value="1"{if $ts_filters.missing_product} checked="checked"{/if} />
      {l s='Missing product only' d='Modules.Twizasolidarity.Admin'}
    </label>

    <label class="ts-checkbox">
      <input type="checkbox" name="ts_invalid_combination" value="1"{if $ts_filters.invalid_combination} checked="checked"{/if} />
      {l s='Invalid combination only' d='Modules.Twizasolidarity.Admin'}
    </label>

    <button type="submit" class="btn btn-default">
      <i class="icon-search"></i> {l s='Filter' d='Modules.Twizasolidarity.Admin'}
    </button>
  </form>

  <table class="table ts-table">
    <thead>
      <tr>
        <th>{l s='Code' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Cooperative' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Product' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Combination' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Purchase price' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Supply mode' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Preparation' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Capacity' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Eligibility' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Active' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Updated' d='Modules.Twizasolidarity.Admin'}</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      {if $ts_count == 0}
        <tr><td colspan="13">{l s='No offer matches these filters.' d='Modules.Twizasolidarity.Admin'}</td></tr>
      {/if}

      {foreach from=$ts_offers item=o}
        <tr>
          <td><code>{$o.code|escape:'html':'UTF-8'}</code></td>
          <td>
            {if $o.cooperative_name}{$o.cooperative_name|escape:'html':'UTF-8'}
            {else}<span class="ts-badge ts-error">{l s='missing' d='Modules.Twizasolidarity.Admin'}</span>{/if}
          </td>
          <td>
            {if $o.product_found}
              #{$o.id_product|intval} {$o.product_name|escape:'html':'UTF-8'}
              {if !$o.product_active}<span class="ts-badge ts-info">{l s='inactive product' d='Modules.Twizasolidarity.Admin'}</span>{/if}
            {else}
              <span class="ts-badge ts-error">{l s='product missing' d='Modules.Twizasolidarity.Admin'}</span> #{$o.id_product|intval}
            {/if}
          </td>
          <td>
            {if $o.id_product_attribute == $ts_no_combination}
              <span class="ts-badge ts-info">{l s='Whole product' d='Modules.Twizasolidarity.Admin'}</span>
            {elseif $o.combination_owner == $o.id_product}
              #{$o.id_product_attribute|intval}
            {else}
              <span class="ts-badge ts-error">{l s='invalid combination' d='Modules.Twizasolidarity.Admin'}</span>
            {/if}
          </td>
          <td>{$o.purchase_price|escape:'html':'UTF-8'} {$o.currency_iso|escape:'html':'UTF-8'}</td>
          <td>{$o.default_supply_mode|escape:'html':'UTF-8'}</td>
          <td>{$o.preparation_days_min|intval}–{$o.preparation_days_max|intval} {l s='days' d='Modules.Twizasolidarity.Admin'}</td>
          <td>
            {if $o.production_capacity_quantity}
              {$o.production_capacity_quantity|intval} / {$o.production_capacity_period|escape:'html':'UTF-8'}
            {else}—{/if}
          </td>
          <td>{$o.status|escape:'html':'UTF-8'}</td>
          <td>{$o.eligibility_status|escape:'html':'UTF-8'}</td>
          <td>
            {if $o.active}<span class="ts-badge ts-ok">{l s='Yes' d='Modules.Twizasolidarity.Admin'}</span>
            {else}<span class="ts-badge ts-info">{l s='No' d='Modules.Twizasolidarity.Admin'}</span>{/if}
          </td>
          <td>{$o.updated_at|escape:'html':'UTF-8'}</td>
          <td>
            <a class="btn btn-default btn-xs" href="{$ts_link|escape:'html':'UTF-8'}&amp;edit={$o.id_ts_cooperative_product_offer|intval}">
              <i class="icon-edit"></i> {l s='Edit' d='Modules.Twizasolidarity.Admin'}
            </a>
          </td>
        </tr>
      {/foreach}
    </tbody>
  </table>

  <p class="help-block">
    {l s='There is no delete action for an offer. Archiving keeps the record and its price history, which stock batches and settlements will depend on.' d='Modules.Twizasolidarity.Admin'}
  </p>
</div>

{* ═══════════════════════ Create / edit ═══════════════════════ *}

<div class="panel">
  <div class="panel-heading">
    <i class="icon-pencil"></i>
    {if $ts_edit}{l s='Edit offer' d='Modules.Twizasolidarity.Admin'}{else}{l s='New offer' d='Modules.Twizasolidarity.Admin'}{/if}
  </div>

  {if $ts_edit && $ts_edit_warnings}
    <div class="alert alert-warning">
      <strong>{l s='Catalogue data quality' d='Modules.Twizasolidarity.Admin'}</strong>
      <ul>
        {foreach from=$ts_edit_warnings item=w}
          <li>
            {if $w.key == 'product_missing'}{l s='The product no longer exists in the catalogue. This offer can never be activated.' d='Modules.Twizasolidarity.Admin'}
            {elseif $w.key == 'combination_missing'}{l s='The combination no longer exists. This offer can never be activated.' d='Modules.Twizasolidarity.Admin'}
            {elseif $w.key == 'combination_foreign'}{l s='The combination belongs to a different product. This offer can never be activated.' d='Modules.Twizasolidarity.Admin'}
            {elseif $w.key == 'product_inactive'}{l s='The product is disabled in the catalogue. This does not prevent the offer from being activated.' d='Modules.Twizasolidarity.Admin'}
            {elseif $w.key == 'product_without_reference'}{l s='The product has no reference. This does not prevent activation.' d='Modules.Twizasolidarity.Admin'}
            {elseif $w.key == 'combination_without_reference'}{l s='The combination has no reference. This does not prevent activation.' d='Modules.Twizasolidarity.Admin'}
            {elseif $w.key == 'product_without_default_name'}{l s='The product has no name in the default language. This does not prevent activation.' d='Modules.Twizasolidarity.Admin'}
            {elseif $w.key == 'product_tax_group_warning'}{l s='The product uses a tax rules group flagged as a data-quality risk. This is a business decision and does not prevent activation.' d='Modules.Twizasolidarity.Admin'}
            {else}{$w.key|escape:'html':'UTF-8'}{/if}
            {if $w.blocking}<span class="ts-badge ts-error">{l s='blocks activation' d='Modules.Twizasolidarity.Admin'}</span>{/if}
          </li>
        {/foreach}
      </ul>
    </div>
  {/if}

  {if $ts_edit && $ts_edit_blockers}
    <div class="alert alert-info">
      <strong>{l s='This offer cannot be activated yet' d='Modules.Twizasolidarity.Admin'}</strong>
      <ul>
        {foreach from=$ts_edit_blockers item=b}<li>{$b|escape:'html':'UTF-8'}</li>{/foreach}
      </ul>
    </div>
  {/if}

  <form method="post" action="{$ts_link|escape:'html':'UTF-8'}" class="ts-form">
    <input type="hidden" name="id_ts_cooperative_product_offer" value="{if $ts_edit}{$ts_edit.id_ts_cooperative_product_offer|intval}{else}0{/if}" />

    <div class="row">
      <div class="col-lg-3">
        <label>{l s='Code' d='Modules.Twizasolidarity.Admin'} <sup class="ts-required">*</sup></label>
        <input type="text" class="form-control" name="code" required
               value="{if $ts_edit}{$ts_edit.code|escape:'html':'UTF-8'}{/if}" />
      </div>
      <div class="col-lg-3">
        <label>{l s='Cooperative' d='Modules.Twizasolidarity.Admin'} <sup class="ts-required">*</sup></label>
        <select class="form-control" name="id_ts_cooperative" required>
          <option value="">—</option>
          {foreach from=$ts_cooperatives item=c}
            <option value="{$c.id_ts_cooperative|intval}"{if $ts_edit && $ts_edit.id_ts_cooperative == $c.id_ts_cooperative} selected="selected"{/if}>
              {$c.legal_name|escape:'html':'UTF-8'} ({$c.code|escape:'html':'UTF-8'})
            </option>
          {/foreach}
        </select>
        <p class="help-block">{l s='Only an approved, verified and active cooperative may own an active offer.' d='Modules.Twizasolidarity.Admin'}</p>
      </div>
      <div class="col-lg-3">
        <label>{l s='Product' d='Modules.Twizasolidarity.Admin'} <sup class="ts-required">*</sup></label>
        <select class="form-control" name="id_product" required>
          <option value="">—</option>
          {foreach from=$ts_products item=p}
            <option value="{$p.id_product|intval}"{if $ts_edit && $ts_edit.id_product == $p.id_product} selected="selected"{/if}>
              #{$p.id_product|intval} {$p.name|escape:'html':'UTF-8'}{if !$p.active} ({l s='disabled' d='Modules.Twizasolidarity.Admin'}){/if}
            </option>
          {/foreach}
        </select>
        {if $ts_products_truncated}
          <p class="help-block">
            {l s='Showing the first products only. A searchable selector is required before the catalogue grows.' d='Modules.Twizasolidarity.Admin'}
            ({$ts_products|@count} / {$ts_products_total|intval})
          </p>
        {/if}
      </div>
      <div class="col-lg-3">
        <label>{l s='Combination' d='Modules.Twizasolidarity.Admin'}</label>
        <select class="form-control" name="id_product_attribute">
          <option value="{$ts_no_combination|intval}">{l s='Whole product' d='Modules.Twizasolidarity.Admin'}</option>
          {foreach from=$ts_edit_combinations item=k}
            <option value="{$k.id_product_attribute|intval}"{if $ts_edit && $ts_edit.id_product_attribute == $k.id_product_attribute} selected="selected"{/if}>
              #{$k.id_product_attribute|intval} {$k.label|escape:'html':'UTF-8'}
            </option>
          {/foreach}
        </select>
        <p class="help-block">{l s='A combination offer is the more specific one for that combination. Save the offer first to load the combination list.' d='Modules.Twizasolidarity.Admin'}</p>
      </div>
    </div>

    <h4>{l s='Acquisition' d='Modules.Twizasolidarity.Admin'}</h4>
    <div class="row">
      <div class="col-lg-3">
        <label>{l s='Purchase price' d='Modules.Twizasolidarity.Admin'} <sup class="ts-required">*</sup></label>
        <div class="input-group">
          <input type="text" class="form-control" name="purchase_price" required
                 value="{if $ts_edit}{$ts_edit.purchase_price|escape:'html':'UTF-8'}{else}0.000000{/if}" />
          <span class="input-group-addon">{$ts_currency|escape:'html':'UTF-8'}</span>
        </div>
        <p class="help-block">{l s='What TWIZA pays the cooperative. Never shown to a customer.' d='Modules.Twizasolidarity.Admin'}</p>
      </div>
      <div class="col-lg-3">
        <label>{l s='Reason for a price change' d='Modules.Twizasolidarity.Admin'}</label>
        <input type="text" class="form-control" name="price_change_reason" value="" />
        <p class="help-block">{l s='Recorded in the price history. Every price change is journalled whether or not a reason is given.' d='Modules.Twizasolidarity.Admin'}</p>
      </div>
      <div class="col-lg-3">
        <label>{l s='Supply mode' d='Modules.Twizasolidarity.Admin'}</label>
        <select class="form-control" name="default_supply_mode">
          {foreach from=$ts_supply_modes item=m}
            <option value="{$m.value|escape:'html':'UTF-8'}"{if $ts_edit && $ts_edit.default_supply_mode == $m.value} selected="selected"{/if}>{$m.label|escape:'html':'UTF-8'}</option>
          {/foreach}
        </select>
        <p class="help-block">{l s='The proposed arrangement. It creates no stock, and a stock batch will freeze its own copy.' d='Modules.Twizasolidarity.Admin'}</p>
      </div>
    </div>

    <h4>{l s='Order limits' d='Modules.Twizasolidarity.Admin'}</h4>
    <p class="help-block">
      {l s='How much may be asked of this offer at once. This is not stock and not availability.' d='Modules.Twizasolidarity.Admin'}
    </p>
    <div class="row">
      <div class="col-lg-3">
        <label>{l s='Minimum quantity' d='Modules.Twizasolidarity.Admin'} <sup class="ts-required">*</sup></label>
        <input type="number" min="1" class="form-control" name="minimum_quantity"
               value="{if $ts_edit}{$ts_edit.minimum_quantity|intval}{else}1{/if}" />
      </div>
      <div class="col-lg-3">
        <label>{l s='Maximum quantity' d='Modules.Twizasolidarity.Admin'}</label>
        <input type="number" min="1" class="form-control" name="maximum_quantity"
               value="{if $ts_edit && $ts_edit.maximum_quantity}{$ts_edit.maximum_quantity|intval}{/if}" />
      </div>
    </div>

    <h4>{l s='Preparation delay' d='Modules.Twizasolidarity.Admin'}</h4>
    <p class="help-block">
      {l s='How long the cooperative needs to prepare goods, in calendar days. This is not a delivery promise: it excludes transport and handling, and no customer-facing date is calculated from it.' d='Modules.Twizasolidarity.Admin'}
    </p>
    <div class="row">
      <div class="col-lg-3">
        <label>{l s='Minimum days' d='Modules.Twizasolidarity.Admin'}</label>
        <input type="number" min="0" class="form-control" name="preparation_days_min"
               value="{if $ts_edit}{$ts_edit.preparation_days_min|intval}{else}0{/if}" />
      </div>
      <div class="col-lg-3">
        <label>{l s='Maximum days' d='Modules.Twizasolidarity.Admin'}</label>
        <input type="number" min="0" class="form-control" name="preparation_days_max"
               value="{if $ts_edit}{$ts_edit.preparation_days_max|intval}{else}0{/if}" />
        <p class="help-block">{l s='A made-to-order offer needs at least one day.' d='Modules.Twizasolidarity.Admin'}</p>
      </div>
    </div>

    <h4>{l s='Production capacity' d='Modules.Twizasolidarity.Admin'}</h4>
    <p class="help-block">
      {l s='Planning information only. It is never decremented, never reserved, and never used to decide whether something can be sold.' d='Modules.Twizasolidarity.Admin'}
    </p>
    <div class="row">
      <div class="col-lg-3">
        <label>{l s='Capacity quantity' d='Modules.Twizasolidarity.Admin'}</label>
        <input type="number" min="1" class="form-control" name="production_capacity_quantity"
               value="{if $ts_edit && $ts_edit.production_capacity_quantity}{$ts_edit.production_capacity_quantity|intval}{/if}" />
      </div>
      <div class="col-lg-3">
        <label>{l s='Capacity period' d='Modules.Twizasolidarity.Admin'}</label>
        <select class="form-control" name="production_capacity_period">
          <option value="">—</option>
          {foreach from=$ts_capacity_periods item=cp}
            <option value="{$cp.value|escape:'html':'UTF-8'}"{if $ts_edit && $ts_edit.production_capacity_period == $cp.value} selected="selected"{/if}>{$cp.label|escape:'html':'UTF-8'}</option>
          {/foreach}
        </select>
      </div>
    </div>

    <h4>{l s='Status' d='Modules.Twizasolidarity.Admin'}</h4>
    <div class="row">
      <div class="col-lg-3">
        <label>{l s='Offer status' d='Modules.Twizasolidarity.Admin'}</label>
        <select class="form-control" name="status">
          {foreach from=$ts_statuses item=s}
            <option value="{$s.value|escape:'html':'UTF-8'}"{if $ts_edit && $ts_edit.status == $s.value} selected="selected"{/if}>{$s.label|escape:'html':'UTF-8'}</option>
          {/foreach}
        </select>
      </div>
      <div class="col-lg-3">
        <label>{l s='Eligibility' d='Modules.Twizasolidarity.Admin'}</label>
        <select class="form-control" name="eligibility_status">
          {foreach from=$ts_eligibilities item=e}
            <option value="{$e.value|escape:'html':'UTF-8'}"{if $ts_edit && $ts_edit.eligibility_status == $e.value} selected="selected"{/if}>{$e.label|escape:'html':'UTF-8'}</option>
          {/foreach}
        </select>
      </div>
      <div class="col-lg-3">
        <label class="ts-checkbox">
          <input type="checkbox" name="active" value="1"{if $ts_edit && $ts_edit.active} checked="checked"{/if} />
          {l s='Active' d='Modules.Twizasolidarity.Admin'}
        </label>
        <p class="help-block">{l s='An active offer must be approved, eligible, priced, and owned by an approved, verified and active cooperative.' d='Modules.Twizasolidarity.Admin'}</p>
      </div>
    </div>

    <div class="row">
      <div class="col-lg-9">
        <label>{l s='Internal notes' d='Modules.Twizasolidarity.Admin'}</label>
        <textarea class="form-control" name="notes_internal" rows="2">{if $ts_edit && $ts_edit.notes_internal}{$ts_edit.notes_internal|escape:'html':'UTF-8'}{/if}</textarea>
      </div>
    </div>

    <button type="submit" name="submitTsOffer" class="btn btn-primary">
      <i class="icon-save"></i> {l s='Save offer' d='Modules.Twizasolidarity.Admin'}
    </button>
  </form>
</div>

{* ═══════════════════════ Price history ═══════════════════════ *}

{if $ts_edit}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-time"></i> {l s='Purchase price history' d='Modules.Twizasolidarity.Admin'}
      <span class="badge">{$ts_edit_history|@count}</span>
    </div>

    <p class="help-block">
      {l s='Append-only. Rows are never edited or deleted, and there is no control here that could do so.' d='Modules.Twizasolidarity.Admin'}
    </p>

    <table class="table ts-table">
      <thead>
        <tr>
          <th>{l s='Changed at' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Old price' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='New price' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='By employee' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Reason' d='Modules.Twizasolidarity.Admin'}</th>
        </tr>
      </thead>
      <tbody>
        {if $ts_edit_history|@count == 0}
          <tr><td colspan="5">{l s='No price history yet.' d='Modules.Twizasolidarity.Admin'}</td></tr>
        {/if}
        {foreach from=$ts_edit_history item=h}
          <tr>
            <td>{$h.changed_at|escape:'html':'UTF-8'}</td>
            <td>
              {if $h.old_price === null}<em>{l s='opening price' d='Modules.Twizasolidarity.Admin'}</em>
              {else}{$h.old_price|escape:'html':'UTF-8'}{/if}
            </td>
            <td>{$h.new_price|escape:'html':'UTF-8'} {$h.currency_iso|escape:'html':'UTF-8'}</td>
            <td>{if $h.changed_by_employee}#{$h.changed_by_employee|intval}{else}—{/if}</td>
            <td>{if $h.reason}{$h.reason|escape:'html':'UTF-8'}{else}—{/if}</td>
          </tr>
        {/foreach}
      </tbody>
    </table>

    <form method="post" action="{$ts_link|escape:'html':'UTF-8'}" class="form-inline ts-actions">
      <input type="hidden" name="id_ts_cooperative_product_offer" value="{$ts_edit.id_ts_cooperative_product_offer|intval}" />

      <select class="form-control" name="new_status">
        {foreach from=$ts_statuses item=s}
          <option value="{$s.value|escape:'html':'UTF-8'}"{if $ts_edit.status == $s.value} selected="selected"{/if}>{$s.label|escape:'html':'UTF-8'}</option>
        {/foreach}
      </select>
      <button type="submit" name="submitTsOfferStatus" class="btn btn-default">
        {l s='Change status' d='Modules.Twizasolidarity.Admin'}
      </button>

      <select class="form-control" name="new_eligibility">
        {foreach from=$ts_eligibilities item=e}
          <option value="{$e.value|escape:'html':'UTF-8'}"{if $ts_edit.eligibility_status == $e.value} selected="selected"{/if}>{$e.label|escape:'html':'UTF-8'}</option>
        {/foreach}
      </select>
      <button type="submit" name="submitTsOfferEligibility" class="btn btn-default">
        {l s='Set eligibility' d='Modules.Twizasolidarity.Admin'}
      </button>

      <input type="hidden" name="activate" value="{if $ts_edit.active}0{else}1{/if}" />
      <button type="submit" name="submitTsOfferToggle" class="btn btn-default">
        {if $ts_edit.active}{l s='Deactivate' d='Modules.Twizasolidarity.Admin'}
        {else}{l s='Activate' d='Modules.Twizasolidarity.Admin'}{/if}
      </button>
    </form>
  </div>
{/if}
