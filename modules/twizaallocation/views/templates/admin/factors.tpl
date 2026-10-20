{*
 * TWIZA Allocation — « Facteurs de répartition » (ADR-344 step 3).
 *
 * TWIZA's own factors: what the system cannot know. A factor is named here,
 * given a value per partner, and used by any policy as factor:<code>.
 *}
{if $ts_view == 'list'}
<div class="panel ts-alloc" id="ts-factors">
  <div class="panel-heading">
    <i class="icon-tags"></i>
    {l s='Allocation factors' d='Modules.Twizaallocation.Admin'}
    <span class="panel-heading-action">
      <a class="btn btn-default" href="{$ts_add_url|escape:'html':'UTF-8'}">
        <i class="icon-plus"></i> {l s='New factor' d='Modules.Twizaallocation.Admin'}
      </a>
    </span>
  </div>

  <p class="help-block">
    {l s='A factor is what the system cannot know and TWIZA can: a priority, a special support for a season, a women’s cooperative… Give it a value for each partner, then use it in a policy.' d='Modules.Twizaallocation.Admin'}
  </p>
  <p class="help-block">
    {l s='Changing a value can change what an active policy decides. Every change is recorded: who, which partner, from what, to what, and when.' d='Modules.Twizaallocation.Admin'}
  </p>

  {if $ts_factors|@count == 0}
    <div class="alert alert-info">{l s='No factor yet. TWIZA names its own: create the first one.' d='Modules.Twizaallocation.Admin'}</div>
  {else}
  <table class="table">
    <caption>{l s='The factors' d='Modules.Twizaallocation.Admin'}</caption>
    <thead>
      <tr>
        <th scope="col">{l s='Name' d='Modules.Twizaallocation.Admin'}</th>
        <th scope="col">{l s='Name in a policy' d='Modules.Twizaallocation.Admin'}</th>
        <th scope="col">{l s='Type' d='Modules.Twizaallocation.Admin'}</th>
        <th scope="col">{l s='Default value' d='Modules.Twizaallocation.Admin'}</th>
        <th scope="col">{l s='Partners with a value' d='Modules.Twizaallocation.Admin'}</th>
        <th scope="col">{l s='State' d='Modules.Twizaallocation.Admin'}</th>
        <th scope="col"><span class="sr-only">{l s='Actions' d='Modules.Twizaallocation.Admin'}</span></th>
      </tr>
    </thead>
    <tbody>
      {foreach from=$ts_factors item=f}
      <tr>
        <th scope="row">{$f.name|escape:'html':'UTF-8'}</th>
        <td><code>factor:{$f.code|escape:'html':'UTF-8'}</code></td>
        <td>{if $f.value_type == 'boolean'}{l s='Yes / no' d='Modules.Twizaallocation.Admin'}{else}{l s='Number' d='Modules.Twizaallocation.Admin'}{/if}</td>
        <td>{if $f.default_value === null || $f.default_value === ''}—{elseif $f.value_type == 'boolean'}{if $f.default_value == '1'}{l s='Yes' d='Modules.Twizaallocation.Admin'}{else}{l s='No' d='Modules.Twizaallocation.Admin'}{/if}{else}{$f.default_value|escape:'html':'UTF-8'}{/if}</td>
        <td>{$f.values_count|intval}</td>
        <td>{if $f.active}<span class="badge badge-success">{l s='In use' d='Modules.Twizaallocation.Admin'}</span>{else}<span class="badge">{l s='Off' d='Modules.Twizaallocation.Admin'}</span>{/if}</td>
        <td><a class="btn btn-default btn-sm" href="{$f.edit_url|escape:'html':'UTF-8'}">{l s='Open' d='Modules.Twizaallocation.Admin'}</a></td>
      </tr>
      {/foreach}
    </tbody>
  </table>
  {/if}
</div>
{/if}

