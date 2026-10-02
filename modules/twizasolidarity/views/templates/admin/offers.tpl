{*
 * TWIZA Solidarity — cooperative product offers.
 *
 * An offer is a SUPPLY ARRANGEMENT, not stock and not a customer-facing price.
 * There is no delete control: removal is archiving.
 *
 * @license Proprietary
 *}

{* Every rule in admin.css is scoped to this wrapper. Without it the
   thirty-four ts-* classes below matched nothing, and a status read as
   bare grey text with no colour to separate draft from approved. *}
<div class="ts-admin ts-offers">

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
    <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}" />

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

  <div class="ts-scroll">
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
          {* The row's own name opens it. Thirteen columns do not fit a
             laptop, so the Edit button at the far end can be off-screen;
             the code never is. *}
          <td>
            <a href="{$ts_link|escape:'html':'UTF-8'}&amp;edit={$o.id_ts_cooperative_product_offer|intval}">
              <code>{$o.code|escape:'html':'UTF-8'}</code>
            </a>
          </td>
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
          {* 0.000000 MAD is what the column read. Zero here is not a price:
             it is the marker the migration left where no price was ever
             negotiated, and it deserves to say so. *}
          <td class="ts-num">
            {if $o.purchase_price + 0 == 0}
              <span class="ts-muted">{l s='not negotiated' d='Modules.Twizasolidarity.Admin'}</span>
            {else}
              {$o.purchase_price|string_format:'%.2f'} {$o.currency_iso|escape:'html':'UTF-8'}
            {/if}
          </td>
          {* The two modes answer different questions and are read together:
             how TWIZA gets the goods, and who ships them out. A missing
             execution mode is why the allocator will pass an offer over,
             so the column says so rather than showing a blank. *}
          <td>
            {if isset($ts_supply_mode_labels[$o.default_supply_mode])}{$ts_supply_mode_labels[$o.default_supply_mode]|escape:'html':'UTF-8'}{else}<code>{$o.default_supply_mode|escape:'html':'UTF-8'}</code>{/if}
            <br>
            {if $o.fulfilment_execution_mode}
              <small class="ts-muted">{if isset($ts_execution_mode_labels[$o.fulfilment_execution_mode])}{$ts_execution_mode_labels[$o.fulfilment_execution_mode]|escape:'html':'UTF-8'}{else}{$o.fulfilment_execution_mode|escape:'html':'UTF-8'}{/if}</small>
            {else}
              <small class="ts-badge ts-warning">{l s='Execution not declared' d='Modules.Twizasolidarity.Admin'}</small>
            {/if}
          </td>
          <td>{if $o.preparation_days_min === null || $o.preparation_days_max === null}<span class="text-muted">{l s='not declared' d='Modules.Twizasolidarity.Admin'}</span>{elseif $o.preparation_days_min == 0 && $o.preparation_days_max == 0}{l s='same day' d='Modules.Twizasolidarity.Admin'}{else}{$o.preparation_days_min|intval}–{$o.preparation_days_max|intval} {l s='days' d='Modules.Twizasolidarity.Admin'}{/if}</td>
          <td>
            {if $o.production_capacity_quantity}
              {$o.production_capacity_quantity|intval} / {if isset($ts_capacity_period_labels[$o.production_capacity_period])}{$ts_capacity_period_labels[$o.production_capacity_period]|escape:'html':'UTF-8'}{else}{$o.production_capacity_period|escape:'html':'UTF-8'}{/if}
            {else}—{/if}
          </td>
          <td>
            <span class="ts-badge ts-status-{$o.status|escape:'html':'UTF-8'}">
              {if isset($ts_status_labels[$o.status])}{$ts_status_labels[$o.status]|escape:'html':'UTF-8'}{else}{$o.status|escape:'html':'UTF-8'}{/if}
            </span>
          </td>
          <td>
            <span class="ts-badge ts-eligibility-{$o.eligibility_status|escape:'html':'UTF-8'}">
              {if isset($ts_eligibility_labels[$o.eligibility_status])}{$ts_eligibility_labels[$o.eligibility_status]|escape:'html':'UTF-8'}{else}{$o.eligibility_status|escape:'html':'UTF-8'}{/if}
            </span>
          </td>
          <td>
            {if $o.active}<span class="ts-badge ts-ok">{l s='Yes' d='Modules.Twizasolidarity.Admin'}</span>
            {else}<span class="ts-badge ts-info">{l s='No' d='Modules.Twizasolidarity.Admin'}</span>{/if}
          </td>
          <td class="ts-date"><span>{$o.updated_at|substr:0:10|escape:'html':'UTF-8'}</span> <small class="ts-muted">{$o.updated_at|substr:11:5|escape:'html':'UTF-8'}</small></td>
          <td>
            <a class="btn btn-default btn-xs" href="{$ts_link|escape:'html':'UTF-8'}&amp;edit={$o.id_ts_cooperative_product_offer|intval}">
              <i class="icon-edit"></i> {l s='Edit' d='Modules.Twizasolidarity.Admin'}
            </a>
          </td>
        </tr>
      {/foreach}
    </tbody>
  </table>
  </div>

  {* The pager states the window before it offers to move it: a reader who
     filtered down to eleven offers needs to see that it is eleven, not to
     count the rows. Every active filter travels in the links, so page two
     is page two of the same search. *}
  <div class="ts-pager">
    {* Silent when there is nothing: the table already says so in the row
       where the reader is looking, and saying it twice reads as two
       different answers. *}
    <span class="ts-pager-state">
      {if $ts_count > 0}
        {l s='Offers %first% to %last% of %total%' sprintf=['%first%' => ($ts_page - 1) * $ts_page_size + 1, '%last%' => ($ts_page - 1) * $ts_page_size + $ts_shown, '%total%' => $ts_count] d='Modules.Twizasolidarity.Admin'}
      {/if}
    </span>

    {if $ts_page_count > 1}
      <span class="ts-pager-nav">
        {if $ts_page > 1}
          <a class="btn btn-default btn-sm" href="{$ts_page_url|escape:'html':'UTF-8'}&amp;ts_page={$ts_page - 1}">
            {l s='Previous' d='Modules.Twizasolidarity.Admin'}
          </a>
        {else}
          <span class="btn btn-default btn-sm disabled">{l s='Previous' d='Modules.Twizasolidarity.Admin'}</span>
        {/if}

        <span class="ts-pager-page">
          {l s='Page %page% of %pages%' sprintf=['%page%' => $ts_page, '%pages%' => $ts_page_count] d='Modules.Twizasolidarity.Admin'}
        </span>

        {if $ts_page < $ts_page_count}
          <a class="btn btn-default btn-sm" href="{$ts_page_url|escape:'html':'UTF-8'}&amp;ts_page={$ts_page + 1}">
            {l s='Next' d='Modules.Twizasolidarity.Admin'}
          </a>
        {else}
          <span class="btn btn-default btn-sm disabled">{l s='Next' d='Modules.Twizasolidarity.Admin'}</span>
        {/if}
      </span>
    {/if}
  </div>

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
      {*
        Searchable product selector.

        Every product in the catalogue is reachable here: the search queries
        id, translated name, reference, EAN and UPC, and is paginated. The
        hidden `id_product` field is what the form actually submits, and the
        server revalidates it — a client-side selection is a convenience, never
        an authorisation.

        Without JavaScript the id field is still editable directly, so the form
        degrades to "type the product id" rather than becoming unusable.
      *}
      <div class="col-lg-3">
        <label for="ts-product-search">{l s='Product' d='Modules.Twizasolidarity.Admin'} <sup class="ts-required">*</sup></label>

        <input type="hidden" name="id_product" id="ts-product-id"
               value="{if $ts_edit}{$ts_edit.id_product|intval}{/if}" />

        <div id="ts-product-chosen" class="ts-chosen"{if !$ts_selected_product} style="display:none"{/if}>
          <strong id="ts-product-chosen-label">
            {if $ts_selected_product}{$ts_selected_product.display_label|escape:'html':'UTF-8'}{/if}
          </strong>
          <span id="ts-product-chosen-meta" class="ts-chosen-meta">
            {if $ts_selected_product}
              {if $ts_selected_product.has_reference}
                {l s='Reference' d='Modules.Twizasolidarity.Admin'}: {$ts_selected_product.reference|escape:'html':'UTF-8'}
              {else}
                <em>{l s='No reference' d='Modules.Twizasolidarity.Admin'}</em>
              {/if}
              {if !$ts_selected_product.active}
                <span class="ts-badge ts-info">{l s='disabled' d='Modules.Twizasolidarity.Admin'}</span>
              {/if}
            {/if}
          </span>
          <button type="button" class="btn btn-default btn-xs" id="ts-product-clear">
            {l s='Change' d='Modules.Twizasolidarity.Admin'}
          </button>
        </div>

        <div id="ts-product-picker"{if $ts_selected_product} style="display:none"{/if}>
          <input type="text" class="form-control" id="ts-product-search" autocomplete="off"
                 role="combobox" aria-expanded="false" aria-controls="ts-product-results"
                 placeholder="{l s='Search by id, name or reference' d='Modules.Twizasolidarity.Admin'}" />
          <p class="help-block" id="ts-product-status" aria-live="polite">
            {l s='Type at least two characters, or an exact product id.' d='Modules.Twizasolidarity.Admin'}
          </p>
          <ul class="ts-results" id="ts-product-results" role="listbox"></ul>
          <p class="help-block">
            <button type="button" class="btn btn-default btn-xs" id="ts-product-prev">&laquo;</button>
            <span id="ts-product-pageinfo"></span>
            <button type="button" class="btn btn-default btn-xs" id="ts-product-next">&raquo;</button>
          </p>
        </div>
      </div>

      <div class="col-lg-3">
        <label for="ts-combination">{l s='Combination' d='Modules.Twizasolidarity.Admin'}</label>
        <select class="form-control" name="id_product_attribute" id="ts-combination">
          <option value="{$ts_no_combination|intval}">{l s='Whole product' d='Modules.Twizasolidarity.Admin'}</option>
          {foreach from=$ts_edit_combinations item=k}
            <option value="{$k.id_product_attribute|intval}"{if $ts_edit && $ts_edit.id_product_attribute == $k.id_product_attribute} selected="selected"{/if}>
              #{$k.id_product_attribute|intval} {$k.label|escape:'html':'UTF-8'}
            </option>
          {/foreach}
        </select>
        <p class="help-block" id="ts-combination-status">
          {l s='A combination offer is the more specific one for that combination. Choosing a different product clears this.' d='Modules.Twizasolidarity.Admin'}
        </p>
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
        {* `Profils Twiza.xlsx` — « une tarification par volume peut être prévue
           sans descendre sous le prix minimum accepté par l'unité ». Left BLANK
           means nobody has stated one, which is every offer today: an empty
           field and a floor of zero are different facts. *}
        <label>{l s='Minimum accepted price' d='Modules.Twizasolidarity.Admin'}</label>
        <div class="input-group">
          <input type="text" class="form-control" name="minimum_accepted_price"
                 value="{if $ts_edit && $ts_edit.minimum_accepted_price !== null}{$ts_edit.minimum_accepted_price|escape:'html':'UTF-8'}{/if}" />
          <span class="input-group-addon">{$ts_currency|escape:'html':'UTF-8'}</span>
        </div>
        <p class="help-block">{l s='The figure this producer said it will not go below. Volume pricing is allowed down to it and no further. Leave empty if nobody has stated one.' d='Modules.Twizasolidarity.Admin'}</p>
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
      <div class="col-lg-3">
        {* P17-D6.1 — A DIFFERENT QUESTION FROM THE SUPPLY MODE, AND WITH
           NO DEFAULT.

           The supply mode above says how TWIZA obtains the goods; this says
           who ships them to the customer. `hasDefault()` is false on
           purpose, so the blank option is first and preselected on a new
           offer: choosing must be deliberate, and an offer that never chose
           must be able to say so.

           Until this field existed, nothing in the module could set the
           column — and the allocator refuses an offer that has not. *}
        <label>{l s='Execution mode' d='Modules.Twizasolidarity.Admin'}</label>
        <select class="form-control" name="fulfilment_execution_mode">
          <option value=""{if !$ts_edit || !$ts_edit.fulfilment_execution_mode} selected="selected"{/if}>
            {l s='Not declared' d='Modules.Twizasolidarity.Admin'}
          </option>
          {foreach from=$ts_execution_modes item=m}
            <option value="{$m.value|escape:'html':'UTF-8'}"{if $ts_edit && $ts_edit.fulfilment_execution_mode == $m.value} selected="selected"{/if}>{$m.label|escape:'html':'UTF-8'}</option>
          {/foreach}
        </select>
        <p class="help-block">{l s='Who ships to the customer. The allocator will not choose an offer that has not declared this.' d='Modules.Twizasolidarity.Admin'}</p>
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
               value="{if $ts_edit && $ts_edit.preparation_days_min !== null}{$ts_edit.preparation_days_min|intval}{/if}" />
      </div>
      <div class="col-lg-3">
        <label>{l s='Maximum days' d='Modules.Twizasolidarity.Admin'}</label>
        <input type="number" min="0" class="form-control" name="preparation_days_max"
               value="{if $ts_edit && $ts_edit.preparation_days_max !== null}{$ts_edit.preparation_days_max|intval}{/if}" />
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

