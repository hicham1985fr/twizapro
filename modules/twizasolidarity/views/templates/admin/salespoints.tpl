{*
 * TWIZA Solidarity — sales point administration.
 * Points, capabilities, geography, opening hours, storage locations and the
 * default fulfilment configuration. No delete for a sales point — archive only.
 *}

<div class="ts-admin ts-sp">

  {* ─────────────────── Default fulfilment configuration ─────────────────── *}
  <div class="panel">
    <div class="panel-heading"><i class="icon-truck"></i> {l s='Default fulfilment point' d='Modules.Twizasolidarity.Admin'}</div>
    <p class="ts-intro">
      {l s='Stored as a single configuration value, so there can never be two defaults or an ambiguous one. It is not used for order routing yet — that arrives with fulfilment.' d='Modules.Twizasolidarity.Admin'}
    </p>

    <p class="ts-link-state">
      {l s='Current:' d='Modules.Twizasolidarity.Admin'}
      {if $ts_default_point}
        <span class="ts-badge ts-ok">{$ts_default_point.code|escape:'html':'UTF-8'}</span>
      {elseif $ts_default_id > 0}
        <span class="ts-badge ts-error">{l s='Configured id points at a sales point that no longer exists' d='Modules.Twizasolidarity.Admin'} (#{$ts_default_id|intval})</span>
      {else}
        <span class="ts-badge ts-info">{l s='Not set' d='Modules.Twizasolidarity.Admin'}</span>
      {/if}
    </p>

    {if $ts_can_edit}
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-form">
        <div class="row">
          <div class="col-lg-4">
            <label>{l s='Default fulfilment point' d='Modules.Twizasolidarity.Admin'}</label>
            <select class="form-control" name="default_sales_point">
              <option value="0">{l s='None' d='Modules.Twizasolidarity.Admin'}</option>
              {foreach from=$ts_sales_points item=sp}
                {if $sp.can_fulfill_orders && $sp.active}
                  <option value="{$sp.id_ts_sales_point|intval}"{if $sp.is_default} selected="selected"{/if}>{$sp.code|escape:'html':'UTF-8'} — {$sp.name|escape:'html':'UTF-8'}</option>
                {/if}
              {/foreach}
            </select>
            <p class="help-block">{l s='Only an active point that can fulfil orders may be chosen.' d='Modules.Twizasolidarity.Admin'}</p>
          </div>
          <div class="col-lg-4 ts-filter-actions">
            <button type="submit" name="submitTsDefaultFulfilment" class="btn btn-primary">
              <i class="icon-save"></i> {l s='Save default' d='Modules.Twizasolidarity.Admin'}
            </button>
          </div>
        </div>
      </form>
    {/if}
  </div>

  {* ─────────────────────────── Listing ─────────────────────────── *}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-building"></i> {l s='Sales points' d='Modules.Twizasolidarity.Admin'}
      <span class="badge">{$ts_count|intval}</span>
      {if $ts_can_edit}
        <a class="btn btn-primary btn-xs pull-right" href="{$ts_form_action|escape:'html':'UTF-8'}&add=1">
          <i class="icon-plus"></i> {l s='Add a sales point' d='Modules.Twizasolidarity.Admin'}
        </a>
      {/if}
    </div>
    <p class="ts-intro">
      {l s='A sales point is a place: where it is, what it is equipped to do, and where things are stored inside it. It holds no stock quantity and no cooperative or product relationship.' d='Modules.Twizasolidarity.Admin'}
    </p>

    <form method="get" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-filter-form">
      <div class="row">
        <div class="col-lg-3">
          <label>{l s='Search' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="filter_search" value="{$ts_filters.search|escape:'html':'UTF-8'}" />
        </div>
        <div class="col-lg-2">
          <label>{l s='Type' d='Modules.Twizasolidarity.Admin'}</label>
          <select class="form-control" name="filter_type">
            <option value="">{l s='All' d='Modules.Twizasolidarity.Admin'}</option>
            {foreach from=$ts_point_types item=t}
              <option value="{$t.value|escape:'html':'UTF-8'}"{if $ts_filters.type == $t.value} selected="selected"{/if}>{$t.label|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
        </div>
        <div class="col-lg-2">
          <label>{l s='Region' d='Modules.Twizasolidarity.Admin'}</label>
          <select class="form-control" name="filter_region">
            <option value="0">{l s='All' d='Modules.Twizasolidarity.Admin'}</option>
            {foreach from=$ts_regions item=r}
              <option value="{$r.id_ts_geo_region|intval}"{if $ts_filters.region == $r.id_ts_geo_region} selected="selected"{/if}>{$r.name|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
        </div>
        <div class="col-lg-2">
          <label>{l s='Status' d='Modules.Twizasolidarity.Admin'}</label>
          <select class="form-control" name="filter_status">
            <option value="">{l s='All' d='Modules.Twizasolidarity.Admin'}</option>
            {foreach from=$ts_statuses item=s}
              <option value="{$s.value|escape:'html':'UTF-8'}"{if $ts_filters.status == $s.value} selected="selected"{/if}>{$s.label|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
        </div>
        <div class="col-lg-2">
          <label>{l s='Capability' d='Modules.Twizasolidarity.Admin'}</label>
          <select class="form-control" name="filter_capability">
            <option value="">{l s='All' d='Modules.Twizasolidarity.Admin'}</option>
            {foreach from=$ts_capabilities item=c}
              <option value="{$c.value|escape:'html':'UTF-8'}"{if $ts_filters.capability == $c.value} selected="selected"{/if}>{$c.label|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
        </div>
        <div class="col-lg-1">
          <label>{l s='Active' d='Modules.Twizasolidarity.Admin'}</label>
          <select class="form-control" name="filter_active">
            <option value="">{l s='All' d='Modules.Twizasolidarity.Admin'}</option>
            <option value="1"{if $ts_filters.active === '1'} selected="selected"{/if}>{l s='Yes' d='Modules.Twizasolidarity.Admin'}</option>
            <option value="0"{if $ts_filters.active === '0'} selected="selected"{/if}>{l s='No' d='Modules.Twizasolidarity.Admin'}</option>
          </select>
        </div>
      </div>
      <div class="row">
        <div class="col-lg-12 ts-filter-actions">
          <label class="ts-checkbox">
            <input type="checkbox" name="filter_default_only" value="1"{if $ts_filters.default_only} checked="checked"{/if} />
            {l s='Default fulfilment point only' d='Modules.Twizasolidarity.Admin'}
          </label>
          <button type="submit" class="btn btn-default"><i class="icon-search"></i> {l s='Filter' d='Modules.Twizasolidarity.Admin'}</button>
        </div>
      </div>
    </form>

    <div class="table-responsive">
      <table class="table ts-table">
        <thead>
          <tr>
            <th>{l s='Code' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Name' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Type' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Region' d='Modules.Twizasolidarity.Admin'} / {l s='City' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Capabilities' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Active' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Locations' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Default' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Updated' d='Modules.Twizasolidarity.Admin'}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
        {foreach from=$ts_sales_points item=sp}
          <tr>
            <td><code>{$sp.code|escape:'html':'UTF-8'}</code></td>
            <td>{if $sp.name}{$sp.name|escape:'html':'UTF-8'}{else}<span class="ts-muted">—</span>{/if}</td>
            {* The stored value is the FALLBACK, never a blank cell: a point
               whose type is not one of the four declared ones must show
               what it really says, not hide it. *}
            <td>{$ts_point_type_labels[$sp.point_type]|default:$sp.point_type|escape:'html':'UTF-8'}</td>
            <td>
              {$sp.region_name|escape:'html':'UTF-8'}
              {if $sp.city_name}<br /><span class="ts-muted">{$sp.city_name|escape:'html':'UTF-8'}</span>{/if}
            </td>
            <td><span class="ts-badge ts-info">{if $sp.capability_summary}{$sp.capability_summary|escape:'html':'UTF-8'}{else}—{/if}</span></td>
            <td><span class="ts-badge ts-status-{$sp.status|escape:'html':'UTF-8'}">{$ts_status_labels[$sp.status]|default:$sp.status|escape:'html':'UTF-8'}</span></td>
            <td>{if $sp.active}<span class="ts-badge ts-ok">{l s='Yes' d='Modules.Twizasolidarity.Admin'}</span>{else}<span class="ts-badge ts-warning">{l s='No' d='Modules.Twizasolidarity.Admin'}</span>{/if}</td>
            <td>{$sp.location_count|intval}</td>
            <td>{if $sp.is_default}<span class="ts-badge ts-ok">{l s='Default' d='Modules.Twizasolidarity.Admin'}</span>{else}<span class="ts-muted">—</span>{/if}</td>
            <td>{$sp.updated_at|escape:'html':'UTF-8'}</td>
            <td class="text-right ts-row-actions">
              <a class="btn btn-default btn-xs" href="{$ts_form_action|escape:'html':'UTF-8'}&edit={$sp.id_ts_sales_point|intval}"><i class="icon-pencil"></i></a>
              {if $ts_can_edit}
                <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form">
                  <input type="hidden" name="id_ts_sales_point" value="{$sp.id_ts_sales_point|intval}" />
                  <input type="hidden" name="active" value="{if $sp.active}0{else}1{/if}" />
                  <button type="submit" name="submitTsSalesPointToggle" class="btn btn-default btn-xs">
                    {if $sp.active}{l s='Deactivate' d='Modules.Twizasolidarity.Admin'}{else}{l s='Activate' d='Modules.Twizasolidarity.Admin'}{/if}
                  </button>
                </form>
                {if $sp.status != 'archived'}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form"
                        onsubmit="return confirm('{l s='Archive this sales point? Nothing is deleted.' d='Modules.Twizasolidarity.Admin' js=1}');">
                    <input type="hidden" name="id_ts_sales_point" value="{$sp.id_ts_sales_point|intval}" />
                    <button type="submit" name="submitTsSalesPointArchive" class="btn btn-default btn-xs">
                      <i class="icon-archive"></i> {l s='Archive' d='Modules.Twizasolidarity.Admin'}
                    </button>
                  </form>
                {/if}
              {/if}
            </td>
          </tr>
        {foreachelse}
          <tr><td colspan="11">{l s='No sales point matches these filters.' d='Modules.Twizasolidarity.Admin'}</td></tr>
        {/foreach}
        </tbody>
      </table>
    </div>
    <p class="ts-intro ts-delete-note">
      <i class="icon-info-circle"></i>
      {l s='There is no delete action for a sales point. Archiving keeps the record and its history, which stock and fulfilment will depend on.' d='Modules.Twizasolidarity.Admin'}
    </p>
  </div>

  {* ─────────────────────── Create / edit form ─────────────────────── *}
  {if $ts_can_edit && $ts_show_form}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-edit"></i>
      {if $ts_edit}{l s='Edit sales point' d='Modules.Twizasolidarity.Admin'}{else}{l s='New sales point' d='Modules.Twizasolidarity.Admin'}{/if}
    </div>

    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-form">
      <input type="hidden" name="id_ts_sales_point" value="{if $ts_edit}{$ts_edit.id_ts_sales_point|intval}{else}0{/if}" />

      <h4>{l s='Identity' d='Modules.Twizasolidarity.Admin'}</h4>
      <div class="row">
        <div class="col-lg-3">
          <label>{l s='Code' d='Modules.Twizasolidarity.Admin'} <sup class="ts-required">*</sup></label>
          <input type="text" class="form-control" name="code" required value="{if $ts_edit}{$ts_edit.code|escape:'html':'UTF-8'}{/if}" />
        </div>
        <div class="col-lg-3">
          <label>{l s='Type' d='Modules.Twizasolidarity.Admin'}</label>
          <select class="form-control" name="point_type" id="ts-point-type">
            {foreach from=$ts_point_types item=t}
              <option value="{$t.value|escape:'html':'UTF-8'}"{if ($ts_edit && $ts_edit.point_type == $t.value) || (!$ts_edit && $ts_default_type == $t.value)} selected="selected"{/if}>{$t.label|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
          <p class="help-block">{l s='Descriptive only. What the point may do is set by the capabilities below.' d='Modules.Twizasolidarity.Admin'}</p>
        </div>
        <div class="col-lg-3">
          <label>{l s='Legal name' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="legal_name" value="{if $ts_edit && $ts_edit.legal_name}{$ts_edit.legal_name|escape:'html':'UTF-8'}{/if}" />
        </div>
        <div class="col-lg-3">
          <label>{l s='Timezone' d='Modules.Twizasolidarity.Admin'} <sup class="ts-required">*</sup></label>
          <input type="text" class="form-control" name="timezone" required value="{if $ts_edit}{$ts_edit.timezone|escape:'html':'UTF-8'}{else}Africa/Casablanca{/if}" />
        </div>
      </div>

      <h4>{l s='Capabilities' d='Modules.Twizasolidarity.Admin'} <sup class="ts-required">*</sup></h4>
      <p class="help-block">
        {l s='At least one is required. "Can fulfil orders" and "Can receive stock" both require "Can store stock".' d='Modules.Twizasolidarity.Admin'}
      </p>
      <div class="row" id="ts-capabilities">
        {foreach from=$ts_capabilities item=c}
          <div class="col-lg-4">
            <label class="ts-checkbox">
              <input type="checkbox" name="{$c.value|escape:'html':'UTF-8'}" value="1"{if $ts_edit && $ts_edit[$c.value]} checked="checked"{/if} />
              {$c.label|escape:'html':'UTF-8'}
            </label>
          </div>
        {/foreach}
      </div>
      {if !$ts_edit}
        <p class="help-block">
          <button type="button" class="btn btn-default btn-sm" id="ts-apply-preset">
            <i class="icon-magic"></i> {l s='Suggest capabilities for this type' d='Modules.Twizasolidarity.Admin'}
          </button>
          {l s='Only ticks the boxes for you. Nothing is applied until you review them and save.' d='Modules.Twizasolidarity.Admin'}
        </p>
        {*
          A PRESET, NOT A RULE (ADR-034, ADR-040).

          This runs in the browser, only on the create form, and only when the
          administrator clicks the button. It ticks checkboxes and stops there:
          the server receives whatever boxes are actually submitted and never
          consults the type when deciding what a point may do. Removing this
          block changes nothing about what any sales point is allowed to do.
        *}
        <script type="text/javascript">
          (function () {
            var presets = {$ts_type_presets|@json_encode nofilter};
            var button = document.getElementById('ts-apply-preset');
            var typeField = document.getElementById('ts-point-type');
            var box = document.getElementById('ts-capabilities');
            if (!button || !typeField || !box) { return; }
            button.addEventListener('click', function () {
              var preset = presets[typeField.value] || {};
              var inputs = box.querySelectorAll('input[type=checkbox]');
              for (var i = 0; i < inputs.length; i++) {
                inputs[i].checked = preset[inputs[i].name] === true;
              }
            });
          })();
        </script>
      {/if}

      <h4>{l s='Geography' d='Modules.Twizasolidarity.Admin'}</h4>
      <div class="row">
        <div class="col-lg-3">
          <label>{l s='Region' d='Modules.Twizasolidarity.Admin'} <sup class="ts-required">*</sup></label>
          <select class="form-control" name="id_ts_geo_region" required>
            {foreach from=$ts_regions item=r}
              <option value="{$r.id_ts_geo_region|intval}"{if $ts_edit && $ts_edit.id_ts_geo_region == $r.id_ts_geo_region} selected="selected"{/if}>{$r.name|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
        </div>
        <div class="col-lg-3">
          <label>{l s='Province (optional)' d='Modules.Twizasolidarity.Admin'}</label>
          <select class="form-control" name="id_ts_geo_province">
            <option value="0">{l s='None' d='Modules.Twizasolidarity.Admin'}</option>
            {foreach from=$ts_provinces item=p}
              <option value="{$p.id_ts_geo_province|intval}"{if $ts_edit && $ts_edit.id_ts_geo_province == $p.id_ts_geo_province} selected="selected"{/if}>{$p.name|escape:'html':'UTF-8'} ({$p.region_name|escape:'html':'UTF-8'})</option>
            {/foreach}
          </select>
        </div>
        <div class="col-lg-3">
          <label>{l s='City (optional)' d='Modules.Twizasolidarity.Admin'}</label>
          <select class="form-control" name="id_ts_geo_city">
            <option value="0">{l s='None' d='Modules.Twizasolidarity.Admin'}</option>
            {foreach from=$ts_cities item=ct}
              <option value="{$ct.id_ts_geo_city|intval}"{if $ts_edit && $ts_edit.id_ts_geo_city == $ct.id_ts_geo_city} selected="selected"{/if}>{$ct.name|escape:'html':'UTF-8'} ({$ct.region_name|escape:'html':'UTF-8'})</option>
            {/foreach}
          </select>
        </div>
        <div class="col-lg-3">
          <label>{l s='Postal code' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="postal_code" value="{if $ts_edit && $ts_edit.postal_code}{$ts_edit.postal_code|escape:'html':'UTF-8'}{/if}" />
        </div>
      </div>
      <div class="row">
        <div class="col-lg-6">
          <label>{l s='Address line 1' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="address_line1" value="{if $ts_edit}{$ts_edit.address_line1|escape:'html':'UTF-8'}{/if}" />
        </div>
        <div class="col-lg-6">
          <label>{l s='Address line 2' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="address_line2" value="{if $ts_edit && $ts_edit.address_line2}{$ts_edit.address_line2|escape:'html':'UTF-8'}{/if}" />
        </div>
      </div>
      <div class="row">
        <div class="col-lg-2">
          <label>{l s='Latitude' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="latitude" value="{if $ts_edit && $ts_edit.latitude}{$ts_edit.latitude|escape:'html':'UTF-8'}{/if}" />
        </div>
        <div class="col-lg-2">
          <label>{l s='Longitude' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="longitude" value="{if $ts_edit && $ts_edit.longitude}{$ts_edit.longitude|escape:'html':'UTF-8'}{/if}" />
        </div>
        <div class="col-lg-3">
          <label>{l s='Phone' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="phone" value="{if $ts_edit && $ts_edit.phone}{$ts_edit.phone|escape:'html':'UTF-8'}{/if}" />
        </div>
        <div class="col-lg-3">
          <label>{l s='Email' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="email" class="form-control" name="email" value="{if $ts_edit && $ts_edit.email}{$ts_edit.email|escape:'html':'UTF-8'}{/if}" />
        </div>
      </div>

      <h4>{l s='Administrative state' d='Modules.Twizasolidarity.Admin'}</h4>
      <div class="row">
        <div class="col-lg-3">
          <label>{l s='Status' d='Modules.Twizasolidarity.Admin'}</label>
          <select class="form-control" name="status">
            {foreach from=$ts_statuses item=s}
              <option value="{$s.value|escape:'html':'UTF-8'}"{if ($ts_edit && $ts_edit.status == $s.value) || (!$ts_edit && $ts_default_status == $s.value)} selected="selected"{/if}>{$s.label|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
        </div>
        <div class="col-lg-3">
          <label>{l s='Active' d='Modules.Twizasolidarity.Admin'}</label>
          <select class="form-control" name="active">
            <option value="0"{if !$ts_edit || !$ts_edit.active} selected="selected"{/if}>{l s='No' d='Modules.Twizasolidarity.Admin'}</option>
            <option value="1"{if $ts_edit && $ts_edit.active} selected="selected"{/if}>{l s='Yes' d='Modules.Twizasolidarity.Admin'}</option>
          </select>
          <p class="help-block">{l s='Only a point whose status is "active" may be active.' d='Modules.Twizasolidarity.Admin'}</p>
        </div>
      </div>

      <h4>{l s='Translations' d='Modules.Twizasolidarity.Admin'}</h4>
      {foreach from=$ts_languages item=lang}
        <div class="row ts-lang-row">
          <div class="col-lg-4">
            <label>{l s='Name' d='Modules.Twizasolidarity.Admin'} [{$lang.iso_code|escape:'html':'UTF-8'}]{if $lang.is_default}<sup class="ts-required">*</sup>{/if}</label>
            <input type="text" class="form-control" name="name_{$lang.id_lang|intval}" {if $lang.is_default}required{/if}
                   value="{if isset($ts_edit_translations[$lang.id_lang])}{$ts_edit_translations[$lang.id_lang].name|escape:'html':'UTF-8'}{/if}" />
          </div>
          <div class="col-lg-4">
            <label>{l s='Short description' d='Modules.Twizasolidarity.Admin'} [{$lang.iso_code|escape:'html':'UTF-8'}]</label>
            <textarea class="form-control" rows="2" name="short_description_{$lang.id_lang|intval}">{if isset($ts_edit_translations[$lang.id_lang])}{$ts_edit_translations[$lang.id_lang].short_description|escape:'html':'UTF-8'}{/if}</textarea>
          </div>
          <div class="col-lg-4">
            <label>{l s='Customer instructions' d='Modules.Twizasolidarity.Admin'} [{$lang.iso_code|escape:'html':'UTF-8'}]</label>
            <textarea class="form-control" rows="2" name="customer_instructions_{$lang.id_lang|intval}">{if isset($ts_edit_translations[$lang.id_lang])}{$ts_edit_translations[$lang.id_lang].customer_instructions|escape:'html':'UTF-8'}{/if}</textarea>
          </div>
        </div>
      {/foreach}

      <div class="ts-form-actions">
        <button type="submit" name="submitTsSalesPoint" class="btn btn-primary">
          <i class="icon-save"></i> {l s='Save sales point' d='Modules.Twizasolidarity.Admin'}
        </button>
        <a class="btn btn-default" href="{$ts_form_action|escape:'html':'UTF-8'}">{l s='Cancel' d='Modules.Twizasolidarity.Admin'}</a>
      </div>
    </form>
  </div>
  {/if}

  {* ─────────────────── Opening hours + storage locations ─────────────────── *}
  {if $ts_can_edit && $ts_edit}

  <div class="panel">
    <div class="panel-heading"><i class="icon-time"></i> {l s='Opening hours' d='Modules.Twizasolidarity.Admin'}</div>
    <p class="ts-intro">
      {l s='One interval per weekday. Holidays, exceptions and split shifts are not supported yet.' d='Modules.Twizasolidarity.Admin'}
    </p>
    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-form">
      <input type="hidden" name="id_ts_sales_point" value="{$ts_edit.id_ts_sales_point|intval}" />
      <div class="table-responsive">
        <table class="table ts-table">
          <thead>
            <tr>
              <th>{l s='Day' d='Modules.Twizasolidarity.Admin'}</th>
              <th>{l s='Closed' d='Modules.Twizasolidarity.Admin'}</th>
              <th>{l s='Opens at' d='Modules.Twizasolidarity.Admin'}</th>
              <th>{l s='Closes at' d='Modules.Twizasolidarity.Admin'}</th>
            </tr>
          </thead>
          <tbody>
          {foreach from=$ts_weekdays item=d}
            <tr>
              <td class="ts-label">{$d.label|escape:'html':'UTF-8'}</td>
              <td>
                <input type="checkbox" name="closed_{$d.value|intval}" value="1"
                       {if isset($ts_edit_hours[$d.value]) && $ts_edit_hours[$d.value].is_closed} checked="checked"{/if} />
              </td>
              <td>
                <input type="time" class="form-control" name="opens_{$d.value|intval}"
                       value="{if isset($ts_edit_hours[$d.value]) && $ts_edit_hours[$d.value].opens_at}{$ts_edit_hours[$d.value].opens_at|truncate:5:''|escape:'html':'UTF-8'}{/if}" />
              </td>
              <td>
                <input type="time" class="form-control" name="closes_{$d.value|intval}"
                       value="{if isset($ts_edit_hours[$d.value]) && $ts_edit_hours[$d.value].closes_at}{$ts_edit_hours[$d.value].closes_at|truncate:5:''|escape:'html':'UTF-8'}{/if}" />
              </td>
            </tr>
          {/foreach}
          </tbody>
        </table>
      </div>
      <button type="submit" name="submitTsSalesPointHours" class="btn btn-primary">
        <i class="icon-save"></i> {l s='Save opening hours' d='Modules.Twizasolidarity.Admin'}
      </button>
    </form>
  </div>

  <div class="panel">
    <div class="panel-heading">
      <i class="icon-inbox"></i> {l s='Storage locations' d='Modules.Twizasolidarity.Admin'}
      <span class="badge">{$ts_edit_locations|@count}</span>
    </div>

    {if !$ts_edit.can_store_stock}
      <p class="ts-intro">
        <span class="ts-badge ts-warning">{l s='This sales point cannot store stock, so it has no storage locations.' d='Modules.Twizasolidarity.Admin'}</span>
      </p>
    {else}
      <div class="table-responsive">
        <table class="table ts-table">
          <thead>
            <tr>
              <th>{l s='Code' d='Modules.Twizasolidarity.Admin'}</th>
              <th>{l s='Name' d='Modules.Twizasolidarity.Admin'}</th>
              <th>{l s='Type' d='Modules.Twizasolidarity.Admin'}</th>
              <th>{l s='Sellable' d='Modules.Twizasolidarity.Admin'}</th>
              <th>{l s='Used by' d='Modules.Twizasolidarity.Admin'}</th>
              <th>{l s='Active' d='Modules.Twizasolidarity.Admin'}</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
          {foreach from=$ts_edit_locations item=loc}
            <tr>
              <td>
                <code>{$loc.code|escape:'html':'UTF-8'}</code>
                {if $loc.code == $ts_main_code}<span class="ts-badge ts-info">{l s='default' d='Modules.Twizasolidarity.Admin'}</span>{/if}
              </td>
              <td>{$loc.name|escape:'html':'UTF-8'}</td>
              <td>{$loc.location_type|escape:'html':'UTF-8'}</td>
              {* Derived from location_type. There is no is_sellable column. *}
              <td>
                {if $loc.sellable_by_type}
                  <span class="ts-badge ts-ok">{l s='Yes' d='Modules.Twizasolidarity.Admin'}</span>
                  {if !$loc.sellable_eligible_now}
                    <span class="ts-badge ts-info">{l s='not eligible yet' d='Modules.Twizasolidarity.Admin'}</span>
                  {/if}
                {else}
                  <span class="ts-badge ts-info">{l s='No' d='Modules.Twizasolidarity.Admin'}</span>
                {/if}
              </td>
              <td>
                {if $loc.is_used}
                  <span class="ts-badge ts-info">{l s='Referenced' d='Modules.Twizasolidarity.Admin'}</span>
                {else}
                  <span class="ts-badge ts-ok">{l s='Not used' d='Modules.Twizasolidarity.Admin'}</span>
                {/if}
              </td>
              <td>{if $loc.active}<span class="ts-badge ts-ok">{l s='Yes' d='Modules.Twizasolidarity.Admin'}</span>{else}<span class="ts-badge ts-warning">{l s='No' d='Modules.Twizasolidarity.Admin'}</span>{/if}</td>
              <td class="text-right ts-row-actions">
                <a class="btn btn-default btn-xs" href="{$ts_form_action|escape:'html':'UTF-8'}&edit={$ts_edit.id_ts_sales_point|intval}&edit_location={$loc.id_ts_storage_location|intval}"><i class="icon-pencil"></i></a>
                <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form">
                  <input type="hidden" name="id_ts_storage_location" value="{$loc.id_ts_storage_location|intval}" />
                  <input type="hidden" name="location_active" value="{if $loc.active}0{else}1{/if}" />
                  <button type="submit" name="submitTsLocationToggle" class="btn btn-default btn-xs">
                    {if $loc.active}{l s='Disable' d='Modules.Twizasolidarity.Admin'}{else}{l s='Enable' d='Modules.Twizasolidarity.Admin'}{/if}
                  </button>
                </form>
                {if $ts_can_delete && !$loc.is_used}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form"
                        onsubmit="return confirm('{l s='Permanently delete this record? This is only possible because nothing references it.' d='Modules.Twizasolidarity.Admin' js=1}');">
                    <input type="hidden" name="id_ts_storage_location" value="{$loc.id_ts_storage_location|intval}" />
                    <input type="hidden" name="confirm_delete" value="1" />
                    <button type="submit" name="submitTsLocationDelete" class="btn btn-danger btn-xs">
                      <i class="icon-trash"></i> {l s='Delete' d='Modules.Twizasolidarity.Admin'}
                    </button>
                  </form>
                {/if}
              </td>
            </tr>
          {foreachelse}
            <tr><td colspan="7">{l s='No storage location yet.' d='Modules.Twizasolidarity.Admin'}</td></tr>
          {/foreach}
          </tbody>
        </table>
      </div>

      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-form">
        <h4>{if $ts_edit_location}{l s='Edit storage location' d='Modules.Twizasolidarity.Admin'}{else}{l s='Add a storage location' d='Modules.Twizasolidarity.Admin'}{/if}</h4>
        <input type="hidden" name="id_ts_sales_point" value="{$ts_edit.id_ts_sales_point|intval}" />
        <input type="hidden" name="id_ts_storage_location" value="{if $ts_edit_location}{$ts_edit_location.id_ts_storage_location|intval}{else}0{/if}" />
        <div class="row">
          <div class="col-lg-3">
            <label>{l s='Code' d='Modules.Twizasolidarity.Admin'} <sup class="ts-required">*</sup></label>
            <input type="text" class="form-control" name="location_code" required value="{if $ts_edit_location}{$ts_edit_location.code|escape:'html':'UTF-8'}{/if}" />
          </div>
          <div class="col-lg-3">
            <label>{l s='Type' d='Modules.Twizasolidarity.Admin'}</label>
            <select class="form-control" name="location_type">
              {foreach from=$ts_location_types item=lt}
                <option value="{$lt.value|escape:'html':'UTF-8'}"{if $ts_edit_location && $ts_edit_location.location_type == $lt.value} selected="selected"{/if}>{$lt.label|escape:'html':'UTF-8'}</option>
              {/foreach}
            </select>
            <p class="help-block">{l s='Only "Sellable stock" contributes to availability. Display, quarantine, damaged and returns never do.' d='Modules.Twizasolidarity.Admin'}</p>
          </div>
          <div class="col-lg-2">
            <label>{l s='Position' d='Modules.Twizasolidarity.Admin'}</label>
            <input type="number" class="form-control" name="location_position" min="0" value="{if $ts_edit_location}{$ts_edit_location.position|intval}{else}0{/if}" />
          </div>
          <div class="col-lg-2">
            <label>{l s='Active' d='Modules.Twizasolidarity.Admin'}</label>
            <select class="form-control" name="location_active">
              <option value="1"{if !$ts_edit_location || $ts_edit_location.active} selected="selected"{/if}>{l s='Yes' d='Modules.Twizasolidarity.Admin'}</option>
              <option value="0"{if $ts_edit_location && !$ts_edit_location.active} selected="selected"{/if}>{l s='No' d='Modules.Twizasolidarity.Admin'}</option>
            </select>
          </div>
        </div>
        <div class="row ts-lang-row">
          {foreach from=$ts_languages item=lang}
            <div class="col-lg-4">
              <label>{l s='Name' d='Modules.Twizasolidarity.Admin'} [{$lang.iso_code|escape:'html':'UTF-8'}]{if $lang.is_default}<sup class="ts-required">*</sup>{/if}</label>
              <input type="text" class="form-control" name="location_name_{$lang.id_lang|intval}" {if $lang.is_default}required{/if}
                     value="{if $ts_edit_location && isset($ts_edit_location.names[$lang.id_lang])}{$ts_edit_location.names[$lang.id_lang]|escape:'html':'UTF-8'}{/if}" />
            </div>
          {/foreach}
        </div>
        <button type="submit" name="submitTsLocation" class="btn btn-primary">
          <i class="icon-save"></i> {l s='Save storage location' d='Modules.Twizasolidarity.Admin'}
        </button>
      </form>
    {/if}
  </div>

  {* ── Who may work in this building (P17-D6, extended by the selling gate) ──

     AN AUTHORIZATION IS NOT A ROLE. An employee's PrestaShop profile says what
     kind of work they do; this says which building they may do it in. Deriving
     one from the other would mean renaming a profile silently changes who can
     receive goods — or, since the selling gate, who can take money.

     Everything here is per point, on that point's own page, for the same
     reason the kiosks are. *}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-user"></i> {l s='Who may operate this sales point' d='Modules.Twizasolidarity.Admin'}
      <span class="badge">{$ts_edit_operators|@count}</span>
    </div>

    <p class="ts-intro">
      {l s='An authorization lets one employee work in one building: see what is there, open and close a receiving session, sell over the counter, and open and close the till. One grant covers all of them. It is not a job title — a profile says what kind of work somebody does, this says where they may do it.' d='Modules.Twizasolidarity.Admin'}
    </p>

    {if $ts_edit.can_sell_in_store && $ts_edit_operators|@count == 0}
      <p class="ts-intro">
        <span class="ts-badge ts-warning">
          {l s='This counter may sell and nobody is authorized here, so no sale can be rung. The health screen reports it too.' d='Modules.Twizasolidarity.Admin'}
        </span>
      </p>
    {/if}

    {if $ts_edit_operators|@count == 0}
      <p class="ts-intro">
        <span class="ts-badge">{l s='Nobody is authorized here yet.' d='Modules.Twizasolidarity.Admin'}</span>
      </p>
    {else}
      <div class="table-responsive">
        <table class="table ts-table">
          <thead><tr>
            <th>{l s='Employee' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Granted' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Granted by' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Note' d='Modules.Twizasolidarity.Admin'}</th>
            {if $ts_may_administer_access}<th>{l s='Actions' d='Modules.Twizasolidarity.Admin'}</th>{/if}
          </tr></thead>
          <tbody>
            {foreach from=$ts_edit_operators item=operator}
              <tr>
                <td>{$operator.who|escape:'html':'UTF-8'}</td>
                <td>{if $operator.granted_at}{$operator.granted_at|escape:'html':'UTF-8'}{else}&mdash;{/if}</td>
                <td>{if $operator.granted_by}{$operator.granted_by|escape:'html':'UTF-8'}{else}&mdash;{/if}</td>
                <td>{if $operator.note}{$operator.note|escape:'html':'UTF-8'}{else}&mdash;{/if}</td>
                {if $ts_may_administer_access}
                  <td>
                    {* A withdrawal needs a REASON, because the row is kept and
                       a kept row with no reason answers nothing later. *}
                    <form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}&amp;id_ts_sales_point={$ts_edit.id_ts_sales_point|intval}&amp;updatets_sales_point=1" class="form-inline">
                      <input type="hidden" name="id_ts_sales_point" value="{$ts_edit.id_ts_sales_point|intval}" />
                      <input type="hidden" name="revoke_id_employee" value="{$operator.id_employee|intval}" />
                      <input type="text" name="revoke_reason" class="form-control input-sm"
                             placeholder="{l s='Why' d='Modules.Twizasolidarity.Admin'}" required />
                      <button type="submit" name="submitTsSalesPointRevoke" class="btn btn-default btn-sm">
                        {l s='Withdraw' d='Modules.Twizasolidarity.Admin'}
                      </button>
                    </form>
                  </td>
                {/if}
              </tr>
            {/foreach}
          </tbody>
        </table>
      </div>
    {/if}

    {if $ts_may_administer_access}
      {if $ts_grant_candidates|@count == 0}
        <p class="ts-intro">
          <span class="ts-badge">{l s='Every active employee is already authorized here.' d='Modules.Twizasolidarity.Admin'}</span>
        </p>
      {else}
        <form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}&amp;id_ts_sales_point={$ts_edit.id_ts_sales_point|intval}&amp;updatets_sales_point=1" class="form-horizontal">
          <input type="hidden" name="id_ts_sales_point" value="{$ts_edit.id_ts_sales_point|intval}" />

          <div class="form-group">
            <label class="control-label col-lg-3">{l s='Authorize an employee' d='Modules.Twizasolidarity.Admin'}</label>
            <div class="col-lg-5">
              <select name="grant_id_employee" class="form-control" required>
                {foreach from=$ts_grant_candidates item=candidate}
                  <option value="{$candidate.id_employee|intval}">{$candidate.who|escape:'html':'UTF-8'}</option>
                {/foreach}
              </select>
            </div>
          </div>

          <div class="form-group">
            <label class="control-label col-lg-3">{l s='Note' d='Modules.Twizasolidarity.Admin'}</label>
            <div class="col-lg-5">
              <input type="text" name="grant_note" class="form-control" maxlength="255" />
              <p class="help-block">
                {l s='Why this person, in a few words. It is read months later by somebody asking how they came to have access.' d='Modules.Twizasolidarity.Admin'}
              </p>
            </div>
          </div>

          <button type="submit" name="submitTsSalesPointGrant" class="btn btn-primary">
            {l s='Grant access to this sales point' d='Modules.Twizasolidarity.Admin'}
          </button>
        </form>
      {/if}
    {else}
      <p class="ts-intro">
        {l s='Your profile can read this list but not change it. Granting access is an administrative act.' d='Modules.Twizasolidarity.Admin'}
      </p>
    {/if}
  </div>

  {* ── The machines standing in this showroom (P18) ──
     A kiosk belongs to a place, so it is registered on that place's page —
     not on a national list nobody opens to do anything. *}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-desktop"></i> {l s='Kiosks in this sales point' d='Modules.Twizasolidarity.Admin'}
      <span class="badge">{$ts_edit_devices|@count}</span>
    </div>

    <p class="ts-intro">
      {l s='A kiosk is a machine a visitor uses to browse this showroom and build their own order. Its key is what every order it takes will name, so the key is generated here and never changed afterwards: renaming it would detach every order that machine ever served from the record that explains it.' d='Modules.Twizasolidarity.Admin'}
    </p>

    {if $ts_edit_devices|@count == 0}
      <p class="ts-intro">
        <span class="ts-badge">{l s='No kiosk is registered here yet.' d='Modules.Twizasolidarity.Admin'}</span>
      </p>
    {else}
      <div class="table-responsive">
        <table class="table ts-table">
          <thead><tr>
            <th>{l s='Key' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Name' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Last seen' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Actions' d='Modules.Twizasolidarity.Admin'}</th>
          </tr></thead>
          <tbody>
            {foreach from=$ts_edit_devices item=device}
              <tr>
                <td><code>{$device.device_key|escape:'html':'UTF-8'}</code></td>
                <td>{$device.label|escape:'html':'UTF-8'}</td>
                <td>
                  {if $device.device_status == 'active' && $device.active}
                    <span class="ts-badge ts-ok">{l s='In service' d='Modules.Twizasolidarity.Admin'}</span>
                  {else}
                    <span class="ts-badge ts-warning">{$ts_device_status_labels[$device.device_status]|default:$device.device_status|escape:'html':'UTF-8'}</span>
                  {/if}
                </td>
                <td>
                  {if $device.last_seen_at}
                    {$device.last_seen_at|escape:'html':'UTF-8'}
                  {else}
                    <span class="text-muted">{l s='never' d='Modules.Twizasolidarity.Admin'}</span>
                  {/if}
                </td>
                <td>
                  {if $ts_can_edit}
                    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
                      <input type="hidden" name="id_ts_sales_point" value="{$ts_edit.id_ts_sales_point|intval}" />
                      <input type="hidden" name="id_ts_kiosk_device" value="{$device.id_ts_kiosk_device|intval}" />
                      <select class="form-control" name="device_status">
                        {foreach from=$ts_device_statuses item=st}
                          <option value="{$st.value|escape:'html':'UTF-8'}"{if $device.device_status == $st.value} selected="selected"{/if}>{$st.label|escape:'html':'UTF-8'}</option>
                        {/foreach}
                      </select>
                      <button type="submit" name="submitTsKioskDeviceStatus" class="btn btn-default">
                        {l s='Change status' d='Modules.Twizasolidarity.Admin'}
                      </button>
                    </form>
                  {else}
                    <span class="text-muted">—</span>
                  {/if}
                </td>
              </tr>
            {/foreach}
          </tbody>
        </table>
      </div>
    {/if}

    {if $ts_can_edit}
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
        <input type="hidden" name="id_ts_sales_point" value="{$ts_edit.id_ts_sales_point|intval}" />
        <input type="hidden" name="device_id_ts_sales_point" value="{$ts_edit.id_ts_sales_point|intval}" />
        <input type="hidden" name="id_ts_kiosk_device" value="0" />
        <div class="row">
          <div class="col-lg-5">
            <label>{l s='Name' d='Modules.Twizasolidarity.Admin'} <sup class="ts-required">*</sup></label>
            <input type="text" class="form-control" name="device_label" required
                   placeholder="{l s='Kiosk by the entrance' d='Modules.Twizasolidarity.Admin'}" />
          </div>
          <div class="col-lg-3">
            <label>{l s='Status' d='Modules.Twizasolidarity.Admin'}</label>
            <select class="form-control" name="device_status">
              {foreach from=$ts_device_statuses item=st}
                <option value="{$st.value|escape:'html':'UTF-8'}"{if $ts_device_default_status == $st.value} selected="selected"{/if}>{$st.label|escape:'html':'UTF-8'}</option>
              {/foreach}
            </select>
            <p class="help-block">{l s='A new kiosk starts registered but not in service. Put it in service when it is actually standing on the floor.' d='Modules.Twizasolidarity.Admin'}</p>
          </div>
          <div class="col-lg-2">
            <label>{l s='In service' d='Modules.Twizasolidarity.Admin'}</label>
            <select class="form-control" name="device_active">
              <option value="0" selected="selected">{l s='No' d='Modules.Twizasolidarity.Admin'}</option>
              <option value="1">{l s='Yes' d='Modules.Twizasolidarity.Admin'}</option>
            </select>
          </div>
        </div>
        <button type="submit" name="submitTsKioskDevice" class="btn btn-primary">
          <i class="icon-save"></i> {l s='Register kiosk' d='Modules.Twizasolidarity.Admin'}
        </button>
      </form>
    {/if}
  </div>

  {/if}

</div>
