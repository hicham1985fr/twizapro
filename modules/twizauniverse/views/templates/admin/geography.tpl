{*
 * TWIZA Universe — geography administration.
 * Regions, provinces/prefectures and cities. No map, no geocoding.
 * Records are disabled by default; an UNUSED record may be permanently deleted
 * through the guarded path. Seeded regions are never deletable.
 *}

<div class="ts-admin ts-geo">

  {* 2026-10-10 (« تحسن احترافي »): the screen ran to seven thousand pixels —
     four tables, each with its own filter or none, each with an open form.
     One bar now: the sections and their counts, and ONE filter that narrows
     the provinces, the cities and the localities together. *}
  <div class="panel ts-geo-bar" id="ts-geo-bar">
    <div class="panel-heading"><i class="icon-globe"></i> {l s='Geography' d='Modules.Twizauniverse.Admin'}</div>
    <p class="ts-intro">
      {l s='Regions are seeded with the 12 Moroccan regions and cannot be deleted. Provinces, prefectures and cities are added here as you need them: a record that is still referenced can only be disabled, while one nothing points at can be permanently deleted.' d='Modules.Twizauniverse.Admin'}
    </p>
    <nav class="ts-geo-nav" aria-label="{l s='Sections' d='Modules.Twizauniverse.Admin'}">
      <a href="#ts-geo-regions"><i class="icon-map-marker"></i> {l s='Regions' d='Modules.Twizauniverse.Admin'} <span class="badge">{$ts_regions|@count}</span></a>
      <a href="#ts-geo-provinces"><i class="icon-sitemap"></i> {l s='Provinces and prefectures' d='Modules.Twizauniverse.Admin'} <span class="badge">{$ts_provinces|@count}</span></a>
      <a href="#ts-geo-cities"><i class="icon-building"></i> {l s='Cities' d='Modules.Twizauniverse.Admin'} <span class="badge">{$ts_city_total|intval}</span></a>
      <a href="#ts-geo-localities"><i class="icon-map-pin"></i> {l s='Localities' d='Modules.Twizauniverse.Admin'} <span class="badge">{$ts_localities|@count}</span></a>
    </nav>
    {* A GET form REPLACES the query string of its action: controller and token travel as fields. *}
    <form method="get" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-geo-filter" data-ts-geo-filter>
      <input type="hidden" name="controller" value="AdminTwizaGeography" />
      <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}" />
      <div class="ts-geo-filter__fields">
        <label class="ts-geo-filter__field">
          <span>{l s='Region' d='Modules.Twizauniverse.Admin'}</span>
          <select name="filter_region" class="form-control" data-ts-geo-region>
            <option value="0">{l s='All regions' d='Modules.Twizauniverse.Admin'}</option>
            {foreach from=$ts_regions item=r}
              <option value="{$r.id_ts_geo_region|intval}"{if $ts_filter_region == $r.id_ts_geo_region} selected="selected"{/if}>{$r.name|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
        </label>
        <label class="ts-geo-filter__field">
          <span>{l s='Province' d='Modules.Twizauniverse.Admin'}</span>
          <select name="filter_province" class="form-control" data-ts-geo-province>
            <option value="0">{l s='All provinces' d='Modules.Twizauniverse.Admin'}</option>
            {foreach from=$ts_all_provinces item=p}
              <option value="{$p.id_ts_geo_province|intval}" data-region="{$p.id_ts_geo_region|intval}"{if $ts_filter_province == $p.id_ts_geo_province} selected="selected"{/if}>{$p.name|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
        </label>
        <label class="ts-geo-filter__field ts-geo-filter__field--wide">
          <span>{l s='City' d='Modules.Twizauniverse.Admin'}</span>
          <input type="search" class="form-control" name="filter_city" placeholder="{l s='City name' d='Modules.Twizauniverse.Admin'}" value="{$ts_city_search|escape:'html':'UTF-8'}" />
        </label>
        <div class="ts-geo-filter__actions">
          <button type="submit" class="btn btn-primary"><i class="icon-search"></i> {l s='Filter' d='Modules.Twizauniverse.Admin'}</button>
          {if $ts_filter_qs}<a class="btn btn-default" href="{$ts_form_action|escape:'html':'UTF-8'}">{l s='Clear' d='Modules.Twizauniverse.Admin'}</a>{/if}
        </div>
      </div>
      <p class="help-block">{l s='The filter narrows the provinces, the cities and the localities below; a province lists its localities and lets you add one.' d='Modules.Twizauniverse.Admin'}</p>
    </form>
  </div>

  {* ─────────────────────────── Regions ─────────────────────────── *}
  <div class="panel" id="ts-geo-regions">
    <div class="panel-heading"><i class="icon-map-marker"></i> {l s='Regions' d='Modules.Twizauniverse.Admin'} <span class="badge">{$ts_regions|@count}</span></div>

    <div class="table-responsive">
      <table class="table ts-table">
        <thead>
          <tr>
            <th>{l s='Code' d='Modules.Twizauniverse.Admin'}</th>
            <th>{l s='Name' d='Modules.Twizauniverse.Admin'}</th>
            <th>{l s='Position' d='Modules.Twizauniverse.Admin'}</th>
            <th>{l s='Used by' d='Modules.Twizauniverse.Admin'}</th>
            <th>{l s='Active' d='Modules.Twizauniverse.Admin'}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
        {foreach from=$ts_regions item=r}
          <tr>
            <td>
              <code>{$r.code|escape:'html':'UTF-8'}</code>
              {if in_array($r.code, $ts_protected_region_codes)}<span class="ts-badge ts-info">{l s='seeded' d='Modules.Twizauniverse.Admin'}</span>{/if}
            </td>
            <td>{$r.name|escape:'html':'UTF-8'}</td>
            <td>{$r.position|intval}</td>
            <td>
              {if $r.is_used}
                <span class="ts-badge ts-info">
                  {$r.usage.cooperatives|intval} {l s='coop.' d='Modules.Twizauniverse.Admin'} ·
                  {$r.usage.provinces|intval} {l s='prov.' d='Modules.Twizauniverse.Admin'} ·
                  {$r.usage.cities|intval} {l s='cities' d='Modules.Twizauniverse.Admin'}
                </span>
              {else}
                <span class="ts-badge ts-neutral">{l s='Not used' d='Modules.Twizauniverse.Admin'}</span>
              {/if}
            </td>
            <td>
              {if $r.active}
                <span class="ts-badge ts-ok">{l s='Yes' d='Modules.Twizauniverse.Admin'}</span>
              {else}
                <span class="ts-badge ts-warning">{l s='No' d='Modules.Twizauniverse.Admin'}</span>
              {/if}
            </td>
            <td class="text-right">
              <a class="btn btn-default btn-xs" href="{$ts_form_action|escape:'html':'UTF-8'}{if $ts_filter_qs}&amp;{$ts_filter_qs|escape:'html':'UTF-8'}{/if}&amp;edit_region={$r.id_ts_geo_region|intval}#ts-geo-region-form" title="{l s='Edit' d='Modules.Twizauniverse.Admin'}">
                <i class="icon-pencil"></i> {l s='Edit' d='Modules.Twizauniverse.Admin'}
              </a>
              {if $ts_can_edit}
                <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form">
                  <input type="hidden" name="kind" value="region" />
                  <input type="hidden" name="id" value="{$r.id_ts_geo_region|intval}" />
                  <input type="hidden" name="active" value="{if $r.active}0{else}1{/if}" />
                  <button type="submit" name="submitTsToggle" class="btn btn-default btn-xs">
                    {if $r.active}{l s='Disable' d='Modules.Twizauniverse.Admin'}{else}{l s='Enable' d='Modules.Twizauniverse.Admin'}{/if}
                  </button>
                </form>
              {/if}
              {if $ts_can_delete && !$r.is_used && !in_array($r.code, $ts_protected_region_codes)}
                <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form"
                      onsubmit="return confirm('{l s='Permanently delete this record? This is only possible because nothing references it.' d='Modules.Twizauniverse.Admin' js=1}');">
                  <input type="hidden" name="kind" value="region" />
                  <input type="hidden" name="id" value="{$r.id_ts_geo_region|intval}" />
                  <input type="hidden" name="confirm_delete" value="1" />
                  <button type="submit" name="submitTsDelete" class="btn btn-link btn-xs ts-geo-delete">
                    <i class="icon-trash"></i> {l s='Delete' d='Modules.Twizauniverse.Admin'}
                  </button>
                </form>
              {/if}
            </td>
          </tr>
        {foreachelse}
          <tr><td colspan="6">{l s='No region yet.' d='Modules.Twizauniverse.Admin'}</td></tr>
        {/foreach}
        </tbody>
      </table>
    </div>

    {if $ts_can_edit}
      <details class="ts-geo-add" id="ts-geo-region-form"{if $ts_open.region} open{/if}>
        <summary class="btn btn-default">{if $ts_edit_region}<i class="icon-pencil"></i> {l s='Edit region' d='Modules.Twizauniverse.Admin'}{else}<i class="icon-plus"></i> {l s='Add a region' d='Modules.Twizauniverse.Admin'}{/if}</summary>
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-form">
        <h4>{if $ts_edit_region}{l s='Edit region' d='Modules.Twizauniverse.Admin'}{else}{l s='Add a region' d='Modules.Twizauniverse.Admin'}{/if}</h4>
        <input type="hidden" name="id_ts_geo_region" value="{if $ts_edit_region}{$ts_edit_region.id_ts_geo_region|intval}{else}0{/if}" />
        <div class="row">
          <div class="col-lg-3">
            <label>{l s='Code' d='Modules.Twizauniverse.Admin'}</label>
            <input type="text" class="form-control" name="code" required
                   value="{if $ts_edit_region}{$ts_edit_region.code|escape:'html':'UTF-8'}{/if}" />
          </div>
          <div class="col-lg-2">
            <label>{l s='Position' d='Modules.Twizauniverse.Admin'}</label>
            <input type="number" class="form-control" name="position" min="0"
                   value="{if $ts_edit_region}{$ts_edit_region.position|intval}{else}0{/if}" />
          </div>
          <div class="col-lg-2">
            <label>{l s='Active' d='Modules.Twizauniverse.Admin'}</label>
            <select class="form-control" name="active">
              <option value="1"{if !$ts_edit_region || $ts_edit_region.active} selected="selected"{/if}>{l s='Yes' d='Modules.Twizauniverse.Admin'}</option>
              <option value="0"{if $ts_edit_region && !$ts_edit_region.active} selected="selected"{/if}>{l s='No' d='Modules.Twizauniverse.Admin'}</option>
            </select>
          </div>
        </div>
        <div class="row ts-lang-row">
          {foreach from=$ts_languages item=lang}
            <div class="col-lg-4">
              <label>
                {l s='Name' d='Modules.Twizauniverse.Admin'} [{$lang.iso_code|escape:'html':'UTF-8'}]
                {if $lang.is_default}<sup class="ts-required">*</sup>{/if}
              </label>
              <input type="text" class="form-control" name="region_name_{$lang.id_lang|intval}"
                     {if $lang.is_default}required{/if}
                     value="{if $ts_edit_region && isset($ts_edit_region.names[$lang.id_lang])}{$ts_edit_region.names[$lang.id_lang]|escape:'html':'UTF-8'}{/if}" />
            </div>
          {/foreach}
        </div>
        <button type="submit" name="submitTsRegion" class="btn btn-primary">
          <i class="icon-save"></i> {l s='Save region' d='Modules.Twizauniverse.Admin'}
        </button>
        {if $ts_edit_region}<a class="btn btn-link" href="{$ts_form_action|escape:'html':'UTF-8'}{if $ts_filter_qs}&amp;{$ts_filter_qs|escape:'html':'UTF-8'}{/if}#ts-geo-regions">{l s='Cancel' d='Modules.Twizauniverse.Admin'}</a>{/if}
      </form>
      </details>
    {/if}
  </div>

  {* ─────────────────────── Provinces / Prefectures ─────────────────────── *}
  <div class="panel" id="ts-geo-provinces">
    <div class="panel-heading"><i class="icon-sitemap"></i> {l s='Provinces and prefectures' d='Modules.Twizauniverse.Admin'} <span class="badge">{$ts_provinces|@count}</span></div>


    <div class="table-responsive">
      <table class="table ts-table">
        <thead>
          <tr>
            <th>{l s='Code' d='Modules.Twizauniverse.Admin'}</th>
            <th>{l s='Name' d='Modules.Twizauniverse.Admin'}</th>
            <th>{l s='Type' d='Modules.Twizauniverse.Admin'}</th>
            <th>{l s='Region' d='Modules.Twizauniverse.Admin'}</th>
            <th>{l s='Used by' d='Modules.Twizauniverse.Admin'}</th>
            <th>{l s='Active' d='Modules.Twizauniverse.Admin'}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
        {foreach from=$ts_provinces item=p}
          <tr>
            <td><code>{$p.code|escape:'html':'UTF-8'}</code></td>
            <td>{$p.name|escape:'html':'UTF-8'}</td>
            <td>{$p.area_type|escape:'html':'UTF-8'}</td>
            <td>{$p.region_name|escape:'html':'UTF-8'}</td>
            <td>
              {if $p.is_used}
                <span class="ts-badge ts-info">{$p.usage.cooperatives|intval} {l s='coop.' d='Modules.Twizauniverse.Admin'} · {$p.usage.cities|intval} {l s='cities' d='Modules.Twizauniverse.Admin'}</span>
              {else}
                <span class="ts-badge ts-neutral">{l s='Not used' d='Modules.Twizauniverse.Admin'}</span>
              {/if}
            </td>
            <td>{if $p.active}<span class="ts-badge ts-ok">{l s='Yes' d='Modules.Twizauniverse.Admin'}</span>{else}<span class="ts-badge ts-warning">{l s='No' d='Modules.Twizauniverse.Admin'}</span>{/if}</td>
            <td class="text-right">
              <a class="btn btn-default btn-xs" href="{$ts_form_action|escape:'html':'UTF-8'}{if $ts_filter_qs}&amp;{$ts_filter_qs|escape:'html':'UTF-8'}{/if}&amp;edit_province={$p.id_ts_geo_province|intval}#ts-geo-province-form" title="{l s='Edit' d='Modules.Twizauniverse.Admin'}"><i class="icon-pencil"></i></a>
              {if $ts_can_edit}
                <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form">
                  <input type="hidden" name="kind" value="province" />
                  <input type="hidden" name="id" value="{$p.id_ts_geo_province|intval}" />
                  <input type="hidden" name="active" value="{if $p.active}0{else}1{/if}" />
                  <button type="submit" name="submitTsToggle" class="btn btn-default btn-xs">
                    {if $p.active}{l s='Disable' d='Modules.Twizauniverse.Admin'}{else}{l s='Enable' d='Modules.Twizauniverse.Admin'}{/if}
                  </button>
                </form>
                {if $ts_can_delete && !$p.is_used}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form"
                        onsubmit="return confirm('{l s='Permanently delete this record? This is only possible because nothing references it.' d='Modules.Twizauniverse.Admin' js=1}');">
                    <input type="hidden" name="kind" value="province" />
                    <input type="hidden" name="id" value="{$p.id_ts_geo_province|intval}" />
                    <input type="hidden" name="confirm_delete" value="1" />
                    <button type="submit" name="submitTsDelete" class="btn btn-link btn-xs ts-geo-delete">
                      <i class="icon-trash"></i> {l s='Delete' d='Modules.Twizauniverse.Admin'}
                    </button>
                  </form>
                {/if}
              {/if}
            </td>
          </tr>
        {foreachelse}
          <tr><td colspan="7">{l s='No province or prefecture yet. Add one below.' d='Modules.Twizauniverse.Admin'}</td></tr>
        {/foreach}
        </tbody>
      </table>
    </div>

    {if $ts_can_edit}
      <details class="ts-geo-add" id="ts-geo-province-form"{if $ts_open.province} open{/if}>
        <summary class="btn btn-default">{if $ts_edit_province}<i class="icon-pencil"></i> {l s='Edit province or prefecture' d='Modules.Twizauniverse.Admin'}{else}<i class="icon-plus"></i> {l s='Add a province or prefecture' d='Modules.Twizauniverse.Admin'}{/if}</summary>
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-form">
        <h4>{if $ts_edit_province}{l s='Edit province or prefecture' d='Modules.Twizauniverse.Admin'}{else}{l s='Add a province or prefecture' d='Modules.Twizauniverse.Admin'}{/if}</h4>
        <input type="hidden" name="id_ts_geo_province" value="{if $ts_edit_province}{$ts_edit_province.id_ts_geo_province|intval}{else}0{/if}" />
        <div class="row">
          <div class="col-lg-3">
            <label>{l s='Code' d='Modules.Twizauniverse.Admin'}</label>
            <input type="text" class="form-control" name="code" required value="{if $ts_edit_province}{$ts_edit_province.code|escape:'html':'UTF-8'}{/if}" />
          </div>
          <div class="col-lg-3">
            <label>{l s='Region' d='Modules.Twizauniverse.Admin'} <sup class="ts-required">*</sup></label>
            <select class="form-control" name="id_ts_geo_region" required>
              {foreach from=$ts_regions item=r}
                <option value="{$r.id_ts_geo_region|intval}"{if $ts_edit_province && $ts_edit_province.id_ts_geo_region == $r.id_ts_geo_region} selected="selected"{/if}>{$r.name|escape:'html':'UTF-8'}</option>
              {/foreach}
            </select>
          </div>
          <div class="col-lg-2">
            <label>{l s='Type' d='Modules.Twizauniverse.Admin'}</label>
            <select class="form-control" name="area_type">
              {foreach from=$ts_area_types item=a}
                <option value="{$a.value|escape:'html':'UTF-8'}"{if $ts_edit_province && $ts_edit_province.area_type == $a.value} selected="selected"{/if}>{$a.label|escape:'html':'UTF-8'}</option>
              {/foreach}
            </select>
          </div>
          <div class="col-lg-2">
            <label>{l s='Position' d='Modules.Twizauniverse.Admin'}</label>
            <input type="number" class="form-control" name="position" min="0" value="{if $ts_edit_province}{$ts_edit_province.position|intval}{else}0{/if}" />
          </div>
          <div class="col-lg-2">
            <label>{l s='Active' d='Modules.Twizauniverse.Admin'}</label>
            <select class="form-control" name="active">
              <option value="1"{if !$ts_edit_province || $ts_edit_province.active} selected="selected"{/if}>{l s='Yes' d='Modules.Twizauniverse.Admin'}</option>
              <option value="0"{if $ts_edit_province && !$ts_edit_province.active} selected="selected"{/if}>{l s='No' d='Modules.Twizauniverse.Admin'}</option>
            </select>
          </div>
        </div>
        <div class="row ts-lang-row">
          {foreach from=$ts_languages item=lang}
            <div class="col-lg-4">
              <label>{l s='Name' d='Modules.Twizauniverse.Admin'} [{$lang.iso_code|escape:'html':'UTF-8'}]{if $lang.is_default}<sup class="ts-required">*</sup>{/if}</label>
              <input type="text" class="form-control" name="province_name_{$lang.id_lang|intval}" {if $lang.is_default}required{/if}
                     value="{if $ts_edit_province && isset($ts_edit_province.names[$lang.id_lang])}{$ts_edit_province.names[$lang.id_lang]|escape:'html':'UTF-8'}{/if}" />
            </div>
          {/foreach}
        </div>
        <button type="submit" name="submitTsProvince" class="btn btn-primary"><i class="icon-save"></i> {l s='Save province' d='Modules.Twizauniverse.Admin'}</button>
        {if $ts_edit_province}<a class="btn btn-link" href="{$ts_form_action|escape:'html':'UTF-8'}{if $ts_filter_qs}&amp;{$ts_filter_qs|escape:'html':'UTF-8'}{/if}#ts-geo-provinces">{l s='Cancel' d='Modules.Twizauniverse.Admin'}</a>{/if}
      </form>
      </details>
    {/if}
  </div>

  {* ─────────────────────────── Cities ─────────────────────────── *}
  <div class="panel" id="ts-geo-cities">
    <div class="panel-heading"><i class="icon-building"></i> {l s='Cities' d='Modules.Twizauniverse.Admin'} <span class="badge">{$ts_city_total|intval}</span></div>


    <div class="table-responsive">
      <table class="table ts-table">
        <thead>
          <tr>
            <th>{l s='Name' d='Modules.Twizauniverse.Admin'}</th>
            <th>{l s='Region' d='Modules.Twizauniverse.Admin'}</th>
            <th>{l s='Province' d='Modules.Twizauniverse.Admin'}</th>
            <th>{l s='Postal code' d='Modules.Twizauniverse.Admin'}</th>
            <th>{l s='Used by' d='Modules.Twizauniverse.Admin'}</th>
            <th>{l s='Active' d='Modules.Twizauniverse.Admin'}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
        {foreach from=$ts_cities item=c}
          <tr>
            <td>{$c.name|escape:'html':'UTF-8'}</td>
            <td>{$c.region_name|escape:'html':'UTF-8'}</td>
            <td>{if $c.province_name}{$c.province_name|escape:'html':'UTF-8'}{else}<span class="ts-muted">—</span>{/if}</td>
            <td>{if $c.postal_code}{$c.postal_code|escape:'html':'UTF-8'}{else}<span class="ts-muted">—</span>{/if}</td>
            <td>
              {if $c.is_used}
                <span class="ts-badge ts-info">{$c.usage.cooperatives|intval} {l s='coop.' d='Modules.Twizauniverse.Admin'}</span>
              {else}
                <span class="ts-badge ts-neutral">{l s='Not used' d='Modules.Twizauniverse.Admin'}</span>
              {/if}
            </td>
            <td>{if $c.active}<span class="ts-badge ts-ok">{l s='Yes' d='Modules.Twizauniverse.Admin'}</span>{else}<span class="ts-badge ts-warning">{l s='No' d='Modules.Twizauniverse.Admin'}</span>{/if}</td>
            <td class="text-right">
              <a class="btn btn-default btn-xs" href="{$ts_form_action|escape:'html':'UTF-8'}{if $ts_filter_qs}&amp;{$ts_filter_qs|escape:'html':'UTF-8'}{/if}&amp;edit_city={$c.id_ts_geo_city|intval}#ts-geo-city-form" title="{l s='Edit' d='Modules.Twizauniverse.Admin'}"><i class="icon-pencil"></i></a>
              {if $ts_can_edit}
                <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form">
                  <input type="hidden" name="kind" value="city" />
                  <input type="hidden" name="id" value="{$c.id_ts_geo_city|intval}" />
                  <input type="hidden" name="active" value="{if $c.active}0{else}1{/if}" />
                  <button type="submit" name="submitTsToggle" class="btn btn-default btn-xs">
                    {if $c.active}{l s='Disable' d='Modules.Twizauniverse.Admin'}{else}{l s='Enable' d='Modules.Twizauniverse.Admin'}{/if}
                  </button>
                </form>
                {if $ts_can_delete && !$c.is_used}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form"
                        onsubmit="return confirm('{l s='Permanently delete this record? This is only possible because nothing references it.' d='Modules.Twizauniverse.Admin' js=1}');">
                    <input type="hidden" name="kind" value="city" />
                    <input type="hidden" name="id" value="{$c.id_ts_geo_city|intval}" />
                    <input type="hidden" name="confirm_delete" value="1" />
                    <button type="submit" name="submitTsDelete" class="btn btn-link btn-xs ts-geo-delete">
                      <i class="icon-trash"></i> {l s='Delete' d='Modules.Twizauniverse.Admin'}
                    </button>
                  </form>
                {/if}
              {/if}
            </td>
          </tr>
        {foreachelse}
          <tr><td colspan="7">
            {if $ts_city_search}
              {l s='No city matches this search.' d='Modules.Twizauniverse.Admin'}
            {else}
              {l s='No city yet. Add one below.' d='Modules.Twizauniverse.Admin'}
            {/if}
          </td></tr>
        {/foreach}
        </tbody>
      </table>
    </div>

    <div class="ts-pager">
      <span class="ts-pager-state">
        {if $ts_city_total > 0}
          {l s='Cities %first% to %last% of %total%' sprintf=['%first%' => ($ts_city_page - 1) * $ts_city_page_size + 1, '%last%' => ($ts_city_page - 1) * $ts_city_page_size + $ts_city_shown, '%total%' => $ts_city_total] d='Modules.Twizauniverse.Admin'}
        {/if}
      </span>

      {if $ts_city_pages > 1}
        <span class="ts-pager-nav">
          {if $ts_city_page > 1}
            <a class="btn btn-default btn-sm" href="{$ts_city_page_url|escape:'html':'UTF-8'}&amp;city_page={$ts_city_page - 1}">{l s='Previous' d='Modules.Twizauniverse.Admin'}</a>
          {else}
            <span class="btn btn-default btn-sm disabled">{l s='Previous' d='Modules.Twizauniverse.Admin'}</span>
          {/if}

          <span class="ts-pager-page">
            {l s='Page %page% of %pages%' sprintf=['%page%' => $ts_city_page, '%pages%' => $ts_city_pages] d='Modules.Twizauniverse.Admin'}
          </span>

          {if $ts_city_page < $ts_city_pages}
            <a class="btn btn-default btn-sm" href="{$ts_city_page_url|escape:'html':'UTF-8'}&amp;city_page={$ts_city_page + 1}">{l s='Next' d='Modules.Twizauniverse.Admin'}</a>
          {else}
            <span class="btn btn-default btn-sm disabled">{l s='Next' d='Modules.Twizauniverse.Admin'}</span>
          {/if}
        </span>
      {/if}
    </div>

    {if $ts_can_edit}
      <details class="ts-geo-add" id="ts-geo-city-form"{if $ts_open.city} open{/if}>
        <summary class="btn btn-default">{if $ts_edit_city}<i class="icon-pencil"></i> {l s='Edit city' d='Modules.Twizauniverse.Admin'}{else}<i class="icon-plus"></i> {l s='Add a city' d='Modules.Twizauniverse.Admin'}{/if}</summary>
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-form">
        <h4>{if $ts_edit_city}{l s='Edit city' d='Modules.Twizauniverse.Admin'}{else}{l s='Add a city' d='Modules.Twizauniverse.Admin'}{/if}</h4>
        <input type="hidden" name="id_ts_geo_city" value="{if $ts_edit_city}{$ts_edit_city.id_ts_geo_city|intval}{else}0{/if}" />
        <div class="row">
          <div class="col-lg-3">
            <label>{l s='Region' d='Modules.Twizauniverse.Admin'} <sup class="ts-required">*</sup></label>
            <select class="form-control" name="id_ts_geo_region" required>
              {foreach from=$ts_regions item=r}
                <option value="{$r.id_ts_geo_region|intval}"{if $ts_edit_city && $ts_edit_city.id_ts_geo_region == $r.id_ts_geo_region} selected="selected"{/if}>{$r.name|escape:'html':'UTF-8'}</option>
              {/foreach}
            </select>
          </div>
          <div class="col-lg-3">
            <label>{l s='Province (optional)' d='Modules.Twizauniverse.Admin'}</label>
            <select class="form-control" name="id_ts_geo_province">
              <option value="0">{l s='None' d='Modules.Twizauniverse.Admin'}</option>
              {foreach from=$ts_provinces item=p}
                <option value="{$p.id_ts_geo_province|intval}"{if $ts_edit_city && $ts_edit_city.id_ts_geo_province == $p.id_ts_geo_province} selected="selected"{/if}>{$p.name|escape:'html':'UTF-8'} ({$p.region_name|escape:'html':'UTF-8'})</option>
              {/foreach}
            </select>
            <p class="help-block">{l s='If set, it must belong to the selected region.' d='Modules.Twizauniverse.Admin'}</p>
          </div>
          <div class="col-lg-2">
            <label>{l s='Code (optional)' d='Modules.Twizauniverse.Admin'}</label>
            <input type="text" class="form-control" name="code" value="{if $ts_edit_city && $ts_edit_city.code}{$ts_edit_city.code|escape:'html':'UTF-8'}{/if}" />
          </div>
          <div class="col-lg-2">
            <label>{l s='Postal code' d='Modules.Twizauniverse.Admin'}</label>
            <input type="text" class="form-control" name="postal_code" value="{if $ts_edit_city && $ts_edit_city.postal_code}{$ts_edit_city.postal_code|escape:'html':'UTF-8'}{/if}" />
          </div>
          <div class="col-lg-2">
            <label>{l s='Active' d='Modules.Twizauniverse.Admin'}</label>
            <select class="form-control" name="active">
              <option value="1"{if !$ts_edit_city || $ts_edit_city.active} selected="selected"{/if}>{l s='Yes' d='Modules.Twizauniverse.Admin'}</option>
              <option value="0"{if $ts_edit_city && !$ts_edit_city.active} selected="selected"{/if}>{l s='No' d='Modules.Twizauniverse.Admin'}</option>
            </select>
          </div>
        </div>
        <div class="row">
          <div class="col-lg-2">
            <label>{l s='Latitude' d='Modules.Twizauniverse.Admin'}</label>
            <input type="text" class="form-control" name="latitude" value="{if $ts_edit_city && $ts_edit_city.latitude}{$ts_edit_city.latitude|escape:'html':'UTF-8'}{/if}" />
          </div>
          <div class="col-lg-2">
            <label>{l s='Longitude' d='Modules.Twizauniverse.Admin'}</label>
            <input type="text" class="form-control" name="longitude" value="{if $ts_edit_city && $ts_edit_city.longitude}{$ts_edit_city.longitude|escape:'html':'UTF-8'}{/if}" />
          </div>
          <div class="col-lg-2">
            <label>{l s='Position' d='Modules.Twizauniverse.Admin'}</label>
            <input type="number" class="form-control" name="position" min="0" value="{if $ts_edit_city}{$ts_edit_city.position|intval}{else}0{/if}" />
          </div>
          <div class="col-lg-6">
            <p class="help-block ts-coord-note">{l s='Coordinates are optional and must be supplied together. There is no map and no geocoding.' d='Modules.Twizauniverse.Admin'}</p>
          </div>
        </div>
        <div class="row ts-lang-row">
          {foreach from=$ts_languages item=lang}
            <div class="col-lg-4">
              <label>{l s='Name' d='Modules.Twizauniverse.Admin'} [{$lang.iso_code|escape:'html':'UTF-8'}]{if $lang.is_default}<sup class="ts-required">*</sup>{/if}</label>
              <input type="text" class="form-control" name="city_name_{$lang.id_lang|intval}" {if $lang.is_default}required{/if}
                     value="{if $ts_edit_city && isset($ts_edit_city.names[$lang.id_lang])}{$ts_edit_city.names[$lang.id_lang]|escape:'html':'UTF-8'}{/if}" />
            </div>
          {/foreach}
        </div>
        <button type="submit" name="submitTsCity" class="btn btn-primary"><i class="icon-save"></i> {l s='Save city' d='Modules.Twizauniverse.Admin'}</button>
        {if $ts_edit_city}<a class="btn btn-link" href="{$ts_form_action|escape:'html':'UTF-8'}{if $ts_filter_qs}&amp;{$ts_filter_qs|escape:'html':'UTF-8'}{/if}#ts-geo-cities">{l s='Cancel' d='Modules.Twizauniverse.Admin'}</a>{/if}
      </form>
      </details>
    {/if}
  </div>


  {* ── ADR-331 — the finest level: douars, villages, ksour, quarters ── *}
  <div class="panel ts-geo-localities" id="ts-geo-localities">
    <div class="panel-heading"><i class="icon-map-pin"></i> {l s='Localities (douars, villages, ksour)' d='Modules.Twizauniverse.Admin'} <span class="badge">{$ts_locality_total|intval}</span></div>
    <p class="help-block">{l s='A locality is the place a craft comes from when a city or a commune is too wide: a douar, a village, a ksar, a quarter. It belongs to a city or commune; choose its province in the filter at the top to list the localities there and to add one.' d='Modules.Twizauniverse.Admin'}</p>

    {if $ts_localities}
      <table class="table">
        <thead>
          <tr>
            <th>{l s='Name' d='Modules.Twizauniverse.Admin'}</th>
            <th>{l s='Kind' d='Modules.Twizauniverse.Admin'}</th>
            <th>{l s='City or commune' d='Modules.Twizauniverse.Admin'}</th>
            <th>{l s='Province' d='Modules.Twizauniverse.Admin'}</th>
            <th>{l s='Coordinates' d='Modules.Twizauniverse.Admin'}</th>
            <th>{l s='Enabled' d='Modules.Twizauniverse.Admin'}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          {foreach from=$ts_localities item=lo}
            <tr>
              <td><strong>{$lo.name|default:'—'|escape:'html':'UTF-8'}</strong></td>
              <td>{$lo.kind_label|escape:'html':'UTF-8'}</td>
              <td>{$lo.city_name|escape:'html':'UTF-8'}</td>
              <td>{$lo.province_name|escape:'html':'UTF-8'}</td>
              <td>{if $lo.latitude !== null && $lo.latitude !== ''}<small>{$lo.latitude|escape:'html':'UTF-8'}, {$lo.longitude|escape:'html':'UTF-8'}</small>{else}<small class="text-muted">—</small>{/if}</td>
              <td>{if $lo.active}<span class="ts-badge ts-ok">{l s='Yes' d='Modules.Twizauniverse.Admin'}</span>{else}<span class="ts-badge ts-warning">{l s='No' d='Modules.Twizauniverse.Admin'}</span>{/if}</td>
              <td class="text-right">
                <a class="btn btn-default btn-xs" href="{$ts_form_action|escape:'html':'UTF-8'}{if $ts_filter_qs}&amp;{$ts_filter_qs|escape:'html':'UTF-8'}{/if}&amp;edit_locality={$lo.id_ts_geo_locality|intval}#ts-geo-locality-form" title="{l s='Edit' d='Modules.Twizauniverse.Admin'}"><i class="icon-pencil"></i></a>
                {if $ts_can_edit}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form">
                    <input type="hidden" name="kind" value="locality" />
                    <input type="hidden" name="id" value="{$lo.id_ts_geo_locality|intval}" />
                    <input type="hidden" name="active" value="{if $lo.active}0{else}1{/if}" />
                    <button type="submit" name="submitTsToggle" class="btn btn-default btn-xs">
                      {if $lo.active}{l s='Disable' d='Modules.Twizauniverse.Admin'}{else}{l s='Enable' d='Modules.Twizauniverse.Admin'}{/if}
                    </button>
                  </form>
                  {if $ts_can_delete}
                    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form"
                          onsubmit="return confirm('{l s='Permanently delete this record? This is only possible because nothing references it.' d='Modules.Twizauniverse.Admin' js=1}');">
                      <input type="hidden" name="kind" value="locality" />
                      <input type="hidden" name="id" value="{$lo.id_ts_geo_locality|intval}" />
                      <input type="hidden" name="confirm_delete" value="1" />
                      <button type="submit" name="submitTsDelete" class="btn btn-link btn-xs ts-geo-delete"><i class="icon-trash"></i> {l s='Delete' d='Modules.Twizauniverse.Admin'}</button>
                    </form>
                  {/if}
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {else}
      <p class="text-muted">{l s='No locality here yet.' d='Modules.Twizauniverse.Admin'}</p>
    {/if}

    {if $ts_can_edit}
      <details class="ts-geo-add" id="ts-geo-locality-form"{if $ts_open.locality} open{/if}>
        <summary class="btn btn-default">{if $ts_edit_locality}<i class="icon-pencil"></i> {l s='Edit locality' d='Modules.Twizauniverse.Admin'}{else}<i class="icon-plus"></i> {l s='Add a locality' d='Modules.Twizauniverse.Admin'}{/if}</summary>
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-form" id="ts-locality-form">
        <h4>{if $ts_edit_locality}{l s='Edit locality' d='Modules.Twizauniverse.Admin'}{else}{l s='Add a locality' d='Modules.Twizauniverse.Admin'}{/if}</h4>
        <input type="hidden" name="id_ts_geo_locality" value="{if $ts_edit_locality}{$ts_edit_locality.id_ts_geo_locality|intval}{else}0{/if}" />
        {if $ts_locality_cities}
          <div class="row">
            <div class="col-lg-4">
              <label>{l s='City or commune' d='Modules.Twizauniverse.Admin'}<sup class="ts-required">*</sup></label>
              <select name="loc_city" class="form-control" required>
                {foreach from=$ts_locality_cities item=lc}
                  <option value="{$lc.id|intval}"{if $ts_edit_locality && $ts_edit_locality.id_ts_geo_city == $lc.id} selected="selected"{/if}>{$lc.name|escape:'html':'UTF-8'}</option>
                {/foreach}
              </select>
            </div>
            <div class="col-lg-2">
              <label>{l s='Kind' d='Modules.Twizauniverse.Admin'}</label>
              <select name="loc_kind" class="form-control">
                {foreach from=$ts_locality_kinds key=kv item=kl}
                  <option value="{$kv|escape:'html':'UTF-8'}"{if $ts_edit_locality && $ts_edit_locality.kind == $kv} selected="selected"{/if}>{$kl|escape:'html':'UTF-8'}</option>
                {/foreach}
              </select>
            </div>
            <div class="col-lg-2">
              <label>{l s='Latitude' d='Modules.Twizauniverse.Admin'}</label>
              <input type="text" class="form-control" name="loc_latitude" value="{if $ts_edit_locality}{$ts_edit_locality.latitude|escape:'html':'UTF-8'}{/if}" />
            </div>
            <div class="col-lg-2">
              <label>{l s='Longitude' d='Modules.Twizauniverse.Admin'}</label>
              <input type="text" class="form-control" name="loc_longitude" value="{if $ts_edit_locality}{$ts_edit_locality.longitude|escape:'html':'UTF-8'}{/if}" />
            </div>
            <div class="col-lg-1">
              <label>{l s='Position' d='Modules.Twizauniverse.Admin'}</label>
              <input type="number" class="form-control" name="loc_position" min="0" value="{if $ts_edit_locality}{$ts_edit_locality.position|intval}{else}0{/if}" />
            </div>
            <div class="col-lg-1">
              <label>{l s='Enabled' d='Modules.Twizauniverse.Admin'}</label>
              <select name="loc_active" class="form-control">
                <option value="1"{if !$ts_edit_locality || $ts_edit_locality.active} selected="selected"{/if}>{l s='Yes' d='Modules.Twizauniverse.Admin'}</option>
                <option value="0"{if $ts_edit_locality && !$ts_edit_locality.active} selected="selected"{/if}>{l s='No' d='Modules.Twizauniverse.Admin'}</option>
              </select>
            </div>
          </div>
          <div class="row ts-lang-row">
            {foreach from=$ts_languages item=lang}
              <div class="col-lg-4">
                <label>{l s='Name' d='Modules.Twizauniverse.Admin'} [{$lang.iso_code|escape:'html':'UTF-8'}]{if $lang.is_default}<sup class="ts-required">*</sup>{/if}</label>
                <input type="text" class="form-control" name="locality_name_{$lang.id_lang|intval}" {if $lang.is_default}required{/if}
                       value="{if $ts_edit_locality && isset($ts_edit_locality.names[$lang.id_lang])}{$ts_edit_locality.names[$lang.id_lang]|escape:'html':'UTF-8'}{/if}" />
              </div>
            {/foreach}
          </div>
          <button type="submit" name="submitTsLocality" class="btn btn-primary"><i class="icon-save"></i> {l s='Save locality' d='Modules.Twizauniverse.Admin'}</button>
          {if $ts_edit_locality}<a class="btn btn-link" href="{$ts_form_action|escape:'html':'UTF-8'}{if $ts_filter_qs}&amp;{$ts_filter_qs|escape:'html':'UTF-8'}{/if}#ts-geo-localities">{l s='Cancel' d='Modules.Twizauniverse.Admin'}</a>{/if}
        {else}
          <p class="text-muted">{l s='Choose a province in the filter at the top: its cities and communes will be offered here.' d='Modules.Twizauniverse.Admin'}</p>
        {/if}
      </form>
      </details>
    {/if}
  </div>

</div>