{*
  Selector behaviour.

  This is a CONVENIENCE. It fills a hidden field; the server revalidates the
  product, the combination and their relationship on every save. Deleting this
  block would make the form harder to use and would not weaken a single rule.

  Keyboard: ArrowUp/ArrowDown move through results, Enter selects, Escape
  returns to the input. Results are a listbox with aria-selected, so a screen
  reader announces the active option.
*}
{assign var='ts_js_whole_product' value="{l s='Whole product' d='Modules.Twizasolidarity.Admin'}"}
{assign var='ts_js_no_combinations' value="{l s='This product has no combinations.' d='Modules.Twizasolidarity.Admin'}"}
<script type="text/javascript">
(function () {
  var url = {$ts_search_url|@json_encode nofilter};
  var textWholeProduct = {$ts_js_whole_product|@json_encode nofilter};
  var textNoCombinations = {$ts_js_no_combinations|@json_encode nofilter};
  var minLength = {$ts_min_search_length|intval};
  var noCombination = {$ts_no_combination|intval};

  var idField = document.getElementById('ts-product-id');
  var search = document.getElementById('ts-product-search');
  var results = document.getElementById('ts-product-results');
  var status = document.getElementById('ts-product-status');
  var pageInfo = document.getElementById('ts-product-pageinfo');
  var prev = document.getElementById('ts-product-prev');
  var next = document.getElementById('ts-product-next');
  var chosen = document.getElementById('ts-product-chosen');
  var chosenLabel = document.getElementById('ts-product-chosen-label');
  var chosenMeta = document.getElementById('ts-product-chosen-meta');
  var clear = document.getElementById('ts-product-clear');
  var picker = document.getElementById('ts-product-picker');
  var combination = document.getElementById('ts-combination');
  var combinationStatus = document.getElementById('ts-combination-status');

  if (!idField || !search || !results) { return; }

  var page = 1, pages = 0, timer = null, active = -1, rows = [];

  function ajax(action, params, done) {
    var query = url + '&ajax=1&action=' + encodeURIComponent(action);
    for (var key in params) {
      if (Object.prototype.hasOwnProperty.call(params, key)) {
        query += '&' + key + '=' + encodeURIComponent(params[key]);
      }
    }
    var request = new XMLHttpRequest();
    request.open('GET', query, true);
    request.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    request.onreadystatechange = function () {
      if (request.readyState !== 4) { return; }
      if (request.status !== 200) { status.textContent = '⚠'; return; }
      try { done(JSON.parse(request.responseText)); } catch (e) { status.textContent = '⚠'; }
    };
    request.send();
  }

  function render(data) {
    rows = data.products || [];
    pages = data.pages || 0;
    active = -1;
    results.innerHTML = '';
    search.setAttribute('aria-expanded', rows.length > 0 ? 'true' : 'false');

    if (data.rejected === 'too_short') {
      status.textContent = '…';
      pageInfo.textContent = '';
      return;
    }

    status.textContent = data.total + '';
    pageInfo.textContent = pages > 0 ? (data.page + '/' + pages) : '0';

    rows.forEach(function (product, index) {
      var item = document.createElement('li');
      item.setAttribute('role', 'option');
      item.setAttribute('id', 'ts-product-opt-' + index);
      item.className = 'ts-result';
      item.tabIndex = -1;

      var label = document.createElement('span');
      label.textContent = product.display_label;
      item.appendChild(label);

      var meta = document.createElement('small');
      meta.textContent = ' ' + (product.has_reference ? product.reference : '—')
        + (product.active ? '' : ' •')
        + (product.combination_count > 0 ? ' [' + product.combination_count + ']' : '');
      item.appendChild(meta);

      item.addEventListener('click', function () { choose(product); });
      results.appendChild(item);
    });
  }

  function highlight(index) {
    var items = results.children;
    for (var i = 0; i < items.length; i++) {
      items[i].setAttribute('aria-selected', i === index ? 'true' : 'false');
      items[i].className = i === index ? 'ts-result ts-result-active' : 'ts-result';
    }
    active = index;
    if (index >= 0 && items[index]) {
      search.setAttribute('aria-activedescendant', items[index].id);
      items[index].scrollIntoView({ block: 'nearest' });
    }
  }

  function choose(product) {
    var previous = parseInt(idField.value, 10) || 0;
    idField.value = product.id_product;

    chosenLabel.textContent = product.display_label;
    chosenMeta.textContent = (product.has_reference ? product.reference : '—')
      + (product.active ? '' : ' •');
    chosen.style.display = '';
    picker.style.display = 'none';
    results.innerHTML = '';
    search.value = '';
    search.setAttribute('aria-expanded', 'false');

    /* Changing the product invalidates any combination chosen for the old
       one — keeping it would submit a combination of another product, which
       the server would reject anyway. */
    if (previous !== product.id_product) {
      loadCombinations(product.id_product, 0);
    }
  }

  function loadCombinations(idProduct, keepSelected) {
    ajax('TsProductCombinations', { id_product: idProduct }, function (data) {
      var list = data.combinations || [];
      combination.innerHTML = '';

      var whole = document.createElement('option');
      whole.value = noCombination;
      whole.textContent = textWholeProduct;
      combination.appendChild(whole);

      list.forEach(function (row) {
        var option = document.createElement('option');
        option.value = row.id_product_attribute;
        option.textContent = row.display_label + (row.has_reference ? ' — ' + row.reference : '');
        if (keepSelected && parseInt(keepSelected, 10) === row.id_product_attribute) {
          option.selected = true;
        }
        combination.appendChild(option);
      });

      combinationStatus.textContent = list.length === 0
        ? textNoCombinations
        : (list.length + '');
    });
  }

  function run() {
    var term = search.value.trim();
    if (term === '') { render({ products: [], total: 0, pages: 0, page: 1 }); return; }
    ajax('TsSearchProducts', { q: term, page: page }, render);
  }

  search.addEventListener('input', function () {
    page = 1;
    clearTimeout(timer);
    timer = setTimeout(run, 200);
  });

  search.addEventListener('keydown', function (event) {
    if (event.key === 'ArrowDown') { event.preventDefault(); highlight(Math.min(active + 1, rows.length - 1)); }
    else if (event.key === 'ArrowUp') { event.preventDefault(); highlight(Math.max(active - 1, 0)); }
    else if (event.key === 'Enter') {
      if (active >= 0 && rows[active]) { event.preventDefault(); choose(rows[active]); }
    } else if (event.key === 'Escape') { results.innerHTML = ''; search.setAttribute('aria-expanded', 'false'); }
  });

  prev.addEventListener('click', function () { if (page > 1) { page--; run(); } });
  next.addEventListener('click', function () { if (page < pages) { page++; run(); } });

  clear.addEventListener('click', function () {
    chosen.style.display = 'none';
    picker.style.display = '';
    search.focus();
  });
})();
</script>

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