{if $ts_view == 'add' || $ts_view == 'factor'}
{if $ts_view == 'factor'}{assign var=F value=$ts_factor}{else}{assign var=F value=null}{/if}
<form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}{if $F}&amp;id_ts_allocation_factor={$F.id_ts_allocation_factor|intval}{else}&amp;add=1{/if}" class="panel ts-alloc" id="ts-factor-form">
  <div class="panel-heading">
    <i class="icon-tag"></i>
    {if $F}{l s='Factor' d='Modules.Twizaallocation.Admin'} — {if isset($F.names[$ts_current_lang]) && $F.names[$ts_current_lang] != ''}{$F.names[$ts_current_lang]|escape:'html':'UTF-8'}{else}{$F.names[$ts_default_lang]|default:$F.code|escape:'html':'UTF-8'}{/if}{else}{l s='New factor' d='Modules.Twizaallocation.Admin'}{/if}
  </div>
  <p><a href="{$ts_list_url|escape:'html':'UTF-8'}">← {l s='All factors' d='Modules.Twizaallocation.Admin'}</a></p>
  {if $F && $ts_factor_in_force}
    <div class="alert alert-warning" role="status">{if $ts_owner}{l s='A policy in force reads this factor: a change here changes its decisions on the next orders at once.' d='Modules.Twizaallocation.Admin'}{else}{l s='A policy in force reads this factor: only an owner — a SuperAdmin account — can change it or its values.' d='Modules.Twizaallocation.Admin'}{/if}</div>
  {/if}

  {foreach from=$ts_languages item=lang}
    <div class="form-group">
      <label for="ts-name-{$lang.id}">{l s='Name' d='Modules.Twizaallocation.Admin'} ({$lang.iso|upper|escape:'html':'UTF-8'}){if $lang.id == $ts_default_lang} *{/if}</label>
      <input type="text" class="form-control" id="ts-name-{$lang.id}" name="name_{$lang.id}" maxlength="128" dir="{if $lang.rtl}rtl{else}ltr{/if}"
             value="{if isset($ts_posted["name_`$lang.id`"])}{$ts_posted["name_`$lang.id`"]|escape:'html':'UTF-8'}{elseif $F && isset($F.names[$lang.id])}{$F.names[$lang.id]|escape:'html':'UTF-8'}{/if}"{if $lang.id == $ts_default_lang} required{/if}>
    </div>
    <div class="form-group">
      <label for="ts-desc-{$lang.id}">{l s='What it means' d='Modules.Twizaallocation.Admin'} ({$lang.iso|upper|escape:'html':'UTF-8'})</label>
      <textarea class="form-control" id="ts-desc-{$lang.id}" name="description_{$lang.id}" rows="2" maxlength="2000" dir="{if $lang.rtl}rtl{else}ltr{/if}">{if isset($ts_posted["description_`$lang.id`"])}{$ts_posted["description_`$lang.id`"]|escape:'html':'UTF-8'}{elseif $F && isset($F.descriptions[$lang.id])}{$F.descriptions[$lang.id]|escape:'html':'UTF-8'}{/if}</textarea>
    </div>
  {/foreach}

  <div class="form-group">
    <label for="ts-code">{l s='Name in a policy' d='Modules.Twizaallocation.Admin'}{if !$F} *{/if}</label>
    {if $F}
      <p class="form-control-static" id="ts-code"><code>factor:{$F.code|escape:'html':'UTF-8'}</code></p>
      <p class="help-block">{l s='It never changes: a policy names the factor by it.' d='Modules.Twizaallocation.Admin'}</p>
    {else}
      <input type="text" class="form-control" id="ts-code" name="code" required pattern="[a-z][a-z0-9_]{literal}{1,62}{/literal}" maxlength="63" dir="ltr"
             value="{$ts_posted.code|default:''|escape:'html':'UTF-8'}" aria-describedby="ts-code-help">
      <p class="help-block" id="ts-code-help">{l s='Lower-case letters, digits and underscores, starting with a letter — for example women_cooperative. It never changes afterwards.' d='Modules.Twizaallocation.Admin'}</p>
    {/if}
  </div>

  <div class="form-group">
    <label for="ts-type">{l s='Type' d='Modules.Twizaallocation.Admin'}</label>
    {if $F}
      <p class="form-control-static" id="ts-type">{if $F.value_type == 'boolean'}{l s='Yes / no' d='Modules.Twizaallocation.Admin'}{else}{l s='Number' d='Modules.Twizaallocation.Admin'}{/if}</p>
    {else}
      <select class="form-control" id="ts-type" name="value_type">
        <option value="number"{if ($ts_posted.value_type|default:'number') == 'number'} selected{/if}>{l s='Number' d='Modules.Twizaallocation.Admin'}</option>
        <option value="boolean"{if ($ts_posted.value_type|default:'') == 'boolean'} selected{/if}>{l s='Yes / no' d='Modules.Twizaallocation.Admin'}</option>
      </select>
    {/if}
  </div>

  {if !$F || $F.value_type == 'number'}
  <div class="row">
    <div class="form-group col-sm-4">
      <label for="ts-min">{l s='Minimum (optional)' d='Modules.Twizaallocation.Admin'}</label>
      <input type="text" inputmode="decimal" class="form-control" id="ts-min" name="min_value" dir="ltr"
             value="{if isset($ts_posted.min_value)}{$ts_posted.min_value|escape:'html':'UTF-8'}{elseif $F && $F.min_value !== null}{($F.min_value+0)|escape:'html':'UTF-8'}{/if}">
    </div>
    <div class="form-group col-sm-4">
      <label for="ts-max">{l s='Maximum (optional)' d='Modules.Twizaallocation.Admin'}</label>
      <input type="text" inputmode="decimal" class="form-control" id="ts-max" name="max_value" dir="ltr"
             value="{if isset($ts_posted.max_value)}{$ts_posted.max_value|escape:'html':'UTF-8'}{elseif $F && $F.max_value !== null}{($F.max_value+0)|escape:'html':'UTF-8'}{/if}">
    </div>
  </div>
  {/if}

  <div class="form-group">
    <label for="ts-default">{l s='Default value' d='Modules.Twizaallocation.Admin'}</label>
    <input type="text" class="form-control" id="ts-default" name="default_value" dir="ltr" aria-describedby="ts-default-help"
           value="{if isset($ts_posted.default_value)}{$ts_posted.default_value|escape:'html':'UTF-8'}{elseif $F && $F.default_value !== null}{$F.default_value|escape:'html':'UTF-8'}{/if}">
    <p class="help-block" id="ts-default-help">{l s='Used for every partner without a value of its own. For yes / no, write 1 for yes and 0 for no. Left empty, a partner without a value has none, and the policy’s rule for unknown values applies.' d='Modules.Twizaallocation.Admin'}</p>
  </div>

  {if $F}
  <div class="checkbox">
    <label><input type="checkbox" name="active" value="1"{if $F.active} checked{/if}> {l s='In use: policies can read it' d='Modules.Twizaallocation.Admin'}</label>
  </div>
  {/if}

  <div class="panel-footer">
    <button type="submit" name="submitTsFactor" value="1" class="btn btn-primary">
      {if $F}{l s='Save the factor' d='Modules.Twizaallocation.Admin'}{else}{l s='Create the factor' d='Modules.Twizaallocation.Admin'}{/if}
    </button>
  </div>
