{*
 * TWIZA Universe — the pages of the regions and cities (ADR-331 §6, step 4).
 * The list, or one place: its page and its « crafts and know-how » cards.
 * What the page computes (counts, univers, products, cities) is not edited here.
 *}
<div class="ts-admin ts-uv">

{if $ts_view == 'list'}

  <div class="panel">
    <div class="panel-heading"><i class="icon-map-marker"></i> {l s='Pages of the places' d='Modules.Twizauniverse.Admin'}</div>
    <p class="ts-intro">{l s='Every region has a page; a city has one when it has products or a page published here. The page computes its counts, univers, products and nearby places; here you write its line, story, photo and its crafts and know-how.' d='Modules.Twizauniverse.Admin'}</p>

    <div class="table-responsive">
      <table class="table ts-table">
        <thead>
          <tr>
            <th>{l s='Place' d='Modules.Twizauniverse.Admin'}</th>
            <th class="text-center">{l s='Products' d='Modules.Twizauniverse.Admin'}</th>
            <th class="text-center">{l s='Written page' d='Modules.Twizauniverse.Admin'}</th>
            <th class="text-center">{l s='Cards' d='Modules.Twizauniverse.Admin'}</th>
            <th class="text-center">{l s='On the shop' d='Modules.Twizauniverse.Admin'}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
        {foreach from=$ts_rows item=p}
          <tr>
            <td>
              <span class="ts-badge ts-info">{if $p.level == 'region'}{l s='Region' d='Modules.Twizauniverse.Admin'}{else}{l s='City' d='Modules.Twizauniverse.Admin'}{/if}</span>
              <a href="{$p.edit_url|escape:'html':'UTF-8'}"><strong>{$p.name|escape:'html':'UTF-8'}</strong></a>
            </td>
            <td class="text-center">{$p.products|intval}</td>
            <td class="text-center">
              {if !$p.page}<span class="ts-muted">—</span>
              {elseif $p.active}<span class="ts-badge ts-ok">{l s='Published' d='Modules.Twizauniverse.Admin'}</span>
              {else}<span class="ts-badge ts-warning">{l s='Switched off' d='Modules.Twizauniverse.Admin'}</span>{/if}
            </td>
            <td class="text-center">{$p.cards|intval}</td>
            <td class="text-center">{if $p.exists}<span class="ts-badge ts-ok">{l s='Yes' d='Modules.Twizauniverse.Admin'}</span>{else}<span class="ts-badge ts-warning">{l s='No' d='Modules.Twizauniverse.Admin'}</span>{/if}</td>
            <td class="text-right ts-row-actions">
              <a class="btn btn-default btn-sm" href="{$p.edit_url|escape:'html':'UTF-8'}"><i class="icon-pencil"></i> {l s='Edit' d='Modules.Twizauniverse.Admin'}</a>
              {if $p.exists}<a class="btn btn-default btn-sm" href="{$p.public_url|escape:'html':'UTF-8'}" target="_blank" rel="noopener"><i class="icon-external-link"></i> {l s='View' d='Modules.Twizauniverse.Admin'}</a>{/if}
            </td>
          </tr>
        {/foreach}
        </tbody>
      </table>
    </div>

    {if $ts_can_edit}
      <div class="ts-uv-add">
        <label>{l s='Write the page of a city' d='Modules.Twizauniverse.Admin'}</label>
        <input type="search" class="form-control" placeholder="{l s='Type two letters of a city or commune' d='Modules.Twizauniverse.Admin'}"
               data-ts-search="{$ts_search_url|escape:'html':'UTF-8'}" data-ts-go="{$ts_list_url|escape:'html':'UTF-8'}&amp;level=city&amp;id_place=" autocomplete="off">
        <ul class="ts-uv-results" data-ts-results></ul>
        <input type="hidden" value="" data-ts-picked-id>
      </div>
    {/if}
  </div>

  {* ─────────────────────────── the map of Morocco (ADR-331 step 5) ─────────────────────────── *}
  <div class="panel">
    <div class="panel-heading"><i class="icon-globe"></i> {l s='Map of Morocco' d='Modules.Twizauniverse.Admin'}</div>
    <p class="ts-intro">{l s='An SVG drawing of the twelve regions. Each region must carry its code as its id: MA-01 (Tanger-Tétouan-Al Hoceïma) to MA-12 (Dakhla-Oued Ed-Dahab). On the univers page each region becomes a link to its page, coloured when it holds univers, grey otherwise. Scripts, styles, links and pictures inside the file are removed.' d='Modules.Twizauniverse.Admin'}</p>
    {if $ts_map}
      <p><span class="ts-badge ts-ok">{l s='Regions found: %count%' d='Modules.Twizauniverse.Admin' sprintf=['%count%' => $ts_map.found|@count]}</span>
        {if $ts_map.missing}<span class="ts-badge ts-warning">{l s='Missing: %codes%' d='Modules.Twizauniverse.Admin' sprintf=['%codes%' => $ts_map.missing_text]}</span>{/if}</p>
      <div class="ts-uv-map-preview">{$ts_map.svg nofilter}</div>
    {else}
      <p><span class="ts-badge ts-warning">{l s='No map yet: the univers page shows the list of regions.' d='Modules.Twizauniverse.Admin'}</span></p>
    {/if}
    {if $ts_can_edit}
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" enctype="multipart/form-data" class="ts-uv-add">
        <input type="file" name="map_svg" accept=".svg,image/svg+xml" required>
        <button type="submit" name="submitTsPlaceMap" class="btn btn-primary btn-sm"><i class="icon-upload"></i> {if $ts_map}{l s='Replace the map' d='Modules.Twizauniverse.Admin'}{else}{l s='Upload the map' d='Modules.Twizauniverse.Admin'}{/if}</button>
      </form>
    {/if}
    {if $ts_can_edit}
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-uv-add">
        <div class="row">
          <div class="col-lg-6">
            <label>{l s='Credit shown under the map' d='Modules.Twizauniverse.Admin'}</label>
            <input type="text" class="form-control" name="map_credit" maxlength="255" value="{$ts_map_credit.text|escape:'html':'UTF-8'}">
            <p class="help-block">{l s='The author and the licence, when the drawing requires them (Wikimedia Commons: usually CC BY-SA).' d='Modules.Twizauniverse.Admin'}</p>
          </div>
          <div class="col-lg-4">
            <label>{l s='Its address (https)' d='Modules.Twizauniverse.Admin'}</label>
            <input type="url" class="form-control" name="map_credit_url" maxlength="255" value="{$ts_map_credit.url|escape:'html':'UTF-8'}">
          </div>
          <div class="col-lg-2">
            <label>&nbsp;</label>
            <button type="submit" name="submitTsPlaceMapCredit" class="btn btn-default btn-block">{l s='Save' d='Modules.Twizauniverse.Admin'}</button>
          </div>
        </div>
      </form>
    {/if}
    {if $ts_map && $ts_can_delete}
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-uv-add">
        <label class="ts-checkbox"><input type="checkbox" name="confirm_delete" value="1" required> {l s='Delete the map' d='Modules.Twizauniverse.Admin'}</label>
        <button type="submit" name="submitTsPlaceMapDelete" class="btn btn-link btn-sm"><i class="icon-trash"></i> {l s='Delete' d='Modules.Twizauniverse.Admin'}</button>
      </form>
    {/if}
  </div>