{* ─────────────── SSP-4 — cooperative revision review ───────────────
   CURRENT APPROVED TERMS and PROPOSED TERMS are two columns of one table and
   are never merged into an editable form. TWIZA decides on the proposal as
   submitted: there is no edit-before-approve, no partial approval and no
   merge — if the numbers are wrong the answer is a rejection with a reason,
   and the cooperative sends a new proposal (ADR-218).
*}
<div class="panel" id="ts-revisions">
  <div class="panel-heading">
    <i class="icon-exchange"></i> {l s='Cooperative proposals' d='Modules.Twizasolidarity.Admin'}
    <span class="badge">{$ts_revisions|@count}</span>
  </div>

  <p class="help-block">
    {l s='A cooperative can propose different commercial terms for one of its approved offers. Nothing it proposes is in force: the offer keeps supplying under its approved terms until you approve the proposal here.' d='Modules.Twizasolidarity.Admin'}
  </p>

  {if !$ts_revisions}
    <p class="text-muted">{l s='No cooperative has proposed new terms yet.' d='Modules.Twizasolidarity.Admin'}</p>
  {else}
    <table class="table">
      <thead>
        <tr>
          <th>{l s='Proposal' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Cooperative' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Offer' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='State' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Submitted' d='Modules.Twizasolidarity.Admin'}</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        {foreach from=$ts_revisions item=rev}
          <tr>
            <td><code>{$rev.code|escape:'html':'UTF-8'}</code></td>
            <td>{$rev.cooperative_code|escape:'html':'UTF-8'}</td>
            <td><code>{$rev.offer_code|escape:'html':'UTF-8'}</code></td>
            <td>
              {if $rev.revision_status == 'submitted'}
                <span class="badge badge-warning">{l s='awaiting review' d='Modules.Twizasolidarity.Admin'}</span>
              {else}
                <span class="badge">{$ts_revision_status_labels[$rev.revision_status]|default:$rev.revision_status|escape:'html':'UTF-8'}</span>
              {/if}
            </td>
            <td>{if $rev.submitted_at}{$rev.submitted_at|escape:'html':'UTF-8'}{else}—{/if}</td>
            <td class="text-right">
              <a class="btn btn-default btn-sm"
                 href="{$ts_link|escape:'html':'UTF-8'}&amp;review={$rev.id_ts_offer_revision|intval}#ts-review">
                {l s='Review' d='Modules.Twizasolidarity.Admin'}
              </a>
            </td>
          </tr>
        {/foreach}
      </tbody>
    </table>
  {/if}
</div>

{if $ts_review}
  <div class="panel" id="ts-review">
    <div class="panel-heading">
      <i class="icon-balance-scale"></i>
      {l s='Reviewing proposal %code%' sprintf=['%code%' => $ts_review.revision.code] d='Modules.Twizasolidarity.Admin'}
    </div>

    <div class="alert alert-info">
      {l s='Proposed by cooperative customer #%customer% on %created%.' sprintf=['%customer%' => $ts_review.revision.created_by_customer, '%created%' => $ts_review.revision.created_at] d='Modules.Twizasolidarity.Admin'}
      {if $ts_review.revision.submitted_at}
        {l s='Submitted by customer #%customer% on %submitted%.' sprintf=['%customer%' => $ts_review.revision.submitted_by_customer, '%submitted%' => $ts_review.revision.submitted_at] d='Modules.Twizasolidarity.Admin'}
      {/if}
    </div>

    {if $ts_review.base_moved}
      <div class="alert alert-warning">
        <strong>{l s='This offer has changed since the proposal was prepared.' d='Modules.Twizasolidarity.Admin'}</strong>
        {l s='Approving it will not overwrite the newer terms: the proposal will be closed as superseded and the cooperative can send a new one. Nothing is merged.' d='Modules.Twizasolidarity.Admin'}
      </div>
    {/if}

    <table class="table">
      <thead>
        <tr>
          <th>{l s='Term' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='CURRENT — in force now' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='PROPOSED — not in force' d='Modules.Twizasolidarity.Admin'}</th>
        </tr>
      </thead>
      <tbody>
        {foreach from=$ts_review.diff item=row}
          <tr{if $row.changed} class="warning"{/if}>
            <td>{$row.field|escape:'html':'UTF-8'}</td>
            <td>{if $row.current === null}<em>{l s='not set' d='Modules.Twizasolidarity.Admin'}</em>{else}{$row.current|escape:'html':'UTF-8'}{/if}</td>
            <td>
              {if $row.proposed === null}<em>{l s='not set' d='Modules.Twizasolidarity.Admin'}</em>{else}{$row.proposed|escape:'html':'UTF-8'}{/if}
              {if $row.changed}<span class="badge badge-warning">{l s='changed' d='Modules.Twizasolidarity.Admin'}</span>{/if}
            </td>
          </tr>
        {/foreach}
      </tbody>
    </table>

    <p class="help-block">
      {l s='%n% of these terms differ. Approving promotes the proposed column onto the offer and nothing else: the status, the eligibility, the active flag, the product and the cooperative are not touched, and whether the offer can actually supply is still decided by the canonical eligibility rule.' sprintf=['%n%' => $ts_review.changed_count] d='Modules.Twizasolidarity.Admin'}
    </p>

    {if $ts_review.reviewable}
      <div class="row">
        <div class="col-lg-6">
          <form method="post" action="{$ts_link|escape:'html':'UTF-8'}">
            <input type="hidden" name="id_ts_offer_revision" value="{$ts_review.revision.id_ts_offer_revision|intval}">
            <div class="form-group">
              <label>{l s='Note for the price journal (optional)' d='Modules.Twizasolidarity.Admin'}</label>
              <input type="text" class="form-control" name="review_note" maxlength="255">
            </div>
            <button type="submit" name="submitTsRevisionApprove" value="1" class="btn btn-primary">
              <i class="icon-check"></i> {l s='Approve and promote these terms' d='Modules.Twizasolidarity.Admin'}
            </button>
          </form>
        </div>

        <div class="col-lg-6">
          <form method="post" action="{$ts_link|escape:'html':'UTF-8'}">
            <input type="hidden" name="id_ts_offer_revision" value="{$ts_review.revision.id_ts_offer_revision|intval}">
            <div class="form-group">
              <label>{l s='Reason for rejecting — the cooperative reads this' d='Modules.Twizasolidarity.Admin'} <sup>*</sup></label>
              <input type="text" class="form-control" name="review_reason" maxlength="255" required>
            </div>
            <button type="submit" name="submitTsRevisionReject" value="1" class="btn btn-default">
              <i class="icon-remove"></i> {l s='Reject this proposal' d='Modules.Twizasolidarity.Admin'}
            </button>
          </form>
        </div>
      </div>
    {else}
      <div class="alert alert-info">
        {l s='This proposal has already been decided: %state%.' sprintf=['%state%' => $ts_revision_status_labels[$ts_review.revision.revision_status]|default:$ts_review.revision.revision_status] d='Modules.Twizasolidarity.Admin'}
        {if $ts_review.revision.decision_reason}
          <br>{$ts_review.revision.decision_reason|escape:'html':'UTF-8'}
        {/if}
        {if $ts_review.revision.decided_by_employee}
          <br>{l s='Decided by employee #%employee% on %when%.' sprintf=['%employee%' => $ts_review.revision.decided_by_employee, '%when%' => $ts_review.revision.decided_at] d='Modules.Twizasolidarity.Admin'}
        {/if}
      </div>
    {/if}
  </div>
{/if}

{* ─────────────── SSP-5 — cooperative product proposals ───────────────
   A proposal is NOT a product. Approving it creates nothing in the catalogue:
   a TWIZA employee creates or chooses the canonical product in PrestaShop's own
   screens — where the tax field is visible — and links its id here (D1,
   ADR-207). Linking then seeds a DRAFT offer, which still has to pass the
   ordinary offer review.
*}
<div class="panel" id="ts-proposals">
  <div class="panel-heading">
    <i class="icon-lightbulb"></i> {l s='Cooperative product proposals' d='Modules.Twizasolidarity.Admin'}
    <span class="badge">{$ts_proposals|@count}</span>
  </div>

  <p class="help-block">
    {l s='A cooperative can propose a product TWIZA does not carry. Approving a proposal does NOT create a catalogue product: you create or choose the product yourself, then link it here. Only then is a draft offer created, and that offer still needs its own approval.' d='Modules.Twizasolidarity.Admin'}
  </p>

  {if !$ts_proposals}
    <p class="text-muted">{l s='No cooperative has proposed a product yet.' d='Modules.Twizasolidarity.Admin'}</p>
  {else}
    <table class="table">
      <thead>
        <tr>
          <th>{l s='Proposal' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Cooperative' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Proposed product' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='State' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Catalogue product' d='Modules.Twizasolidarity.Admin'}</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        {foreach from=$ts_proposals item=prop}
          <tr>
            <td><code>{$prop.code|escape:'html':'UTF-8'}</code></td>
            <td>{$prop.cooperative_code|escape:'html':'UTF-8'}</td>
            <td>{$prop.proposed_name|escape:'html':'UTF-8'}</td>
            <td>
              {if $prop.status == 'submitted'}
                <span class="badge badge-warning">{$ts_proposal_labels[$prop.status]|escape:'html':'UTF-8'}</span>
              {else}
                <span class="badge">{$ts_proposal_labels[$prop.status]|escape:'html':'UTF-8'}</span>
              {/if}
            </td>
            <td>
              {if $prop.resulting_id_product}
                #{$prop.resulting_id_product|intval}
                {if $prop.offer_code}<code>{$prop.offer_code|escape:'html':'UTF-8'}</code>{/if}
              {else}
                <span class="text-muted">{l s='none yet' d='Modules.Twizasolidarity.Admin'}</span>
              {/if}
            </td>
            <td class="text-right">
              <a class="btn btn-default btn-sm"
                 href="{$ts_link|escape:'html':'UTF-8'}&amp;proposal={$prop.id_ts_product_proposal|intval}#ts-proposal">
                {l s='Open' d='Modules.Twizasolidarity.Admin'}
              </a>
            </td>
          </tr>
        {/foreach}
      </tbody>
    </table>
  {/if}
</div>

{if $ts_proposal}
  <div class="panel" id="ts-proposal">
    <div class="panel-heading">
      <i class="icon-lightbulb"></i>
      {l s='Proposal %code%' sprintf=['%code%' => $ts_proposal.code] d='Modules.Twizasolidarity.Admin'}
      — {$ts_proposal_labels[$ts_proposal.status]|escape:'html':'UTF-8'}
    </div>

    <dl class="dl-horizontal">
      <dt>{l s='Proposed product' d='Modules.Twizasolidarity.Admin'}</dt>
      <dd>{$ts_proposal.proposed_name|escape:'html':'UTF-8'}</dd>
      <dt>{l s='Description' d='Modules.Twizasolidarity.Admin'}</dt>
      <dd>{$ts_proposal.proposed_description|escape:'html':'UTF-8'|nl2br nofilter}</dd>
      {if $ts_proposal.proposed_maker_name}
        <dt>{l s='Who makes it' d='Modules.Twizasolidarity.Admin'}</dt>
        <dd><strong dir="auto">{$ts_proposal.proposed_maker_name|escape:'html':'UTF-8'}</strong> <span class="text-muted">— {l s='named by the partner, which does not make it' d='Modules.Twizasolidarity.Admin'}</span></dd>
      {/if}
      <dt>{l s='Suggested category' d='Modules.Twizasolidarity.Admin'}</dt>
      <dd>{if $ts_proposal.proposed_category_hint}{$ts_proposal.proposed_category_hint|escape:'html':'UTF-8'}{else}—{/if}</dd>
      <dt>{l s='Requested purchase price' d='Modules.Twizasolidarity.Admin'}</dt>
      <dd>{$ts_proposal.requested_purchase_price|string_format:"%.2f"} {$ts_proposal.currency_iso|escape:'html':'UTF-8'}</dd>
      <dt>{l s='Lead time' d='Modules.Twizasolidarity.Admin'}</dt>
      <dd>{if $ts_proposal.preparation_days_min === null || $ts_proposal.preparation_days_max === null}<span class="text-muted">{l s='not declared' d='Modules.Twizasolidarity.Admin'}</span>{else}{$ts_proposal.preparation_days_min|intval}–{$ts_proposal.preparation_days_max|intval} {l s='days' d='Modules.Twizasolidarity.Admin'}{/if}</dd>
      <dt>{l s='Production capacity' d='Modules.Twizasolidarity.Admin'}</dt>
      <dd>{if $ts_proposal.production_capacity_quantity === null}{l s='not stated' d='Modules.Twizasolidarity.Admin'}{else}{$ts_proposal.production_capacity_quantity|intval} / {$ts_proposal.production_capacity_period|escape:'html':'UTF-8'}{/if}</dd>
      <dt>{l s='Supply mode' d='Modules.Twizasolidarity.Admin'}</dt>
      <dd>{$ts_supply_mode_labels[$ts_proposal.default_supply_mode]|default:$ts_proposal.default_supply_mode|escape:'html':'UTF-8'}</dd>
      {if $ts_proposal.review_reason}
        <dt>{l s='Your last note' d='Modules.Twizasolidarity.Admin'}</dt>
        <dd>{$ts_proposal.review_reason|escape:'html':'UTF-8'}</dd>
      {/if}
    </dl>

    <p class="help-block">
      {l s='TWIZA sets the customer price and the tax configuration when the catalogue product is created. Nothing on this screen does either, and the requested purchase price above is what TWIZA would pay the cooperative — never a selling price.' d='Modules.Twizasolidarity.Admin'}
    </p>

    {if $ts_proposal.status == 'submitted'}
      <form method="post" action="{$ts_link|escape:'html':'UTF-8'}">
        <input type="hidden" name="id_ts_product_proposal" value="{$ts_proposal.id_ts_product_proposal|intval}">
        <button type="submit" name="submitTsProposalBegin" value="1" class="btn btn-primary">
          <i class="icon-eye-open"></i> {l s='Open this for review' d='Modules.Twizasolidarity.Admin'}
        </button>
      </form>
    {elseif $ts_proposal.status == 'under_review'}
      <div class="row">
        <div class="col-lg-4">
          <form method="post" action="{$ts_link|escape:'html':'UTF-8'}">
            <input type="hidden" name="id_ts_product_proposal" value="{$ts_proposal.id_ts_product_proposal|intval}">
            <div class="form-group">
              <label>{l s='Note (optional)' d='Modules.Twizasolidarity.Admin'}</label>
              <input type="text" class="form-control" name="proposal_note" maxlength="255">
            </div>
            <button type="submit" name="submitTsProposalApprove" value="1" class="btn btn-primary">
              <i class="icon-check"></i> {l s='Approve the idea' d='Modules.Twizasolidarity.Admin'}
            </button>
            <p class="help-block">{l s='This creates NO catalogue product.' d='Modules.Twizasolidarity.Admin'}</p>
          </form>
        </div>
        <div class="col-lg-4">
          <form method="post" action="{$ts_link|escape:'html':'UTF-8'}">
            <input type="hidden" name="id_ts_product_proposal" value="{$ts_proposal.id_ts_product_proposal|intval}">
            <div class="form-group">
              <label>{l s='What should the cooperative change?' d='Modules.Twizasolidarity.Admin'} <sup>*</sup></label>
              <input type="text" class="form-control" name="proposal_reason" maxlength="255" required>
            </div>
            <button type="submit" name="submitTsProposalChanges" value="1" class="btn btn-default">
              {l s='Ask for changes' d='Modules.Twizasolidarity.Admin'}
            </button>
          </form>
        </div>
        <div class="col-lg-4">
          <form method="post" action="{$ts_link|escape:'html':'UTF-8'}">
            <input type="hidden" name="id_ts_product_proposal" value="{$ts_proposal.id_ts_product_proposal|intval}">
            <div class="form-group">
              <label>{l s='Reason for rejecting — the cooperative reads this' d='Modules.Twizasolidarity.Admin'} <sup>*</sup></label>
              <input type="text" class="form-control" name="proposal_reason" maxlength="255" required>
            </div>
            <button type="submit" name="submitTsProposalReject" value="1" class="btn btn-default">
              <i class="icon-remove"></i> {l s='Reject' d='Modules.Twizasolidarity.Admin'}
            </button>
          </form>
        </div>
      </div>
    {elseif $ts_proposal.status == 'approved'}
      <div class="alert alert-info">
        <strong>{l s='Approved. Now create or choose the catalogue product yourself.' d='Modules.Twizasolidarity.Admin'}</strong><br>
        {l s='Use the ordinary Catalogue screens, where you can set the tax rules group, the customer price, the category and the translations. Then come back and enter the product ID below. This module never creates a product for you.' d='Modules.Twizasolidarity.Admin'}
      </div>
      <form method="post" action="{$ts_link|escape:'html':'UTF-8'}" class="form-inline">
        <input type="hidden" name="id_ts_product_proposal" value="{$ts_proposal.id_ts_product_proposal|intval}">
        <div class="form-group">
          <label>{l s='Canonical product ID' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="number" min="1" step="1" class="form-control" name="resulting_id_product" required>
        </div>
        <button type="submit" name="submitTsProposalMaterialize" value="1" class="btn btn-primary">
          <i class="icon-link"></i> {l s='Link this product and create the draft offer' d='Modules.Twizasolidarity.Admin'}
        </button>
      </form>
    {else}
      <div class="alert alert-info">
        {l s='This proposal is closed: %state%.' sprintf=['%state%' => $ts_proposal_labels[$ts_proposal.status]] d='Modules.Twizasolidarity.Admin'}
        {if $ts_proposal.resulting_id_product}
          <br>{l s='Catalogue product #%product%, draft offer #%offer%.' sprintf=['%product%' => $ts_proposal.resulting_id_product, '%offer%' => $ts_proposal.resulting_id_ts_cooperative_product_offer] d='Modules.Twizasolidarity.Admin'}
        {/if}
      </div>
    {/if}
  </div>
{/if}

</div>
