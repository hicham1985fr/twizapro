{*
 * TWIZA Super Tags — types, tags, and the categories that carry them.
 * No business logic here: what a category may choose arrives computed.
 *}
<style>
  .st .st-note { color: #6c868e; margin: 6px 0; }
  .st .st-chip { display: inline-block; border: 1px solid #c7d6db; border-radius: 12px; padding: 1px 4px 1px 10px; margin: 2px 4px 2px 0; background: #f8fbfc; }
  .st .st-chip form { display: inline; }
  .st .st-chip button { border: 0; background: none; color: #c05c67; padding: 0 4px; }
  .st .st-inline { display: inline; }
  .st .st-off { opacity: .55; }
  .st .st-tree td { vertical-align: middle; }
  .st .st-tree .st-name { white-space: nowrap; }
  .st .st-place { display: inline-block; margin-right: 8px; }
</style>

<div class="st">

  {* ── 1 · types ── *}
  <div class="panel">
    <div class="panel-heading"><i class="icon-folder"></i> {l s='Tag types' d='Modules.Twizasupertags.Admin'} <span class="badge">{$st_types|@count|intval}</span></div>
    <p class="st-note">{l s='A tag belongs to one type, and the type says where its tags are shown.' d='Modules.Twizasupertags.Admin'}</p>
    {if $st_types}
      <table class="table">
        <thead><tr>
          <th>{l s='Type' d='Modules.Twizasupertags.Admin'}</th>
          <th>{l s='Code' d='Modules.Twizasupertags.Admin'}</th>
          <th>{l s='Shown on' d='Modules.Twizasupertags.Admin'}</th>
          <th>{l s='Tags' d='Modules.Twizasupertags.Admin'}</th>
          <th></th>
        </tr></thead>
        <tbody>
          {foreach from=$st_types item=t}
            <tr{if !$t.active} class="st-off"{/if}>
              <td><strong>{$t.label|escape:'html':'UTF-8'}</strong></td>
              <td><code>{$t.code|escape:'html':'UTF-8'}</code></td>
              <td>
                {if $t.place_marketplace}<span class="badge">{l s='the Marketplace' d='Modules.Twizasupertags.Admin'}</span>{/if}
                {if $t.place_header}<span class="badge">{l s='the bar under the header' d='Modules.Twizasupertags.Admin'}</span>{/if}
                {if $t.place_chips}<span class="badge">{l s='the chips of a tag page' d='Modules.Twizasupertags.Admin'}</span>{/if}
                {if !$t.place_marketplace && !$t.place_header && !$t.place_chips}<span class="st-note">{l s='nowhere yet' d='Modules.Twizasupertags.Admin'}</span>{/if}
              </td>
              <td>{$t.tags|intval}</td>
              <td class="text-right">{if $st_can_edit}<a class="btn btn-default btn-xs" href="{$st_action|escape:'html':'UTF-8'}&st_type={$t.id|intval}#st-type-form">{l s='Edit' d='Modules.Twizasupertags.Admin'}</a>{/if}</td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {else}
      <p class="st-note">{l s='No type yet. Create the first one below.' d='Modules.Twizasupertags.Admin'}</p>
    {/if}

    {if ($st_type_form && $st_can_edit) || (!$st_type_form && $st_can_add)}
      <form method="post" action="{$st_action|escape:'html':'UTF-8'}" class="form-horizontal" id="st-type-form">
        <input type="hidden" name="st_do" value="save_type" />
        <input type="hidden" name="st_id" value="{if $st_type_form}{$st_type_form.id|intval}{else}0{/if}" />
        <h4>{if $st_type_form}{l s='Edit the type' d='Modules.Twizasupertags.Admin'}{else}{l s='New type' d='Modules.Twizasupertags.Admin'}{/if}</h4>
        {foreach from=$st_languages item=lang}
          <div class="form-group">
            <label class="control-label col-lg-2">{l s='Name' d='Modules.Twizasupertags.Admin'} ({$lang.iso_code|escape:'html':'UTF-8'})</label>
            <div class="col-lg-5"><input type="text" class="form-control" name="st_name_{$lang.id_lang|intval}" maxlength="128" required
              value="{if $st_type_form && isset($st_type_form.names[$lang.id_lang])}{$st_type_form.names[$lang.id_lang]|escape:'html':'UTF-8'}{/if}" /></div>
          </div>
        {/foreach}
        <div class="form-group">
          <label class="control-label col-lg-2">{l s='Code' d='Modules.Twizasupertags.Admin'}</label>
          <div class="col-lg-3"><input type="text" class="form-control" name="st_code" maxlength="32" required pattern="[a-z][a-z0-9_]+"
            value="{if $st_type_form}{$st_type_form.code|escape:'html':'UTF-8'}{/if}" placeholder="occasion" /></div>
        </div>
        <div class="form-group">
          <label class="control-label col-lg-2">{l s='Shown on' d='Modules.Twizasupertags.Admin'}</label>
          <div class="col-lg-8">
            <label class="st-place"><input type="checkbox" name="st_place_marketplace" value="1"{if $st_type_form && $st_type_form.place_marketplace} checked{/if} /> {l s='the Marketplace' d='Modules.Twizasupertags.Admin'}</label>
            <label class="st-place"><input type="checkbox" name="st_place_header" value="1"{if $st_type_form && $st_type_form.place_header} checked{/if} /> {l s='the bar under the header' d='Modules.Twizasupertags.Admin'}</label>
            <label class="st-place"><input type="checkbox" name="st_place_chips" value="1"{if $st_type_form && $st_type_form.place_chips} checked{/if} /> {l s='the chips of a tag page' d='Modules.Twizasupertags.Admin'}</label>
          </div>
        </div>
        <div class="form-group">
          <label class="control-label col-lg-2">{l s='Active' d='Modules.Twizasupertags.Admin'}</label>
          <div class="col-lg-3"><input type="checkbox" name="st_active" value="1"{if !$st_type_form || $st_type_form.active} checked{/if} /></div>
        </div>
        <div class="form-group"><div class="col-lg-offset-2 col-lg-6">
          <button type="submit" name="submitTwizaSuperTags" class="btn btn-primary">{l s='Save the type' d='Modules.Twizasupertags.Admin'}</button>
          {if $st_type_form}<a class="btn btn-default" href="{$st_action|escape:'html':'UTF-8'}">{l s='Cancel' d='Modules.Twizasupertags.Admin'}</a>{/if}
        </div></div>
      </form>
    {/if}
  </div>

  {* ── 2 · tags ── *}
  <div class="panel">
    <div class="panel-heading"><i class="icon-tags"></i> {l s='Tags' d='Modules.Twizasupertags.Admin'} <span class="badge">{$st_tags|@count|intval}</span></div>
    {if $st_tags}
      <table class="table">
        <thead><tr>
          <th>{l s='Tag' d='Modules.Twizasupertags.Admin'}</th>
          <th>{l s='Type' d='Modules.Twizasupertags.Admin'}</th>
          <th>{l s='Categories that carry it' d='Modules.Twizasupertags.Admin'}</th>
          <th></th>
        </tr></thead>
        <tbody>
          {foreach from=$st_tags item=t}
            <tr{if !$t.active} class="st-off"{/if}>
              <td><strong>{$t.label|escape:'html':'UTF-8'}</strong></td>
              <td>{$t.type_label|escape:'html':'UTF-8'}</td>
              <td>{$t.categories|intval}</td>
              <td class="text-right">{if $st_can_edit}<a class="btn btn-default btn-xs" href="{$st_action|escape:'html':'UTF-8'}&st_tag={$t.id|intval}#st-tag-form">{l s='Edit' d='Modules.Twizasupertags.Admin'}</a>{/if}</td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {else}
      <p class="st-note">{l s='No tag yet.' d='Modules.Twizasupertags.Admin'}</p>
    {/if}

    {if !$st_type_options}
      <p class="st-note">{l s='Create a type first: every tag belongs to one.' d='Modules.Twizasupertags.Admin'}</p>
    {elseif ($st_tag_form && $st_can_edit) || (!$st_tag_form && $st_can_add)}
      <form method="post" action="{$st_action|escape:'html':'UTF-8'}" class="form-horizontal" id="st-tag-form">
        <input type="hidden" name="st_do" value="save_tag" />
        <input type="hidden" name="st_id" value="{if $st_tag_form}{$st_tag_form.id|intval}{else}0{/if}" />
        <h4>{if $st_tag_form}{l s='Edit the tag' d='Modules.Twizasupertags.Admin'}{else}{l s='New tag' d='Modules.Twizasupertags.Admin'}{/if}</h4>
        <div class="form-group">
          <label class="control-label col-lg-2">{l s='Type' d='Modules.Twizasupertags.Admin'}</label>
          <div class="col-lg-4"><select name="st_type_id" class="form-control" required>
            {foreach from=$st_type_options key=id item=name}
              <option value="{$id|intval}"{if $st_tag_form && $st_tag_form.id_ts_stag_type == $id} selected{/if}>{$name|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select></div>
        </div>
        {foreach from=$st_languages item=lang}
          <div class="form-group">
            <label class="control-label col-lg-2">{l s='Name' d='Modules.Twizasupertags.Admin'} ({$lang.iso_code|escape:'html':'UTF-8'})</label>
            <div class="col-lg-5"><input type="text" class="form-control" name="st_name_{$lang.id_lang|intval}" maxlength="128" required
              value="{if $st_tag_form && isset($st_tag_form.names[$lang.id_lang])}{$st_tag_form.names[$lang.id_lang]|escape:'html':'UTF-8'}{/if}" /></div>
          </div>
        {/foreach}
        <div class="form-group">
          <label class="control-label col-lg-2">{l s='Active' d='Modules.Twizasupertags.Admin'}</label>
          <div class="col-lg-3"><input type="checkbox" name="st_active" value="1"{if !$st_tag_form || $st_tag_form.active} checked{/if} /></div>
        </div>
        <div class="form-group"><div class="col-lg-offset-2 col-lg-6">
          <button type="submit" name="submitTwizaSuperTags" class="btn btn-primary">{l s='Save the tag' d='Modules.Twizasupertags.Admin'}</button>
          {if $st_tag_form}<a class="btn btn-default" href="{$st_action|escape:'html':'UTF-8'}">{l s='Cancel' d='Modules.Twizasupertags.Admin'}</a>{/if}
        </div></div>
      </form>
    {/if}
  </div>

  {* ── 3 · the categories ── *}
  <div class="panel">
    <div class="panel-heading"><i class="icon-sitemap"></i> {l s='The categories and their tags' d='Modules.Twizasupertags.Admin'}</div>
    <p class="st-note">{l s='A category chooses among the tags of its parent; a top category among all. A product carries the tags of its default category.' d='Modules.Twizasupertags.Admin'}</p>
    <form method="post" action="{$st_action|escape:'html':'UTF-8'}" class="form-inline">
      <input type="hidden" name="st_do" value="set_containers" />
      <strong>{l s='Containers' d='Modules.Twizasupertags.Admin'}</strong>
      <span class="st-note">{l s='— a container only groups other categories: it carries no tag, and its children are top categories that choose among all.' d='Modules.Twizasupertags.Admin'}</span><br />
      {foreach from=$st_container_choices item=cc}
        <label class="st-place"><input type="checkbox" name="st_containers[]" value="{$cc.id|intval}"{if in_array($cc.id, $st_containers)} checked{/if}{if !$st_can_edit} disabled{/if} /> {$cc.name|escape:'html':'UTF-8'}</label>
      {/foreach}
      {if $st_can_edit}<button type="submit" name="submitTwizaSuperTags" class="btn btn-default btn-xs">{l s='Save the containers' d='Modules.Twizasupertags.Admin'}</button>{/if}
    </form>
    {if $st_violations}
      <div class="alert alert-warning">
        {l s='Some assignments no longer follow the rule — a category was moved under another parent:' d='Modules.Twizasupertags.Admin'} {$st_violations|intval}
        {if $st_can_edit}
          <form method="post" action="{$st_action|escape:'html':'UTF-8'}" class="st-inline">
            <input type="hidden" name="st_do" value="repair" />
            <button type="submit" name="submitTwizaSuperTags" class="btn btn-default btn-xs">{l s='Take them away' d='Modules.Twizasupertags.Admin'}</button>
          </form>
        {/if}
      </div>
    {/if}
    <table class="table st-tree">
      <thead><tr>
        <th>{l s='Category' d='Modules.Twizasupertags.Admin'}</th>
        <th>{l s='Products' d='Modules.Twizasupertags.Admin'}</th>
        <th>{l s='Its tags' d='Modules.Twizasupertags.Admin'}</th>
        <th>{l s='Give a tag' d='Modules.Twizasupertags.Admin'}</th>
      </tr></thead>
      <tbody>
        {foreach from=$st_tree item=c}
          <tr{if !$c.active} class="st-off"{/if}>
            <td class="st-name" style="padding-inline-start: {($c.depth * 22 + 8)|intval}px">{if $c.top || $c.container}<strong>{$c.name|escape:'html':'UTF-8'}</strong>{else}{$c.name|escape:'html':'UTF-8'}{/if} <small class="st-note">#{$c.id|intval}</small>{if $c.container} <span class="badge">{l s='container' d='Modules.Twizasupertags.Admin'}</span>{/if}</td>
            <td>{$c.products|intval}</td>
            <td>
              {foreach from=$c.chips item=chip}
                <span class="st-chip">{$chip.label|escape:'html':'UTF-8'}
                  {if $st_can_delete}
                    <form method="post" action="{$st_action|escape:'html':'UTF-8'}"{if $chip.cascade > 0} onsubmit="return confirm('{l s='This tag will also leave the categories under it that carry it:' d='Modules.Twizasupertags.Admin' js=1} {$chip.cascade|intval}');"{/if}>
                      <input type="hidden" name="st_do" value="unassign" />
                      <input type="hidden" name="st_tag_id" value="{$chip.id|intval}" />
                      <input type="hidden" name="st_category" value="{$c.id|intval}" />
                      <button type="submit" name="submitTwizaSuperTags" title="{l s='Take the tag off' d='Modules.Twizasupertags.Admin'}">×</button>
                    </form>
                  {/if}
                </span>
              {/foreach}
            </td>
            <td>
              {if $st_can_edit && $c.offer}
                <form method="post" action="{$st_action|escape:'html':'UTF-8'}" class="form-inline">
                  <input type="hidden" name="st_do" value="assign" />
                  <input type="hidden" name="st_category" value="{$c.id|intval}" />
                  <select name="st_tag_id" class="form-control input-sm">
                    {foreach from=$c.offer item=o}<option value="{$o.id|intval}">{$o.label|escape:'html':'UTF-8'}</option>{/foreach}
                  </select>
                  <button type="submit" name="submitTwizaSuperTags" class="btn btn-default btn-sm">+</button>
                </form>
              {elseif $c.container}
                <span class="st-note">{l s='carries no tag — its children choose among all' d='Modules.Twizasupertags.Admin'}</span>
              {elseif !$c.offer && !$c.top}
                <span class="st-note">{l s='its parent carries no other tag' d='Modules.Twizasupertags.Admin'}</span>
              {/if}
            </td>
          </tr>
        {/foreach}
      </tbody>
    </table>
  </div>
</div>