</form>
{/if}

{if $ts_view == 'factor'}
<form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_allocation_factor={$ts_factor.id_ts_allocation_factor|intval}" class="panel ts-alloc" id="ts-factor-values">
  <div class="panel-heading">
    <i class="icon-group"></i>
    {l s='Value for each partner' d='Modules.Twizaallocation.Admin'}
  </div>

  {if !$ts_partners_answered}
    <div class="alert alert-warning">{l s='The partner list could not be read: the TWIZA Solidarity module did not answer.' d='Modules.Twizaallocation.Admin'}</div>
  {else}
  <p class="help-block">
    {if $ts_factor.value_type == 'boolean'}
      {l s='Choose yes or no. Leave « — » for a partner that takes the default value.' d='Modules.Twizaallocation.Admin'}
    {else}
      {l s='Write a number. Leave a field empty for a partner that takes the default value.' d='Modules.Twizaallocation.Admin'}
    {/if}
    {l s='Demonstration partners are not listed: they are never chosen.' d='Modules.Twizaallocation.Admin'}
  </p>

  <div class="form-group">
    <label for="ts-partner-filter">{l s='Find a partner' d='Modules.Twizaallocation.Admin'}</label>
    <input type="search" class="form-control" id="ts-partner-filter" autocomplete="off" aria-controls="ts-partner-table">
  </div>

  <table class="table" id="ts-partner-table">
    <caption>{l s='Partners: %count%' d='Modules.Twizaallocation.Admin' sprintf=['%count%' => $ts_partners|@count]}</caption>
    <thead>
      <tr>
        <th scope="col">{l s='Partner' d='Modules.Twizaallocation.Admin'}</th>
        <th scope="col">{l s='Code' d='Modules.Twizaallocation.Admin'}</th>
        <th scope="col">{l s='Value' d='Modules.Twizaallocation.Admin'}</th>
      </tr>
    </thead>
    <tbody>
      {foreach from=$ts_partners item=p}
      <tr data-ts-find="{($p.name|cat:' '|cat:$p.code)|lower|escape:'html':'UTF-8'}">
        <th scope="row"><label for="ts-v-{$p.id}">{$p.name|escape:'html':'UTF-8'}</label>{if !$p.active} <span class="badge">{l s='Inactive' d='Modules.Twizaallocation.Admin'}</span>{/if}</th>
        <td><code>{$p.code|escape:'html':'UTF-8'}</code></td>
        <td>
          {if $ts_factor.value_type == 'boolean'}
            <select class="form-control" id="ts-v-{$p.id}" name="value[{$p.id}]">
              <option value=""{if $p.value === null} selected{/if}>—</option>
              <option value="1"{if $p.value === '1'} selected{/if}>{l s='Yes' d='Modules.Twizaallocation.Admin'}</option>
              <option value="0"{if $p.value === '0'} selected{/if}>{l s='No' d='Modules.Twizaallocation.Admin'}</option>
            </select>
          {else}
            <input type="text" inputmode="decimal" class="form-control" id="ts-v-{$p.id}" name="value[{$p.id}]" dir="ltr"
                   value="{if $p.value !== null}{$p.value|escape:'html':'UTF-8'}{/if}">
          {/if}
        </td>
      </tr>
      {/foreach}
    </tbody>
  </table>

  <div class="panel-footer">
    <button type="submit" name="submitTsFactorValues" value="1" class="btn btn-primary">{l s='Save the values' d='Modules.Twizaallocation.Admin'}</button>
  </div>
  {/if}