{else}

  <p><a href="{$ts_list_url|escape:'html':'UTF-8'}"><i class="icon-arrow-left"></i> {l s='All places' d='Modules.Twizauniverse.Admin'}</a>
    {if $ts_exists}&nbsp;·&nbsp;<a href="{$ts_public_url|escape:'html':'UTF-8'}" target="_blank" rel="noopener"><i class="icon-external-link"></i> {l s='View on the shop' d='Modules.Twizauniverse.Admin'}</a>{/if}
  </p>

  {if !$ts_exists}
    <div class="alert alert-warning">{if $ts_place.level == 'city' && $ts_products < 1}{l s='This city has no product yet: its page is shown only once published here.' d='Modules.Twizauniverse.Admin'}{else}{l s='This page is switched off: the place has no page on the shop.' d='Modules.Twizauniverse.Admin'}{/if}</div>
  {/if}

  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}{$ts_place_params|escape:'html':'UTF-8'}" enctype="multipart/form-data" class="panel ts-form">
    <div class="panel-heading"><i class="icon-file-text"></i> {$ts_place.name|escape:'html':'UTF-8'}
      <span class="ts-badge ts-info">{if $ts_place.level == 'region'}{l s='Region' d='Modules.Twizauniverse.Admin'}{else}{l s='City' d='Modules.Twizauniverse.Admin'}{/if}</span>
      <span class="ts-muted">{l s='Products' d='Modules.Twizauniverse.Admin'}: {$ts_products|intval}</span>
    </div>
    <input type="hidden" name="level" value="{$ts_place.level|escape:'html':'UTF-8'}">
    <input type="hidden" name="id_place" value="{$ts_place.id|intval}">

    <div class="row">
      <div class="col-lg-3">
        <label>{l s='Page on the shop' d='Modules.Twizauniverse.Admin'}</label>
        <select class="form-control" name="active">
          <option value="1"{if !$ts_page || $ts_page.active} selected{/if}>{l s='Published' d='Modules.Twizauniverse.Admin'}</option>
          <option value="0"{if $ts_page && !$ts_page.active} selected{/if}>{l s='Switched off' d='Modules.Twizauniverse.Admin'}</option>
        </select>
        <p class="help-block">{l s='Switched off, the place has no page at all.' d='Modules.Twizauniverse.Admin'}</p>
      </div>
    </div>

    {* one language at a time (2026-10-10): the tabs appear with JavaScript; without it every language shows *}
    <ul class="nav nav-tabs ts-uv-langtabs" data-ts-langtabs hidden role="tablist">
      {foreach from=$ts_languages item=lang}
        {assign var=tsL value=$lang.id_lang|intval}
        <li role="presentation"><a href="#ts-pl-lang-{$tsL}" role="tab" data-ts-langtab="{$tsL}"
          class="{if !$ts_fields[$tsL].tagline && !$ts_fields[$tsL].story}is-empty{/if}">{$lang.name|escape:'html':'UTF-8'}
          <span class="ts-uv-langtabs__dot" title="{l s='Nothing written in this language yet' d='Modules.Twizauniverse.Admin'}"></span></a></li>
      {/foreach}
    </ul>
    {foreach from=$ts_languages item=lang}
      {assign var=tsL value=$lang.id_lang|intval}
      {assign var=tsF value=$ts_fields[$tsL]}
      <fieldset class="ts-uv-lang" id="ts-pl-lang-{$tsL}" data-ts-langpane="{$tsL}"{if $lang.is_default} data-ts-default{/if} dir="{if $lang.iso_code == 'ar'}rtl{else}ltr{/if}">
        <legend>{$lang.name|escape:'html':'UTF-8'}</legend>
        <label>{l s='Line' d='Modules.Twizauniverse.Admin'}</label>
        <input type="text" class="form-control" name="tagline_{$tsL}" maxlength="255" value="{$tsF.tagline|escape:'html':'UTF-8'}" data-ts-lang-watch>
        <p class="help-block">{l s='One sentence under the name.' d='Modules.Twizauniverse.Admin'}</p>
        <label>{l s='The story' d='Modules.Twizauniverse.Admin'}</label>
        <textarea class="form-control" name="story_{$tsL}" rows="7">{$tsF.story|escape:'html':'UTF-8'}</textarea>
        <p class="help-block">{l s='Paragraphs separated by a blank line. Bold, italics, lists and links are kept; everything else pasted in is removed on saving.' d='Modules.Twizauniverse.Admin'}</p>
        <div class="row">
          <div class="col-lg-5">
            <label>{l s='Title for search engines' d='Modules.Twizauniverse.Admin'}</label>
            <input type="text" class="form-control" name="meta_title_{$tsL}" maxlength="255" value="{$tsF.meta_title|escape:'html':'UTF-8'}">
          </div>
          <div class="col-lg-7">
            <label>{l s='Description for search engines' d='Modules.Twizauniverse.Admin'}</label>
            <input type="text" class="form-control" name="meta_description_{$tsL}" maxlength="512" value="{$tsF.meta_description|escape:'html':'UTF-8'}">
          </div>
        </div>
      </fieldset>
    {/foreach}

    <fieldset class="ts-uv-lang">
      <legend>{l s='Photo' d='Modules.Twizauniverse.Admin'}</legend>
      {if $ts_hero_url}
        <p><img src="{$ts_hero_url|escape:'html':'UTF-8'}" alt="" class="ts-uv-hero-preview"></p>
        <label class="ts-checkbox"><input type="checkbox" name="hero_remove" value="1"> {l s='Remove this photo' d='Modules.Twizauniverse.Admin'}</label>
      {/if}
      <input type="file" name="hero_image" accept="image/jpeg,image/png,image/webp">
      <p class="help-block">{l s='JPEG, PNG or WebP, at least %min% pixels wide, at most 8 MB.' d='Modules.Twizauniverse.Admin' sprintf=['%min%' => $ts_hero_min]}</p>
    </fieldset>

    {if $ts_can_edit}
      <div class="panel-footer">
        <button type="submit" name="submitTsPlacePage" class="btn btn-default pull-right"><i class="process-icon-save"></i> {l s='Save' d='Modules.Twizauniverse.Admin'}</button>
      </div>
    {/if}
  </form>

  {* ─────────────────────────── crafts and know-how ─────────────────────────── *}
  <div class="panel">
    <div class="panel-heading"><i class="icon-th-large"></i> {l s='Crafts and know-how' d='Modules.Twizauniverse.Admin'} <span class="badge">{$ts_cards|@count}</span></div>
    <p class="ts-intro">{l s='Cards shown on the page in this order: a craft, a technique, a material the place is known for.' d='Modules.Twizauniverse.Admin'}</p>

    {foreach from=$ts_cards item=c}
      <details class="ts-uv-card" id="ts-pl-card-{$c.id_ts_place_card|intval}">
        <summary class="ts-uv-card__line">
          <span class="ts-uv-card__pos">{$c.position|intval}</span>
          {if $c.image_url}<img src="{$c.image_url|escape:'html':'UTF-8'}" alt="" class="ts-uv-card__thumb">{else}<span class="ts-uv-card__thumb ts-uv-card__thumb--none" aria-hidden="true"></span>{/if}
          <span class="ts-uv-card__title">{foreach from=$ts_languages item=lang}{if $lang.is_default}{$c.words[$lang.id_lang|intval].title|escape:'html':'UTF-8'}{/if}{/foreach}</span>
          {if !$c.active}<span class="ts-badge ts-warning">{l s='Hidden' d='Modules.Twizauniverse.Admin'}</span>{/if}
          <span class="ts-uv-card__edit"><i class="icon-pencil"></i> {l s='Edit' d='Modules.Twizauniverse.Admin'}</span>
        </summary>
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}{$ts_place_params|escape:'html':'UTF-8'}" enctype="multipart/form-data" class="ts-uv-card-form">
        <input type="hidden" name="level" value="{$ts_place.level|escape:'html':'UTF-8'}">
        <input type="hidden" name="id_place" value="{$ts_place.id|intval}">
        <input type="hidden" name="id_ts_place_card" value="{$c.id_ts_place_card|intval}">
        <div class="row">
          <div class="col-lg-2">
            {if $c.image_url}<img src="{$c.image_url|escape:'html':'UTF-8'}" alt="" class="ts-uv-card-thumb">{/if}
            <label>{l s='Position' d='Modules.Twizauniverse.Admin'}</label>
            <input type="number" class="form-control" name="position" min="0" value="{$c.position|intval}">
            <input type="hidden" name="card_active" value="0">
            <label class="ts-checkbox"><input type="checkbox" name="card_active" value="1"{if $c.active} checked{/if}> {l s='Shown' d='Modules.Twizauniverse.Admin'}</label>
          </div>
          {foreach from=$ts_languages item=lang}
            {assign var=tsL value=$lang.id_lang|intval}
            <div class="col-lg-4" dir="{if $lang.iso_code == 'ar'}rtl{else}ltr{/if}">
              <label>{l s='Title' d='Modules.Twizauniverse.Admin'} [{$lang.iso_code|escape:'html':'UTF-8'}]{if $lang.is_default} <sup class="ts-required">*</sup>{/if}</label>
              <input type="text" class="form-control" name="card_title_{$tsL}" maxlength="128" value="{$c.words[$tsL].title|escape:'html':'UTF-8'}">
              <label>{l s='Text' d='Modules.Twizauniverse.Admin'}</label>
              <textarea class="form-control" name="card_text_{$tsL}" rows="3">{$c.words[$tsL].text|escape:'html':'UTF-8'}</textarea>
            </div>
          {/foreach}
        </div>
        <div class="ts-uv-card-actions">
          <input type="file" name="card_image" accept="image/jpeg,image/png,image/webp">
          {if $c.image_url}<label class="ts-checkbox"><input type="checkbox" name="card_image_remove" value="1"> {l s='Remove the picture' d='Modules.Twizauniverse.Admin'}</label>{/if}
          {if $ts_can_edit}
            <button type="submit" name="submitTsPlaceCard" class="btn btn-default btn-sm"><i class="icon-save"></i> {l s='Save' d='Modules.Twizauniverse.Admin'}</button>
            <button type="submit" name="submitTsPlaceCardDelete" class="btn btn-link btn-sm ts-geo-delete"
                    onclick="return confirm('{l s='Delete this card? Its words and its picture go with it.' d='Modules.Twizauniverse.Admin' js=1}');"><i class="icon-trash"></i> {l s='Delete' d='Modules.Twizauniverse.Admin'}</button>
          {/if}
        </div>
      </form>
      </details>
    {/foreach}

    {if $ts_can_edit}
      <details class="ts-uv-card-add"{if !$ts_cards} open{/if}>
        <summary class="btn btn-default"><i class="icon-plus"></i> {l s='Add a card' d='Modules.Twizauniverse.Admin'}</summary>
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}{$ts_place_params|escape:'html':'UTF-8'}" enctype="multipart/form-data" class="ts-uv-card-form ts-uv-card-form--new">
        <input type="hidden" name="level" value="{$ts_place.level|escape:'html':'UTF-8'}">
        <input type="hidden" name="id_place" value="{$ts_place.id|intval}">
        <input type="hidden" name="id_ts_place_card" value="0">
        <input type="hidden" name="card_active" value="1">
        <div class="row">
          {foreach from=$ts_languages item=lang}
            {assign var=tsL value=$lang.id_lang|intval}
            <div class="col-lg-5" dir="{if $lang.iso_code == 'ar'}rtl{else}ltr{/if}">
              <label>{l s='Title' d='Modules.Twizauniverse.Admin'} [{$lang.iso_code|escape:'html':'UTF-8'}]{if $lang.is_default} <sup class="ts-required">*</sup>{/if}</label>
              <input type="text" class="form-control" name="card_title_{$tsL}" maxlength="128" {if $lang.is_default}required{/if}>
              <label>{l s='Text' d='Modules.Twizauniverse.Admin'}</label>
              <textarea class="form-control" name="card_text_{$tsL}" rows="3"></textarea>
            </div>
          {/foreach}
        </div>
        <div class="ts-uv-card-actions">
          <input type="file" name="card_image" accept="image/jpeg,image/png,image/webp">
          <span class="help-block">{l s='Picture: at least %min% pixels wide.' d='Modules.Twizauniverse.Admin' sprintf=['%min%' => $ts_card_min]}</span>
          <button type="submit" name="submitTsPlaceCard" class="btn btn-primary btn-sm"><i class="icon-plus"></i> {l s='Add' d='Modules.Twizauniverse.Admin'}</button>
        </div>
      </form>
      </details>
    {/if}
  </div>

  {if $ts_can_delete && $ts_page}
    <div class="panel">
      <div class="panel-heading"><i class="icon-trash"></i> {l s='Delete' d='Modules.Twizauniverse.Admin'}</div>
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}{$ts_place_params|escape:'html':'UTF-8'}">
        <input type="hidden" name="level" value="{$ts_place.level|escape:'html':'UTF-8'}">
        <input type="hidden" name="id_place" value="{$ts_place.id|intval}">
        <label class="ts-checkbox"><input type="checkbox" name="confirm_delete" value="1" required> {l s='Delete what was written for this place: its words, photo and cards. The page then shows only what is computed (a city without products then has no page).' d='Modules.Twizauniverse.Admin'}</label>
        <button type="submit" name="submitTsPlacePageDelete" class="btn btn-danger"><i class="icon-trash"></i> {l s='Delete' d='Modules.Twizauniverse.Admin'}</button>
      </form>
    </div>
  {/if}

{/if}
</div>
