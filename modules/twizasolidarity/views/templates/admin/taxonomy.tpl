{*
 * TWIZA Solidarity — the vocabulary the search inherits (CPS §16-2 and R8).
 *
 * No business logic here. The four flags and how each is answered arrive as
 * `$ts_flags` from `TaxonomyWordPolicy::flags()`: a template that hardcoded
 * four checkboxes would be a second description of the same distinction, and
 * the copies drift.
 *
 * THE SCREEN IS HONEST ABOUT WHAT IT CANNOT DO. A decision recorded here is
 * applied by the inheritance pass, not by the click — so every confirmation
 * says so, and nothing implies the catalogue was reindexed.
 *}

<div class="ts-admin ts-taxonomy">

  <div class="panel">
    <div class="panel-heading">
      <i class="icon-tags"></i> {l s='Keywords and inheritance' d='Modules.Twizasolidarity.Admin'}
      <span class="badge">{$ts_words|@count|intval}</span>
    </div>

    <p class="ts-intro">
      {l s='These are the words the search reads. A customer never sees one: no template on this shop renders a product tag, so a word here changes what can be FOUND and nothing about what is shown.' d='Modules.Twizasolidarity.Admin'}
    </p>
    <p class="ts-note">
      {l s='A decision made here is applied by the inheritance pass, not by this screen. Nothing you do on this page rewrites a tag or reindexes a product.' d='Modules.Twizasolidarity.Admin'}
    </p>

    {* The four flags of §16-2, and why only one of them is a control. Rendered
       from the policy so the screen and the engine cannot disagree. *}
    <table class="table ts-flags">
      <thead>
        <tr>
          <th>{l s='Flag' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Answered by' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Why' d='Modules.Twizasolidarity.Admin'}</th>
        </tr>
      </thead>
      <tbody>
        {foreach from=$ts_flags key=flag item=meta}
          <tr>
            <td><code>{$flag|escape:'html':'UTF-8'}</code></td>
            <td>
              {if $meta.editable}
                <span class="badge badge-success">{l s='you, on this screen' d='Modules.Twizasolidarity.Admin'}</span>
              {elseif $meta.source == 'measured'}
                <span class="badge">{l s='measured from the catalogue' d='Modules.Twizasolidarity.Admin'}</span>
              {else}
                <span class="badge badge-warning">{l s='structural — nothing to control' d='Modules.Twizasolidarity.Admin'}</span>
              {/if}
            </td>
            <td class="ts-why">{$meta.why|escape:'html':'UTF-8'}</td>
          </tr>
        {/foreach}
      </tbody>
    </table>

    <p class="ts-note">
      {l s='Words refused right now:' d='Modules.Twizasolidarity.Admin'}
      <strong>{$ts_decided_count|intval}</strong>
      — {l s='a word with no decision is inheritable. A decision is never deleted, so a word allowed again keeps its record and is not counted here.' d='Modules.Twizasolidarity.Admin'}
    </p>
  </div>

  {* ── the words ── *}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-search"></i> {l s='Words the catalogue carries' d='Modules.Twizasolidarity.Admin'}
    </div>

    <form method="get" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline ts-search">
      <input type="hidden" name="controller" value="AdminTsTaxonomy" />
      <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}" />
      <input type="text" class="form-control" name="ts_word_search"
             value="{$ts_word_search|escape:'html':'UTF-8'}"
             placeholder="{l s='Find a word' d='Modules.Twizasolidarity.Admin'}" />
      <button type="submit" class="btn btn-default">{l s='Search' d='Modules.Twizasolidarity.Admin'}</button>
    </form>

    {if !$ts_words}
      <p class="ts-note">{l s='No word matches.' d='Modules.Twizasolidarity.Admin'}</p>
    {else}
      <table class="table">
        <thead>
          <tr>
            <th>{l s='Word' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Products' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Searchable' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Languages' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Inheritable' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Excluded on' d='Modules.Twizasolidarity.Admin'}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          {foreach from=$ts_words item=w}
            <tr{if !$w.inheritable} class="ts-row-off"{/if}>
              <td><strong>{$w.word|escape:'html':'UTF-8'}</strong></td>
              <td>{$w.products|intval}</td>
              <td>
                {if $w.searchable}
                  <span class="badge badge-success">{l s='yes' d='Modules.Twizasolidarity.Admin'}</span>
                {else}
                  <span class="badge">{l s='no' d='Modules.Twizasolidarity.Admin'}</span>
                {/if}
              </td>
              <td><code>{$w.languages_label|escape:'html':'UTF-8'}</code></td>
              <td>
                {if $w.inheritable}
                  <span class="badge badge-success">{l s='yes' d='Modules.Twizasolidarity.Admin'}</span>
                {else}
                  <span class="badge badge-danger">{l s='no' d='Modules.Twizasolidarity.Admin'}</span>
                {/if}
                {if !$w.decided}
                  <small class="ts-muted">{l s='(default)' d='Modules.Twizasolidarity.Admin'}</small>
                {/if}
              </td>
              <td>
                {if $w.exclusions}
                  {$w.exclusions|intval} {l s='product(s)' d='Modules.Twizasolidarity.Admin'}
                {else}
                  <span class="ts-muted">—</span>
                {/if}
              </td>
              <td class="text-right">
                {if $ts_can_decide}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline">
                    <input type="hidden" name="ts_action" value="set_inheritable" />
                    <input type="hidden" name="ts_word" value="{$w.normalised|escape:'html':'UTF-8'}" />
                    {* The STATE ASKED FOR, not a toggle: two employees on this
                       screen would otherwise flip each other's decision. *}
                    <input type="hidden" name="ts_inheritable" value="{if $w.inheritable}0{else}1{/if}" />
                    <button type="submit" name="submitTsTaxonomyAction"
                            class="btn btn-xs {if $w.inheritable}btn-warning{else}btn-success{/if}">
                      {if $w.inheritable}
                        {l s='Stop inheriting' d='Modules.Twizasolidarity.Admin'}
                      {else}
                        {l s='Allow again' d='Modules.Twizasolidarity.Admin'}
                      {/if}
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

  {* ── R8 — an exclusion at product level ── *}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-ban-circle"></i> {l s='Words refused on one product' d='Modules.Twizasolidarity.Admin'}
      <span class="badge">{$ts_exclusions|@count|intval}</span>
    </div>

    <p class="ts-intro">
      {l s='Use this when a word is right for a category and wrong for one product in it. Stopping the word everywhere would cost every other product that needs it.' d='Modules.Twizasolidarity.Admin'}
    </p>

    {if $ts_can_exclude}
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline ts-exclude-form">
        <input type="hidden" name="ts_action" value="add_exclusion" />
        <input type="number" class="form-control" name="ts_id_product" min="1"
               placeholder="{l s='Product id' d='Modules.Twizasolidarity.Admin'}" required />
        <input type="text" class="form-control" name="ts_word"
               placeholder="{l s='Word' d='Modules.Twizasolidarity.Admin'}" required />
        <input type="text" class="form-control ts-reason" name="ts_reason"
               placeholder="{l s='Why (recorded)' d='Modules.Twizasolidarity.Admin'}" />
        <button type="submit" name="submitTsTaxonomyAction" class="btn btn-default">
          {l s='Refuse this word here' d='Modules.Twizasolidarity.Admin'}
        </button>
      </form>
    {/if}

    {if !$ts_exclusions}
      <p class="ts-note">{l s='No product refuses a word today.' d='Modules.Twizasolidarity.Admin'}</p>
    {else}
      <table class="table">
        <thead>
          <tr>
            <th>{l s='Product' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Word' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Why' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Recorded' d='Modules.Twizasolidarity.Admin'}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          {foreach from=$ts_exclusions item=e}
            <tr>
              <td>
                {* The NAME, not just the id: « product 1137 » is a row nobody
                   can check. *}
                {if $e.product_name}
                  {$e.product_name|escape:'html':'UTF-8'}
                  <small class="ts-muted">#{$e.id_product|intval}</small>
                {else}
                  <span class="ts-note-warn">{l s='deleted product' d='Modules.Twizasolidarity.Admin'} #{$e.id_product|intval}</span>
                {/if}
              </td>
              <td><code>{$e.word|escape:'html':'UTF-8'}</code></td>
              <td>{if $e.reason}{$e.reason|escape:'html':'UTF-8'}{else}<span class="ts-muted">—</span>{/if}</td>
              <td><small>{$e.excluded_at|escape:'html':'UTF-8'}</small></td>
              <td class="text-right">
                {if $ts_can_clear}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline">
                    <input type="hidden" name="ts_action" value="remove_exclusion" />
                    <input type="hidden" name="ts_id_product" value="{$e.id_product|intval}" />
                    <input type="hidden" name="ts_word" value="{$e.word|escape:'html':'UTF-8'}" />
                    <button type="submit" name="submitTsTaxonomyAction" class="btn btn-xs btn-default">
                      {l s='Allow again' d='Modules.Twizasolidarity.Admin'}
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
</div>
