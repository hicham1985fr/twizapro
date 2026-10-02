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
              <a class="btn btn-default btn-xs" href="{$ts_category_edit_url|escape:'html':'UTF-8'}&amp;id_category={$tag.id_category|intval}&amp;updatecategory">{l s='Page, image & description' d='Modules.Twizasolidarity.Admin'}</a>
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

    {* ── 4 · what it inherits (ADR-323) ── *}
    <div class="panel ts-tag-rules">
      <div class="panel-heading">
        <i class="icon-sitemap"></i> {l s='Inherited from categories' d='Modules.Twizasolidarity.Admin'}
        <span class="badge">{$ts_rules|@count|intval}</span>
      </div>
      <p class="ts-note">
        {l s='Every active product of a category listed here carries this tag, and so does every product of its sub-categories, even one added later. A product that leaves the category loses the tag, unless an exception keeps it. Links that were already there and that no category feeds are never touched.' d='Modules.Twizasolidarity.Admin'}
      </p>

      {if $ts_rules}
        <table class="table">
          <thead>
            <tr>
              <th>{l s='Category of products' d='Modules.Twizasolidarity.Admin'}</th>
              <th class="text-center">{l s='Products it covers' d='Modules.Twizasolidarity.Admin'}</th>
              <th>{l s='Recorded' d='Modules.Twizasolidarity.Admin'}</th>
              <th class="text-center">{l s='In force' d='Modules.Twizasolidarity.Admin'}</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            {foreach from=$ts_rules item=rule}
              <tr{if !$rule.active} class="text-muted"{/if}>
                <td><strong>{$rule.source_name|escape:'html':'UTF-8'}</strong><br /><small class="text-muted">{$rule.source_path|escape:'html':'UTF-8'}</small></td>
                <td class="text-center">{$rule.covers|intval}</td>
                <td><small>{$rule.created_at|escape:'html':'UTF-8'} — {$rule.created_by_name|default:''|escape:'html':'UTF-8'}{if !$rule.active && $rule.withdrawn_at}<br />{l s='Withdrawn' d='Modules.Twizasolidarity.Admin'} {$rule.withdrawn_at|escape:'html':'UTF-8'} — {$rule.withdrawn_by_name|default:''|escape:'html':'UTF-8'}{/if}</small></td>
                <td class="text-center">{if $rule.active}<i class="icon-check text-success"></i>{else}<span class="badge">{l s='withdrawn' d='Modules.Twizasolidarity.Admin'}</span>{/if}</td>
                <td class="text-right">
                  {if $ts_can_edit && $rule.active}
                    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;ts_tag={$ts_selected|intval}" style="display:inline">
                      <input type="hidden" name="ts_action" value="withdraw_rule" />
                      <input type="hidden" name="ts_tag" value="{$ts_selected|intval}" />
                      <input type="hidden" name="ts_rule" value="{$rule.id_ts_tag_rule|intval}" />
                      <button type="submit" name="submitTsTagAction" class="btn btn-default btn-xs"
                              onclick="return confirm('{l s='Stop inheriting from this category? Its products lose the tag, except those an exception keeps.' d='Modules.Twizasolidarity.Admin' js=1}');">{l s='Stop inheriting' d='Modules.Twizasolidarity.Admin'}</button>
                    </form>
                  {/if}
                </td>
              </tr>
            {/foreach}
          </tbody>
        </table>
      {else}
        <p class="ts-note">{l s='This tag inherits from no category: only the products put on it by hand carry it.' d='Modules.Twizasolidarity.Admin'}</p>
      {/if}

      <p class="ts-preview">
        <strong>{l s='Applying will add %add%, remove %remove%.' d='Modules.Twizasolidarity.Admin' sprintf=['%add%' => $ts_preview.add, '%remove%' => $ts_preview.remove]}</strong>
        {l s='%adopt% product(s) already carry it and will be kept by the rule.' d='Modules.Twizasolidarity.Admin' sprintf=['%adopt%' => $ts_preview.adopt]}
        {if $ts_preview.kept_default}{l s='%kept% kept because the tag is their default category.' d='Modules.Twizasolidarity.Admin' sprintf=['%kept%' => $ts_preview.kept_default]}{/if}
        {if $ts_preview.shelves && ($ts_preview.shelves.shelve || $ts_preview.shelves.unshelve || $ts_preview.shelves.move)}
          {l s='Shelves: %shelve% product(s) placed, %unshelve% taken off, %move% moved.' d='Modules.Twizasolidarity.Admin' sprintf=['%shelve%' => $ts_preview.shelves.shelve, '%unshelve%' => $ts_preview.shelves.unshelve, '%move%' => $ts_preview.shelves.move]}
        {/if}
      </p>
      {if $ts_preview.losing}
        <p class="ts-note">{l s='These products would lose the tag:' d='Modules.Twizasolidarity.Admin'}
          {foreach from=$ts_preview.losing item=lp name=losing}{$lp.name|escape:'html':'UTF-8'} <small class="text-muted">#{$lp.id_product|intval}</small>{if !$smarty.foreach.losing.last} · {/if}{/foreach}
        </p>
      {/if}

      {if $ts_can_edit}
        <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;ts_tag={$ts_selected|intval}" class="form-inline">
          <input type="hidden" name="ts_action" value="add_rule" />
          <input type="hidden" name="ts_tag" value="{$ts_selected|intval}" />
          <select name="ts_source" class="form-control">
            {foreach from=$ts_sources item=src}
              <option value="{$src.id_category|intval}">{$src.path|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
          <button type="submit" name="submitTsTagAction" class="btn btn-primary">{l s='Add a category' d='Modules.Twizasolidarity.Admin'}</button>
        </form>
        <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;ts_tag={$ts_selected|intval}" class="form-inline" style="margin-top:8px">
          <input type="hidden" name="ts_action" value="apply_inheritance" />
          <input type="hidden" name="ts_tag" value="{$ts_selected|intval}" />
          <button type="submit" name="submitTsTagAction" class="btn btn-default">{l s='Apply inheritance now' d='Modules.Twizasolidarity.Admin'}</button>
          <span class="help-block" style="display:inline">{l s='Every change above is applied at once; this button catches up products changed elsewhere, such as by an import.' d='Modules.Twizasolidarity.Admin'}</span>
        </form>
      {/if}
    </div>

    {* ── 5 · manual exceptions (ADR-323) ── *}
    <div class="panel ts-tag-overrides">
      <div class="panel-heading">
        <i class="icon-hand-o-up"></i> {l s='Manual exceptions' d='Modules.Twizasolidarity.Admin'}
        <span class="badge">{$ts_overrides|@count|intval}</span>
      </div>
      <p class="ts-note">
        {l s='An exception beats every category: « always carries it » puts the tag on a product whatever its category; « never carries it » keeps it off, even inherited. Exceptions are made from the product list below and withdrawn here; nothing is deleted.' d='Modules.Twizasolidarity.Admin'}
      </p>
      {if $ts_overrides}
        <table class="table">
          <thead>
            <tr>
              <th>{l s='Product' d='Modules.Twizasolidarity.Admin'}</th>
              <th>{l s='Exception' d='Modules.Twizasolidarity.Admin'}</th>
              <th>{l s='Reason' d='Modules.Twizasolidarity.Admin'}</th>
              <th>{l s='Recorded' d='Modules.Twizasolidarity.Admin'}</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            {foreach from=$ts_overrides item=ov}
              <tr{if !$ov.active} class="text-muted"{/if}>
                <td>{$ov.product_name|default:''|escape:'html':'UTF-8'} <small class="text-muted">#{$ov.id_product|intval}</small></td>
                <td>{$ov.mode_label|escape:'html':'UTF-8'}</td>
                <td>{$ov.reason|default:''|escape:'html':'UTF-8'}</td>
                <td><small>{$ov.created_at|escape:'html':'UTF-8'} — {$ov.created_by_name|default:''|escape:'html':'UTF-8'}{if !$ov.active && $ov.withdrawn_at}<br />{l s='Withdrawn' d='Modules.Twizasolidarity.Admin'} {$ov.withdrawn_at|escape:'html':'UTF-8'} — {$ov.withdrawn_by_name|default:''|escape:'html':'UTF-8'}{/if}</small></td>
                <td class="text-right">
                  {if $ts_can_edit && $ov.active}
                    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;ts_tag={$ts_selected|intval}" style="display:inline">
                      <input type="hidden" name="ts_action" value="withdraw_override" />
                      <input type="hidden" name="ts_tag" value="{$ts_selected|intval}" />
                      <input type="hidden" name="ts_override" value="{$ov.id_ts_tag_product_override|intval}" />
                      <button type="submit" name="submitTsTagAction" class="btn btn-default btn-xs">{l s='Withdraw' d='Modules.Twizasolidarity.Admin'}</button>
                    </form>
                  {elseif !$ov.active}
                    <span class="badge">{l s='withdrawn' d='Modules.Twizasolidarity.Admin'}</span>
                  {/if}
                </td>
              </tr>
            {/foreach}
          </tbody>
        </table>
      {else}
        <p class="ts-note">{l s='No exception for this tag.' d='Modules.Twizasolidarity.Admin'}</p>
      {/if}
    </div>

    {* ── 6 · what it holds ── *}
    <div class="panel">
      <div class="panel-heading">
        <i class="icon-archive"></i> {l s='Products carrying this tag' d='Modules.Twizasolidarity.Admin'}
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
                <th class="text-center">{l s='Carries it' d='Modules.Twizasolidarity.Admin'}</th>
                <th>{l s='Why it carries the tag' d='Modules.Twizasolidarity.Admin'}</th>
              </tr>
            </thead>
            <tbody>
              {foreach from=$ts_candidates item=p}
                <tr>
                  <td><input type="checkbox" class="ts-pick" name="ts_products[]" value="{$p.id_product|intval}" /></td>
                  <td>{$p.name|escape:'html':'UTF-8'} <small class="text-muted">#{$p.id_product|intval}</small></td>
                  <td class="text-center">{if $p.tagged}<i class="icon-check text-success"></i>{/if}</td>
                  <td>{if $p.why_label|default:''}<small>{$p.why_label|escape:'html':'UTF-8'}</small>{/if}</td>
                </tr>
              {/foreach}
            </tbody>
          </table>
          {if $ts_can_edit}
            <div class="form-group">
              <label for="ts-reason">{l s='Reason' d='Modules.Twizasolidarity.Admin'}</label>
              <input type="text" id="ts-reason" class="form-control" name="ts_reason" maxlength="{$ts_reason_max|intval}"
                     placeholder="{l s='Required to remove the tag from a product that inherits it' d='Modules.Twizasolidarity.Admin'}" />
              <p class="help-block">{l s='Adding records that the product always carries the tag. Removing it from a product its category feeds records that it never carries it, with this reason; from any other product it simply removes the link.' d='Modules.Twizasolidarity.Admin'}</p>
            </div>
            <button type="submit" name="submitTsTagAction" value="1" class="btn btn-primary"
                    onclick="this.form.ts_action.value='tag_products'">{l s='Add the tag to the selected products' d='Modules.Twizasolidarity.Admin'}</button>
            <button type="submit" name="submitTsTagAction" value="1" class="btn btn-default"
                    onclick="this.form.ts_action.value='untag_products'">{l s='Remove the tag from the selected products' d='Modules.Twizasolidarity.Admin'}</button>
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
