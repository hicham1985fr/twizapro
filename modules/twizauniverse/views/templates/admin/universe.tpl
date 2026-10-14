{*
 * TWIZA Universe — the univers screen (ADR-331 step 2c).
 * The list, or one univers: its page, its scope, its categories, its products.
 * « Maroc » is the Marketplace: whole country, always open, never deleted.
 *}
{assign var=tsD value='Modules.Twizauniverse.Admin'}
<div class="ts-admin ts-uv">

{if $ts_view == 'list'}

  {* ADR-342 step 1 (owner, 2026-10-14) — first, whether visitors can open
     the pages at all: one switch for every univers, region and city page,
     said before the list it governs (PageVisibility). *}
  <div class="alert {if $ts_pages_public}alert-success{else}alert-warning{/if} ts-uv-publish" id="ts-uv-pages">
    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-uv-publish__form">
      <div class="ts-uv-publish__text">
        <strong>{if $ts_pages_public}{l s='The univers pages are published.' d='Modules.Twizauniverse.Admin'}{else}{l s='The univers pages are not published yet.' d='Modules.Twizauniverse.Admin'}{/if}</strong>
        <span>{if $ts_pages_public}{l s='Every visitor can open a univers, region or city page.' d='Modules.Twizauniverse.Admin'}{else}{l s='A visitor gets « page not found »; you, logged into this back office, still see them (not indexed). The /univers index stays open, without a menu link.' d='Modules.Twizauniverse.Admin'}{/if}</span>
      </div>
      {if $ts_can_edit}
        <input type="hidden" name="public" value="{if $ts_pages_public}0{else}1{/if}">
        <button type="submit" name="submitTsUniversePages" class="btn {if $ts_pages_public}btn-default{else}btn-primary{/if}">{if $ts_pages_public}{l s='Unpublish' d='Modules.Twizauniverse.Admin'}{else}{l s='Publish the pages' d='Modules.Twizauniverse.Admin'}{/if}</button>
      {/if}
    </form>
  </div>

  <div class="panel">
    <div class="panel-heading"><i class="icon-globe"></i> {l s='Univers' d='Modules.Twizauniverse.Admin'} <span class="badge">{$ts_universes|@count}</span></div>
    <p class="ts-intro">{l s='A univers is a territory and the craft it is known for: a page of its own, a geographic scope of any places (a region, provinces, a city, a douar), the categories it admits, and its products. « Maroc », the whole country, is the Marketplace.' d='Modules.Twizauniverse.Admin'}</p>

    <div class="table-responsive">
      <table class="table ts-table ts-uv-list">
        <thead>
          <tr>
            <th>{l s='Univers' d='Modules.Twizauniverse.Admin'}</th>
            <th>{l s='Where' d='Modules.Twizauniverse.Admin'}</th>
            <th>{l s='What it takes in' d='Modules.Twizauniverse.Admin'}</th>
            <th class="text-center">{l s='Products on sale' d='Modules.Twizauniverse.Admin'}</th>
            <th>{l s='State' d='Modules.Twizauniverse.Admin'}</th>
            <th><span class="sr-only">{l s='Actions' d='Modules.Twizauniverse.Admin'}</span></th>
          </tr>
        </thead>
        <tbody>
        {foreach from=$ts_universes item=u}
          <tr{if !$u.active} class="ts-uv-row--off"{/if}>
            <td>
              <a href="{$u.edit_url|escape:'html':'UTF-8'}"><strong>{$u.name|escape:'html':'UTF-8'}</strong></a>
              {if $u.is_root}<span class="ts-badge ts-info">{l s='Marketplace' d='Modules.Twizauniverse.Admin'}</span>{/if}
              {if $u.tagline}<br><span class="ts-muted ts-uv-tagline">{$u.tagline|escape:'html':'UTF-8'|truncate:90:'…'}</span>{/if}
            </td>
            <td>
              {if $u.is_root}{l s='All of Morocco' d='Modules.Twizauniverse.Admin'}
              {elseif $u.scope_text}{$u.scope_text|escape:'html':'UTF-8'}
              {else}<span class="ts-badge ts-warning">{l s='No scope yet' d='Modules.Twizauniverse.Admin'}</span>{/if}
            </td>
            <td class="ts-uv-admits">
              {if $u.is_root}{l s='The whole catalogue' d='Modules.Twizauniverse.Admin'}
              {elseif $u.admits}{', '|implode:$u.admits|escape:'html':'UTF-8'}
              {else}<span class="ts-badge ts-warning">{l s='Nothing yet' d='Modules.Twizauniverse.Admin'}</span>{/if}
            </td>
            <td class="text-center">
              {if $u.is_root}<span class="ts-muted">{l s='All' d='Modules.Twizauniverse.Admin'}</span>
              {else}
                <strong>{$u.products|intval}</strong>
                {if $u.members_count != $u.products}<br><span class="ts-muted">{l s='of %n% in the univers' d='Modules.Twizauniverse.Admin' sprintf=['%n%' => $u.members_count|intval]}</span>{/if}
                {if isset($ts_pending[$u.id_ts_universe]) && ($ts_pending[$u.id_ts_universe].add || $ts_pending[$u.id_ts_universe].remove)}
                  <br><span class="ts-badge ts-info" title="{l s='What the rule would change' d='Modules.Twizauniverse.Admin'}">{l s='Rule' d='Modules.Twizauniverse.Admin'}: +{$ts_pending[$u.id_ts_universe].add|intval} −{$ts_pending[$u.id_ts_universe].remove|intval}</span>
                {/if}
              {/if}
            </td>
            <td>{include file=$smarty.const._PS_MODULE_DIR_|cat:'twizauniverse/views/templates/admin/_health.tpl' h=$u.health fix_url=$u.edit_url}</td>
            <td class="text-right ts-row-actions">
              <a class="btn btn-default btn-sm" href="{$u.edit_url|escape:'html':'UTF-8'}"><i class="icon-pencil"></i> {l s='Edit' d='Modules.Twizauniverse.Admin'}</a>
              {if $u.active}<a class="btn btn-default btn-sm" href="{$u.public_url|escape:'html':'UTF-8'}" target="_blank" rel="noopener"><i class="icon-external-link"></i> {if $u.is_root || $ts_pages_public}{l s='View' d='Modules.Twizauniverse.Admin'}{else}{l s='Preview' d='Modules.Twizauniverse.Admin'}{/if}</a>{/if}
              {if $ts_can_edit && !$u.is_root}
                <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form">
                  <input type="hidden" name="id_ts_universe" value="{$u.id_ts_universe|intval}">
                  <button type="submit" name="submitTsUniverseToggle" class="btn btn-link btn-sm">{if $u.active}{l s='Switch off' d='Modules.Twizauniverse.Admin'}{else}{l s='Switch on' d='Modules.Twizauniverse.Admin'}{/if}</button>
                </form>
              {/if}
            </td>
          </tr>
        {/foreach}
        </tbody>
      </table>
    </div>
    <p class="help-block">{l s='Shown in the order of the shop; the position of a univers is changed on its own page.' d='Modules.Twizauniverse.Admin'}</p>
  </div>

  {* ADR-342, third step (owner, 2026-10-14) — the rule and its updates, in plain words *}
  <div class="panel" id="ts-uv-auto">
    <div class="panel-heading"><i class="icon-refresh"></i> {l s='Automatic update of the products' d='Modules.Twizauniverse.Admin'}</div>
    <p class="ts-intro">{l s='A product enters a univers by itself when a partner located in one of its places offers it, and the univers takes it in (by its category or its type). Products you add by hand always stay; those you exclude never enter. Demonstration partners never count.' d='Modules.Twizauniverse.Admin'}</p>
    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-uv-publish__form">
      <div class="ts-uv-publish__text">
        <strong>{if $ts_auto}{l s='The automatic update is on.' d='Modules.Twizauniverse.Admin'}{else}{l s='The automatic update is off.' d='Modules.Twizauniverse.Admin'}{/if}</strong>
        <span class="ts-muted">{if $ts_auto}{l s='It runs every %min% minutes, and at once after a change of places or of what a univers takes in.' d='Modules.Twizauniverse.Admin' sprintf=['%min%' => $ts_auto_every]}{else}{l s='Nothing changes by itself: apply the rule from each univers page.' d='Modules.Twizauniverse.Admin'}{/if}</span>
      </div>
      {if $ts_can_edit}
        <input type="hidden" name="auto" value="{if $ts_auto}0{else}1{/if}">
        <button type="submit" name="submitTsUniverseAuto" class="btn btn-default">{if $ts_auto}{l s='Switch off' d='Modules.Twizauniverse.Admin'}{else}{l s='Switch on' d='Modules.Twizauniverse.Admin'}{/if}</button>
      {/if}
    </form>

    <h4 class="ts-uv-sub">{l s='Latest updates' d='Modules.Twizauniverse.Admin'}</h4>
    {if $ts_runs}
      <table class="table ts-table">
        <thead><tr><th>{l s='When' d='Modules.Twizauniverse.Admin'}</th><th>{l s='Started by' d='Modules.Twizauniverse.Admin'}</th><th class="text-center">{l s='Products added' d='Modules.Twizauniverse.Admin'}</th><th class="text-center">{l s='Products taken out' d='Modules.Twizauniverse.Admin'}</th><th><span class="sr-only">{l s='Actions' d='Modules.Twizauniverse.Admin'}</span></th></tr></thead>
        <tbody>
        {foreach from=$ts_runs item=run}
          <tr>
            <td>{$run.created_at|escape:'html':'UTF-8'}</td>
            <td>{if $run.trigger == 'auto'}{l s='The automatic update' d='Modules.Twizauniverse.Admin'}{elseif $run.trigger == 'cli'}{l s='A technical script' d='Modules.Twizauniverse.Admin'}{else}{l s='Someone, from a univers page' d='Modules.Twizauniverse.Admin'}{/if}</td>
            <td class="text-center">{$run.added|intval}</td>
            <td class="text-center">{$run.removed|intval}</td>
            <td class="text-right">
              {if $run.rolled_back_at}<span class="ts-badge ts-warning">{l s='Undone' d='Modules.Twizauniverse.Admin'} {$run.rolled_back_at|escape:'html':'UTF-8'}</span>
              {elseif $ts_can_edit && $run.id_ts_universe_run == $ts_last_open_run}
                {capture assign=tsUndoAsk}{l s='Undo this update? The %added% product(s) it added are taken out and the %removed% it took out are put back. Products added by hand are not touched.' d='Modules.Twizauniverse.Admin' sprintf=['%added%' => $run.added|intval, '%removed%' => $run.removed|intval]}{/capture}
                <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form" onsubmit="return window.confirm(this.getAttribute('data-ask'));" data-ask="{$tsUndoAsk|escape:'html':'UTF-8'}">
                  <input type="hidden" name="id_run" value="{$run.id_ts_universe_run|intval}">
                  <button type="submit" name="submitTsUniverseUndo" class="btn btn-default btn-sm"><i class="icon-undo"></i> {l s='Undo this update' d='Modules.Twizauniverse.Admin'}</button>
                </form>
              {/if}
            </td>
          </tr>
        {/foreach}
        </tbody>
      </table>
      <p class="help-block">{l s='Only the latest update can be undone: it takes out the products that update added and puts back those it took out.' d='Modules.Twizauniverse.Admin'}</p>
    {else}
      <p class="ts-muted">{l s='No update yet.' d='Modules.Twizauniverse.Admin'}</p>
    {/if}
  </div>

