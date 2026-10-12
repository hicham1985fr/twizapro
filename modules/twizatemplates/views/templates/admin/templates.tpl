{**
 * TWIZA Templates — « Catalogue ▸ Modèles de produits ». The list and the form.
 * Every element of a template is optional: a part left empty is a part the
 * template does not touch. Every write is a POST to the tab's own URL, which
 * carries its token.
 *}
{if !$tt_complete}
  <div class="alert alert-warning">{l s='A module that offers badges or collections did not answer. Those parts are missing below until it does; saving now would not remove what the template already holds in them.' d='Modules.Twizatemplates.Admin'}</div>
{/if}

{if $tt_view == 'list'}
  <div class="panel tt-panel">
    <div class="panel-heading">
      <i class="icon-copy"></i> {l s='Product templates' d='Modules.Twizatemplates.Admin'}
      <span class="badge">{$tt_rows|count}</span>
    </div>
    <p class="tt-lead">{l s='A template sets, once, what many products share: categories, collections, features such as the Type, descriptive badges, base texts and settings. A product made from it only needs what is its own — names, price, photos.' d='Modules.Twizatemplates.Admin'}</p>

    {if $tt_can_add}
      <div class="tt-actions">
        {if $tt_can_create}<a class="btn btn-primary" href="{$tt_url|escape:'html':'UTF-8'}&amp;tp_new=1"><i class="icon-plus-sign"></i> {l s='New product from a template' d='Modules.Twizatemplates.Admin'}</a>{/if}
        <a class="btn btn-default" href="{$tt_url|escape:'html':'UTF-8'}&amp;tt_new=1"><i class="icon-plus"></i> {l s='New template' d='Modules.Twizatemplates.Admin'}</a>
        <form class="tt-from" method="get" action="{$tt_url|escape:'html':'UTF-8'}">
          {foreach from=$smarty.get key=k item=v}{if $k == 'controller' || $k == 'token'}<input type="hidden" name="{$k|escape:'html':'UTF-8'}" value="{$v|escape:'html':'UTF-8'}">{/if}{/foreach}
          <label for="tt-from-ref">{l s='Create from a product' d='Modules.Twizatemplates.Admin'}</label>
          <input type="text" id="tt-from-ref" name="tt_from" class="form-control" placeholder="{l s='Product ID or reference' d='Modules.Twizatemplates.Admin'}" required>
          <button type="submit" class="btn btn-default">{l s='Fill the form' d='Modules.Twizatemplates.Admin'}</button>
        </form>
      </div>
    {/if}

    {if $tt_rows}
      <table class="table tt-table">
        <thead>
          <tr>
            <th>{l s='Template' d='Modules.Twizatemplates.Admin'}</th>
            <th>{l s='What it sets' d='Modules.Twizatemplates.Admin'}</th>
            <th class="text-center">{l s='Products made from it' d='Modules.Twizatemplates.Admin'}</th>
            <th class="text-center">{l s='Active' d='Modules.Twizatemplates.Admin'}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          {foreach from=$tt_rows item=row}
            <tr>
              <td><strong>{$row.name|default:'—'|escape:'html':'UTF-8'}</strong></td>
              <td class="tt-summary">{$row.summary|escape:'html':'UTF-8'}</td>
              <td class="text-center">{$row.products|intval}</td>
              <td class="text-center">
                {if $tt_can_edit}
                  <form method="post" action="{$tt_url|escape:'html':'UTF-8'}" class="tt-inline">
                    <input type="hidden" name="id_template" value="{$row.id_ts_product_template|intval}">
                    <input type="hidden" name="active" value="{if $row.active}0{else}1{/if}">
                    <button type="submit" name="submitTwizaTemplateToggle" class="btn btn-link tt-state {if $row.active}is-on{/if}">
                      {if $row.active}{l s='Yes' d='Modules.Twizatemplates.Admin'}{else}{l s='No' d='Modules.Twizatemplates.Admin'}{/if}
                    </button>
                  </form>
                {else}
                  {if $row.active}{l s='Yes' d='Modules.Twizatemplates.Admin'}{else}{l s='No' d='Modules.Twizatemplates.Admin'}{/if}
                {/if}
              </td>
              <td class="text-right tt-row-actions">
                {if $tt_can_bulk}
                  <a class="btn btn-default" href="{$tt_url|escape:'html':'UTF-8'}&amp;tt_bulk={$row.id_ts_product_template|intval}"><i class="icon-share"></i> {l s='Apply to products' d='Modules.Twizatemplates.Admin'}</a>
                  {if $row.products > 0}<a class="btn btn-default" href="{$tt_url|escape:'html':'UTF-8'}&amp;tt_bulk={$row.id_ts_product_template|intval}&amp;tb_mine=1"><i class="icon-refresh"></i> {l s='Re-apply (%n%)' sprintf=['%n%' => $row.products] d='Modules.Twizatemplates.Admin'}</a>{/if}
                {/if}
                <a class="btn btn-default" href="{$tt_url|escape:'html':'UTF-8'}&amp;tt_edit={$row.id_ts_product_template|intval}"><i class="icon-pencil"></i> {l s='Edit' d='Modules.Twizatemplates.Admin'}</a>
                {if $tt_can_delete}
                  <form method="post" action="{$tt_url|escape:'html':'UTF-8'}" class="tt-inline"
                        onsubmit="return confirm('{l s='Delete this template? Products made from it keep everything it gave them.' d='Modules.Twizatemplates.Admin' js=1}');">
                    <input type="hidden" name="id_template" value="{$row.id_ts_product_template|intval}">
                    <button type="submit" name="submitTwizaTemplateDelete" class="btn btn-default"><i class="icon-trash"></i> {l s='Delete' d='Modules.Twizatemplates.Admin'}</button>
                  </form>
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {else}
      <p class="tt-empty">{l s='No template yet. Start from scratch, or from a product that already looks the way its siblings should.' d='Modules.Twizatemplates.Admin'}</p>
    {/if}
  </div>

  {if $tt_runs}
    <div class="panel tt-panel">
      <div class="panel-heading"><i class="icon-tasks"></i> {l s='Latest applications to products' d='Modules.Twizatemplates.Admin'}</div>
      <table class="table tt-table">
        <thead><tr><th>{l s='Template' d='Modules.Twizatemplates.Admin'}</th><th>{l s='Date' d='Modules.Twizatemplates.Admin'}</th><th class="text-center">{l s='Products' d='Modules.Twizatemplates.Admin'}</th><th>{l s='State' d='Modules.Twizatemplates.Admin'}</th><th></th></tr></thead>
        <tbody>
          {foreach from=$tt_runs item=run}
            <tr>
              <td>{$run.template|escape:'html':'UTF-8'}</td>
              <td>{$run.created_at|escape:'html':'UTF-8'}</td>
              <td class="text-center">{$run.total|intval}</td>
              <td>{$run.status_label|escape:'html':'UTF-8'}</td>
              <td class="text-right"><a class="btn btn-default" href="{$tt_url|escape:'html':'UTF-8'}&amp;tt_run={$run.id_ts_product_template_run|intval}">{l s='Open' d='Modules.Twizatemplates.Admin'}</a></td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    </div>
  {/if}
{elseif $tt_view == 'form'}
  {assign var=tS value=$tt_spec}
  <form method="post" action="{$tt_url|escape:'html':'UTF-8'}" class="tt-form">
    <input type="hidden" name="id_template" value="{$tS.id|default:0|intval}">

    <div class="panel tt-panel">
      <div class="panel-heading"><i class="icon-copy"></i>
        {if $tS.id|default:0}{l s='Edit the template' d='Modules.Twizatemplates.Admin'}{else}{l s='New template' d='Modules.Twizatemplates.Admin'}{/if}
        {if $tt_from} <small class="tt-from-note">— {l s='filled from « %s »' sprintf=[$tt_from] d='Modules.Twizatemplates.Admin'}</small>{/if}
      </div>
      <p class="tt-lead">{l s='Every part below is optional. A part left empty is a part the template does not touch on a product.' d='Modules.Twizatemplates.Admin'}</p>

      <div class="tt-grid">
        {foreach from=$tt_langs item=lang}
          <div class="form-group">
            <label for="tt-name-{$lang.id_lang|intval}">{l s='Name' d='Modules.Twizatemplates.Admin'} ({$lang.iso_code|upper|escape:'html':'UTF-8'})</label>
            <input type="text" id="tt-name-{$lang.id_lang|intval}" name="tt[name][{$lang.id_lang|intval}]" class="form-control" maxlength="128" required
                   value="{$tS.names[$lang.id_lang]|default:''|escape:'html':'UTF-8'}"{if $lang.iso_code == 'ar'} dir="rtl"{/if}>
          </div>
        {/foreach}
      </div>
      <div class="checkbox">
        <label><input type="checkbox" name="tt[active]" value="1"{if $tS.active} checked{/if}> {l s='Active — offered when a product is created' d='Modules.Twizatemplates.Admin'}</label>
      </div>
    </div>

    <fieldset class="panel tt-panel">
      <legend class="panel-heading">{l s='Categories' d='Modules.Twizatemplates.Admin'}</legend>
      <div class="form-group">
        <label for="tt-default">{l s='Default category' d='Modules.Twizatemplates.Admin'}</label>
        <select id="tt-default" name="tt[default_category]" class="form-control">
          <option value="0">{l s='— not set —' d='Modules.Twizatemplates.Admin'}</option>
          {foreach from=$tt_categories item=c}
            <option value="{$c.id|intval}"{if $tS.default_category == $c.id} selected{/if}>{$c.path|escape:'html':'UTF-8'}{if !$c.active} ({l s='off' d='Modules.Twizatemplates.Admin'}){/if}</option>
          {/foreach}
        </select>
        <p class="help-block">{l s='The default category is added to the categories below by itself.' d='Modules.Twizatemplates.Admin'}</p>
      </div>
      <label for="tt-cat-filter">{l s='Other categories' d='Modules.Twizatemplates.Admin'}</label>
      <input type="search" id="tt-cat-filter" class="form-control tt-filter" data-tt-filter="tt-cats" placeholder="{l s='Filter categories…' d='Modules.Twizatemplates.Admin'}">
      <ul class="tt-checks" id="tt-cats">
        {foreach from=$tt_categories item=c}
          <li style="--tt-depth:{$c.depth|intval}">
            <label><input type="checkbox" name="tt[categories][]" value="{$c.id|intval}"{if in_array($c.id, $tS.categories)} checked{/if}>
              <span>{$c.path|escape:'html':'UTF-8'}</span>{if !$c.active} <em>({l s='off' d='Modules.Twizatemplates.Admin'})</em>{/if}</label>
          </li>
        {/foreach}
      </ul>
    </fieldset>

    {foreach from=$tt_elements key=key item=el}
      <fieldset class="panel tt-panel">
        <legend class="panel-heading">{$el.label|escape:'html':'UTF-8'}</legend>
        {if $el.hint}<p class="help-block">{$el.hint|escape:'html':'UTF-8'}</p>{/if}
        {if $el.options}
          <ul class="tt-checks tt-checks--cols">
            {foreach from=$el.options key=oid item=oname}
              <li><label><input type="checkbox" name="tt[elements][{$key|escape:'html':'UTF-8'}][]" value="{$oid|intval}"{if isset($tS.elements[$key]) && in_array($oid, $tS.elements[$key])} checked{/if}> <span>{$oname|escape:'html':'UTF-8'}</span></label></li>
            {/foreach}
          </ul>
        {else}
          <p class="tt-empty">{l s='Nothing to choose here yet.' d='Modules.Twizatemplates.Admin'}</p>
        {/if}
      </fieldset>
    {/foreach}

    <fieldset class="panel tt-panel">
      <legend class="panel-heading">{l s='Features' d='Modules.Twizatemplates.Admin'}</legend>
      <p class="help-block">{l s='One value per feature. The Type also brings its search words with it.' d='Modules.Twizatemplates.Admin'}</p>
      <div class="tt-grid tt-grid--3">
        {foreach from=$tt_features key=fid item=f}
          {if $f.values}
            <div class="form-group">
              <label for="tt-f-{$fid|intval}">{$f.name|escape:'html':'UTF-8'}</label>
              <select id="tt-f-{$fid|intval}" name="tt[features][{$fid|intval}]" class="form-control">
                <option value="0">{l s='— not set —' d='Modules.Twizatemplates.Admin'}</option>
                {foreach from=$f.values key=vid item=vname}
                  <option value="{$vid|intval}"{if isset($tS.features[$fid]) && $tS.features[$fid] == $vid} selected{/if}>{$vname|escape:'html':'UTF-8'}</option>
                {/foreach}
              </select>
            </div>
          {/if}
        {/foreach}
      </div>
    </fieldset>

    <fieldset class="panel tt-panel">
      <legend class="panel-heading">{l s='Base texts' d='Modules.Twizatemplates.Admin'}</legend>
      <p class="help-block">{l s='Plain text; an empty line starts a new paragraph. Left empty, the product\'s own text is not touched. The person creating the product completes it.' d='Modules.Twizatemplates.Admin'}</p>
      <div class="tt-grid">
        {foreach from=$tt_langs item=lang}
          <div>
            <div class="form-group">
              <label for="tt-short-{$lang.id_lang|intval}">{l s='Summary' d='Modules.Twizatemplates.Admin'} ({$lang.iso_code|upper|escape:'html':'UTF-8'})</label>
              <textarea id="tt-short-{$lang.id_lang|intval}" name="tt[description_short][{$lang.id_lang|intval}]" class="form-control" rows="3"{if $lang.iso_code == 'ar'} dir="rtl"{/if}>{$tS.description_short[$lang.id_lang]|default:''|escape:'html':'UTF-8'}</textarea>
            </div>
            <div class="form-group">
              <label for="tt-long-{$lang.id_lang|intval}">{l s='Description' d='Modules.Twizatemplates.Admin'} ({$lang.iso_code|upper|escape:'html':'UTF-8'})</label>
              <textarea id="tt-long-{$lang.id_lang|intval}" name="tt[description][{$lang.id_lang|intval}]" class="form-control" rows="6"{if $lang.iso_code == 'ar'} dir="rtl"{/if}>{$tS.description[$lang.id_lang]|default:''|escape:'html':'UTF-8'}</textarea>
            </div>
          </div>
        {/foreach}
      </div>
    </fieldset>

    <fieldset class="panel tt-panel">
      <legend class="panel-heading">{l s='Settings' d='Modules.Twizatemplates.Admin'}</legend>
      <div class="tt-grid tt-grid--4">
        <div class="form-group">
          <label for="tt-tax">{l s='Tax rule' d='Modules.Twizatemplates.Admin'}</label>
          <select id="tt-tax" name="tt[tax]" class="form-control">
            <option value="">{l s='— not set —' d='Modules.Twizatemplates.Admin'}</option>
            {foreach from=$tt_taxes key=tid item=tname}<option value="{$tid|intval}"{if $tS.tax !== null && $tS.tax == $tid} selected{/if}>{$tname|escape:'html':'UTF-8'}</option>{/foreach}
          </select>
        </div>
        <div class="form-group">
          <label for="tt-vis">{l s='Visibility' d='Modules.Twizatemplates.Admin'}</label>
          <select id="tt-vis" name="tt[visibility]" class="form-control">
            <option value="">{l s='— not set —' d='Modules.Twizatemplates.Admin'}</option>
            {foreach from=$tt_visibilities key=k item=v}<option value="{$k|escape:'html':'UTF-8'}"{if $tS.visibility === $k} selected{/if}>{$v|escape:'html':'UTF-8'}</option>{/foreach}
          </select>
        </div>
        <div class="form-group">
          <label for="tt-cond">{l s='Condition' d='Modules.Twizatemplates.Admin'}</label>
          <select id="tt-cond" name="tt[condition]" class="form-control">
            <option value="">{l s='— not set —' d='Modules.Twizatemplates.Admin'}</option>
            {foreach from=$tt_conditions key=k item=v}<option value="{$k|escape:'html':'UTF-8'}"{if $tS.condition === $k} selected{/if}>{$v|escape:'html':'UTF-8'}</option>{/foreach}
          </select>
        </div>
        <div class="form-group">
          <label for="tt-weight">{l s='Weight (kg)' d='Modules.Twizatemplates.Admin'}</label>
          <input type="text" inputmode="decimal" id="tt-weight" name="tt[weight]" class="form-control" value="{if $tS.weight !== null}{$tS.weight|floatval}{/if}" placeholder="{l s='not set' d='Modules.Twizatemplates.Admin'}">
        </div>
      </div>
    </fieldset>

    <div class="panel tt-panel tt-foot">
      <a class="btn btn-default" href="{$tt_url|escape:'html':'UTF-8'}">{l s='Back to the list' d='Modules.Twizatemplates.Admin'}</a>
      {if $tt_can_save}
        <button type="submit" name="submitTwizaTemplate" class="btn btn-primary pull-right"><i class="process-icon-save"></i> {l s='Save the template' d='Modules.Twizatemplates.Admin'}</button>
      {/if}
    </div>
  </form>
  <script>
    document.addEventListener('input', function (e) {
      if (!e.target.matches || !e.target.matches('[data-tt-filter]')) return;
      var q = e.target.value.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').trim();
      document.querySelectorAll('#' + e.target.getAttribute('data-tt-filter') + ' > li').forEach(function (li) {
        var t = li.textContent.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
        li.hidden = q !== '' && t.indexOf(q) === -1 && !li.querySelector('input:checked');
      });
    });
  </script>
{elseif $tt_view == 'create'}
  {* Step 2 — a new product from a template: only what is the product's own. *}
  <form method="get" action="{$tt_url|escape:'html':'UTF-8'}" class="panel tt-panel tt-pick">
    {foreach from=$smarty.get key=k item=v}{if $k == 'controller' || $k == 'token'}<input type="hidden" name="{$k|escape:'html':'UTF-8'}" value="{$v|escape:'html':'UTF-8'}">{/if}{/foreach}
    <input type="hidden" name="tp_new" value="1">
    <div class="panel-heading"><i class="icon-copy"></i> {l s='New product from a template' d='Modules.Twizatemplates.Admin'}</div>
    {if $tp_templates}
      <div class="tt-pick__row">
        <label for="tp-template">{l s='Template' d='Modules.Twizatemplates.Admin'}</label>
        <select id="tp-template" name="tp_template" class="form-control" onchange="this.form.submit()">
          <option value="0">{l s='— choose —' d='Modules.Twizatemplates.Admin'}</option>
          {foreach from=$tp_templates item=t}
            <option value="{$t.id_ts_product_template|intval}"{if $tp_chosen == $t.id_ts_product_template} selected{/if}>{$t.name|escape:'html':'UTF-8'}</option>
          {/foreach}
        </select>
        <noscript><button type="submit" class="btn btn-default">{l s='Choose' d='Modules.Twizatemplates.Admin'}</button></noscript>
      </div>
      {if $tp_summary}<p class="tt-lead">{l s='This template sets: %s.' sprintf=[$tp_summary] d='Modules.Twizatemplates.Admin'}</p>{/if}
    {else}
      <p class="tt-empty">{l s='No active template yet. Create one first.' d='Modules.Twizatemplates.Admin'}</p>
    {/if}
  </form>

  {if $tp_chosen}
    <form method="post" action="{$tt_url|escape:'html':'UTF-8'}&amp;tp_new=1" enctype="multipart/form-data" class="tt-form">
      <input type="hidden" name="tp[template]" value="{$tp_chosen|intval}">

      <div class="panel tt-panel">
        <div class="panel-heading">{l s='The product\'s own' d='Modules.Twizatemplates.Admin'}</div>
        <p class="tt-lead">{l s='Everything else comes from the template. The product is created switched off unless you tick « Publish now ».' d='Modules.Twizatemplates.Admin'}</p>
        <div class="tt-grid">
          {foreach from=$tt_langs item=lang}
            <div class="form-group">
              <label for="tp-name-{$lang.id_lang|intval}">{l s='Product name' d='Modules.Twizatemplates.Admin'} ({$lang.iso_code|upper|escape:'html':'UTF-8'})</label>
              <input type="text" id="tp-name-{$lang.id_lang|intval}" name="tp[name][{$lang.id_lang|intval}]" class="form-control" maxlength="128" required
                     value="{$tp_input.names[$lang.id_lang]|default:''|escape:'html':'UTF-8'}"{if $lang.iso_code == 'ar'} dir="rtl"{/if}>
            </div>
          {/foreach}
        </div>
        <div class="tt-grid tt-grid--3">
          <div class="form-group">
            <label for="tp-price">{l s='Selling price, tax included (Dh)' d='Modules.Twizatemplates.Admin'}</label>
            <input type="text" inputmode="decimal" id="tp-price" name="tp[price]" class="form-control" required value="{if $tp_input.price !== null && $tp_input.price >= 0}{$tp_input.price|floatval}{/if}">
          </div>
          <div class="form-group">
            <label for="tp-qty">{l s='Quantity in stock' d='Modules.Twizatemplates.Admin'}</label>
            <input type="number" min="0" step="1" id="tp-qty" name="tp[quantity]" class="form-control" value="{if $tp_input.quantity > 0}{$tp_input.quantity|intval}{/if}" placeholder="0">
          </div>
          <div class="form-group">
            <label for="tp-ref">{l s='Reference' d='Modules.Twizatemplates.Admin'}</label>
            <input type="text" id="tp-ref" name="tp[reference]" class="form-control" maxlength="64" value="{$tp_input.reference|default:''|escape:'html':'UTF-8'}">
          </div>
        </div>
        <div class="form-group">
          <label for="tp-images">{l s='Photos' d='Modules.Twizatemplates.Admin'}</label>
          <input type="file" id="tp-images" name="tp_images[]" multiple accept="image/jpeg,image/png,image/webp,image/gif" class="form-control">
          <p class="help-block">{l s='Up to 10 photos, %n% MB each at most. The first one is the cover. Photos must be chosen again if the form comes back with an error.' sprintf=['%n%' => $tp_max_mb] d='Modules.Twizatemplates.Admin'}</p>
        </div>
        <div class="checkbox">
          <label><input type="checkbox" name="tp[active]" value="1"{if $tp_input.active} checked{/if}> {l s='Publish now' d='Modules.Twizatemplates.Admin'}</label>
        </div>
      </div>

      <div class="panel tt-panel">
        <div class="panel-heading">{l s='Texts' d='Modules.Twizatemplates.Admin'}</div>
        <p class="help-block">{l s='What you write here comes after the template\'s base text. Plain text; an empty line starts a new paragraph.' d='Modules.Twizatemplates.Admin'}</p>
        <div class="tt-grid">
          {foreach from=$tt_langs item=lang}
            <div>
              {if $tp_base && $tp_base.short[$lang.id_lang]|default:''}
                <p class="tt-base"><span>{l s='Template summary' d='Modules.Twizatemplates.Admin'} ({$lang.iso_code|upper|escape:'html':'UTF-8'})</span>{$tp_base.short[$lang.id_lang]|escape:'html':'UTF-8'|nl2br nofilter}</p>
              {/if}
              <div class="form-group">
                <label for="tp-short-{$lang.id_lang|intval}">{l s='Summary' d='Modules.Twizatemplates.Admin'} ({$lang.iso_code|upper|escape:'html':'UTF-8'})</label>
                <textarea id="tp-short-{$lang.id_lang|intval}" name="tp[description_short][{$lang.id_lang|intval}]" class="form-control" rows="3"{if $lang.iso_code == 'ar'} dir="rtl"{/if}>{$tp_input.description_short[$lang.id_lang]|default:''|escape:'html':'UTF-8'}</textarea>
              </div>
              {if $tp_base && $tp_base.long[$lang.id_lang]|default:''}
                <p class="tt-base"><span>{l s='Template description' d='Modules.Twizatemplates.Admin'} ({$lang.iso_code|upper|escape:'html':'UTF-8'})</span>{$tp_base.long[$lang.id_lang]|escape:'html':'UTF-8'|nl2br nofilter}</p>
              {/if}
              <div class="form-group">
                <label for="tp-long-{$lang.id_lang|intval}">{l s='Description' d='Modules.Twizatemplates.Admin'} ({$lang.iso_code|upper|escape:'html':'UTF-8'})</label>
                <textarea id="tp-long-{$lang.id_lang|intval}" name="tp[description][{$lang.id_lang|intval}]" class="form-control" rows="6"{if $lang.iso_code == 'ar'} dir="rtl"{/if}>{$tp_input.description[$lang.id_lang]|default:''|escape:'html':'UTF-8'}</textarea>
              </div>
            </div>
          {/foreach}
        </div>
      </div>

      <div class="panel tt-panel tt-foot">
        <a class="btn btn-default" href="{$tt_url|escape:'html':'UTF-8'}">{l s='Back to the list' d='Modules.Twizatemplates.Admin'}</a>
        <button type="submit" name="submitTwizaProductCreate" class="btn btn-primary pull-right"><i class="process-icon-save"></i> {l s='Create the product' d='Modules.Twizatemplates.Admin'}</button>
      </div>
    </form>
  {/if}
{elseif $tt_view == 'created'}
  <div class="panel tt-panel">
    <div class="panel-heading"><i class="icon-check"></i> {l s='Product created' d='Modules.Twizatemplates.Admin'}</div>
    <p class="tt-lead"><strong>{$tp_name|escape:'html':'UTF-8'}</strong> (#{$tp_id|intval}) — {l s='made from the template « %s ».' sprintf=[$tp_template_name] d='Modules.Twizatemplates.Admin'}
      {if $tp_active}{l s='It is published.' d='Modules.Twizatemplates.Admin'}{else}{l s='It is switched off: customers do not see it until you publish it.' d='Modules.Twizatemplates.Admin'}{/if}</p>
    {if $tp_done}<p>{l s='Set from the template and the form: %s.' sprintf=[$tp_done] d='Modules.Twizatemplates.Admin'}</p>{/if}
    {if $tp_warnings}
      <div class="alert alert-warning"><ul class="tt-warn">{foreach from=$tp_warnings item=w}<li>{$w|escape:'html':'UTF-8'}</li>{/foreach}</ul></div>
    {/if}
    <div class="tt-actions">
      <a class="btn btn-primary" href="{$tp_edit_url|escape:'html':'UTF-8'}"><i class="icon-pencil"></i> {l s='Open the product' d='Modules.Twizatemplates.Admin'}</a>
      <a class="btn btn-default" href="{$tt_url|escape:'html':'UTF-8'}&amp;tp_new=1&amp;tp_template={$tp_template_id|intval}"><i class="icon-plus"></i> {l s='Another product from this template' d='Modules.Twizatemplates.Admin'}</a>
      <a class="btn btn-default" href="{$tt_url|escape:'html':'UTF-8'}">{l s='Back to the list' d='Modules.Twizatemplates.Admin'}</a>
    </div>
  </div>
{elseif $tt_view == 'bulk'}
  {* Step 4 — choose the products; each says what would change. Nothing is written here. *}
  <form method="get" action="{$tt_url|escape:'html':'UTF-8'}" class="panel tt-panel">
    {foreach from=$smarty.get key=k item=v}{if $k == 'controller' || $k == 'token'}<input type="hidden" name="{$k|escape:'html':'UTF-8'}" value="{$v|escape:'html':'UTF-8'}">{/if}{/foreach}
    <input type="hidden" name="tt_bulk" value="{$tb_spec.id|intval}">
    <div class="panel-heading"><i class="icon-copy"></i> {l s='Apply « %s » to products' sprintf=[$tb_name] d='Modules.Twizatemplates.Admin'}</div>
    <p class="tt-lead">{l s='This template sets: %s.' sprintf=[$tb_summary] d='Modules.Twizatemplates.Admin'} {l s='It adds and sets; it never removes a category and never touches names, prices, photos or stock. Every product\'s state is kept first, so the whole application can be taken back.' d='Modules.Twizatemplates.Admin'}</p>
    <div class="tt-grid tt-grid--4">
      <div class="form-group">
        <label for="tb-cat">{l s='In the category' d='Modules.Twizatemplates.Admin'}</label>
        <select id="tb-cat" name="tb_category" class="form-control">
          <option value="0">{l s='— any —' d='Modules.Twizatemplates.Admin'}</option>
          {foreach from=$tb_categories item=c}<option value="{$c.id|intval}"{if $tb_filter.category == $c.id} selected{/if}>{$c.path|escape:'html':'UTF-8'}</option>{/foreach}
        </select>
      </div>
      <div class="form-group">
        <label for="tb-val">{l s='With the value' d='Modules.Twizatemplates.Admin'}</label>
        <select id="tb-val" name="tb_value" class="form-control">
          <option value="0">{l s='— any —' d='Modules.Twizatemplates.Admin'}</option>
          {foreach from=$tb_features key=fname item=vals}
            <optgroup label="{$fname|escape:'html':'UTF-8'}">
              {foreach from=$vals key=vid item=vname}<option value="{$vid|intval}"{if $tb_filter.value == $vid} selected{/if}>{$vname|escape:'html':'UTF-8'}</option>{/foreach}
            </optgroup>
          {/foreach}
        </select>
      </div>
      <div class="form-group">
        <label for="tb-q">{l s='Name, reference or ID' d='Modules.Twizatemplates.Admin'}</label>
        <input type="search" id="tb-q" name="tb_q" class="form-control" value="{$tb_filter.q|escape:'html':'UTF-8'}">
      </div>
      <div class="form-group">
        <label>&nbsp;</label>
        <div class="checkbox"><label><input type="checkbox" name="tb_mine" value="1"{if $tb_filter.template} checked{/if}> {l s='Only products made from this template (re-apply)' d='Modules.Twizatemplates.Admin'}</label></div>
      </div>
    </div>
    <button type="submit" class="btn btn-default"><i class="icon-search"></i> {l s='Show the products' d='Modules.Twizatemplates.Admin'}</button>
    <a class="btn btn-link" href="{$tt_url|escape:'html':'UTF-8'}">{l s='Back to the list' d='Modules.Twizatemplates.Admin'}</a>
  </form>

  {if $tb_narrowed}
    <form method="post" action="{$tt_url|escape:'html':'UTF-8'}" class="panel tt-panel">
      <input type="hidden" name="id_template" value="{$tb_spec.id|intval}">
      {if $tb_filter.template}<input type="hidden" name="tb_mine" value="1">{/if}
      <div class="panel-heading">{l s='Preview' d='Modules.Twizatemplates.Admin'} <span class="badge">{$tb_rows|count}</span></div>
      {if $tb_total > $tb_limit}<div class="alert alert-info">{l s='%total% products match; the first %limit% are shown. Narrow the search to reach the others.' sprintf=['%total%' => $tb_total, '%limit%' => $tb_limit] d='Modules.Twizatemplates.Admin'}</div>{/if}
      {if $tb_rows}
        <p class="tt-lead">{l s='%n% of them would change. The others already carry everything the template sets.' sprintf=['%n%' => $tb_changing] d='Modules.Twizatemplates.Admin'}</p>
        <table class="table tt-table">
          <thead><tr>
            <th class="text-center"><input type="checkbox" checked onclick="document.querySelectorAll('.tb-pick:not(:disabled)').forEach(function(c){ c.checked = this.checked; }, this)" aria-label="{l s='All' d='Modules.Twizatemplates.Admin'}"></th>
            <th>{l s='Product' d='Modules.Twizatemplates.Admin'}</th>
            <th>{l s='What would change' d='Modules.Twizatemplates.Admin'}</th>
          </tr></thead>
          <tbody>
            {foreach from=$tb_rows item=row}
              <tr{if $row.empty} class="tt-muted"{/if}>
                <td class="text-center"><input type="checkbox" class="tb-pick" name="tb_products[]" value="{$row.id_product|intval}" aria-label="{$row.name|escape:'html':'UTF-8'}"{if $row.empty} disabled{else} checked{/if}></td>
                <td><strong>{$row.name|escape:'html':'UTF-8'}</strong><br><small>#{$row.id_product|intval}{if $row.reference} · {$row.reference|escape:'html':'UTF-8'}{/if}{if !$row.active} · {l s='off' d='Modules.Twizatemplates.Admin'}{/if}</small></td>
                <td>{if $row.empty}{l s='nothing to change' d='Modules.Twizatemplates.Admin'}{else}<ul class="tt-changes">{foreach from=$row.changes item=ch}<li>{$ch|escape:'html':'UTF-8'}</li>{/foreach}</ul>{/if}</td>
              </tr>
            {/foreach}
          </tbody>
        </table>
        {if $tb_changing}
          <div class="tt-foot">
            <button type="submit" name="submitTwizaBulkStart" class="btn btn-primary pull-right"
                    onclick="return confirm('{l s='Apply the template to the ticked products? Their state is kept first, so it can be taken back.' d='Modules.Twizatemplates.Admin' js=1}');">
              <i class="process-icon-save"></i> {l s='Apply to the ticked products' d='Modules.Twizatemplates.Admin'}
            </button>
          </div>
        {/if}
      {else}
        <p class="tt-empty">{l s='No product matches.' d='Modules.Twizatemplates.Admin'}</p>
      {/if}
    </form>
  {else}
    <p class="tt-empty">{l s='Choose a category, a value, a name — or the products made from this template — to see them.' d='Modules.Twizatemplates.Admin'}</p>
  {/if}
{elseif $tt_view == 'run'}
  <div class="panel tt-panel">
    <div class="panel-heading"><i class="icon-tasks"></i> {l s='« %s » applied to products' sprintf=[$tr_name] d='Modules.Twizatemplates.Admin'} — {$tr_states[$tr_run.status]|default:$tr_run.status|escape:'html':'UTF-8'}</div>
    <p class="tt-lead">
      {l s='%done% of %total% products handled.' sprintf=['%done%' => $tr_done, '%total%' => $tr_run.total] d='Modules.Twizatemplates.Admin'}
      {if $tr_busy}{l s='Keep this page open: it continues by itself, a few products at a time.' d='Modules.Twizatemplates.Admin'}{/if}
    </p>
    <progress class="tt-progress" max="{$tr_run.total|intval}" value="{$tr_done|intval}"></progress>
    {if $tr_busy}
      <form method="post" action="{$tt_url|escape:'html':'UTF-8'}" id="tt-run-next">
        <input type="hidden" name="id_run" value="{$tr_run.id_ts_product_template_run|intval}">
        <input type="hidden" name="submitTwizaRunStep" value="1">
        <noscript><button type="submit" class="btn btn-primary">{l s='Continue' d='Modules.Twizatemplates.Admin'}</button></noscript>
      </form>
      <script>setTimeout(function () { document.getElementById('tt-run-next').submit(); }, 400);</script>
    {/if}
    <table class="table tt-table">
      <thead><tr><th>{l s='Product' d='Modules.Twizatemplates.Admin'}</th><th>{l s='State' d='Modules.Twizatemplates.Admin'}</th><th></th></tr></thead>
      <tbody>
        {foreach from=$tr_items item=it}
          <tr>
            <td><a href="{$it.edit|escape:'html':'UTF-8'}">{$it.name|escape:'html':'UTF-8'}</a> <small>#{$it.id_product|intval}</small></td>
            <td>{$tr_states[$it.state]|default:$it.state|escape:'html':'UTF-8'}</td>
            <td><small>{$it.message|default:''|escape:'html':'UTF-8'}</small></td>
          </tr>
        {/foreach}
      </tbody>
    </table>
    <div class="tt-actions">
      <a class="btn btn-default" href="{$tt_url|escape:'html':'UTF-8'}">{l s='Back to the list' d='Modules.Twizatemplates.Admin'}</a>
      {if $tr_run.status == 'done' && $tr_run.counts.applied|default:0 > 0}
        <form method="post" action="{$tt_url|escape:'html':'UTF-8'}" class="tt-inline"
              onsubmit="return confirm('{l s='Take this application back? Every product it changed returns to its state before.' d='Modules.Twizatemplates.Admin' js=1}');">
          <input type="hidden" name="id_run" value="{$tr_run.id_ts_product_template_run|intval}">
          <button type="submit" name="submitTwizaRunUndo" class="btn btn-default"><i class="icon-undo"></i> {l s='Undo this application' d='Modules.Twizatemplates.Admin'}</button>
        </form>
      {/if}
    </div>
  </div>
{/if}
