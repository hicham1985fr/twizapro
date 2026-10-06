{*
 * TWIZA Keywords — the words a product inherits (CPS §7, §16-2, R8).
 *
 * No business logic here: the plan, the sources, the flags and the
 * explanation arrive computed. Every confirmation says what happens next, and
 * nothing implies the catalogue changed when it did not.
 *}
<style>
  .tk .tk-intro { margin: 0 0 10px; }
  .tk .tk-note { color: #6c868e; margin: 6px 0; }
  .tk .tk-nums { display: flex; flex-wrap: wrap; gap: 10px; margin: 10px 0; }
  .tk .tk-num { border: 1px solid #dbe6e9; border-radius: 4px; padding: 8px 14px; min-width: 130px; }
  .tk .tk-num strong { display: block; font-size: 20px; }
  .tk .tk-chip { display: inline-block; border: 1px solid #c7d6db; border-radius: 12px; padding: 1px 4px 1px 10px; margin: 2px 4px 2px 0; background: #f8fbfc; }
  .tk .tk-chip form { display: inline; }
  .tk .tk-chip button { border: 0; background: none; color: #c05c67; padding: 0 4px; }
  .tk .tk-chip small { color: #6c868e; }
  .tk .tk-inline { display: inline; }
  .tk .tk-tabs a { margin-right: 6px; }
  .tk .tk-off { opacity: .6; }
  .tk .tk-add td, .tk .tk-rem td { vertical-align: top; }
  .tk .tk-add-word { color: #2e7d32; }
  .tk .tk-rem-word { color: #c05c67; text-decoration: line-through; }
  .tk textarea.form-control { min-height: 60px; }
</style>

<div class="tk">

  {* ── 1 · the engine ── *}
  <div class="panel">
    <div class="panel-heading"><i class="icon-cogs"></i> {l s='The inheritance engine' d='Modules.Twizakeywords.Admin'}</div>
    <p class="tk-intro">{l s='These words are what the search reads. A customer never sees one: no template on this shop renders a product tag, so a word here changes what can be FOUND and nothing about what is shown.' d='Modules.Twizakeywords.Admin'}</p>

    {if $tk_plan === null}
      <div class="alert alert-warning">{l s='A module that hands down words did not answer, so the engine cannot say what would change, and writes nothing. Nothing is taken out on a silence.' d='Modules.Twizakeywords.Admin'}</div>
    {else}
      <div class="tk-nums">
        <div class="tk-num"><strong>{$tk_plan.products|intval}</strong>{l s='products to update' d='Modules.Twizakeywords.Admin'}</div>
        <div class="tk-num"><strong>{$tk_plan.add|intval}</strong>{l s='words to add' d='Modules.Twizakeywords.Admin'}</div>
        <div class="tk-num"><strong>{$tk_plan.remove|intval}</strong>{l s='links to take out' d='Modules.Twizakeywords.Admin'}</div>
        <div class="tk-num"><strong>{$tk_plan.kept|intval}</strong>{l s='already in place' d='Modules.Twizakeywords.Admin'}</div>
        <div class="tk-num"><strong>{$tk_plan.human|intval}</strong>{l s='typed by a person, never touched' d='Modules.Twizakeywords.Admin'}</div>
      </div>
      <p class="tk-note">{l s='A word is added in every language it is written for, so one word on one product can be several links.' d='Modules.Twizakeywords.Admin'}</p>

      {if $tk_plan.sample}
        <table class="table tk-add">
          <thead><tr>
            <th>{l s='Product' d='Modules.Twizakeywords.Admin'}</th>
            <th>{l s='Words to add' d='Modules.Twizakeywords.Admin'}</th>
            <th>{l s='Words to take out' d='Modules.Twizakeywords.Admin'}</th>
          </tr></thead>
          <tbody>
            {foreach from=$tk_plan.sample item=s}
              <tr>
                <td><a href="{$tk_action|escape:'html':'UTF-8'}&tk_product={$s.id|intval}#tk-explain">{$s.name|escape:'html':'UTF-8'}</a> <small class="tk-note">#{$s.id|intval}</small></td>
                <td>{foreach from=$s.add item=w}<span class="tk-add-word">{$w|escape:'html':'UTF-8'}</span>{if !$w@last} · {/if}{/foreach}</td>
                <td>{foreach from=$s.remove item=w}<span class="tk-rem-word">{$w|escape:'html':'UTF-8'}</span>{if !$w@last} · {/if}{/foreach}</td>
              </tr>
            {/foreach}
          </tbody>
        </table>
        {if $tk_plan.products > $tk_plan.sample|@count}
          <p class="tk-note">{l s='The first products only — click a name to see every word of that product and where it comes from.' d='Modules.Twizakeywords.Admin'}</p>
        {/if}
      {/if}

      {if $tk_can_edit}
        <form method="post" action="{$tk_action|escape:'html':'UTF-8'}" class="tk-inline">
          <input type="hidden" name="tk_do" value="apply" />
          <button type="submit" name="submitTwizaKeywords" class="btn btn-primary"{if !$tk_plan.products} disabled{/if}>
            <i class="icon-check"></i> {l s='Apply now' d='Modules.Twizakeywords.Admin'}
            <small>({l s='up to %d products per click' sprintf=[$tk_batch] d='Modules.Twizakeywords.Admin'})</small>
          </button>
        </form>
      {/if}
    {/if}

    <hr />
    <p>
      {if $tk_auto}
        <span class="badge badge-success">{l s='Automatic: on' d='Modules.Twizakeywords.Admin'}</span>
        {l s='The engine writes when a product is saved, and every few minutes while the back office is in use.' d='Modules.Twizakeywords.Admin'}
      {else}
        <span class="badge">{l s='Automatic: off' d='Modules.Twizakeywords.Admin'}</span>
        {l s='Nothing is written until somebody applies. A word added to a source waits here, counted above.' d='Modules.Twizakeywords.Admin'}
      {/if}
      {if $tk_can_edit}
        <form method="post" action="{$tk_action|escape:'html':'UTF-8'}" class="tk-inline">
          <input type="hidden" name="tk_do" value="set_auto" />
          <input type="hidden" name="tk_auto" value="{if $tk_auto}0{else}1{/if}" />
          <button type="submit" name="submitTwizaKeywords" class="btn btn-default btn-xs">
            {if $tk_auto}{l s='Switch off' d='Modules.Twizakeywords.Admin'}{else}{l s='Switch on' d='Modules.Twizakeywords.Admin'}{/if}
          </button>
        </form>
      {/if}
    </p>
    <p class="tk-note">{l s='A category hands its words to every product under it, at any depth. A word is never taken out of a product unless the engine wrote it.' d='Modules.Twizakeywords.Admin'}</p>
  </div>

  {* ── 2 · the sources ── *}
  <div class="panel">
    <div class="panel-heading"><i class="icon-sitemap"></i> {l s='Where the words come from' d='Modules.Twizakeywords.Admin'}</div>
    <p class="tk-intro">{l s='Write a word once, on the source it belongs to: every product of that source carries it. Do not type on a product a word its category, its Type or its univers already hands down.' d='Modules.Twizakeywords.Admin'}</p>

    <p class="tk-tabs">
      {foreach from=$tk_types key=type item=label}
        <a class="btn btn-{if $type == $tk_type}primary{else}default{/if} btn-sm" href="{$tk_action|escape:'html':'UTF-8'}&tk_type={$type|escape:'url'}">{$label|escape:'html':'UTF-8'}</a>
      {/foreach}
    </p>

    {if $tk_can_add}
      <form method="post" action="{$tk_action|escape:'html':'UTF-8'}&tk_type={$tk_type|escape:'url'}" class="form-horizontal">
        <input type="hidden" name="tk_do" value="add_word" />
        <input type="hidden" name="tk_type" value="{$tk_type|escape:'html':'UTF-8'}" />
        <div class="form-group">
          <label class="control-label col-lg-2">{l s='Source' d='Modules.Twizakeywords.Admin'}</label>
          <div class="col-lg-6">
            {if $tk_type == 'name_term'}
              <input type="text" class="form-control" name="tk_term" maxlength="64" required
                     placeholder="{l s='A term looked for in product names, e.g. argan' d='Modules.Twizakeywords.Admin'}" />
            {else}
              <select name="tk_source" class="form-control" required>
                <option value="">—</option>
                {foreach from=$tk_choices key=id item=name}
                  <option value="{$id|intval}">{$name|escape:'html':'UTF-8'}</option>
                {/foreach}
              </select>
            {/if}
          </div>
        </div>
        <div class="form-group">
          <label class="control-label col-lg-2">{l s='Words' d='Modules.Twizakeywords.Admin'}</label>
          <div class="col-lg-6">
            <textarea name="tk_words" class="form-control" required
                      placeholder="{l s='One per line, or separated by ;' d='Modules.Twizakeywords.Admin'}"></textarea>
          </div>
        </div>
        <div class="form-group">
          <label class="control-label col-lg-2">{l s='Language' d='Modules.Twizakeywords.Admin'}</label>
          <div class="col-lg-3">
            <select name="tk_lang" class="form-control">
              <option value="0">{l s='Every language' d='Modules.Twizakeywords.Admin'}</option>
              {foreach from=$tk_languages key=id item=iso}<option value="{$id|intval}">{$iso|escape:'html':'UTF-8'}</option>{/foreach}
            </select>
          </div>
          <div class="col-lg-3">
            <button type="submit" name="submitTwizaKeywords" class="btn btn-default"><i class="icon-plus"></i> {l s='Add the words' d='Modules.Twizakeywords.Admin'}</button>
          </div>
        </div>
      </form>
    {/if}

    {if !$tk_sources}
      <p class="tk-note">{l s='No source of this kind hands down a word yet.' d='Modules.Twizakeywords.Admin'}</p>
    {else}
      <table class="table">
        <thead><tr>
          <th>{l s='Source' d='Modules.Twizakeywords.Admin'}</th>
          <th>{l s='Words it hands down' d='Modules.Twizakeywords.Admin'}</th>
        </tr></thead>
        <tbody>
          {foreach from=$tk_sources item=src}
            <tr>
              <td><strong>{$src.name|escape:'html':'UTF-8'}</strong></td>
              <td>
                {foreach from=$src.words item=w}
                  <span class="tk-chip">{$w.word|escape:'html':'UTF-8'}{if $w.lang_label} <small>{$w.lang_label|escape:'html':'UTF-8'}</small>{/if}
                    {if $tk_can_delete}
                      <form method="post" action="{$tk_action|escape:'html':'UTF-8'}&tk_type={$tk_type|escape:'url'}">
                        <input type="hidden" name="tk_do" value="remove_word" />
                        <input type="hidden" name="tk_row" value="{$w.id|intval}" />
                        <button type="submit" name="submitTwizaKeywords" title="{l s='Take this word out of the source' d='Modules.Twizakeywords.Admin'}">×</button>
                      </form>
                    {/if}
                  </span>
                {/foreach}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {/if}
  </div>

  {* ── 3 · one product, explained ── *}
  <div class="panel" id="tk-explain">
    <div class="panel-heading"><i class="icon-search"></i> {l s='One product, explained' d='Modules.Twizakeywords.Admin'}</div>
    <form method="get" action="{$tk_action|escape:'html':'UTF-8'}" class="form-inline">
      <input type="hidden" name="controller" value="AdminTwizaKeywords" />
      <input type="hidden" name="token" value="{$tk_token|escape:'html':'UTF-8'}" />
      <input type="number" min="1" class="form-control" name="tk_product" value="{if $tk_product}{$tk_product|intval}{/if}" placeholder="{l s='Product id' d='Modules.Twizakeywords.Admin'}" />
      <button type="submit" class="btn btn-default">{l s='Explain' d='Modules.Twizakeywords.Admin'}</button>
    </form>
    {if $tk_product}
      <h4>{$tk_product_name|escape:'html':'UTF-8'} <small>#{$tk_product|intval}</small></h4>
      {include file=$smarty.const._PS_MODULE_DIR_|cat:'twizakeywords/views/templates/hook/_explained.tpl' tk_explained=$tk_explained tk_labels=$tk_explain_labels}
    {/if}
  </div>

  {* ── 4 · the words, and whether each may be inherited ── *}
  <div class="panel">
    <div class="panel-heading"><i class="icon-tags"></i> {l s='Words the catalogue carries' d='Modules.Twizakeywords.Admin'}</div>
    <table class="table">
      <thead><tr>
        <th>{l s='Flag' d='Modules.Twizakeywords.Admin'}</th>
        <th>{l s='Answered by' d='Modules.Twizakeywords.Admin'}</th>
        <th>{l s='Why' d='Modules.Twizakeywords.Admin'}</th>
      </tr></thead>
      <tbody>
        {foreach from=$ts_flags key=flag item=meta}
          <tr>
            <td><code>{$flag|escape:'html':'UTF-8'}</code></td>
            <td>
              {if $meta.editable}<span class="badge badge-success">{l s='you, on this screen' d='Modules.Twizakeywords.Admin'}</span>
              {elseif $meta.source == 'measured'}<span class="badge">{l s='measured from the catalogue' d='Modules.Twizakeywords.Admin'}</span>
              {else}<span class="badge badge-warning">{l s='structural — nothing to control' d='Modules.Twizakeywords.Admin'}</span>{/if}
            </td>
            <td>{$meta.why|escape:'html':'UTF-8'}</td>
          </tr>
        {/foreach}
      </tbody>
    </table>
    <p class="tk-note">{l s='Words refused right now:' d='Modules.Twizakeywords.Admin'} <strong>{$ts_decided_count|intval}</strong> — {l s='a word with no decision is inheritable. A decision is never deleted, so a word allowed again keeps its record and is not counted here.' d='Modules.Twizakeywords.Admin'}</p>

    <form method="get" action="{$tk_action|escape:'html':'UTF-8'}" class="form-inline">
      <input type="hidden" name="controller" value="AdminTwizaKeywords" />
      <input type="hidden" name="token" value="{$tk_token|escape:'html':'UTF-8'}" />
      <input type="text" class="form-control" name="ts_word_search" value="{$ts_word_search|escape:'html':'UTF-8'}" placeholder="{l s='Find a word' d='Modules.Twizakeywords.Admin'}" />
      <button type="submit" class="btn btn-default">{l s='Search' d='Modules.Twizakeywords.Admin'}</button>
    </form>

    {if !$ts_words}
      <p class="tk-note">{l s='No word matches.' d='Modules.Twizakeywords.Admin'}</p>
    {else}
      <table class="table">
        <thead><tr>
          <th>{l s='Word' d='Modules.Twizakeywords.Admin'}</th>
          <th>{l s='Products' d='Modules.Twizakeywords.Admin'}</th>
          <th>{l s='Languages' d='Modules.Twizakeywords.Admin'}</th>
          <th>{l s='Inheritable' d='Modules.Twizakeywords.Admin'}</th>
          <th>{l s='Excluded on' d='Modules.Twizakeywords.Admin'}</th>
          <th></th>
        </tr></thead>
        <tbody>
          {foreach from=$ts_words item=w}
            <tr{if !$w.inheritable} class="tk-off"{/if}>
              <td><strong>{$w.word|escape:'html':'UTF-8'}</strong></td>
              <td>{$w.products|intval}</td>
              <td><code>{$w.languages_label|escape:'html':'UTF-8'}</code></td>
              <td>
                {if $w.inheritable}<span class="badge badge-success">{l s='yes' d='Modules.Twizakeywords.Admin'}</span>{else}<span class="badge badge-danger">{l s='no' d='Modules.Twizakeywords.Admin'}</span>{/if}
                {if !$w.decided}<small class="tk-note">{l s='(default)' d='Modules.Twizakeywords.Admin'}</small>{/if}
              </td>
              <td>{if $w.exclusions}{l s='%d products' sprintf=[$w.exclusions] d='Modules.Twizakeywords.Admin'}{else}<span class="tk-note">—</span>{/if}</td>
              <td class="text-right">
                {if $tk_can_edit}
                  <form method="post" action="{$tk_action|escape:'html':'UTF-8'}" class="tk-inline">
                    <input type="hidden" name="tk_do" value="set_inheritable" />
                    <input type="hidden" name="ts_word" value="{$w.normalised|escape:'html':'UTF-8'}" />
                    <input type="hidden" name="ts_inheritable" value="{if $w.inheritable}0{else}1{/if}" />
                    <button type="submit" name="submitTwizaKeywords" class="btn btn-xs {if $w.inheritable}btn-warning{else}btn-success{/if}">
                      {if $w.inheritable}{l s='Stop inheriting' d='Modules.Twizakeywords.Admin'}{else}{l s='Allow again' d='Modules.Twizakeywords.Admin'}{/if}
                    </button>
                  </form>
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {/if}
  </div>

  {* ── 5 · R8 ── *}
  <div class="panel">
    <div class="panel-heading"><i class="icon-ban-circle"></i> {l s='Words refused on one product' d='Modules.Twizakeywords.Admin'} <span class="badge">{$ts_exclusions|@count|intval}</span></div>
    <p class="tk-intro">{l s='Use this when a word is right for a source and wrong for one product of it. Stopping the word everywhere would cost every other product that needs it.' d='Modules.Twizakeywords.Admin'}</p>
    {if $tk_can_add}
      <form method="post" action="{$tk_action|escape:'html':'UTF-8'}" class="form-inline">
        <input type="hidden" name="tk_do" value="add_exclusion" />
        <input type="number" class="form-control" name="ts_id_product" min="1" value="{if $tk_product}{$tk_product|intval}{/if}" placeholder="{l s='Product id' d='Modules.Twizakeywords.Admin'}" required />
        <input type="text" class="form-control" name="ts_word" placeholder="{l s='Word' d='Modules.Twizakeywords.Admin'}" required />
        <input type="text" class="form-control" name="ts_reason" placeholder="{l s='Why (recorded)' d='Modules.Twizakeywords.Admin'}" />
        <button type="submit" name="submitTwizaKeywords" class="btn btn-default">{l s='Refuse this word here' d='Modules.Twizakeywords.Admin'}</button>
      </form>
    {/if}
    {if !$ts_exclusions}
      <p class="tk-note">{l s='No product refuses a word today.' d='Modules.Twizakeywords.Admin'}</p>
    {else}
      <table class="table">
        <thead><tr>
          <th>{l s='Product' d='Modules.Twizakeywords.Admin'}</th>
          <th>{l s='Word' d='Modules.Twizakeywords.Admin'}</th>
          <th>{l s='Why' d='Modules.Twizakeywords.Admin'}</th>
          <th>{l s='Recorded' d='Modules.Twizakeywords.Admin'}</th>
          <th></th>
        </tr></thead>
        <tbody>
          {foreach from=$ts_exclusions item=e}
            <tr>
              <td>{if $e.product_name}{$e.product_name|escape:'html':'UTF-8'} <small class="tk-note">#{$e.id_product|intval}</small>{else}{l s='deleted product' d='Modules.Twizakeywords.Admin'} #{$e.id_product|intval}{/if}</td>
              <td><code>{$e.word|escape:'html':'UTF-8'}</code></td>
              <td>{if $e.reason}{$e.reason|escape:'html':'UTF-8'}{else}<span class="tk-note">—</span>{/if}</td>
              <td><small>{$e.excluded_at|escape:'html':'UTF-8'}</small></td>
              <td class="text-right">
                {if $tk_can_delete}
                  <form method="post" action="{$tk_action|escape:'html':'UTF-8'}" class="tk-inline">
                    <input type="hidden" name="tk_do" value="remove_exclusion" />
                    <input type="hidden" name="ts_id_product" value="{$e.id_product|intval}" />
                    <input type="hidden" name="ts_word" value="{$e.word|escape:'html':'UTF-8'}" />
                    <button type="submit" name="submitTwizaKeywords" class="btn btn-xs btn-default">{l s='Allow again' d='Modules.Twizakeywords.Admin'}</button>
                  </form>
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {/if}
    {if $ts_revoked}<p class="tk-note">{l s='Exclusions lifted since, and kept as a record:' d='Modules.Twizakeywords.Admin'} {$ts_revoked|intval}</p>{/if}
  </div>
</div>
