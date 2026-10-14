{*
 * TWIZA Tags — the main tags (أوسمة): which exist, where each is a door,
 * and what each holds.
 *
 * No business logic here. The kind of every place (home, rayon, family,
 * univers) arrives already labelled from TagContext::kindOf(), and the count a
 * tag holds in a place is TagRepository::countWithin() — the same numbers the
 * storefront uses to decide whether to draw the door.
 *
 * A collection is filled directly (ADR-328): the bulk tool filters by any
 * category, Type, badge, name and membership; the completeness panel lists
 * products in no collection and the suggestions CompletenessService computed.
 * The former inheritance rules are shown as history. No price is shown, nor read.
 *}

<div class="ts-admin ts-tags">

  {if $ts_branch_missing}
    <div class="alert alert-danger">
      {l s='The tag branch is not configured. Run the module upgrade.' d='Modules.Twizatags.Admin'}
    </div>
  {/if}

  {* ── 1 · the tags ── *}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-tags"></i> {l s='Main tags' d='Modules.Twizatags.Admin'}
      <span class="badge">{$ts_tags|@count|intval}</span>
    </div>

    <p class="ts-intro">
      {l s='A main tag helps a visitor browse and filter — « Gifts » shows everything that makes a present. Each tag is a category under « Familles commerciales », so its page, image and description are edited in Catalogue ▸ Categories.' d='Modules.Twizatags.Admin'}
    </p>

    <table class="table">
      <thead>
        <tr>
          <th>{l s='Tag' d='Modules.Twizatags.Admin'}</th>
          <th class="text-center">{l s='Products' d='Modules.Twizatags.Admin'}</th>
          <th class="text-center">{l s='Active' d='Modules.Twizatags.Admin'}</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        {foreach from=$ts_tags item=tag}
          <tr{if $tag.id_category == $ts_selected} class="active"{/if}>
            <td><strong>{$tag.name|escape:'html':'UTF-8'}</strong></td>
            <td class="text-center">{$tag.products|intval}</td>
            <td class="text-center">{if $tag.active}<i class="icon-check text-success"></i>{else}<i class="icon-remove text-danger"></i>{/if}
              {if isset($ts_seasons[$tag.id_category]) && $ts_seasons[$tag.id_category].state != 'always'}
                {assign var=tsS value=$ts_seasons[$tag.id_category]}
                <br /><small class="text-muted">
                  {if $tsS.state == 'open'}{l s='In season until %day%' d='Modules.Twizatags.Admin' sprintf=['%day%' => $tsS.ends_on|default:'—']}
                  {elseif $tsS.state == 'upcoming'}{l s='Season from %day%' d='Modules.Twizatags.Admin' sprintf=['%day%' => $tsS.starts_on]}
                  {else}{l s='Season ended on %day%' d='Modules.Twizatags.Admin' sprintf=['%day%' => $tsS.ends_on]}{/if}
                </small>
              {/if}
            </td>
            <td class="text-right">
              <a class="btn btn-default btn-xs" href="{$ts_form_action|escape:'html':'UTF-8'}&amp;ts_tag={$tag.id_category|intval}">{l s='Manage' d='Modules.Twizatags.Admin'}</a>
              {if $tag.edit_url}<a class="btn btn-default btn-xs" href="{$tag.edit_url|escape:'html':'UTF-8'}">{l s='Page, image & description' d='Modules.Twizatags.Admin'}</a>{/if}
            </td>
          </tr>
        {/foreach}
      </tbody>
    </table>

    {if $ts_can_add}
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline ts-tag-create">
        <input type="hidden" name="ts_action" value="create_tag" />
        <strong>{l s='New tag' d='Modules.Twizatags.Admin'}</strong>
        {foreach from=$ts_languages item=lang}
          <input type="text" class="form-control" name="ts_name_{$lang.id_lang|intval}"
                 placeholder="{$lang.iso_code|upper|escape:'html':'UTF-8'}" />
        {/foreach}
        <button type="submit" name="submitTsTagAction" class="btn btn-primary">{l s='Create' d='Modules.Twizatags.Admin'}</button>
      </form>
    {/if}
  </div>

  {* ── the row under the header (ADR-341): which collections, in what order ── *}
  <div class="panel ts-top-row" id="ts-top-row">
    <div class="panel-heading">
      <i class="icon-ellipsis-h"></i> {l s='Row under the header' d='Modules.Twizatags.Admin'}
      <span class="badge">{$ts_top_row|@count|intval}</span>
    </div>
    <p class="ts-intro">
      {l s='The links shown between the header and the page, on the Marketplace, the search results and the category pages — as on Etsy. Tick the collections to show and number them in the order you want (1 first). At most %max%.' d='Modules.Twizatags.Admin' sprintf=['%max%' => $ts_top_max]}
    </p>
    <p class="ts-note">
      {l s='A collection that is switched off or holds no product is never drawn, even when ticked. Nothing ticked: no row.' d='Modules.Twizatags.Admin'}
    </p>

    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;ts_tag={$ts_selected|intval}#ts-top-row">
      <input type="hidden" name="ts_action" value="save_top_row" />
      <input type="hidden" name="ts_tag" value="{$ts_selected|intval}" />
      <table class="table">
        <thead>
          <tr>
            <th class="text-center">{l s='Show' d='Modules.Twizatags.Admin'}</th>
            <th>{l s='Collection' d='Modules.Twizatags.Admin'}</th>
            <th class="text-center">{l s='Position' d='Modules.Twizatags.Admin'}</th>
            <th class="text-center">{l s='Products' d='Modules.Twizatags.Admin'}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          {foreach from=$ts_tags item=tag}
            {assign var=tsTopAt value=$ts_top_row[$tag.id_category]|default:0}
            <tr{if $tsTopAt} class="active"{/if}>
              <td class="text-center">
                <input type="checkbox" name="ts_top[{$tag.id_category|intval}]" value="1" id="ts-top-{$tag.id_category|intval}"{if $tsTopAt} checked{/if}{if !$ts_can_edit} disabled{/if} />
              </td>
              <td><label for="ts-top-{$tag.id_category|intval}">{$tag.name|escape:'html':'UTF-8'}</label></td>
              <td class="text-center">
                <input type="number" min="1" max="99" class="form-control" style="width:80px;display:inline-block"
                       name="ts_top_pos[{$tag.id_category|intval}]" value="{if $tsTopAt}{$tsTopAt|intval}{/if}"
                       aria-label="{l s='Position' d='Modules.Twizatags.Admin'} — {$tag.name|escape:'html':'UTF-8'}"{if !$ts_can_edit} disabled{/if} />
              </td>
              <td class="text-center">{$tag.products|intval}</td>
              <td>
                {if !$tag.active}<span class="badge">{l s='switched off: not shown' d='Modules.Twizatags.Admin'}</span>
                {elseif $tag.products < 1}<span class="badge">{l s='empty: not shown' d='Modules.Twizatags.Admin'}</span>{/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
      {if $ts_can_edit}
        <button type="submit" name="submitTsTagAction" class="btn btn-primary">{l s='Save the row' d='Modules.Twizatags.Admin'}</button>
      {/if}
    </form>
  </div>

  {* ── completeness (ADR-328 §3): products in no collection, and what a product is probably missing ── *}
  <div class="panel ts-tag-review">
    <div class="panel-heading">
      <i class="icon-check-square-o"></i> {l s='Completeness' d='Modules.Twizatags.Admin'}
      <span class="badge">{$ts_review.orphans_total|intval} / {$ts_review.active|intval}</span>
    </div>
    <p class="ts-note">
      {l s='%orphans% active product(s) are in no collection. %missing% product(s) are not in a collection most products like them are in.' d='Modules.Twizatags.Admin' sprintf=['%orphans%' => $ts_review.orphans_total, '%missing%' => $ts_review.missing_total]}
      {l s='A suggestion compares a product with the products of the same Type (or, with no Type, of the same default category). Nothing is added until you tick it; one you leave is offered again.' d='Modules.Twizatags.Admin'}
    </p>

    {if $ts_review.orphans || $ts_review.missing}
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;ts_tag={$ts_selected|intval}">
        <input type="hidden" name="ts_action" value="accept_suggestions" />
        <input type="hidden" name="ts_tag" value="{$ts_selected|intval}" />
        <table class="table">
          <thead>
            <tr>
              <th>{l s='Product' d='Modules.Twizatags.Admin'}</th>
              <th>{l s='Compared with' d='Modules.Twizatags.Admin'}</th>
              <th>{l s='In' d='Modules.Twizatags.Admin'}</th>
              <th>{l s='Suggested' d='Modules.Twizatags.Admin'}</th>
            </tr>
          </thead>
          <tbody>
            {foreach from=$ts_review.orphans item=row}
              <tr class="warning">
                <td>{$row.name|escape:'html':'UTF-8'} <small class="text-muted">#{$row.id_product|intval}</small></td>
                <td><small>{if $row.basis == 'type'}{l s='Type' d='Modules.Twizatags.Admin'}{else}{l s='Default category' d='Modules.Twizatags.Admin'}{/if} : {$row.basis_name|escape:'html':'UTF-8'}</small></td>
                <td><span class="badge">{l s='no collection' d='Modules.Twizatags.Admin'}</span></td>
                <td>
                  {foreach from=$row.suggestions item=sug}
                    <label class="ts-sug"><input type="checkbox" name="ts_accept[]" value="{$row.id_product|intval}:{$sug.id|intval}" /> {$sug.name|escape:'html':'UTF-8'} <small class="text-muted">{$sug.percent|intval}%</small></label>
                  {foreachelse}
                    <small class="text-muted">{l s='No clear suggestion: choose a collection with the tool below.' d='Modules.Twizatags.Admin'}</small>
                  {/foreach}
                </td>
              </tr>
            {/foreach}
            {foreach from=$ts_review.missing item=row}
              <tr>
                <td>{$row.name|escape:'html':'UTF-8'} <small class="text-muted">#{$row.id_product|intval}</small></td>
                <td><small>{if $row.basis == 'type'}{l s='Type' d='Modules.Twizatags.Admin'}{else}{l s='Default category' d='Modules.Twizatags.Admin'}{/if} : {$row.basis_name|escape:'html':'UTF-8'}</small></td>
                <td><small>{foreach from=$row.in item=inName name=ins}{$inName|escape:'html':'UTF-8'}{if !$smarty.foreach.ins.last}, {/if}{/foreach}</small></td>
                <td>
                  {foreach from=$row.suggestions item=sug}
                    <label class="ts-sug"><input type="checkbox" name="ts_accept[]" value="{$row.id_product|intval}:{$sug.id|intval}" /> {$sug.name|escape:'html':'UTF-8'} <small class="text-muted">{$sug.percent|intval}%</small></label>
                  {/foreach}
                </td>
              </tr>
            {/foreach}
          </tbody>
        </table>
        {if $ts_can_edit}
          <button type="submit" name="submitTsTagAction" value="1" class="btn btn-primary">{l s='Add the ticked suggestions' d='Modules.Twizatags.Admin'}</button>
        {/if}
      </form>
    {else}
      <p class="ts-note">{l s='Every active product is in a collection, and none is missing an obvious one.' d='Modules.Twizatags.Admin'}</p>
    {/if}
  </div>

  {if $ts_selected}
    {* ── 2 · the selected tag: name and state ── *}
    <div class="panel">
      <div class="panel-heading">
        <i class="icon-pencil"></i> {l s='Name and state' d='Modules.Twizatags.Admin'}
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
        <label><input type="checkbox" name="ts_active" value="1"{if $tsSelectedActive|default:1} checked{/if} /> {l s='Active' d='Modules.Twizatags.Admin'}</label>
        {if $ts_can_edit}
          <button type="submit" name="submitTsTagAction" class="btn btn-primary">{l s='Save' d='Modules.Twizatags.Admin'}</button>
        {/if}
      </form>

      {* ── the season (ADR-328 §5) ── *}
      {assign var=tsSeason value=$ts_seasons[$ts_selected]|default:[]}
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;ts_tag={$ts_selected|intval}" class="form-inline ts-tag-season" style="margin-top:12px">
        <input type="hidden" name="ts_action" value="save_season" />
        <input type="hidden" name="ts_tag" value="{$ts_selected|intval}" />
        <strong>{l s='Season' d='Modules.Twizatags.Admin'}</strong>
        <label>{l s='From' d='Modules.Twizatags.Admin'} <input type="date" class="form-control" name="ts_starts_on" value="{$tsSeason.starts_on|default:''|escape:'html':'UTF-8'}" /></label>
        <label>{l s='Until' d='Modules.Twizatags.Admin'} <input type="date" class="form-control" name="ts_ends_on" value="{$tsSeason.ends_on|default:''|escape:'html':'UTF-8'}" /></label>
        {if $ts_can_edit}
          <button type="submit" name="submitTsTagAction" class="btn btn-default">{l s='Save the season' d='Modules.Twizatags.Admin'}</button>
        {/if}
        <p class="help-block">
          {l s='Both days included. Outside them the collection is switched off — doors, menus, filters and its page — and its products are kept; it comes back by itself on the first day. Leave both empty for a collection that is always shown.' d='Modules.Twizatags.Admin'}
        </p>
      </form>
    </div>

    {* ── 3 · where it is a door ── *}
    <div class="panel">
      <div class="panel-heading">
        <i class="icon-map-marker"></i> {l s='Where this tag is shown' d='Modules.Twizatags.Admin'}
        <span class="badge">{$ts_placements|@count|intval}</span>
      </div>
      <p class="ts-note">
        {l s='A tag that holds nothing in a place is never drawn there, even when it is placed — so it is safe to place a tag widely.' d='Modules.Twizatags.Admin'}
      </p>

      <table class="table">
        <thead>
          <tr>
            <th>{l s='Place' d='Modules.Twizatags.Admin'}</th>
            <th>{l s='Kind' d='Modules.Twizatags.Admin'}</th>
            <th class="text-center">{l s='Products there' d='Modules.Twizatags.Admin'}</th>
            <th class="text-center">{l s='Position' d='Modules.Twizatags.Admin'}</th>
            <th class="text-center">{l s='Shown' d='Modules.Twizatags.Admin'}</th>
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
              <td class="text-center">{if $pl.active && $pl.holds > 0}<i class="icon-check text-success"></i>{elseif $pl.active}<span class="badge">{l s='empty here' d='Modules.Twizatags.Admin'}</span>{else}<i class="icon-remove text-danger"></i>{/if}</td>
              <td class="text-right">
                {if $ts_can_edit}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;ts_tag={$ts_selected|intval}" class="form-inline" style="display:inline">
                    <input type="hidden" name="ts_tag" value="{$ts_selected|intval}" />
                    {if $pl.active}
                      <input type="hidden" name="ts_action" value="withdraw" />
                      <input type="hidden" name="ts_placement" value="{$pl.id_ts_tag_placement|intval}" />
                      <button type="submit" name="submitTsTagAction" class="btn btn-default btn-xs">{l s='Stop showing' d='Modules.Twizatags.Admin'}</button>
                    {else}
                      <input type="hidden" name="ts_action" value="place" />
                      <input type="hidden" name="ts_context" value="{$pl.id_context|intval}" />
                      <input type="hidden" name="ts_position" value="{$pl.position|intval}" />
                      <button type="submit" name="submitTsTagAction" class="btn btn-default btn-xs">{l s='Show again' d='Modules.Twizatags.Admin'}</button>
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
            <option value="0">{l s='Home page' d='Modules.Twizatags.Admin'}</option>
            {foreach from=$ts_places item=place}
              {if $place.id_category != $ts_selected}
                <option value="{$place.id_category|intval}">{$place.kind_label|escape:'html':'UTF-8'} — {$place.name|escape:'html':'UTF-8'}</option>
              {/if}
            {/foreach}
          </select>
          <input type="number" min="0" class="form-control" name="ts_position" value="0" style="width:90px"
                 title="{l s='Position' d='Modules.Twizatags.Admin'}" />
          <button type="submit" name="submitTsTagAction" class="btn btn-primary">{l s='Show it there' d='Modules.Twizatags.Admin'}</button>
        </form>
      {/if}
    </div>

    {* ── 4 · former inheritance, as history (ADR-328) ── *}
    {if $ts_rules}
      <div class="panel ts-tag-rules">
        <div class="panel-heading">
          <i class="icon-history"></i> {l s='Former inheritance (history)' d='Modules.Twizatags.Admin'}
          <span class="badge">{$ts_rules|@count|intval}</span>
        </div>
        <p class="ts-note">
          {l s='Inheritance from categories is retired: a collection is filled directly, below. The products these rules had brought in were kept; nothing here changes them.' d='Modules.Twizatags.Admin'}
        </p>
        <table class="table">
          <thead>
            <tr>
              <th>{l s='Category of products' d='Modules.Twizatags.Admin'}</th>
              <th>{l s='Recorded' d='Modules.Twizatags.Admin'}</th>
            </tr>
          </thead>
          <tbody>
            {foreach from=$ts_rules item=rule}
              <tr class="text-muted">
                <td><strong>{$rule.source_name|escape:'html':'UTF-8'}</strong><br /><small>{$rule.source_path|escape:'html':'UTF-8'}</small></td>
                <td><small>{$rule.created_at|escape:'html':'UTF-8'} — {$rule.created_by_name|default:''|escape:'html':'UTF-8'}{if $rule.withdrawn_at}<br />{l s='Withdrawn' d='Modules.Twizatags.Admin'} {$rule.withdrawn_at|escape:'html':'UTF-8'} — {$rule.withdrawn_by_name|default:''|escape:'html':'UTF-8'}{/if}</small></td>
              </tr>
            {/foreach}
          </tbody>
        </table>
      </div>
    {/if}

    {* ── 6 · what it holds ── *}
    <div class="panel">
      <div class="panel-heading">
        <i class="icon-archive"></i> {l s='Products in this collection' d='Modules.Twizatags.Admin'}
      </div>
      <form method="get" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
        <input type="hidden" name="controller" value="AdminTsTags" />
        <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}" />
        <input type="hidden" name="ts_tag" value="{$ts_selected|intval}" />
        <select name="ts_rayon" class="form-control">
          <option value="0">{l s='Any category' d='Modules.Twizatags.Admin'}</option>
          {foreach from=$ts_places item=place}
            <option value="{$place.id_category|intval}"{if $place.id_category == $ts_rayon} selected{/if}>{$place.kind_label|escape:'html':'UTF-8'} — {$place.name|escape:'html':'UTF-8'}</option>
          {/foreach}
        </select>
        <select name="ts_type" class="form-control">
          <option value="0">{l s='Any Type' d='Modules.Twizatags.Admin'}</option>
          {foreach from=$ts_types item=type}
            <option value="{$type.id|intval}"{if $type.id == $ts_type} selected{/if}>{$type.name|escape:'html':'UTF-8'} ({$type.products|intval})</option>
          {/foreach}
        </select>
        {if $ts_badges}
          <select name="ts_badge" class="form-control">
            <option value="0">{l s='Any badge' d='Modules.Twizatags.Admin'}</option>
            {foreach from=$ts_badges item=badge}
              <option value="{$badge.id|intval}"{if $badge.id == $ts_badge} selected{/if}>{$badge.name|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
        {/if}
        <select name="ts_members" class="form-control">
          <option value="all"{if $ts_members == 'all'} selected{/if}>{l s='In the collection or not' d='Modules.Twizatags.Admin'}</option>
          <option value="out"{if $ts_members == 'out'} selected{/if}>{l s='Not in the collection yet' d='Modules.Twizatags.Admin'}</option>
          <option value="in"{if $ts_members == 'in'} selected{/if}>{l s='Already in the collection' d='Modules.Twizatags.Admin'}</option>
        </select>
        <input type="text" class="form-control" name="ts_search" value="{$ts_search|escape:'html':'UTF-8'}"
               placeholder="{l s='Product name' d='Modules.Twizatags.Admin'}" />
        <button type="submit" class="btn btn-default">{l s='Search' d='Modules.Twizatags.Admin'}</button>
      </form>

      {if $ts_candidates}
        <p class="ts-note"><strong>{l s='%count% product(s) match.' d='Modules.Twizatags.Admin' sprintf=['%count%' => $ts_found]}</strong>
          {if $ts_found > $ts_list_max}{l s='The first %max% are listed: narrow the filter to see the others.' d='Modules.Twizatags.Admin' sprintf=['%max%' => $ts_list_max]}{/if}</p>
        <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;ts_tag={$ts_selected|intval}&amp;ts_rayon={$ts_rayon|intval}&amp;ts_type={$ts_type|intval}&amp;ts_badge={$ts_badge|intval}&amp;ts_members={$ts_members|escape:'url'}&amp;ts_search={$ts_search|escape:'url'}">
          <input type="hidden" name="ts_tag" value="{$ts_selected|intval}" />
          <table class="table">
            <thead>
              <tr>
                <th><input type="checkbox" onclick="document.querySelectorAll('.ts-pick').forEach(function(c){ c.checked = this.checked; }, this)" /></th>
                <th>{l s='Product' d='Modules.Twizatags.Admin'}</th>
                <th>{l s='Type' d='Modules.Twizatags.Admin'}</th>
                <th class="text-center">{l s='In the collection' d='Modules.Twizatags.Admin'}</th>
              </tr>
            </thead>
            <tbody>
              {foreach from=$ts_candidates item=p}
                <tr>
                  <td><input type="checkbox" class="ts-pick" name="ts_products[]" value="{$p.id_product|intval}" /></td>
                  <td>{$p.name|escape:'html':'UTF-8'} <small class="text-muted">#{$p.id_product|intval}</small></td>
                  <td><small>{$p.type|default:''|escape:'html':'UTF-8'}</small></td>
                  <td class="text-center">{if $p.tagged}<i class="icon-check text-success"></i>{/if}</td>
                </tr>
              {/foreach}
            </tbody>
          </table>
          {if $ts_can_edit}
            <p class="help-block">{l s='The selected products are put in this collection, or taken out of it, at once. A product keeps its own category; its shelves in this collection follow.' d='Modules.Twizatags.Admin'}</p>
            <button type="submit" name="submitTsTagAction" value="1" class="btn btn-primary"
                    onclick="this.form.ts_action.value='tag_products'">{l s='Add the selected products to the collection' d='Modules.Twizatags.Admin'}</button>
            <button type="submit" name="submitTsTagAction" value="1" class="btn btn-default"
                    onclick="this.form.ts_action.value='untag_products'">{l s='Remove the selected products from the collection' d='Modules.Twizatags.Admin'}</button>
            <input type="hidden" name="ts_action" value="tag_products" />
          {/if}
        </form>
      {elseif $ts_rayon || $ts_search || $ts_type || $ts_badge}
        <p class="ts-note">{l s='No product matches.' d='Modules.Twizatags.Admin'}</p>
      {else}
        <p class="ts-note">{l s='Choose a category, a Type or a badge, or type a name, to list products.' d='Modules.Twizatags.Admin'}</p>
      {/if}
    </div>
  {/if}
</div>
