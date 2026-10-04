{*
 * TWIZA Solidarity — cooperative administration.
 * Listing, filters, create/edit, activate, archive. No hard delete.
 *}

<div class="ts-admin ts-coop">

  <div class="panel">
    <div class="panel-heading">
      <i class="icon-group"></i> {l s='Cooperatives' d='Modules.Twizasolidarity.Admin'}
      <span class="badge">{$ts_count|intval}</span>
      {if $ts_can_edit}
        <a class="btn btn-primary btn-xs pull-right" href="{$ts_form_action|escape:'html':'UTF-8'}&add=1">
          <i class="icon-plus"></i> {l s='Add a cooperative' d='Modules.Twizasolidarity.Admin'}
        </a>
      {/if}
    </div>
    <p class="ts-intro">
      {l s='A cooperative is a supply counterparty, not a storefront. Product offers, purchase prices and stock arrive in later phases.' d='Modules.Twizasolidarity.Admin'}
    </p>

    {* ─────────────── Filters ─────────────── *}
    <form method="get" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-filter-form">
      <div class="row">
        <div class="col-lg-3">
          <label>{l s='Search' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="filter_search" value="{$ts_filters.search|escape:'html':'UTF-8'}"
                 placeholder="{l s='Code, legal name or display name' d='Modules.Twizasolidarity.Admin'}" />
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
          <label>{l s='Verification' d='Modules.Twizasolidarity.Admin'}</label>
          <select class="form-control" name="filter_verification">
            <option value="">{l s='All' d='Modules.Twizasolidarity.Admin'}</option>
            {foreach from=$ts_verifications item=v}
              <option value="{$v.value|escape:'html':'UTF-8'}"{if $ts_filters.verification == $v.value} selected="selected"{/if}>{$v.label|escape:'html':'UTF-8'}</option>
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
        <div class="col-lg-2 ts-filter-actions">
          <label class="ts-checkbox">
            <input type="checkbox" name="filter_broken_link" value="1"{if $ts_filters.broken_link} checked="checked"{/if} />
            {l s='Broken link only' d='Modules.Twizasolidarity.Admin'}
          </label>
          <button type="submit" class="btn btn-default"><i class="icon-search"></i> {l s='Filter' d='Modules.Twizasolidarity.Admin'}</button>
        </div>
      </div>
    </form>

    {* ─────────────── Listing ─────────────── *}
    <div class="table-responsive">
      <table class="table ts-table">
        <thead>
          <tr>
            <th>{l s='Code' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Name' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Region' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='City' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Verification' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Active' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='External link' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Updated' d='Modules.Twizasolidarity.Admin'}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
        {foreach from=$ts_cooperatives item=c}
          <tr>
            <td><code>{$c.code|escape:'html':'UTF-8'}</code></td>
            <td>
              {if $c.display_name}{$c.display_name|escape:'html':'UTF-8'}{else}<span class="ts-muted">{$c.legal_name|escape:'html':'UTF-8'}</span>{/if}
            </td>
            <td>{$c.region_name|escape:'html':'UTF-8'}</td>
            <td>{if $c.city_name}{$c.city_name|escape:'html':'UTF-8'}{else}<span class="ts-muted">—</span>{/if}</td>
            <td>
              <span class="ts-badge ts-status-{$c.status|escape:'html':'UTF-8'}">
                {if isset($ts_status_labels[$c.status])}{$ts_status_labels[$c.status]|escape:'html':'UTF-8'}{else}{$c.status|escape:'html':'UTF-8'}{/if}
              </span>
            </td>
            <td>
              <span class="ts-badge ts-verification-{$c.verification_status|escape:'html':'UTF-8'}">
                {if isset($ts_verification_labels[$c.verification_status])}{$ts_verification_labels[$c.verification_status]|escape:'html':'UTF-8'}{else}{$c.verification_status|escape:'html':'UTF-8'}{/if}
              </span>
            </td>
            <td>{if $c.active}<span class="ts-badge ts-ok">{l s='Yes' d='Modules.Twizasolidarity.Admin'}</span>{else}<span class="ts-badge ts-warning">{l s='No' d='Modules.Twizasolidarity.Admin'}</span>{/if}</td>
            <td>
              {if !$c.external_source}
                <span class="ts-muted">{l s='None' d='Modules.Twizasolidarity.Admin'}</span>
              {elseif $c.external_broken}
                <span class="ts-badge ts-warning">{l s='Broken' d='Modules.Twizasolidarity.Admin'} ({$c.external_source|escape:'html':'UTF-8'}#{$c.external_id|intval})</span>
              {else}
                {* Where this row came from, not a pointer to follow: the
                   source module was retired on purpose once its 195
                   cooperatives had been migrated here. A green pill read as
                   "link healthy", which is a claim about a module that no
                   longer exists. *}
                <span class="ts-muted ts-origin">{$c.external_source|escape:'html':'UTF-8'}#{$c.external_id|intval}</span>
              {/if}
            </td>
            <td class="ts-date"><span>{$c.updated_at|substr:0:10|escape:'html':'UTF-8'}</span> <small class="ts-muted">{$c.updated_at|substr:11:5|escape:'html':'UTF-8'}</small></td>
            <td class="text-right ts-row-actions">
              <a class="btn btn-default btn-xs" href="{$ts_form_action|escape:'html':'UTF-8'}&edit={$c.id_ts_cooperative|intval}"><i class="icon-pencil"></i></a>
              {* Its public page; for a demonstration partner, an employee's preview. *}
              <a class="btn btn-default btn-xs" href="{$c.public_url|escape:'html':'UTF-8'}" target="_blank" rel="noopener"
                 title="{if $c.is_demo}{l s='Preview its page (not public)' d='Modules.Twizasolidarity.Admin'}{else}{l s='Its public page' d='Modules.Twizasolidarity.Admin'}{/if}"><i class="icon-eye"></i></a>
              {if $ts_can_edit}
                <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form">
                  <input type="hidden" name="id_ts_cooperative" value="{$c.id_ts_cooperative|intval}" />
                  <input type="hidden" name="active" value="{if $c.active}0{else}1{/if}" />
                  <button type="submit" name="submitTsCooperativeToggle" class="btn btn-default btn-xs">
                    {if $c.active}{l s='Deactivate' d='Modules.Twizasolidarity.Admin'}{else}{l s='Activate' d='Modules.Twizasolidarity.Admin'}{/if}
                  </button>
                </form>
                {if $c.status != 'archived'}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form"
                        onsubmit="return confirm('{l s='Archive this cooperative? Nothing is deleted.' d='Modules.Twizasolidarity.Admin' js=1}');">
                    <input type="hidden" name="id_ts_cooperative" value="{$c.id_ts_cooperative|intval}" />
                    <button type="submit" name="submitTsCooperativeArchive" class="btn btn-default btn-xs">
                      <i class="icon-archive"></i> {l s='Archive' d='Modules.Twizasolidarity.Admin'}
                    </button>
                  </form>
                {/if}
              {/if}
            </td>
          </tr>
        {foreachelse}
          <tr><td colspan="10">{l s='No cooperative matches these filters.' d='Modules.Twizasolidarity.Admin'}</td></tr>
        {/foreach}
        </tbody>
      </table>
    </div>

    {* The pager states the window before it offers to move it: a reader
       who filtered down to three cooperatives needs to see that it is
       three, not count the rows. Every active filter travels in the
       links, so page two is page two of the same search. *}
    <div class="ts-pager">
      <span class="ts-pager-state">
        {if $ts_count > 0}
          {l s='Cooperatives %first% to %last% of %total%' sprintf=['%first%' => ($ts_page - 1) * $ts_page_size + 1, '%last%' => ($ts_page - 1) * $ts_page_size + $ts_shown, '%total%' => $ts_count] d='Modules.Twizasolidarity.Admin'}
        {/if}
      </span>

      {if $ts_page_count > 1}
        <span class="ts-pager-nav">
          {if $ts_page > 1}
            <a class="btn btn-default btn-sm" href="{$ts_page_url|escape:'html':'UTF-8'}&amp;coop_page={$ts_page - 1}">{l s='Previous' d='Modules.Twizasolidarity.Admin'}</a>
          {else}
            <span class="btn btn-default btn-sm disabled">{l s='Previous' d='Modules.Twizasolidarity.Admin'}</span>
          {/if}

          <span class="ts-pager-page">
            {l s='Page %page% of %pages%' sprintf=['%page%' => $ts_page, '%pages%' => $ts_page_count] d='Modules.Twizasolidarity.Admin'}
          </span>

          {if $ts_page < $ts_page_count}
            <a class="btn btn-default btn-sm" href="{$ts_page_url|escape:'html':'UTF-8'}&amp;coop_page={$ts_page + 1}">{l s='Next' d='Modules.Twizasolidarity.Admin'}</a>
          {else}
            <span class="btn btn-default btn-sm disabled">{l s='Next' d='Modules.Twizasolidarity.Admin'}</span>
          {/if}
        </span>
      {/if}
    </div>

    <p class="ts-intro ts-delete-note">
      <i class="icon-info-circle"></i>
      {l s='There is no delete action. Archiving keeps the record and its history, which later phases will depend on.' d='Modules.Twizasolidarity.Admin'}
    </p>
  </div>

  {* ─────────────── Create / edit form ─────────────── *}
  {if $ts_can_edit && $ts_show_form}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-edit"></i>
      {if $ts_edit}{l s='Edit cooperative' d='Modules.Twizasolidarity.Admin'}{else}{l s='New cooperative' d='Modules.Twizasolidarity.Admin'}{/if}
    </div>

    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-form">
      <input type="hidden" name="id_ts_cooperative" value="{if $ts_edit}{$ts_edit.id_ts_cooperative|intval}{else}0{/if}" />

      <h4>{l s='Identity' d='Modules.Twizasolidarity.Admin'}</h4>
      <div class="row">
        <div class="col-lg-3">
          <label>{l s='Code' d='Modules.Twizasolidarity.Admin'} <sup class="ts-required">*</sup></label>
          <input type="text" class="form-control" name="code" required value="{if $ts_edit}{$ts_edit.code|escape:'html':'UTF-8'}{/if}" />
          <p class="help-block">{l s='Stable identifier, A-Z 0-9 dash underscore.' d='Modules.Twizasolidarity.Admin'}</p>
        </div>
        <div class="col-lg-5">
          <label>{l s='Legal name' d='Modules.Twizasolidarity.Admin'} <sup class="ts-required">*</sup></label>
          <input type="text" class="form-control" name="legal_name" required value="{if $ts_edit}{$ts_edit.legal_name|escape:'html':'UTF-8'}{/if}" />
        </div>
        <div class="col-lg-4">
          <label>{l s='Display name fallback' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="display_name_fallback" value="{if $ts_edit}{$ts_edit.display_name_fallback|escape:'html':'UTF-8'}{/if}" />
        </div>
      </div>

      <div class="row">
        <div class="col-lg-3">
          <label>{l s='Registration number' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="registration_number" value="{if $ts_edit && $ts_edit.registration_number}{$ts_edit.registration_number|escape:'html':'UTF-8'}{/if}" />
        </div>
        <div class="col-lg-3">
          <label>{l s='Tax identifier' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="tax_identifier" value="{if $ts_edit && $ts_edit.tax_identifier}{$ts_edit.tax_identifier|escape:'html':'UTF-8'}{/if}" />
        </div>
        <div class="col-lg-3">
          <label>{l s='ICE' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="ice" value="{if $ts_edit && $ts_edit.ice}{$ts_edit.ice|escape:'html':'UTF-8'}{/if}" />
        </div>
      </div>

      <h4>{l s='Contact' d='Modules.Twizasolidarity.Admin'}</h4>
      <div class="row">
        <div class="col-lg-3">
          <label>{l s='Phone' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="phone" value="{if $ts_edit && $ts_edit.phone}{$ts_edit.phone|escape:'html':'UTF-8'}{/if}" />
        </div>
        <div class="col-lg-3">
          <label>{l s='Email' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="email" class="form-control" name="email" value="{if $ts_edit && $ts_edit.email}{$ts_edit.email|escape:'html':'UTF-8'}{/if}" />
        </div>
        <div class="col-lg-3">
          <label>{l s='Website' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="website" value="{if $ts_edit && $ts_edit.website}{$ts_edit.website|escape:'html':'UTF-8'}{/if}" />
        </div>
        <div class="col-lg-3">
          <label>{l s='Postal code' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="postal_code" value="{if $ts_edit && $ts_edit.postal_code}{$ts_edit.postal_code|escape:'html':'UTF-8'}{/if}" />
        </div>
      </div>
      <div class="row">
        <div class="col-lg-6">
          <label>{l s='Address line 1' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="address_line1" value="{if $ts_edit && $ts_edit.address_line1}{$ts_edit.address_line1|escape:'html':'UTF-8'}{/if}" />
        </div>
        <div class="col-lg-6">
          <label>{l s='Address line 2' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="address_line2" value="{if $ts_edit && $ts_edit.address_line2}{$ts_edit.address_line2|escape:'html':'UTF-8'}{/if}" />
        </div>
      </div>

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
          <p class="help-block ts-coord-note">{l s='Province and city must belong to the selected region.' d='Modules.Twizasolidarity.Admin'}</p>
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
          {* What this partner IS. 76 of the 196 have never said, and their
             page says nothing rather than calling them a cooperative. *}
          <label>{l s='Kind of partner' d='Modules.Twizasolidarity.Admin'}</label>
          <select class="form-control" name="partner_kind">
            {foreach from=$ts_kinds item=k}
              <option value="{$k.value|escape:'html':'UTF-8'}"{if ($ts_edit && $ts_edit.partner_kind == $k.value) || (!$ts_edit && $ts_default_kind == $k.value)} selected="selected"{/if}>{$k.label|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
          <p class="help-block">{l s='Shown above the name on the public page. Leave « Partenaire TWIZA » until you know.' d='Modules.Twizasolidarity.Admin'}</p>
        </div>
        <div class="col-lg-3">
          <label>{l s='Verification' d='Modules.Twizasolidarity.Admin'}</label>
          <select class="form-control" name="verification_status">
            {foreach from=$ts_verifications item=v}
              <option value="{$v.value|escape:'html':'UTF-8'}"{if ($ts_edit && $ts_edit.verification_status == $v.value) || (!$ts_edit && $ts_default_verification == $v.value)} selected="selected"{/if}>{$v.label|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
        </div>
        <div class="col-lg-3">
          <label>{l s='Active' d='Modules.Twizasolidarity.Admin'}</label>
          <select class="form-control" name="active">
            <option value="0"{if !$ts_edit || !$ts_edit.active} selected="selected"{/if}>{l s='No' d='Modules.Twizasolidarity.Admin'}</option>
            <option value="1"{if $ts_edit && $ts_edit.active} selected="selected"{/if}>{l s='Yes' d='Modules.Twizasolidarity.Admin'}</option>
          </select>
          <p class="help-block">{l s='Only an approved cooperative can be active.' d='Modules.Twizasolidarity.Admin'}</p>
        </div>
      </div>

      <h4>{l s='External link (optional)' d='Modules.Twizasolidarity.Admin'}</h4>
      <div class="row">
        <div class="col-lg-3">
          <label>{l s='External source' d='Modules.Twizasolidarity.Admin'}</label>
          <select class="form-control" name="external_source">
            <option value="">{l s='None' d='Modules.Twizasolidarity.Admin'}</option>
            {foreach from=$ts_sources item=s}
              <option value="{$s.value|escape:'html':'UTF-8'}"{if $ts_edit && $ts_edit.external_source == $s.value} selected="selected"{/if}>{$s.label|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
        </div>
        <div class="col-lg-3">
          <label>{l s='External id' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="number" class="form-control" name="external_id" min="0" value="{if $ts_edit && $ts_edit.external_id}{$ts_edit.external_id|intval}{/if}" />
        </div>
        <div class="col-lg-6">
          <div class="alert alert-info ts-link-note">
            <strong>{l s='This link is informational only.' d='Modules.Twizasolidarity.Admin'}</strong><br />
            {l s='It is NOT synchronised. Nothing is imported automatically, no data is ever copied from the legacy record, and that record is never modified or deleted. If the legacy module is uninstalled, this link simply becomes broken and is reported as a warning.' d='Modules.Twizasolidarity.Admin'}
          </div>

          {if $ts_edit}
            <p class="ts-link-state">
              {l s='Current link state:' d='Modules.Twizasolidarity.Admin'}
              {if $ts_edit_link.state == 'linked'}
                <span class="ts-badge ts-ok">{l s='Link exists' d='Modules.Twizasolidarity.Admin'}</span>
                {if $ts_edit_link.legacy_name}<code>{$ts_edit_link.legacy_name|escape:'html':'UTF-8'}</code>{/if}
              {elseif $ts_edit_link.state == 'broken'}
                <span class="ts-badge ts-warning">{l s='Link broken — the legacy record no longer exists' d='Modules.Twizasolidarity.Admin'}</span>
              {elseif $ts_edit_link.state == 'source_only'}
                <span class="ts-badge ts-info">{l s='Source recorded, no id yet' d='Modules.Twizasolidarity.Admin'}</span>
              {elseif $ts_edit_link.state == 'unresolvable'}
                <span class="ts-badge ts-info">{l s='Source cannot be checked automatically' d='Modules.Twizasolidarity.Admin'}</span>
              {else}
                <span class="ts-badge ts-info">{l s='Record not linked' d='Modules.Twizasolidarity.Admin'}</span>
              {/if}
            </p>
          {/if}
        </div>
      </div>

      <h4>{l s='Translations' d='Modules.Twizasolidarity.Admin'}</h4>
      {foreach from=$ts_languages item=lang}
        <div class="row ts-lang-row">
          <div class="col-lg-4">
            <label>
              {l s='Display name' d='Modules.Twizasolidarity.Admin'} [{$lang.iso_code|escape:'html':'UTF-8'}]
              {if $lang.is_default}<sup class="ts-required">*</sup>{/if}
            </label>
            <input type="text" class="form-control" name="display_name_{$lang.id_lang|intval}" {if $lang.is_default}required{/if}
                   value="{if isset($ts_edit_translations[$lang.id_lang])}{$ts_edit_translations[$lang.id_lang].display_name|escape:'html':'UTF-8'}{/if}" />
          </div>
          <div class="col-lg-8">
            <label>{l s='Short description' d='Modules.Twizasolidarity.Admin'} [{$lang.iso_code|escape:'html':'UTF-8'}]</label>
            <textarea class="form-control" rows="2" name="short_description_{$lang.id_lang|intval}">{if isset($ts_edit_translations[$lang.id_lang])}{$ts_edit_translations[$lang.id_lang].short_description|escape:'html':'UTF-8'}{/if}</textarea>
          </div>
        </div>
      {/foreach}

      <div class="ts-form-actions">
        <button type="submit" name="submitTsCooperative" class="btn btn-primary">
          <i class="icon-save"></i> {l s='Save cooperative' d='Modules.Twizasolidarity.Admin'}
        </button>
        <a class="btn btn-default" href="{$ts_form_action|escape:'html':'UTF-8'}">{l s='Cancel' d='Modules.Twizasolidarity.Admin'}</a>
      </div>
    </form>
  </div>
  {/if}

</div>

{* ═══════════════════════════════════════════════════════════════════════════
   SSP-2B — MARKETPLACE CAPABILITIES FOR ONE COOPERATIVE

   Employee-only. One capability per submission: there is deliberately no
   grant-all button and no "super vendor" preset, because a permission that can
   be handed over in one click is a permission nobody weighed (ADR-231).
   ═══════════════════════════════════════════════════════════════════════════ *}
{if isset($ts_capabilities) && $ts_capabilities.available}
<div class="panel">
  <div class="panel-heading">
    <i class="icon-key"></i>
    {l s='Marketplace capabilities' d='Modules.Twizasolidarity.Admin'}
  </div>

  <p class="help-block">
    {l s='What this cooperative may do. Blank means it is on marketplace terms — the default is held in code, and a row exists here only where TWIZA has deliberately decided otherwise.' d='Modules.Twizasolidarity.Admin'}
  </p>

  <table class="table">
    <thead>
      <tr>
        <th>{l s='Capability' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Marketplace default' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Override' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Effective' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Delegable' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Changed by' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Change' d='Modules.Twizasolidarity.Admin'}</th>
      </tr>
    </thead>
    <tbody>
      {foreach from=$ts_capabilities.rows item=cap}
      <tr>
        <td><code>{$cap.capability|escape:'html':'UTF-8'}</code></td>
        <td>{if $cap.default}{l s='granted' d='Modules.Twizasolidarity.Admin'}{else}{l s='withheld' d='Modules.Twizasolidarity.Admin'}{/if}</td>
        <td>{$cap.override|escape:'html':'UTF-8'}</td>
        <td>
          {if $cap.effective}<span class="badge badge-success">{l s='yes' d='Modules.Twizasolidarity.Admin'}</span>
          {else}<span class="badge">{l s='no' d='Modules.Twizasolidarity.Admin'}</span>{/if}
          <small>({$cap.source|escape:'html':'UTF-8'})</small>
        </td>
        <td>
          {if $cap.delegable}{l s='yes' d='Modules.Twizasolidarity.Admin'}
          {else}<strong>{l s='NEVER — TWIZA authority' d='Modules.Twizasolidarity.Admin'}</strong>{/if}
        </td>
        <td><small>{if $cap.granted_by_employee}#{$cap.granted_by_employee|escape:'html':'UTF-8'} {$cap.updated_at|escape:'html':'UTF-8'}{/if}</small></td>
        <td>
          <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
            <input type="hidden" name="id_ts_cooperative" value="{$ts_capabilities.id_ts_cooperative|escape:'html':'UTF-8'}" />
            <input type="hidden" name="ts_capability" value="{$cap.capability|escape:'html':'UTF-8'}" />
            <select name="ts_override_state">
              {foreach from=$ts_capabilities.states key=state item=label}
                <option value="{$state|escape:'html':'UTF-8'}"{if $state == $cap.override} selected="selected"{/if}>{$label|escape:'html':'UTF-8'}</option>
              {/foreach}
            </select>
            <input type="text" name="ts_override_reason" placeholder="{l s='Reason' d='Modules.Twizasolidarity.Admin'}" />
            <button type="submit" name="submitTsCapability" class="btn btn-default">
              {l s='Apply' d='Modules.Twizasolidarity.Admin'}
            </button>
          </form>
        </td>
      </tr>
      {/foreach}
    </tbody>
  </table>

  <p class="help-block">
    {l s='A capability marked NEVER cannot be granted to a cooperative by any override. TWIZA may extend a vendor\'s permissions; it may not extend them into its own authority.' d='Modules.Twizasolidarity.Admin'}
  </p>
</div>
{/if}

{* ═══════════════════════════════════════════════════════════════════════════
   THE PARTNER'S ROLE — who referred it, and which point it runs.

   Profils Twiza.xlsx names seven roles; three supply nothing. What makes them
   readable is two facts the file asks TWIZA to record: « l'origine du
   référencement », and the partner that runs a sales point. One field per
   submission, like the capabilities above. No money on this panel.
   ═══════════════════════════════════════════════════════════════════════════ *}
{if isset($ts_role) && $ts_role.available}
<div class="panel">
  <div class="panel-heading">
    <i class="icon-sitemap"></i>
    {l s='Role and links' d='Modules.Twizasolidarity.Admin'}
    <span class="badge">{$ts_role.kind_label|escape:'html':'UTF-8'}</span>
  </div>

  {if !$ts_role.supplies}
    <p class="alert alert-info">
      {l s='This partner supplies nothing to TWIZA: no offer can be approved in its name, and it has no page in the public directory.' d='Modules.Twizasolidarity.Admin'}
    </p>
  {/if}

  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_cooperative={$ts_role.id_ts_cooperative|intval}&amp;update" class="form-inline">
    <input type="hidden" name="id_ts_cooperative" value="{$ts_role.id_ts_cooperative|intval}" />
    <label>{l s='Referred by' d='Modules.Twizasolidarity.Admin'}</label>
    <select name="ts_referred_by" class="form-control">
      <option value="0">{l s='Nobody recorded' d='Modules.Twizasolidarity.Admin'}</option>
      {foreach from=$ts_role.referrers item=r}
        <option value="{$r.id|intval}"{if $r.id == $ts_role.referred_by} selected="selected"{/if}>{$r.name|escape:'html':'UTF-8'}</option>
      {/foreach}
    </select>
    {if $ts_role.referred_at}<small class="text-muted">{$ts_role.referred_at|escape:'html':'UTF-8'}</small>{/if}
    {if $ts_can_edit}<button type="submit" name="submitTsPartnerRole" class="btn btn-default">{l s='Save' d='Modules.Twizasolidarity.Admin'}</button>{/if}
  </form>
  {if !$ts_role.referrers}
    <p class="help-block">{l s='No partner is recorded as « Référenceur » yet.' d='Modules.Twizasolidarity.Admin'}</p>
  {/if}

  {if $ts_role.is_referrer}
    <p><strong>{l s='Partners it referred:' d='Modules.Twizasolidarity.Admin'}</strong> {$ts_role.referrals|intval}</p>
  {/if}

  {if $ts_role.runs_a_place}
    <hr />
    <p><strong>{l s='Sales points it runs' d='Modules.Twizasolidarity.Admin'}</strong></p>
    <table class="table">
      <tbody>
        {foreach from=$ts_role.points item=p}
          <tr>
            <td>{$p.name|escape:'html':'UTF-8'} <small class="text-muted">{$p.code|escape:'html':'UTF-8'}</small></td>
            <td>
              {if $p.operator_partner_id == $ts_role.id_ts_cooperative}
                <span class="badge badge-success">{l s='Run by this partner' d='Modules.Twizasolidarity.Admin'}</span>
              {elseif $p.operator_partner_id}
                <span class="badge">{l s='Run by another partner' d='Modules.Twizasolidarity.Admin'}</span>
              {else}
                <span class="text-muted">{l s='Run by TWIZA' d='Modules.Twizasolidarity.Admin'}</span>
              {/if}
            </td>
            <td class="text-right">
              {if $ts_can_edit}
                <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_cooperative={$ts_role.id_ts_cooperative|intval}&amp;update" style="display:inline">
                  <input type="hidden" name="id_ts_cooperative" value="{$ts_role.id_ts_cooperative|intval}" />
                  <input type="hidden" name="ts_point" value="{$p.id|intval}" />
                  {if $p.operator_partner_id == $ts_role.id_ts_cooperative}
                    <input type="hidden" name="ts_point_action" value="release" />
                    <button type="submit" name="submitTsPartnerRole" class="btn btn-default btn-xs">{l s='Give back to TWIZA' d='Modules.Twizasolidarity.Admin'}</button>
                  {else}
                    <input type="hidden" name="ts_point_action" value="assign" />
                    <button type="submit" name="submitTsPartnerRole" class="btn btn-default btn-xs">{l s='Assign to this partner' d='Modules.Twizasolidarity.Admin'}</button>
                  {/if}
                </form>
              {/if}
            </td>
          </tr>
        {/foreach}
      </tbody>
    </table>
  {/if}
</div>
{/if}

{* ═══════════════════════════════════════════════════════════════════════════
   P17-D1 — measured facts about this cooperative.

   READ-ONLY, AND DELIBERATELY NOT A VERDICT. There is no score, no rank, no
   percentage of quality and no traffic light: a coloured badge beside a
   cooperative is a judgement whatever the caption underneath it says.

   The column that matters most is the one saying what was NOT measured. A
   cooperative with no recorded seller failures because the store cannot record
   one is not a cooperative that has never failed, and the difference is
   invisible unless the screen states it.
   ═══════════════════════════════════════════════════════════════════════════ *}
{if isset($ts_facts) && $ts_facts.available}
<div class="panel">
  <div class="panel-heading">
    <i class="icon-bar-chart"></i>
    {l s='Measured facts' d='Modules.Twizasolidarity.Admin'}
  </div>

  <p class="help-block">
    {l s='What the evidence can show about this cooperative. These are facts, not an assessment: nothing here ranks cooperatives, scores them or recommends one.' d='Modules.Twizasolidarity.Admin'}
  </p>

  <p class="help-block">
    <strong>{l s='Catalogue' d='Modules.Twizasolidarity.Admin'}</strong>
    <code>{$ts_facts.catalogue_version|escape:'html':'UTF-8'}</code>
    &nbsp;·&nbsp;
    <strong>{l s='Window' d='Modules.Twizasolidarity.Admin'}</strong>
    <code>{$ts_facts.window|escape:'html':'UTF-8'}</code>
    &nbsp;·&nbsp;
    {$ts_facts.facts_measured|intval} / {$ts_facts.facts_total|intval}
    {l s='facts measured' d='Modules.Twizasolidarity.Admin'}
  </p>

  {if !$ts_facts.seller_responsibility_producible}
  <p class="help-block">
    {l s='No governed evidence in this installation can attribute responsibility to a cooperative. Seller-attributable failures are therefore NOT MEASURABLE — which is not the same as none having happened.' d='Modules.Twizasolidarity.Admin'}
  </p>
  {/if}

  <table class="table">
    <thead>
      <tr>
        <th style="width:26%">{l s='Fact' d='Modules.Twizasolidarity.Admin'}</th>
        <th style="width:16%">{l s='Value' d='Modules.Twizasolidarity.Admin'}</th>
        <th style="width:20%">{l s='Measurement context' d='Modules.Twizasolidarity.Admin'}</th>
        <th style="width:12%">{l s='Grain' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Evidence' d='Modules.Twizasolidarity.Admin'}</th>
      </tr>
    </thead>
    <tbody>
      {foreach from=$ts_facts.rows item=fact}
      <tr>
        <td><code>{$fact.code|escape:'html':'UTF-8'}</code></td>
        <td>
          {if $fact.measured}
            <strong>{$fact.display|escape:'html':'UTF-8'}</strong>
          {else}
            {* Never blank. An empty cell in a column of numbers reads as zero. *}
            <em class="text-muted">{$fact.display|escape:'html':'UTF-8'}</em>
          {/if}
        </td>
        <td class="text-muted">{$fact.context|escape:'html':'UTF-8'}</td>
        <td class="text-muted"><code>{$fact.grain|escape:'html':'UTF-8'}</code></td>
        <td class="text-muted">
          <code>{$fact.evidence|escape:'html':'UTF-8'}</code>
          {if $fact.refusal}
            <br><small>{$fact.refusal|escape:'html':'UTF-8'}</small>
          {/if}
        </td>
      </tr>
      {/foreach}
    </tbody>
  </table>

  <p class="help-block">
    {l s='"Nothing observed yet" becomes a number as the store is used. "No evidence path exists" does not, and will only change when a governed phase builds the evidence.' d='Modules.Twizasolidarity.Admin'}
  </p>
</div>
{/if}
