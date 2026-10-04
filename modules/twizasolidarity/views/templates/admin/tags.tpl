{*
 * TWIZA Solidarity — the main tags (أوسمة): which exist, where each is a door,
 * and what each holds.
 *
 * No business logic here. The kind of every place (home, rayon, family,
 * univers) arrives already labelled from TagContext::kindOf(), and the count a
 * tag holds in a place is TagRepository::countWithin() — the same numbers the
 * storefront uses to decide whether to draw the door.
 *
 * Inheritance (ADR-323): the rules, exceptions, the dry run of the next apply
 * and each product's « why » arrive computed from TagInheritance — the
 * template only prints them. No price is shown, nor read.
 *}

<div class="ts-admin ts-tags">

  {if $ts_branch_missing}
    <div class="alert alert-danger">
      {l s='The tag branch is not configured. Run the module upgrade.' d='Modules.Twizasolidarity.Admin'}
    </div>
  {/if}

  {* ── 1 · the tags ── *}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-tags"></i> {l s='Main tags' d='Modules.Twizasolidarity.Admin'}
      <span class="badge">{$ts_tags|@count|intval}</span>
    </div>

    <p class="ts-intro">
      {l s='A main tag helps a visitor browse and filter — « Gifts » shows everything that makes a present. Each tag is a category under « Familles commerciales », so its page, image and description are edited in Catalogue ▸ Categories.' d='Modules.Twizasolidarity.Admin'}
    </p>

    <table class="table">
      <thead>
        <tr>
          <th>{l s='Tag' d='Modules.Twizasolidarity.Admin'}</th>
          <th class="text-center">{l s='Products' d='Modules.Twizasolidarity.Admin'}</th>
          <th class="text-center">{l s='Active' d='Modules.Twizasolidarity.Admin'}</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        {foreach from=$ts_tags item=tag}
          <tr{if $tag.id_category == $ts_selected} class="active"{/if}>
            <td><strong>{$tag.name|escape:'html':'UTF-8'}</strong></td>
            <td class="text-center">{$tag.products|intval}</td>
            <td class="text-center">{if $tag.active}<i class="icon-check text-success"></i>{else}<i class="icon-remove text-danger"></i>{/if}</td>
            <td class="text-right">
              <a class="btn btn-default btn-xs" href="{$ts_form_action|escape:'html':'UTF-8'}&amp;ts_tag={$tag.id_category|intval}">{l s='Manage' d='Modules.Twizasolidarity.Admin'}</a>
              {if $tag.edit_url}<a class="btn btn-default btn-xs" href="{$tag.edit_url|escape:'html':'UTF-8'}">{l s='Page, image & description' d='Modules.Twizasolidarity.Admin'}</a>{/if}
            </td>
          </tr>
        {/foreach}
      </tbody>
    </table>

    {if $ts_can_add}
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline ts-tag-create">
        <input type="hidden" name="ts_action" value="create_tag" />
        <strong>{l s='New tag' d='Modules.Twizasolidarity.Admin'}</strong>
        {foreach from=$ts_languages item=lang}
          <input type="text" class="form-control" name="ts_name_{$lang.id_lang|intval}"
                 placeholder="{$lang.iso_code|upper|escape:'html':'UTF-8'}" />
        {/foreach}
        <button type="submit" name="submitTsTagAction" class="btn btn-primary">{l s='Create' d='Modules.Twizasolidarity.Admin'}</button>
      </form>
    {/if}
  </div>

  {if $ts_selected}
    {* ── 2 · the selected tag: name and state ── *}
    <div class="panel">
      <div class="panel-heading">
        <i class="icon-pencil"></i> {l s='Name and state' d='Modules.Twizasolidarity.Admin'}
      </div>
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;ts_tag={$ts_selected|intval}" class="form-inline">
        <input type="hidden" name="ts_action" value="save_tag" />
        <input type="hidden" name="ts_tag" value="{$ts_selected|intval}" />
        {foreach from=$ts_languages item=lang}
          <label>{$lang.iso_code|upper|escape:'html':'UTF-8'}
            <input type="text" class="form-control" name="ts_name_{$lang.id_lang|intval}"
                   value="{$ts_tag_names[$ts_selected][$lang.id_lang]|default:''|escape:'html':'UTF-8'}" />
          </label>
        {/foreach}
        {foreach from=$ts_tags item=tag}{if $tag.id_category == $ts_selected}{assign var=tsSelectedActive value=$tag.active}{/if}{/foreach}
        <label><input type="checkbox" name="ts_active" value="1"{if $tsSelectedActive|default:1} checked{/if} /> {l s='Active' d='Modules.Twizasolidarity.Admin'}</label>
        {if $ts_can_edit}
          <button type="submit" name="submitTsTagAction" class="btn btn-primary">{l s='Save' d='Modules.Twizasolidarity.Admin'}</button>
        {/if}
      </form>
    </div>

    {* ── 3 · where it is a door ── *}
    <div class="panel">
      <div class="panel-heading">
        <i class="icon-map-marker"></i> {l s='Where this tag is shown' d='Modules.Twizasolidarity.Admin'}
        <span class="badge">{$ts_placements|@count|intval}</span>
      </div>
      <p class="ts-note">
        {l s='A tag that holds nothing in a place is never drawn there, even when it is placed — so it is safe to place a tag widely.' d='Modules.Twizasolidarity.Admin'}
      </p>

      <table class="table">
        <thead>
          <tr>
            <th>{l s='Place' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Kind' d='Modules.Twizasolidarity.Admin'}</th>
            <th class="text-center">{l s='Products there' d='Modules.Twizasolidarity.Admin'}</th>
            <th class="text-center">{l s='Position' d='Modules.Twizasolidarity.Admin'}</th>
            <th class="text-center">{l s='Shown' d='Modules.Twizasolidarity.Admin'}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          {foreach from=$ts_placements item=pl}
            <tr{if !$pl.active} class="text-muted"{/if}>
              <td>{$pl.context_name|escape:'html':'UTF-8'}</td>
              <td>{$pl.kind_label|escape:'html':'UTF-8'}</td>
              <td class="text-center">{$pl.holds|intval}</td>
              <td class="text-center">{$pl.position|intval}</td>
              <td class="text-center">{if $pl.active && $pl.holds > 0}<i class="icon-check text-success"></i>{elseif $pl.active}<span class="badge">{l s='empty here' d='Modules.Twizasolidarity.Admin'}</span>{else}<i class="icon-remove text-danger"></i>{/if}</td>
              <td class="text-right">
                {if $ts_can_edit}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;ts_tag={$ts_selected|intval}" class="form-inline" style="display:inline">
                    <input type="hidden" name="ts_tag" value="{$ts_selected|intval}" />
                    {if $pl.active}
                      <input type="hidden" name="ts_action" value="withdraw" />
                      <input type="hidden" name="ts_placement" value="{$pl.id_ts_tag_placement|intval}" />
                      <button type="submit" name="submitTsTagAction" class="btn btn-default btn-xs">{l s='Stop showing' d='Modules.Twizasolidarity.Admin'}</button>
                    {else}
                      <input type="hidden" name="ts_action" value="place" />
                      <input type="hidden" name="ts_context" value="{$pl.id_context|intval}" />
                      <input type="hidden" name="ts_position" value="{$pl.position|intval}" />
                      <button type="submit" name="submitTsTagAction" class="btn btn-default btn-xs">{l s='Show again' d='Modules.Twizasolidarity.Admin'}</button>
                    {/if}
                  </form>
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>

      {if $ts_can_edit}
        <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;ts_tag={$ts_selected|intval}" class="form-inline">
          <input type="hidden" name="ts_action" value="place" />
          <input type="hidden" name="ts_tag" value="{$ts_selected|intval}" />
          <select name="ts_context" class="form-control">
            <option value="0">{l s='Home page' d='Modules.Twizasolidarity.Admin'}</option>
            {foreach from=$ts_places item=place}
              {if $place.id_category != $ts_selected}
                <option value="{$place.id_category|intval}">{$place.kind_label|escape:'html':'UTF-8'} — {$place.name|escape:'html':'UTF-8'}</option>
              {/if}
            {/foreach}
          </select>
          <input type="number" min="0" class="form-control" name="ts_position" value="0" style="width:90px"
                 title="{l s='Position' d='Modules.Twizasolidarity.Admin'}" />
          <button type="submit" name="submitTsTagAction" class="btn btn-primary">{l s='Show it there' d='Modules.Twizasolidarity.Admin'}</button>
        </form>
      {/if}
    </div>

    {* ── 4 · former inheritance, as history (ADR-328) ── *}
    {if $ts_rules}
      <div class="panel ts-tag-rules">
        <div class="panel-heading">
          <i class="icon-history"></i> {l s='Former inheritance (history)' d='Modules.Twizasolidarity.Admin'}
          <span class="badge">{$ts_rules|@count|intval}</span>
        </div>
        <p class="ts-note">
          {l s='Inheritance from categories is retired: a collection is filled directly, below. The products these rules had brought in were kept; nothing here changes them.' d='Modules.Twizasolidarity.Admin'}
        </p>
        <table class="table">
          <thead>
            <tr>
              <th>{l s='Category of products' d='Modules.Twizasolidarity.Admin'}</th>
              <th>{l s='Recorded' d='Modules.Twizasolidarity.Admin'}</th>
            </tr>
          </thead>
          <tbody>
            {foreach from=$ts_rules item=rule}
              <tr class="text-muted">
                <td><strong>{$rule.source_name|escape:'html':'UTF-8'}</strong><br /><small>{$rule.source_path|escape:'html':'UTF-8'}</small></td>
                <td><small>{$rule.created_at|escape:'html':'UTF-8'} — {$rule.created_by_name|default:''|escape:'html':'UTF-8'}{if $rule.withdrawn_at}<br />{l s='Withdrawn' d='Modules.Twizasolidarity.Admin'} {$rule.withdrawn_at|escape:'html':'UTF-8'} — {$rule.withdrawn_by_name|default:''|escape:'html':'UTF-8'}{/if}</small></td>
              </tr>
            {/foreach}
          </tbody>
        </table>
      </div>
    {/if}

    {* ── 6 · what it holds ── *}
    <div class="panel">
      <div class="panel-heading">
        <i class="icon-archive"></i> {l s='Products in this collection' d='Modules.Twizasolidarity.Admin'}
      </div>
      <form method="get" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
        <input type="hidden" name="controller" value="AdminTsTags" />
        <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}" />
        <input type="hidden" name="ts_tag" value="{$ts_selected|intval}" />
        <select name="ts_rayon" class="form-control">
          <option value="0">{l s='Any category' d='Modules.Twizasolidarity.Admin'}</option>
          {foreach from=$ts_places item=place}
            <option value="{$place.id_category|intval}"{if $place.id_category == $ts_rayon} selected{/if}>{$place.kind_label|escape:'html':'UTF-8'} — {$place.name|escape:'html':'UTF-8'}</option>
          {/foreach}
        </select>
        <input type="text" class="form-control" name="ts_search" value="{$ts_search|escape:'html':'UTF-8'}"
               placeholder="{l s='Product name' d='Modules.Twizasolidarity.Admin'}" />
        <button type="submit" class="btn btn-default">{l s='Search' d='Modules.Twizasolidarity.Admin'}</button>
      </form>

      {if $ts_candidates}
        <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;ts_tag={$ts_selected|intval}&amp;ts_rayon={$ts_rayon|intval}&amp;ts_search={$ts_search|escape:'url'}">
          <input type="hidden" name="ts_tag" value="{$ts_selected|intval}" />
          <table class="table">
            <thead>
              <tr>
                <th><input type="checkbox" onclick="document.querySelectorAll('.ts-pick').forEach(function(c){ c.checked = this.checked; }, this)" /></th>
                <th>{l s='Product' d='Modules.Twizasolidarity.Admin'}</th>
                <th class="text-center">{l s='In the collection' d='Modules.Twizasolidarity.Admin'}</th>
              </tr>
            </thead>
            <tbody>
              {foreach from=$ts_candidates item=p}
                <tr>
                  <td><input type="checkbox" class="ts-pick" name="ts_products[]" value="{$p.id_product|intval}" /></td>
                  <td>{$p.name|escape:'html':'UTF-8'} <small class="text-muted">#{$p.id_product|intval}</small></td>
                  <td class="text-center">{if $p.tagged}<i class="icon-check text-success"></i>{/if}</td>
                </tr>
              {/foreach}
            </tbody>
          </table>
          {if $ts_can_edit}
            <p class="help-block">{l s='The selected products are put in this collection, or taken out of it, at once. A product keeps its own category; its shelves in this collection follow.' d='Modules.Twizasolidarity.Admin'}</p>
            <button type="submit" name="submitTsTagAction" value="1" class="btn btn-primary"
                    onclick="this.form.ts_action.value='tag_products'">{l s='Add the selected products to the collection' d='Modules.Twizasolidarity.Admin'}</button>
            <button type="submit" name="submitTsTagAction" value="1" class="btn btn-default"
                    onclick="this.form.ts_action.value='untag_products'">{l s='Remove the selected products from the collection' d='Modules.Twizasolidarity.Admin'}</button>
            <input type="hidden" name="ts_action" value="tag_products" />
          {/if}
        </form>
      {elseif $ts_rayon || $ts_search}
        <p class="ts-note">{l s='No product matches.' d='Modules.Twizasolidarity.Admin'}</p>
      {else}
        <p class="ts-note">{l s='Choose a category or type a name to list products.' d='Modules.Twizasolidarity.Admin'}</p>
      {/if}
    </div>
  {/if}
</div>