</form>

<div class="panel ts-alloc" id="ts-factor-log">
  <div class="panel-heading"><i class="icon-time"></i> {l s='Latest changes' d='Modules.Twizaallocation.Admin'}</div>
  {if $ts_log|@count == 0}
    <p>{l s='No value has been changed yet.' d='Modules.Twizaallocation.Admin'}</p>
  {else}
  <table class="table">
    <caption class="sr-only">{l s='Latest changes' d='Modules.Twizaallocation.Admin'}</caption>
    <thead>
      <tr>
        <th scope="col">{l s='When' d='Modules.Twizaallocation.Admin'}</th>
        <th scope="col">{l s='Partner' d='Modules.Twizaallocation.Admin'}</th>
        <th scope="col">{l s='Before' d='Modules.Twizaallocation.Admin'}</th>
        <th scope="col">{l s='After' d='Modules.Twizaallocation.Admin'}</th>
        <th scope="col">{l s='By' d='Modules.Twizaallocation.Admin'}</th>
      </tr>
    </thead>
    <tbody>
      {foreach from=$ts_log item=row}
      <tr>
        <td><small>{$row.date|escape:'html':'UTF-8'}</small></td>
        <td>{$row.partner|escape:'html':'UTF-8'}</td>
        <td>{if $row.old === null}—{else}{$row.old|escape:'html':'UTF-8'}{/if}</td>
        <td>{if $row.new === null}—{else}{$row.new|escape:'html':'UTF-8'}{/if}</td>
        <td>{$row.employee|escape:'html':'UTF-8'}</td>
      </tr>
      {/foreach}
    </tbody>
  </table>
  {/if}
</div>

<script>
  (function () {
    var box = document.getElementById('ts-partner-filter');
    if (!box) { return; }
    box.addEventListener('input', function () {
      var q = box.value.toLowerCase().trim();
      var rows = document.querySelectorAll('#ts-partner-table tbody tr');
      for (var i = 0; i < rows.length; i++) {
        rows[i].hidden = q !== '' && rows[i].getAttribute('data-ts-find').indexOf(q) === -1;
      }
    });
  })();
</script>
{/if}