{else}

  {assign var=tsId value=$ts_id}

  <p class="ts-uv-back"><a href="{$ts_list_url|escape:'html':'UTF-8'}"><i class="icon-arrow-left"></i> {l s='All univers' d='Modules.Twizauniverse.Admin'}</a>
    {if $ts_universe && $ts_universe.active}&nbsp;·&nbsp;<a href="{$ts_public_url|escape:'html':'UTF-8'}" target="_blank" rel="noopener"><i class="icon-external-link"></i> {if $ts_is_root || $ts_pages_public}{l s='View on the shop' d='Modules.Twizauniverse.Admin'}{else}{l s='Preview' d='Modules.Twizauniverse.Admin'}{/if}</a>{/if}
  </p>

  {* ───────────── where it stands, and the steps that build it ───────────── *}
  {if $ts_health}
    {assign var=tsHf value=$ts_health.facts}
    <div class="panel ts-uv-status ts-uv-status--{$ts_health.tone|escape:'html':'UTF-8'}">
      <div class="ts-uv-status__head">
        <strong class="ts-uv-status__title">{l s='State' d='Modules.Twizauniverse.Admin'}</strong>
        {include file=$smarty.const._PS_MODULE_DIR_|cat:'twizauniverse/views/templates/admin/_health.tpl' h=$ts_health fix_url=''}
        {if $ts_health.fix}<a class="btn btn-default btn-sm ts-uv-status__go" href="#ts-uv-{$ts_health.fix|escape:'html':'UTF-8'}">{l s='Go to the step' d='Modules.Twizauniverse.Admin'} <i class="icon-angle-down"></i></a>{/if}
      </div>
      {if !$ts_is_root}
        <ol class="ts-uv-steps">
          <li class="ts-uv-step is-done"><a href="#ts-uv-page"><span class="ts-uv-step__mark" aria-hidden="true"></span>
            <span class="ts-uv-step__name">{l s='Its page' d='Modules.Twizauniverse.Admin'}</span>
            <span class="ts-uv-step__fact">{if $ts_universe.active}{l s='Active' d='Modules.Twizauniverse.Admin'}{else}{l s='Switched off' d='Modules.Twizauniverse.Admin'}{/if}</span></a></li>
          <li class="ts-uv-step{if $ts_health.steps.scope} is-done{/if}"><a href="#ts-uv-scope"><span class="ts-uv-step__mark" aria-hidden="true"></span>
            <span class="ts-uv-step__name">{l s='Its scope' d='Modules.Twizauniverse.Admin'}</span>
            <span class="ts-uv-step__fact">{l s='Places: %n%' d='Modules.Twizauniverse.Admin' sprintf=['%n%' => $tsHf.places]}</span></a></li>
          <li class="ts-uv-step{if $ts_health.steps.admitted} is-done{/if}"><a href="#ts-uv-admitted"><span class="ts-uv-step__mark" aria-hidden="true"></span>
            <span class="ts-uv-step__name">{l s='What it takes in' d='Modules.Twizauniverse.Admin'}</span>
            <span class="ts-uv-step__fact">{l s='Categories: %n%' d='Modules.Twizauniverse.Admin' sprintf=['%n%' => $tsHf.categories]} · {l s='Types: %n%' d='Modules.Twizauniverse.Admin' sprintf=['%n%' => $tsHf.types]}</span></a></li>
          <li class="ts-uv-step{if $ts_health.steps.partners} is-done{/if}"><a href="#ts-uv-rule"><span class="ts-uv-step__mark" aria-hidden="true"></span>
            <span class="ts-uv-step__name">{l s='Partners in its scope' d='Modules.Twizauniverse.Admin'}</span>
            <span class="ts-uv-step__fact">{if $tsHf.partners === null}{l s='Unknown' d='Modules.Twizauniverse.Admin'}{else}{l s='Partners: %n%' d='Modules.Twizauniverse.Admin' sprintf=['%n%' => $tsHf.partners]}{/if}</span></a></li>
          <li class="ts-uv-step{if $ts_health.steps.products} is-done{/if}"><a href="#ts-uv-products"><span class="ts-uv-step__mark" aria-hidden="true"></span>
            <span class="ts-uv-step__name">{l s='Products on sale' d='Modules.Twizauniverse.Admin'}</span>
            <span class="ts-uv-step__fact">{l s='On sale: %n%' d='Modules.Twizauniverse.Admin' sprintf=['%n%' => $tsHf.on_sale]}{if $tsHf.members != $tsHf.on_sale} <span class="ts-muted">/ {$tsHf.members|intval}</span>{/if}</span></a></li>
        </ol>
      {/if}
    </div>
  {/if}

  {* ─────────────────────────── the page ─────────────────────────── *}
  {* ADR-342 step 2 (owner, 2026-10-14) — the page in five numbered sections,
     each reachable from here; what is saved how is said under each. *}
  {if $ts_universe}
    <nav class="ts-uv-nav" aria-label="{l s='Sections of this page' d='Modules.Twizauniverse.Admin'}">
      <a href="#ts-uv-page"><span class="ts-uv-nav__n">1</span> {l s='Presentation' d='Modules.Twizauniverse.Admin'}</a>
      <a href="#ts-uv-scope"><span class="ts-uv-nav__n">2</span> {l s='Where' d='Modules.Twizauniverse.Admin'}</a>
      <a href="#ts-uv-admitted"><span class="ts-uv-nav__n">3</span> {l s='What it takes in' d='Modules.Twizauniverse.Admin'}</a>
      <a href="#ts-uv-products"><span class="ts-uv-nav__n">4</span> {l s='Products' d='Modules.Twizauniverse.Admin'}</a>
      <a href="#ts-uv-advanced"><span class="ts-uv-nav__n">5</span> {l s='Advanced' d='Modules.Twizauniverse.Admin'}</a>
    </nav>
  {/if}

  <h2 class="ts-uv-section" id="ts-uv-s1"><span class="ts-uv-section__n">1</span> {l s='Presentation' d='Modules.Twizauniverse.Admin'}
    <small>{l s='What a visitor reads: the name, a sentence, the story and the photo.' d='Modules.Twizauniverse.Admin'}</small></h2>
  <form id="ts-uv-page" method="post" action="{$ts_form_action|escape:'html':'UTF-8'}{if $tsId}&amp;id_ts_universe={$tsId}{else}&amp;add=1{/if}" enctype="multipart/form-data" class="panel ts-form">
    <div class="panel-heading"><i class="icon-file-text"></i>
      {if $ts_universe}{$ts_universe.name|escape:'html':'UTF-8'}{else}{l s='Add a univers' d='Modules.Twizauniverse.Admin'}{/if}
      {if $ts_is_root}<span class="ts-badge ts-info">{l s='Marketplace' d='Modules.Twizauniverse.Admin'}</span>{/if}
    </div>
    <input type="hidden" name="id_ts_universe" value="{$tsId}">

    {if !$ts_universe}
    <div class="row">
      <div class="col-lg-3">
        <label>{l s='Code' d='Modules.Twizauniverse.Admin'}{if !$ts_universe} <sup class="ts-required">*</sup>{/if}</label>
        {if $ts_universe}
          <p class="form-control-static"><code>{$ts_universe.code|escape:'html':'UTF-8'}</code></p>
          <p class="help-block">{l s='Fixed once created: the scripts and their ledgers know the univers by it.' d='Modules.Twizauniverse.Admin'}</p>
        {else}
          <input type="text" class="form-control" name="code" required maxlength="48" pattern="[a-z0-9]+(-[a-z0-9]+)*" value="{$ts_posted_code|escape:'html':'UTF-8'}" data-ts-code>
          <p class="help-block">{l s='Lower-case letters, digits and dashes, e.g. cuivre-de-fes. Filled in from the name as you type it; fixed once created.' d='Modules.Twizauniverse.Admin'}</p>
        {/if}
      </div>
      {if $ts_universe}
        <div class="col-lg-2">
          <label>{l s='Position' d='Modules.Twizauniverse.Admin'}</label>
          <input type="number" class="form-control" name="position" min="0" value="{$ts_universe.position|intval}">
        </div>
      {/if}
      <div class="col-lg-2">
        <label>{l s='Active' d='Modules.Twizauniverse.Admin'}</label>
        {if $ts_is_root}
          <p class="form-control-static"><span class="ts-badge ts-ok">{l s='Yes' d='Modules.Twizauniverse.Admin'}</span></p>
          <input type="hidden" name="active" value="1">
        {else}
          <select class="form-control" name="active">
            <option value="1"{if !$ts_universe || $ts_universe.active} selected{/if}>{l s='Yes' d='Modules.Twizauniverse.Admin'}</option>
            <option value="0"{if $ts_universe && !$ts_universe.active} selected{/if}>{l s='No' d='Modules.Twizauniverse.Admin'}</option>
          </select>
        {/if}
      </div>
    </div>

    {/if}

    {* one language at a time: the tabs appear with JavaScript; without it every language shows, as before *}
    <ul class="nav nav-tabs ts-uv-langtabs" data-ts-langtabs hidden role="tablist">
      {foreach from=$ts_languages item=lang}
        {assign var=tsL value=$lang.id_lang|intval}
        <li role="presentation"><a href="#ts-uv-lang-{$tsL}" role="tab" data-ts-langtab="{$tsL}"
          class="{if !$ts_fields[$tsL].name}is-empty{/if}">{$lang.name|escape:'html':'UTF-8'}{if $lang.is_default} <sup class="ts-required">*</sup>{/if}
          <span class="ts-uv-langtabs__dot" title="{l s='No name in this language yet' d='Modules.Twizauniverse.Admin'}"></span></a></li>
      {/foreach}
    </ul>
    {foreach from=$ts_languages item=lang}
      {assign var=tsL value=$lang.id_lang|intval}
      {assign var=tsF value=$ts_fields[$tsL]}
      <fieldset class="ts-uv-lang" id="ts-uv-lang-{$tsL}" data-ts-langpane="{$tsL}"{if $lang.is_default} data-ts-default{/if} dir="{if $lang.iso_code == 'ar'}rtl{else}ltr{/if}">
        <legend>{$lang.name|escape:'html':'UTF-8'}</legend>
        <div class="row">
          <div class="col-lg-5">
            <label for="ts-uv-name-{$tsL}">{l s='Name' d='Modules.Twizauniverse.Admin'}{if $lang.is_default} <sup class="ts-required">*</sup>{/if}</label>
            <input type="text" class="form-control" id="ts-uv-name-{$tsL}" name="name_{$tsL}" maxlength="128" {if $lang.is_default}required data-ts-code-source{/if} value="{if isset($tsF.name)}{$tsF.name|escape:'html':'UTF-8'}{/if}">
          </div>
          <div class="col-lg-4">
            <label for="ts-uv-rw-{$tsL}">{l s='Address' d='Modules.Twizauniverse.Admin'}</label>
            <div class="input-group"><span class="input-group-addon" dir="ltr">/univers/</span>
              <input type="text" class="form-control" dir="ltr" id="ts-uv-rw-{$tsL}" name="link_rewrite_{$tsL}" maxlength="128" value="{if isset($tsF.link_rewrite)}{$tsF.link_rewrite|escape:'html':'UTF-8'}{/if}">
            </div>
            <p class="help-block">{if $lang.is_default}{l s='Empty: made from the name.' d='Modules.Twizauniverse.Admin'}{else}{l s='Empty: the same as the default language.' d='Modules.Twizauniverse.Admin'}{/if}</p>
          </div>
        </div>
        <label for="ts-uv-line-{$tsL}">{l s='Line' d='Modules.Twizauniverse.Admin'}</label>
        <input type="text" class="form-control" id="ts-uv-line-{$tsL}" name="tagline_{$tsL}" maxlength="255" value="{if isset($tsF.tagline)}{$tsF.tagline|escape:'html':'UTF-8'}{/if}">
        <p class="help-block">{l s='One sentence under the name, on the page and on its card.' d='Modules.Twizauniverse.Admin'}</p>
        <label for="ts-uv-story-{$tsL}">{l s='The story' d='Modules.Twizauniverse.Admin'}</label>
        <textarea class="form-control" id="ts-uv-story-{$tsL}" name="story_{$tsL}" rows="7">{if isset($tsF.story)}{$tsF.story|escape:'html':'UTF-8'}{/if}</textarea>
        <p class="help-block">{l s='Paragraphs separated by a blank line. Bold, italics, lists and links are kept; everything else pasted in is removed on saving.' d='Modules.Twizauniverse.Admin'}</p>
        <details class="ts-uv-seo"{if (isset($tsF.meta_title) && $tsF.meta_title) || (isset($tsF.meta_description) && $tsF.meta_description)} open{/if}>
          <summary>{l s='Search engines (optional)' d='Modules.Twizauniverse.Admin'}</summary>
        <div class="row">
          <div class="col-lg-5">
            <label for="ts-uv-mt-{$tsL}">{l s='Title for search engines' d='Modules.Twizauniverse.Admin'}</label>
            <input type="text" class="form-control" id="ts-uv-mt-{$tsL}" name="meta_title_{$tsL}" maxlength="255" value="{if isset($tsF.meta_title)}{$tsF.meta_title|escape:'html':'UTF-8'}{/if}">
          </div>
          <div class="col-lg-7">
            <label for="ts-uv-md-{$tsL}">{l s='Description for search engines' d='Modules.Twizauniverse.Admin'}</label>
            <input type="text" class="form-control" id="ts-uv-md-{$tsL}" name="meta_description_{$tsL}" maxlength="512" value="{if isset($tsF.meta_description)}{$tsF.meta_description|escape:'html':'UTF-8'}{/if}">
          </div>
        </div>
        </details>
      </fieldset>
    {/foreach}

    <fieldset class="ts-uv-lang">
      <legend>{l s='Photo' d='Modules.Twizauniverse.Admin'}</legend>
      {if $ts_hero_url}
        <p><img src="{$ts_hero_url|escape:'html':'UTF-8'}" alt="" class="ts-uv-hero-preview"></p>
        <label class="ts-checkbox"><input type="checkbox" name="hero_remove" value="1"> {l s='Remove this photo' d='Modules.Twizauniverse.Admin'}</label>
      {/if}
      <input type="file" name="hero_image" aria-label="{l s='Photo' d='Modules.Twizauniverse.Admin'}" accept="image/jpeg,image/png,image/webp">
      <p class="help-block">{l s='JPEG, PNG or WebP, at least %min% pixels wide, at most 8 MB. Without a photo, the page shows the cover of its newest product.' d='Modules.Twizauniverse.Admin' sprintf=['%min%' => $ts_hero_min]}</p>
    </fieldset>

    {if ($ts_universe && $ts_can_edit) || (!$ts_universe && $ts_can_add)}
      <div class="panel-footer">
        <span class="ts-uv-savenote">{if $ts_universe}{l s='This button saves the presentation, in every language, and the photo.' d='Modules.Twizauniverse.Admin'}{else}{l s='Once created, you will give it its places, what it takes in and its products.' d='Modules.Twizauniverse.Admin'}{/if}</span>
        <button type="submit" name="submitTsUniverse" class="btn btn-primary pull-right"><i class="process-icon-save"></i> {if $ts_universe}{l s='Save the presentation' d='Modules.Twizauniverse.Admin'}{else}{l s='Create the univers' d='Modules.Twizauniverse.Admin'}{/if}</button>
      </div>
    {/if}
  </form>

  {if $ts_universe}

  <h2 class="ts-uv-section" id="ts-uv-s2"><span class="ts-uv-section__n">2</span> {l s='Where' d='Modules.Twizauniverse.Admin'}
    <small>{l s='The places it covers. Each place is saved as soon as you add or remove it.' d='Modules.Twizauniverse.Admin'}</small></h2>
  {* ─────────────────────────── the scope ─────────────────────────── *}
  <div class="panel" id="ts-uv-scope">
    <div class="panel-heading"><i class="icon-map-marker"></i> {l s='Scope' d='Modules.Twizauniverse.Admin'} <span class="badge">{$ts_scope|@count}</span></div>
    <p class="ts-intro">{l s='The places the univers covers, at any level: a region, provinces, a city, a douar. A product belongs to it when a partner standing inside one of them offers it, and the product is admitted, by its category or its type.' d='Modules.Twizauniverse.Admin'}</p>

    {if $ts_scope}
      <ul class="ts-uv-chips">
        {foreach from=$ts_scope item=p}
          <li class="ts-uv-chip{if $p.redundant} ts-uv-chip--warn{/if}">
            <span class="ts-muted">{$p.level|escape:'html':'UTF-8'}</span> {$p.label|escape:'html':'UTF-8'}
            {if $p.redundant}<em>{l s='already covered by another place' d='Modules.Twizauniverse.Admin'}</em>{/if}
            {if $ts_can_edit && !$ts_is_root}
              <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_universe={$tsId}" class="ts-inline-form">
                <input type="hidden" name="id_ts_universe" value="{$tsId}"><input type="hidden" name="place_key" value="{$p.key|escape:'html':'UTF-8'}">
                <button type="submit" name="submitTsUniversePlaceRemove" class="btn btn-link btn-xs" title="{l s='Remove' d='Modules.Twizauniverse.Admin'}">×</button>
              </form>
            {/if}
          </li>
        {/foreach}
      </ul>
    {else}
      <p><span class="ts-badge ts-warning">{l s='No scope yet' d='Modules.Twizauniverse.Admin'}</span></p>
    {/if}

    {if $ts_is_root}
      <p class="help-block">{l s='« Maroc » holds the whole country: its scope does not change.' d='Modules.Twizauniverse.Admin'}</p>
    {elseif $ts_can_edit}
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_universe={$tsId}" class="ts-uv-add" data-ts-place-form>
        <input type="hidden" name="id_ts_universe" value="{$tsId}">
        <div class="row">
          <div class="col-lg-2">
            <label for="ts-uv-level">{l s='Level' d='Modules.Twizauniverse.Admin'}</label>
            <select class="form-control" id="ts-uv-level" name="place_level" data-ts-level>
              <option value="region">{l s='Region' d='Modules.Twizauniverse.Admin'}</option>
              <option value="province" selected>{l s='Province' d='Modules.Twizauniverse.Admin'}</option>
              <option value="city">{l s='City, commune or locality' d='Modules.Twizauniverse.Admin'}</option>
            </select>
          </div>
          <div class="col-lg-6">
            <label>{l s='Place' d='Modules.Twizauniverse.Admin'}</label>
            <select class="form-control" name="place_id_region" aria-label="{l s='Place' d='Modules.Twizauniverse.Admin'} — {l s='Region' d='Modules.Twizauniverse.Admin'}" data-ts-for="region" hidden>
              <option value="">{l s='— Choose a region —' d='Modules.Twizauniverse.Admin'}</option>
              {foreach from=$ts_regions item=r}<option value="{$r.id|intval}">{$r.name|escape:'html':'UTF-8'}</option>{/foreach}
            </select>
            <select class="form-control" name="place_id_province" aria-label="{l s='Place' d='Modules.Twizauniverse.Admin'} — {l s='Province' d='Modules.Twizauniverse.Admin'}" data-ts-for="province">
              <option value="">{l s='— Choose a province —' d='Modules.Twizauniverse.Admin'}</option>
              {foreach from=$ts_provinces item=r}<option value="{$r.id|intval}">{$r.name|escape:'html':'UTF-8'} — {$r.region|escape:'html':'UTF-8'}</option>{/foreach}
            </select>
            <div data-ts-for="city" hidden>
              <input type="search" class="form-control" aria-label="{l s='Place' d='Modules.Twizauniverse.Admin'} — {l s='City, commune or locality' d='Modules.Twizauniverse.Admin'}" placeholder="{l s='Type two letters of a city, commune or douar' d='Modules.Twizauniverse.Admin'}"
                     data-ts-search="{$ts_search_url|escape:'html':'UTF-8'}&amp;action=searchPlaces" autocomplete="off">
              <ul class="ts-uv-results" data-ts-results></ul>
              <input type="hidden" name="place_pick" value="" data-ts-picked-id>
            </div>
          </div>
          <div class="col-lg-2">
            <label>&nbsp;</label>
            <button type="submit" name="submitTsUniversePlace" class="btn btn-primary btn-block"><i class="icon-plus"></i> {l s='Add' d='Modules.Twizauniverse.Admin'}</button>
          </div>
        </div>
      </form>
    {/if}
  </div>

  <h2 class="ts-uv-section" id="ts-uv-s3"><span class="ts-uv-section__n">3</span> {l s='What it takes in' d='Modules.Twizauniverse.Admin'}
    <small>{l s='Its categories and its product types. Each is saved as soon as you add or remove it.' d='Modules.Twizauniverse.Admin'}</small></h2>
  {* ─────────────────────────── the categories, then the types ─────────────────────────── *}
  <div class="panel" id="ts-uv-admitted">
    <div class="panel-heading"><i class="icon-folder-open"></i> {l s='What it takes in' d='Modules.Twizauniverse.Admin'} <span class="badge">{$ts_categories|@count + $ts_types|@count}</span></div>
    <h3 class="ts-uv-sub">{l s='Categories' d='Modules.Twizauniverse.Admin'} <span class="badge">{$ts_categories|@count}</span></h3>
    <p class="ts-intro">{l s='Each admits its subcategories too. The rule takes products from these categories, and of the product types below.' d='Modules.Twizauniverse.Admin'}</p>
    {if $ts_categories}
      <ul class="ts-uv-chips">
        {foreach from=$ts_categories item=c}
          <li class="ts-uv-chip">{$c.name|escape:'html':'UTF-8'} <span class="ts-muted">#{$c.id|intval}</span>
            {if $ts_can_edit}
              <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_universe={$tsId}" class="ts-inline-form">
                <input type="hidden" name="id_ts_universe" value="{$tsId}"><input type="hidden" name="id_category" value="{$c.id|intval}">
                <button type="submit" name="submitTsUniverseCategoryRemove" class="btn btn-link btn-xs" title="{l s='Remove' d='Modules.Twizauniverse.Admin'}">×</button>
              </form>
            {/if}
          </li>
        {/foreach}
      </ul>
    {else}
      <p><span class="ts-badge ts-warning">{l s='No category yet' d='Modules.Twizauniverse.Admin'}</span></p>
    {/if}
    {if $ts_can_edit}
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_universe={$tsId}" class="ts-uv-add">
        <input type="hidden" name="id_ts_universe" value="{$tsId}">
        <div class="row">
          <div class="col-lg-8">
            <select class="form-control" name="id_category" required aria-label="{l s='Categories' d='Modules.Twizauniverse.Admin'}">
              <option value="">{l s='— Choose a category —' d='Modules.Twizauniverse.Admin'}</option>
              {foreach from=$ts_category_tree item=c}
                {if !$ts_is_root && in_array($c.id_category, $ts_whole_catalogue)}{continue}{/if}
                <option value="{$c.id_category|intval}">{$c.indent|escape:'html':'UTF-8'}{$c.name|escape:'html':'UTF-8'}{if !$c.active} ✕{/if}</option>
              {/foreach}
            </select>
          </div>
          <div class="col-lg-2">
            <button type="submit" name="submitTsUniverseCategory" class="btn btn-primary btn-block"><i class="icon-plus"></i> {l s='Add' d='Modules.Twizauniverse.Admin'}</button>
          </div>
        </div>
      </form>
    {/if}

  {* ─────────────────────────── the product types ─────────────────────────── *}
  {if !$ts_is_root}
  <div class="ts-uv-subblock" id="ts-uv-types">
    <h3 class="ts-uv-sub">{l s='Product types' d='Modules.Twizauniverse.Admin'} <span class="badge">{$ts_types|@count}</span></h3>
    <p class="ts-intro">{l s='Beside its categories, a univers may admit products by what they are: a « Type » (Zerbia, Hanbel) or a « Matière » (Cuivre). A product joins when it is in an admitted category OR of an admitted type. For « Tapis d’Azilal », the type Zerbia alone keeps a boucherouite out.' d='Modules.Twizauniverse.Admin'}</p>
    {if $ts_types}
      <ul class="ts-uv-chips">
        {foreach from=$ts_types item=tp}
          <li class="ts-uv-chip">{$tp.label|escape:'html':'UTF-8'}
            {if $ts_can_edit}
              <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_universe={$tsId}" class="ts-inline-form">
                <input type="hidden" name="id_ts_universe" value="{$tsId}"><input type="hidden" name="id_feature_value" value="{$tp.id|intval}">
                <button type="submit" name="submitTsUniverseTypeRemove" class="btn btn-link btn-xs" title="{l s='Remove' d='Modules.Twizauniverse.Admin'}">×</button>
              </form>
            {/if}
          </li>
        {/foreach}
      </ul>
    {else}
      <p><span class="ts-badge ts-info">{l s='No product type: only the categories count.' d='Modules.Twizauniverse.Admin'}</span></p>
    {/if}
    {if $ts_can_edit}
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_universe={$tsId}" class="ts-uv-add">
        <input type="hidden" name="id_ts_universe" value="{$tsId}">
        <div class="row">
          <div class="col-lg-8">
            <select class="form-control" name="id_feature_value" required aria-label="{l s='Product types' d='Modules.Twizauniverse.Admin'}">
              <option value="">{l s='— Choose a product type —' d='Modules.Twizauniverse.Admin'}</option>
              {assign var=tsGroup value=''}
              {foreach from=$ts_type_options item=o}
                {if $o.feature != $tsGroup}{if $tsGroup != ''}</optgroup>{/if}<optgroup label="{$o.feature|escape:'html':'UTF-8'}">{assign var=tsGroup value=$o.feature}{/if}
                <option value="{$o.id_feature_value|intval}">{$o.value|escape:'html':'UTF-8'} ({$o.products|intval})</option>
              {/foreach}
              {if $tsGroup != ''}</optgroup>{/if}
            </select>
          </div>
          <div class="col-lg-2">
            <button type="submit" name="submitTsUniverseType" class="btn btn-primary btn-block"><i class="icon-plus"></i> {l s='Add' d='Modules.Twizauniverse.Admin'}</button>
          </div>
        </div>
      </form>
    {/if}
  </div>
  {/if}
  </div>

  <h2 class="ts-uv-section" id="ts-uv-s4"><span class="ts-uv-section__n">4</span> {l s='Products' d='Modules.Twizauniverse.Admin'}
    <small>{l s='Those the rule finds, and those you add by hand.' d='Modules.Twizauniverse.Admin'}</small></h2>
  {* ─────────────────────────── the rule ─────────────────────────── *}
  {if $ts_rule}
    <div class="panel" id="ts-uv-rule">
      <div class="panel-heading"><i class="icon-cogs"></i> {l s='What the rule finds' d='Modules.Twizauniverse.Admin'}</div>
      {if !$ts_rule.ready}
        <p><span class="ts-badge ts-warning">{l s='The rule needs a scope, and at least one category or product type.' d='Modules.Twizauniverse.Admin'}</span></p>
      {else}
        {assign var=tsByHand value=0}{foreach from=$ts_members item=tsM}{if $tsM.source == 'manual'}{assign var=tsByHand value=$tsByHand+1}{/if}{/foreach}
        <p class="ts-uv-sum">{l s='The rule finds %found% product(s); %hand% added by hand. In all, %total% product(s) in this univers, %sale% of them on sale.' d='Modules.Twizauniverse.Admin' sprintf=['%found%' => $ts_rule.found|intval, '%hand%' => $tsByHand, '%total%' => $ts_members|@count, '%sale%' => $ts_health.facts.on_sale|default:0|intval]}</p>
        {if $ts_rule.excluded}<p class="ts-muted">{l s='Excluded by hand, so never taken in: %n%.' d='Modules.Twizauniverse.Admin' sprintf=['%n%' => $ts_rule.excluded|intval]}</p>{/if}
        {if $ts_rule.add || $ts_rule.remove}
          {if $ts_rule.add}
            <h4>{l s='It would add' d='Modules.Twizauniverse.Admin'}</h4>
            <ul>{foreach from=$ts_rule.add item=a}<li>#{$a.id|intval} — {$a.name|escape:'html':'UTF-8'} <span class="ts-muted">({l s='offered by' d='Modules.Twizauniverse.Admin'} {$a.via|escape:'html':'UTF-8'})</span></li>{/foreach}</ul>
          {/if}
          {if $ts_rule.remove}
            <h4>{l s='It would take out' d='Modules.Twizauniverse.Admin'}</h4>
            <ul>{foreach from=$ts_rule.remove item=a}<li>#{$a.id|intval} — {$a.name|escape:'html':'UTF-8'}</li>{/foreach}</ul>
          {/if}
          {if $ts_can_edit}
            <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_universe={$tsId}">
              <input type="hidden" name="id_ts_universe" value="{$tsId}">
              <button type="submit" name="submitTsUniverseRule" class="btn btn-primary"><i class="icon-check"></i> {l s='Apply the rule to this univers' d='Modules.Twizauniverse.Admin'}</button>
              <span class="help-block">{l s='Recorded as an update: it can be undone from the list of univers.' d='Modules.Twizauniverse.Admin'}</span>
            </form>
          {/if}
        {else}
          <p><span class="ts-badge ts-ok">{l s='Up to date: the rule has nothing to change.' d='Modules.Twizauniverse.Admin'}</span></p>
        {/if}
      {/if}
    </div>
  {/if}

  {* ─────────────────────────── the products ─────────────────────────── *}
  <div class="panel" id="ts-uv-products">
    <div class="panel-heading"><i class="icon-tags"></i> {l s='Products' d='Modules.Twizauniverse.Admin'} <span class="badge">{$ts_members|@count}</span></div>
    {if $ts_is_root}
      <p class="ts-intro">{l s='« Maroc » is the Marketplace and shows the whole catalogue: it needs no product put in by hand.' d='Modules.Twizauniverse.Admin'}</p>
    {/if}
    {if $ts_members}
      <div class="table-responsive">
        <table class="table ts-table">
          <thead><tr><th></th><th>{l s='Product' d='Modules.Twizauniverse.Admin'}</th><th>{l s='Added' d='Modules.Twizauniverse.Admin'}</th><th>{l s='On sale' d='Modules.Twizauniverse.Admin'}</th><th></th></tr></thead>
          <tbody>
          {foreach from=$ts_members item=m}
            <tr>
              <td class="ts-uv-thumb">{if $m.image}<img src="{$m.image|escape:'html':'UTF-8'}" alt="" width="48" height="48">{/if}</td>
              <td>#{$m.id_product|intval} — {if $m.name}{$m.name|escape:'html':'UTF-8'}{else}<em class="ts-muted">{l s='deleted product' d='Modules.Twizauniverse.Admin'}</em>{/if}
                {if $m.reference}<br><code class="ts-muted">{$m.reference|escape:'html':'UTF-8'}</code>{/if}</td>
              <td>{if $m.source == 'manual'}{l s='By hand' d='Modules.Twizauniverse.Admin'}{else}<span class="ts-badge ts-info">{l s='By the rule' d='Modules.Twizauniverse.Admin'}</span>{/if}<br><span class="ts-muted">{$m.created_at|escape:'html':'UTF-8'}</span></td>
              <td>{if $m.active}<span class="ts-badge ts-ok">{l s='Yes' d='Modules.Twizauniverse.Admin'}</span>{else}<span class="ts-badge ts-warning">{l s='No' d='Modules.Twizauniverse.Admin'}</span>{/if}</td>
              <td class="text-right">
                {if $ts_can_edit && $m.source == 'manual'}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_universe={$tsId}" class="ts-inline-form">
                    <input type="hidden" name="id_ts_universe" value="{$tsId}"><input type="hidden" name="id_product" value="{$m.id_product|intval}">
                    <button type="submit" name="submitTsUniverseProductRemove" class="btn btn-default btn-sm"><i class="icon-remove"></i> {l s='Remove' d='Modules.Twizauniverse.Admin'}</button>
                  </form>
                {elseif $ts_can_edit}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_universe={$tsId}" class="ts-inline-form ts-uv-exclude">
                    <input type="hidden" name="id_ts_universe" value="{$tsId}"><input type="hidden" name="id_product" value="{$m.id_product|intval}">
                    <input type="text" name="reason" maxlength="255" class="form-control input-sm" placeholder="{l s='Why (optional)' d='Modules.Twizauniverse.Admin'}">
                    <button type="submit" name="submitTsUniverseExclude" class="btn btn-default btn-sm"><i class="icon-ban"></i> {l s='Exclude' d='Modules.Twizauniverse.Admin'}</button>
                  </form>
                {/if}
              </td>
            </tr>
          {/foreach}
          </tbody>
        </table>
      </div>
    {/if}
    {if $ts_exclusions}
      <h4>{l s='Excluded' d='Modules.Twizauniverse.Admin'} <span class="badge">{$ts_exclusions|@count}</span></h4>
      <ul class="ts-uv-chips">
        {foreach from=$ts_exclusions item=e}
          <li class="ts-uv-chip ts-uv-chip--warn">#{$e.id_product|intval} {$e.name|escape:'html':'UTF-8'}
            {if $e.reason}<em>{$e.reason|escape:'html':'UTF-8'}</em>{/if}
            <span class="ts-muted">{$e.created_at|escape:'html':'UTF-8'}</span>
            {if $ts_can_edit}
              <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_universe={$tsId}" class="ts-inline-form">
                <input type="hidden" name="id_ts_universe" value="{$tsId}"><input type="hidden" name="id_product" value="{$e.id_product|intval}">
                <button type="submit" name="submitTsUniverseLift" class="btn btn-link btn-xs" title="{l s='Lift the exclusion' d='Modules.Twizauniverse.Admin'}">×</button>
              </form>
            {/if}
          </li>
        {/foreach}
      </ul>
    {/if}
    {if $ts_can_edit}
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_universe={$tsId}" class="ts-uv-add" data-ts-product-form>
        <input type="hidden" name="id_ts_universe" value="{$tsId}">
        <label for="ts-uv-addproduct">{l s='Add a product' d='Modules.Twizauniverse.Admin'}</label>
        <input type="search" class="form-control" id="ts-uv-addproduct" placeholder="{l s='Its name, reference or number' d='Modules.Twizauniverse.Admin'}"
               data-ts-search="{$ts_search_url|escape:'html':'UTF-8'}&amp;action=searchProducts&amp;id_ts_universe={$tsId}" autocomplete="off">
        <ul class="ts-uv-results" data-ts-results></ul>
        <input type="hidden" name="id_product" value="0" data-ts-picked-id>
        <input type="hidden" name="submitTsUniverseProduct" value="1">
      </form>
    {/if}
  </div>

  <h2 class="ts-uv-section" id="ts-uv-s5"><span class="ts-uv-section__n">5</span> {l s='Advanced' d='Modules.Twizauniverse.Admin'}
    <small>{l s='Its code, its place in the list, switching it off, deleting it.' d='Modules.Twizauniverse.Admin'}</small></h2>
  <div class="panel" id="ts-uv-advanced">
    <div class="panel-heading"><i class="icon-wrench"></i> {l s='Advanced' d='Modules.Twizauniverse.Admin'}</div>
    <div class="row">
      <div class="col-lg-4">
        <label>{l s='Code' d='Modules.Twizauniverse.Admin'}</label>
        <p class="form-control-static"><code>{$ts_universe.code|escape:'html':'UTF-8'}</code></p>
        <p class="help-block">{l s='Fixed once created: the scripts and their ledgers know the univers by it.' d='Modules.Twizauniverse.Admin'}</p>
      </div>
      <div class="col-lg-3">
        <label for="ts-uv-position">{l s='Position' d='Modules.Twizauniverse.Admin'}</label>
        <input type="number" class="form-control" id="ts-uv-position" name="position" min="0" value="{$ts_universe.position|intval}" form="ts-uv-page">
        <p class="help-block">{l s='Its place in the list and in the shop: the smallest first.' d='Modules.Twizauniverse.Admin'}</p>
      </div>
      <div class="col-lg-3">
        <label for="ts-uv-active">{l s='Active' d='Modules.Twizauniverse.Admin'}</label>
        {if $ts_is_root}
          <p class="form-control-static"><span class="ts-badge ts-ok">{l s='Yes' d='Modules.Twizauniverse.Admin'}</span></p>
          <input type="hidden" name="active" value="1" form="ts-uv-page">
        {else}
          <select class="form-control" id="ts-uv-active" name="active" form="ts-uv-page">
            <option value="1"{if $ts_universe.active} selected{/if}>{l s='Yes' d='Modules.Twizauniverse.Admin'}</option>
            <option value="0"{if !$ts_universe.active} selected{/if}>{l s='No' d='Modules.Twizauniverse.Admin'}</option>
          </select>
          <p class="help-block">{l s='Switched off, it leaves the shop; nothing is deleted.' d='Modules.Twizauniverse.Admin'}</p>
        {/if}
      </div>
    </div>
    {if $ts_can_edit}
      <div class="panel-footer">
        <span class="ts-uv-savenote">{l s='Saved with the presentation: this button saves both.' d='Modules.Twizauniverse.Admin'}</span>
        <button type="submit" form="ts-uv-page" name="submitTsUniverse" class="btn btn-primary pull-right"><i class="process-icon-save"></i> {l s='Save' d='Modules.Twizauniverse.Admin'}</button>
      </div>
    {/if}
  </div>

  {* ─────────────────────────── deletion ─────────────────────────── *}
  {if $ts_can_delete && !$ts_is_root}
    <div class="panel">
      <div class="panel-heading"><i class="icon-trash"></i> {l s='Delete' d='Modules.Twizauniverse.Admin'}</div>
      {if $ts_redirected}
        <p class="ts-intro">{l s='An old address still leads to this univers: it cannot be deleted. Switch it off instead.' d='Modules.Twizauniverse.Admin'}</p>
      {else}
        <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_universe={$tsId}">
          <input type="hidden" name="id_ts_universe" value="{$tsId}">
          <label class="ts-checkbox"><input type="checkbox" name="confirm_delete" value="1" required> {l s='Delete this univers, its scope, its categories and its list of products. The products themselves are not touched.' d='Modules.Twizauniverse.Admin'}</label>
          <button type="submit" name="submitTsUniverseDelete" class="btn btn-danger"><i class="icon-trash"></i> {l s='Delete' d='Modules.Twizauniverse.Admin'}</button>
        </form>
      {/if}
    </div>
  {/if}

  {/if}
{/if}
</div>
