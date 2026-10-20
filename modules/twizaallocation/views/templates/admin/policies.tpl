{*
 * TWIZA Allocation — « Politiques de répartition », the policy editor (ADR-344 step 4).
 *
 * A policy is edited as a draft. Published versions are read-only; publishing
 * and activating are the owner's (step 6) and are not on this screen.
 *}

{if $ts_view == 'list'}
<div class="panel ts-alloc" id="ts-policies">
  <div class="panel-heading">
    <i class="icon-random"></i>
    {l s='Allocation policies' d='Modules.Twizaallocation.Admin'}
    <span class="panel-heading-action">
      <a class="btn btn-default" href="{$ts_add_url|escape:'html':'UTF-8'}"><i class="icon-plus"></i> {l s='New policy' d='Modules.Twizaallocation.Admin'}</a>
    </span>
  </div>
  <p class="help-block">{l s='A policy is a list of steps that decides which partner receives an order. Compose it here as a draft; a draft decides nothing. A version applies to orders only once the owner publishes and activates it.' d='Modules.Twizaallocation.Admin'}</p>
  <table class="table">
    <caption>{l s='The policies' d='Modules.Twizaallocation.Admin'}</caption>
    <thead>
      <tr>
        <th scope="col">{l s='Name' d='Modules.Twizaallocation.Admin'}</th>
        <th scope="col">{l s='Code' d='Modules.Twizaallocation.Admin'}</th>
        <th scope="col">{l s='Active version' d='Modules.Twizaallocation.Admin'}</th>
        <th scope="col">{l s='Draft' d='Modules.Twizaallocation.Admin'}</th>
        <th scope="col">{l s='Where it applies' d='Modules.Twizaallocation.Admin'}</th>
        <th scope="col"><span class="sr-only">{l s='Actions' d='Modules.Twizaallocation.Admin'}</span></th>
      </tr>
    </thead>
    <tbody>
      {foreach from=$ts_policies item=p}
      <tr>
        <th scope="row">{$p.name|escape:'html':'UTF-8'}{if $p.is_default} <span class="badge badge-success">{l s='Default' d='Modules.Twizaallocation.Admin'}</span>{/if}</th>
        <td><code>{$p.code|escape:'html':'UTF-8'}</code></td>
        <td>{if $p.active}v{$p.active.version_number|intval}{else}—{/if}</td>
        <td>{if $p.draft}v{$p.draft.version_number|intval}{else}—{/if}</td>
        <td>{if $p.scopes|@count == 0}—{else}{foreach from=$p.scopes item=sc name=sc}{if $sc.scope_type == 'all'}{l s='All orders' d='Modules.Twizaallocation.Admin'}{elseif $sc.scope_type == 'category'}{l s='Category' d='Modules.Twizaallocation.Admin'} #{$sc.id_target|intval}{else}{l s='Product' d='Modules.Twizaallocation.Admin'} #{$sc.id_target|intval}{/if}{if !$smarty.foreach.sc.last}, {/if}{/foreach}{/if}</td>
        <td><a class="btn btn-default btn-sm" href="{$p.url|escape:'html':'UTF-8'}">{l s='Open' d='Modules.Twizaallocation.Admin'}</a></td>
      </tr>
      {/foreach}
    </tbody>
  </table>
</div>
{/if}

{if $ts_view == 'add'}
<form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;add=1" class="panel ts-alloc" id="ts-policy-new">
  <div class="panel-heading"><i class="icon-plus"></i> {l s='New policy' d='Modules.Twizaallocation.Admin'}</div>
  <p><a href="{$ts_list_url|escape:'html':'UTF-8'}">← {l s='All policies' d='Modules.Twizaallocation.Admin'}</a></p>
  {foreach from=$ts_languages item=lang}
    <div class="form-group">
      <label for="ts-pname-{$lang.id}">{l s='Name' d='Modules.Twizaallocation.Admin'} ({$lang.iso|upper|escape:'html':'UTF-8'}){if $lang.id == $ts_default_lang} *{/if}</label>
      <input type="text" class="form-control" id="ts-pname-{$lang.id}" name="name_{$lang.id}" maxlength="128" dir="{if $lang.rtl}rtl{else}ltr{/if}"{if $lang.id == $ts_default_lang} required{/if}>
    </div>
    <div class="form-group">
      <label for="ts-pdesc-{$lang.id}">{l s='What it is for' d='Modules.Twizaallocation.Admin'} ({$lang.iso|upper|escape:'html':'UTF-8'})</label>
      <textarea class="form-control" id="ts-pdesc-{$lang.id}" name="description_{$lang.id}" rows="2" maxlength="2000" dir="{if $lang.rtl}rtl{else}ltr{/if}"></textarea>
    </div>
  {/foreach}
  <div class="form-group">
    <label for="ts-pcode">{l s='Code' d='Modules.Twizaallocation.Admin'} *</label>
    <input type="text" class="form-control" id="ts-pcode" name="code" required maxlength="63" dir="ltr" pattern="[a-z][a-z0-9\-]{literal}{1,62}{/literal}" aria-describedby="ts-pcode-help">
    <p class="help-block" id="ts-pcode-help">{l s='Lower-case letters, digits and dashes, starting with a letter — for example ramadan-2027.' d='Modules.Twizaallocation.Admin'}</p>
  </div>
  <div class="form-group">
    <label for="ts-pfrom">{l s='Start from' d='Modules.Twizaallocation.Admin'}</label>
    <select class="form-control" id="ts-pfrom" name="from_version">
      <option value="0">{l s='A simple start: eligibility, fairness, the tie breaks' d='Modules.Twizaallocation.Admin'}</option>
      {foreach from=$ts_published item=pv}<option value="{$pv.id|intval}">{l s='A copy of' d='Modules.Twizaallocation.Admin'} {$pv.label|escape:'html':'UTF-8'}</option>{/foreach}
    </select>
  </div>
  <div class="panel-footer"><button type="submit" name="submitTsPolicyCreate" value="1" class="btn btn-primary">{l s='Create the policy' d='Modules.Twizaallocation.Admin'}</button></div>
</form>
{/if}

{if $ts_view == 'policy'}
{assign var=P value=$ts_policy}
<div class="panel ts-alloc" id="ts-policy">
  <div class="panel-heading">
    <i class="icon-random"></i>
    {if isset($P.names[$ts_current_lang]) && $P.names[$ts_current_lang] != ''}{$P.names[$ts_current_lang]|escape:'html':'UTF-8'}{else}{$P.names[$ts_default_lang]|default:$P.code|escape:'html':'UTF-8'}{/if}
    {if $P.is_default} <span class="badge badge-success">{l s='Default' d='Modules.Twizaallocation.Admin'}</span>{/if}
  </div>
  <p><a href="{$ts_list_url|escape:'html':'UTF-8'}">← {l s='All policies' d='Modules.Twizaallocation.Admin'}</a> · <code>{$P.code|escape:'html':'UTF-8'}</code></p>

  <details>
    <summary>{l s='Names and purpose' d='Modules.Twizaallocation.Admin'}</summary>
    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_allocation_policy={$P.id_ts_allocation_policy|intval}">
      {foreach from=$ts_languages item=lang}
        <div class="form-group">
          <label for="ts-tname-{$lang.id}">{l s='Name' d='Modules.Twizaallocation.Admin'} ({$lang.iso|upper|escape:'html':'UTF-8'})</label>
          <input type="text" class="form-control" id="ts-tname-{$lang.id}" name="name_{$lang.id}" maxlength="128" dir="{if $lang.rtl}rtl{else}ltr{/if}" value="{if isset($P.names[$lang.id])}{$P.names[$lang.id]|escape:'html':'UTF-8'}{/if}">
        </div>
        <div class="form-group">
          <label for="ts-tdesc-{$lang.id}">{l s='What it is for' d='Modules.Twizaallocation.Admin'} ({$lang.iso|upper|escape:'html':'UTF-8'})</label>
          <textarea class="form-control" id="ts-tdesc-{$lang.id}" name="description_{$lang.id}" rows="2" maxlength="2000" dir="{if $lang.rtl}rtl{else}ltr{/if}">{if isset($P.descriptions[$lang.id])}{$P.descriptions[$lang.id]|escape:'html':'UTF-8'}{/if}</textarea>
        </div>
      {/foreach}
      <button type="submit" name="submitTsPolicyTexts" value="1" class="btn btn-default">{l s='Save the names' d='Modules.Twizaallocation.Admin'}</button>
    </form>
  </details>
</div>

<div class="panel ts-alloc" id="ts-versions">
  <div class="panel-heading"><i class="icon-time"></i> {l s='Versions' d='Modules.Twizaallocation.Admin'}</div>
  <p class="help-block">{l s='A published version never changes: a change is a new version. Every decision carries the identity of the version that made it.' d='Modules.Twizaallocation.Admin'}</p>
  <table class="table">
    <caption class="sr-only">{l s='Versions' d='Modules.Twizaallocation.Admin'}</caption>
    <thead><tr>
      <th scope="col">{l s='Version' d='Modules.Twizaallocation.Admin'}</th>
      <th scope="col">{l s='State' d='Modules.Twizaallocation.Admin'}</th>
      <th scope="col">{l s='Identity' d='Modules.Twizaallocation.Admin'}</th>
      <th scope="col">{l s='Published' d='Modules.Twizaallocation.Admin'}</th>
      <th scope="col"><span class="sr-only">{l s='Actions' d='Modules.Twizaallocation.Admin'}</span></th>
    </tr></thead>
    <tbody>
      {foreach from=$ts_versions item=v}
      <tr>
        <th scope="row">v{$v.version_number|intval}</th>
        <td>
          {if $v.status == 'draft'}<span class="badge badge-warning">{l s='Draft' d='Modules.Twizaallocation.Admin'}</span>
          {elseif $v.status == 'published'}<span class="badge">{l s='Published' d='Modules.Twizaallocation.Admin'}</span>
          {else}<span class="badge">{l s='Retired' d='Modules.Twizaallocation.Admin'}</span>{/if}
          {if $ts_active && $ts_active.id_ts_allocation_policy_version == $v.id_ts_allocation_policy_version} <span class="badge badge-success">{l s='Active' d='Modules.Twizaallocation.Admin'}</span>{/if}
        </td>
        <td>{if $v.identity}<code title="{$v.identity|escape:'html':'UTF-8'}">{$v.identity|truncate:12:'':true|escape:'html':'UTF-8'}</code>{else}—{/if}</td>
        <td><small>{$v.published_at|default:'—'|escape:'html':'UTF-8'}</small></td>
        <td>
          {if $v.status == 'published' && !$ts_draft}
          <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_allocation_policy={$P.id_ts_allocation_policy|intval}" class="ts-inline-form">
            <input type="hidden" name="id_version" value="{$v.id_ts_allocation_policy_version|intval}">
            <button type="submit" name="submitTsPolicyNewDraft" value="1" class="btn btn-default btn-sm">{l s='New draft from this version' d='Modules.Twizaallocation.Admin'}</button>
          </form>
          {/if}
          {if $ts_owner && $v.status == 'published' && (!$ts_active || $ts_active.id_ts_allocation_policy_version != $v.id_ts_allocation_policy_version)}
          <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_allocation_policy={$P.id_ts_allocation_policy|intval}" class="ts-activate-form">
            <input type="hidden" name="id_version" value="{$v.id_ts_allocation_policy_version|intval}">
            <label for="ts-areason-{$v.id_ts_allocation_policy_version|intval}">{if $ts_active}{l s='Why put this version back in force?' d='Modules.Twizaallocation.Admin'}{else}{l s='Why put this version in force?' d='Modules.Twizaallocation.Admin'}{/if}</label>
            <input type="text" class="form-control input-sm" id="ts-areason-{$v.id_ts_allocation_policy_version|intval}" name="reason" maxlength="2000" required>
            <button type="submit" name="submitTsPolicyActivate" value="1" class="btn btn-primary btn-sm">{if $ts_active}{l s='Activate this version instead' d='Modules.Twizaallocation.Admin'}{else}{l s='Activate this version' d='Modules.Twizaallocation.Admin'}{/if}</button>
          </form>
          {/if}
        </td>
      </tr>
      {/foreach}
    </tbody>
  </table>

  {if $ts_owner && $ts_active && !$P.is_default}
  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_allocation_policy={$P.id_ts_allocation_policy|intval}" class="ts-activate-form">
    <label for="ts-dreason">{l s='Why take this policy out of force?' d='Modules.Twizaallocation.Admin'}</label>
    <input type="text" class="form-control input-sm" id="ts-dreason" name="reason" maxlength="2000" required>
    <button type="submit" name="submitTsPolicyDeactivate" value="1" class="btn btn-default btn-sm">{l s='Take it out of force' d='Modules.Twizaallocation.Admin'}</button>
    <p class="help-block">{l s='The orders it covers go back to the default policy at once.' d='Modules.Twizaallocation.Admin'}</p>
  </form>
  {/if}
  {if !$ts_owner}<p class="help-block">{l s='Publishing, activating and going back to an earlier version are an owner’s acts — a SuperAdmin account.' d='Modules.Twizaallocation.Admin'}</p>{/if}

  {if $ts_history|@count > 0}
  <h2 class="ts-alloc-sub">{l s='When each version was in force' d='Modules.Twizaallocation.Admin'}</h2>
  <table class="table">
    <caption class="sr-only">{l s='When each version was in force' d='Modules.Twizaallocation.Admin'}</caption>
    <thead><tr>
      <th scope="col">{l s='Version' d='Modules.Twizaallocation.Admin'}</th>
      <th scope="col">{l s='In force from' d='Modules.Twizaallocation.Admin'}</th>
      <th scope="col">{l s='Until' d='Modules.Twizaallocation.Admin'}</th>
    </tr></thead>
    <tbody>
      {foreach from=$ts_history item=h}
      <tr>
        <th scope="row">v{$h.version|intval}</th>
        <td><small>{$h.from|escape:'html':'UTF-8'} — {$h.by|escape:'html':'UTF-8'}</small><br>{$h.reason|escape:'html':'UTF-8'}</td>
        <td>{if $h.to}<small>{$h.to|escape:'html':'UTF-8'} — {$h.to_by|escape:'html':'UTF-8'}</small><br>{if $h.replaced_by}{l s='Replaced by version %n%.' d='Modules.Twizaallocation.Admin' sprintf=['%n%' => $h.replaced_by]}{else}{$h.to_reason|escape:'html':'UTF-8'}{/if}{else}<span class="badge badge-success">{l s='In force' d='Modules.Twizaallocation.Admin'}</span>{/if}</td>
      </tr>
      {/foreach}
    </tbody>
  </table>
  {/if}

  {if $ts_active_steps|@count > 0}
  <h2 class="ts-alloc-sub">{l s='The active version, step by step' d='Modules.Twizaallocation.Admin'}</h2>
  <ol>
    {foreach from=$ts_active_steps item=st}
      <li>{if isset($ts_kinds[$st.kind])}{$ts_kinds[$st.kind]|escape:'html':'UTF-8'}{else}{$st.kind|escape:'html':'UTF-8'}{/if}{if isset($st.criterion)} — {foreach from=$ts_criteria item=c}{if $c.code == $st.criterion}{$c.name|escape:'html':'UTF-8'}{/if}{/foreach}{/if}</li>
    {/foreach}
  </ol>
  {/if}
</div>

<div class="panel ts-alloc" id="ts-scope">
  <div class="panel-heading"><i class="icon-map-marker"></i> {l s='Where it applies' d='Modules.Twizaallocation.Admin'}</div>
  {if $P.is_default}
    <p class="help-block">{l s='The default policy applies to every order that no other active policy covers.' d='Modules.Twizaallocation.Admin'}</p>
  {elseif !$ts_scope_editable}
    <p class="help-block">{l s='This policy is active: where it applies can be changed by an owner — a SuperAdmin account — only.' d='Modules.Twizaallocation.Admin'}</p>
  {elseif $ts_active}
    <div class="alert alert-warning" role="status">{l s='This policy is in force: a change to where it applies takes effect on the next orders at once.' d='Modules.Twizaallocation.Admin'}</div>
  {else}
    <p class="help-block">{l s='Where several active policies cover an order, the highest priority applies; the default policy covers the rest.' d='Modules.Twizaallocation.Admin'}</p>
  {/if}
  {if $ts_scopes|@count > 0}
  <table class="table">
    <caption class="sr-only">{l s='Where it applies' d='Modules.Twizaallocation.Admin'}</caption>
    <thead><tr>
      <th scope="col">{l s='Orders' d='Modules.Twizaallocation.Admin'}</th>
      <th scope="col">{l s='From' d='Modules.Twizaallocation.Admin'}</th>
      <th scope="col">{l s='To' d='Modules.Twizaallocation.Admin'}</th>
      <th scope="col">{l s='Priority' d='Modules.Twizaallocation.Admin'}</th>
      <th scope="col"><span class="sr-only">{l s='Actions' d='Modules.Twizaallocation.Admin'}</span></th>
    </tr></thead>
    <tbody>
      {foreach from=$ts_scopes item=sc}
      <tr>
        <th scope="row">{if $sc.scope_type == 'all'}{l s='All orders' d='Modules.Twizaallocation.Admin'}{elseif $sc.scope_type == 'category'}{l s='Category' d='Modules.Twizaallocation.Admin'} {foreach from=$ts_categories item=cat}{if $cat.id == $sc.id_target}{$cat.name|escape:'html':'UTF-8'}{/if}{/foreach} (#{$sc.id_target|intval}){else}{l s='Product' d='Modules.Twizaallocation.Admin'} #{$sc.id_target|intval}{/if}</th>
        <td><small>{$sc.date_from|default:'—'|escape:'html':'UTF-8'}</small></td>
        <td><small>{$sc.date_to|default:'—'|escape:'html':'UTF-8'}</small></td>
        <td>{$sc.priority|intval}</td>
        <td>{if $ts_scope_editable}
          <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_allocation_policy={$P.id_ts_allocation_policy|intval}" class="ts-inline-form">
            <input type="hidden" name="id_scope" value="{$sc.id_ts_allocation_policy_scope|intval}">
            <button type="submit" name="submitTsPolicyScopeRemove" value="1" class="btn btn-default btn-sm">{l s='Remove' d='Modules.Twizaallocation.Admin'}</button>
          </form>{/if}</td>
      </tr>
      {/foreach}
    </tbody>
  </table>
  {/if}
  {if $ts_scope_editable}
  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_allocation_policy={$P.id_ts_allocation_policy|intval}" class="row">
    <div class="form-group col-sm-3">
      <label for="ts-stype">{l s='Orders' d='Modules.Twizaallocation.Admin'}</label>
      <select class="form-control" id="ts-stype" name="scope_type">
        <option value="category">{l s='Of a category' d='Modules.Twizaallocation.Admin'}</option>
        <option value="product">{l s='Of a product' d='Modules.Twizaallocation.Admin'}</option>
        <option value="all">{l s='All orders' d='Modules.Twizaallocation.Admin'}</option>
      </select>
    </div>
    <div class="form-group col-sm-3">
      <label for="ts-scat">{l s='Category' d='Modules.Twizaallocation.Admin'}</label>
      <select class="form-control" id="ts-scat" name="id_category">
        {foreach from=$ts_categories item=cat}<option value="{$cat.id|intval}">{$cat.name|escape:'html':'UTF-8'}</option>{/foreach}
      </select>
    </div>
    <div class="form-group col-sm-2">
      <label for="ts-sprod">{l s='Product number' d='Modules.Twizaallocation.Admin'}</label>
      <input type="text" inputmode="numeric" class="form-control" id="ts-sprod" name="id_product" dir="ltr">
    </div>
    <div class="form-group col-sm-2">
      <label for="ts-sfrom">{l s='From' d='Modules.Twizaallocation.Admin'}</label>
      <input type="date" class="form-control" id="ts-sfrom" name="date_from">
    </div>
    <div class="form-group col-sm-2">
      <label for="ts-sto">{l s='To' d='Modules.Twizaallocation.Admin'}</label>
      <input type="date" class="form-control" id="ts-sto" name="date_to">
    </div>
    <div class="form-group col-sm-2">
      <label for="ts-sprio">{l s='Priority' d='Modules.Twizaallocation.Admin'}</label>
      <input type="number" class="form-control" id="ts-sprio" name="priority" value="10" dir="ltr">
    </div>
    <div class="col-sm-12"><button type="submit" name="submitTsPolicyScopeAdd" value="1" class="btn btn-default">{l s='Add' d='Modules.Twizaallocation.Admin'}</button></div>
  </form>
  {/if}
</div>

<div class="panel ts-alloc" id="ts-draft">
  <div class="panel-heading"><i class="icon-pencil"></i> {l s='Draft' d='Modules.Twizaallocation.Admin'}{if $ts_draft} — v{$ts_draft.version_number|intval}{/if}</div>
  {if !$ts_draft}
    <p>{l s='No draft. To change this policy, make a new draft from one of its versions.' d='Modules.Twizaallocation.Admin'}</p>
  {else}
    <p class="help-block">{l s='A draft decides nothing: it can be saved incomplete, tried and compared. Only the owner can publish and activate a version.' d='Modules.Twizaallocation.Admin'}</p>

    {if $ts_draft_errors|@count > 0}
      <div class="alert alert-warning" role="status">
        <p><strong>{l s='This draft cannot be published yet:' d='Modules.Twizaallocation.Admin'}</strong></p>
        <ul>{foreach from=$ts_draft_errors item=e}<li>{$e|escape:'html':'UTF-8'}</li>{/foreach}</ul>
      </div>
    {else}
      <div class="alert alert-success" role="status">{l s='This draft is complete. Its identity would be:' d='Modules.Twizaallocation.Admin'} <code>{$ts_draft_identity|truncate:12:'':true|escape:'html':'UTF-8'}</code></div>
      {if $ts_owner}
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_allocation_policy={$P.id_ts_allocation_policy|intval}" class="ts-inline-form">
        <p class="help-block">{l s='Publishing fixes this version for good. It decides nothing until it is activated. Try it on the observed demands first.' d='Modules.Twizaallocation.Admin'}</p>
        <button type="submit" name="submitTsPolicyPublish" value="1" class="btn btn-primary">{l s='Publish this version' d='Modules.Twizaallocation.Admin'}</button>
      </form>
      {else}
      <p class="help-block">{l s='Only an owner — a SuperAdmin account — can publish it.' d='Modules.Twizaallocation.Admin'}</p>
      {/if}
    {/if}

    {if $ts_performance_used|@count > 0}
      <div class="alert alert-danger" role="alert">
        <p><strong>{l s='Warning: this policy judges partners by their performance.' d='Modules.Twizaallocation.Admin'}</strong></p>
        <p>{l s='It uses criteria the original fairness policy refused, because they rank a partner rather than share the opportunities: %list%. The owner allowed them, with this warning.' d='Modules.Twizaallocation.Admin' sprintf=['%list%' => $ts_performance_text]}</p>
      </div>
    {/if}

    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_allocation_policy={$P.id_ts_allocation_policy|intval}" id="ts-steps-form">
      <input type="hidden" name="submitTsPolicyDraft" value="1">
      <div class="form-group">
        <label for="ts-missing">{l s='A partner whose value is unknown' d='Modules.Twizaallocation.Admin'}</label>
        <select class="form-control" id="ts-missing" name="missing_value">
          {foreach from=$ts_missing key=code item=label}<option value="{$code|escape:'html':'UTF-8'}"{if $ts_draft_form.missing_value == $code} selected{/if}>{$label|escape:'html':'UTF-8'}</option>{/foreach}
        </select>
      </div>

      {foreach from=$ts_draft_form.steps key=i item=st}
      <fieldset class="ts-step" data-ts-step>
        <legend>{l s='Step %n%' d='Modules.Twizaallocation.Admin' sprintf=['%n%' => $i+1]}</legend>
        <div class="row">
          <div class="form-group col-sm-4">
            <label for="ts-k-{$i}">{l s='Kind of step' d='Modules.Twizaallocation.Admin'}</label>
            <select class="form-control" id="ts-k-{$i}" name="steps[{$i}][kind]" data-ts-kind>
              {foreach from=$ts_kinds key=code item=label}<option value="{$code|escape:'html':'UTF-8'}"{if $st.kind == $code} selected{/if}>{$label|escape:'html':'UTF-8'}</option>{/foreach}
            </select>
          </div>
          <div class="form-group col-sm-5" data-ts-show="filter rank tie_break">
            <label for="ts-c-{$i}">{l s='Criterion' d='Modules.Twizaallocation.Admin'}</label>
            <select class="form-control" id="ts-c-{$i}" name="steps[{$i}][criterion]" data-ts-criterion>
              <optgroup label="{l s='The criteria of the fairness policy' d='Modules.Twizaallocation.Admin'}">
                {foreach from=$ts_criteria item=c}{if $c.group == 'built_in'}<option value="{$c.code|escape:'html':'UTF-8'}"{if $st.criterion == $c.code} selected{/if}>{$c.name|escape:'html':'UTF-8'}</option>{/if}{/foreach}
              </optgroup>
              <optgroup label="{l s='TWIZA factors' d='Modules.Twizaallocation.Admin'}">
                {foreach from=$ts_criteria item=c}{if $c.group == 'factor'}<option value="{$c.code|escape:'html':'UTF-8'}"{if $st.criterion == $c.code} selected{/if}>{$c.name|escape:'html':'UTF-8'}</option>{/if}{/foreach}
              </optgroup>
              <optgroup label="{l s='Performance — with a warning' d='Modules.Twizaallocation.Admin'}">
                {foreach from=$ts_criteria item=c}{if $c.group == 'performance'}<option value="{$c.code|escape:'html':'UTF-8'}"{if $st.criterion == $c.code} selected{/if}>{$c.name|escape:'html':'UTF-8'}</option>{/if}{/foreach}
              </optgroup>
            </select>
          </div>
          <div class="col-sm-3 ts-step-moves">
            <span class="sr-only">{l s='Move or remove step %n%' d='Modules.Twizaallocation.Admin' sprintf=['%n%' => $i+1]}</span>
            <button type="submit" name="ts_op" value="up:{$i}" class="btn btn-default btn-sm"{if $i == 0} disabled{/if} aria-label="{l s='Move step %n% up' d='Modules.Twizaallocation.Admin' sprintf=['%n%' => $i+1]}">↑</button>
            <button type="submit" name="ts_op" value="down:{$i}" class="btn btn-default btn-sm"{if $i == $ts_draft_form.steps|@count - 1} disabled{/if} aria-label="{l s='Move step %n% down' d='Modules.Twizaallocation.Admin' sprintf=['%n%' => $i+1]}">↓</button>
            <button type="submit" name="ts_op" value="remove:{$i}" class="btn btn-default btn-sm" aria-label="{l s='Remove step %n%' d='Modules.Twizaallocation.Admin' sprintf=['%n%' => $i+1]}">✕</button>
          </div>
        </div>

        <div class="row" data-ts-show-criterion="cold_start">
          <div class="form-group col-sm-4">
            <label for="ts-th-{$i}">{l s='Eligible opportunities before « never chosen » counts' d='Modules.Twizaallocation.Admin'}</label>
            <input type="number" min="0" class="form-control" id="ts-th-{$i}" name="steps[{$i}][threshold]" value="{$st.threshold|escape:'html':'UTF-8'}" dir="ltr">
          </div>
        </div>
        <div class="row" data-ts-show-criterion="fairness">
          <div class="form-group col-sm-6">
            <label for="ts-f-{$i}">{l s='How « behind its fair share » is measured' d='Modules.Twizaallocation.Admin'}</label>
            <select class="form-control" id="ts-f-{$i}" name="steps[{$i}][formula]">
              {foreach from=$ts_formulas key=code item=label}<option value="{$code|escape:'html':'UTF-8'}"{if $st.formula == $code} selected{/if}>{$label|escape:'html':'UTF-8'}</option>{/foreach}
            </select>
          </div>
          <div class="form-group col-sm-4">
            <label for="ts-b-{$i}">{l s='Badge preference band (orders owed, 0 = off)' d='Modules.Twizaallocation.Admin'}</label>
            <input type="text" inputmode="decimal" class="form-control" id="ts-b-{$i}" name="steps[{$i}][badge_band]" value="{$st.badge_band|escape:'html':'UTF-8'}" dir="ltr">
          </div>
        </div>
        <div class="row" data-ts-show-kind="filter" data-ts-hide-criterion="eligibility">
          <div class="form-group col-sm-3">
            <label for="ts-min-{$i}">{l s='At least' d='Modules.Twizaallocation.Admin'}</label>
            <input type="text" inputmode="decimal" class="form-control" id="ts-min-{$i}" name="steps[{$i}][min]" value="{$st.min|escape:'html':'UTF-8'}" dir="ltr">
          </div>
          <div class="form-group col-sm-3">
            <label for="ts-max-{$i}">{l s='At most' d='Modules.Twizaallocation.Admin'}</label>
            <input type="text" inputmode="decimal" class="form-control" id="ts-max-{$i}" name="steps[{$i}][max]" value="{$st.max|escape:'html':'UTF-8'}" dir="ltr">
          </div>
          <div class="form-group col-sm-3">
            <label for="ts-eq-{$i}">{l s='Exactly' d='Modules.Twizaallocation.Admin'}</label>
            <input type="text" inputmode="decimal" class="form-control" id="ts-eq-{$i}" name="steps[{$i}][equals]" value="{$st.equals|escape:'html':'UTF-8'}" dir="ltr">
          </div>
          <p class="help-block col-sm-12">{l s='Left empty: keeps the partners whose value is above zero — for a yes/no factor, those with yes.' d='Modules.Twizaallocation.Admin'}</p>
        </div>
        <div data-ts-show-criterion="quota">
          <p class="help-block">{l s='The share of orders each partner should receive, in percent. A partner below its target comes first.' d='Modules.Twizaallocation.Admin'}</p>
          {foreach from=$st.targets key=t item=tg}
          <div class="row">
            <div class="form-group col-sm-4">
              <label for="ts-qp-{$i}-{$t}">{l s='Partner number' d='Modules.Twizaallocation.Admin'}</label>
              <input type="text" inputmode="numeric" class="form-control" id="ts-qp-{$i}-{$t}" name="steps[{$i}][targets][{$t}][partner]" value="{$tg.partner|escape:'html':'UTF-8'}" dir="ltr">
            </div>
            <div class="form-group col-sm-3">
              <label for="ts-qs-{$i}-{$t}">{l s='Share (%)' d='Modules.Twizaallocation.Admin'}</label>
              <input type="text" inputmode="decimal" class="form-control" id="ts-qs-{$i}-{$t}" name="steps[{$i}][targets][{$t}][share]" value="{if $tg.share !== ''}{($tg.share*100)|string_format:'%.4g'|escape:'html':'UTF-8'}{/if}" dir="ltr">
            </div>
          </div>
          {/foreach}
        </div>
        <div data-ts-show-kind="score">
          <div class="form-group">
            <span class="ts-label" id="ts-sm-{$i}">{l s='Written as' d='Modules.Twizaallocation.Admin'}</span>
            <div role="radiogroup" aria-labelledby="ts-sm-{$i}">
              <label class="radio-inline"><input type="radio" name="steps[{$i}][score_mode]" value="terms"{if $st.score_mode != 'formula'} checked{/if}> {l s='Weights' d='Modules.Twizaallocation.Admin'}</label>
              <label class="radio-inline"><input type="radio" name="steps[{$i}][score_mode]" value="formula"{if $st.score_mode == 'formula'} checked{/if}> {l s='A formula' d='Modules.Twizaallocation.Admin'}</label>
            </div>
          </div>
          {foreach from=$st.terms key=t item=tm}
          <div class="row">
            <div class="form-group col-sm-6">
              <label for="ts-tc-{$i}-{$t}">{l s='Criterion' d='Modules.Twizaallocation.Admin'}</label>
              <select class="form-control" id="ts-tc-{$i}-{$t}" name="steps[{$i}][terms][{$t}][criterion]">
                <option value="">—</option>
                {foreach from=$ts_criteria item=c}{if $c.scorable}<option value="{$c.code|escape:'html':'UTF-8'}"{if $tm.criterion == $c.code} selected{/if}>{$c.name|escape:'html':'UTF-8'}</option>{/if}{/foreach}
              </select>
            </div>
            <div class="form-group col-sm-3">
              <label for="ts-tw-{$i}-{$t}">{l s='Weight' d='Modules.Twizaallocation.Admin'}</label>
              <input type="text" inputmode="decimal" class="form-control" id="ts-tw-{$i}-{$t}" name="steps[{$i}][terms][{$t}][weight]" value="{$tm.weight|escape:'html':'UTF-8'}" dir="ltr">
            </div>
          </div>
          {/foreach}
          <div class="form-group">
            <label for="ts-ex-{$i}">{l s='Formula' d='Modules.Twizaallocation.Admin'}</label>
            <input type="text" class="form-control" id="ts-ex-{$i}" name="steps[{$i}][expr]" value="{$st.expr|escape:'html':'UTF-8'}" dir="ltr" aria-describedby="ts-exh-{$i}">
            <p class="help-block" id="ts-exh-{$i}">{l s='For example: 2 * fairness + factor_priority. Names: fairness, cold_start, locality, lead_time, capacity_margin, badge_preference, quota, and factor_ followed by the code of a factor; operations + − * / ^ and min, max, abs, sqrt, log, if.' d='Modules.Twizaallocation.Admin'}</p>
          </div>
          <div class="checkbox"><label><input type="checkbox" name="steps[{$i}][normalise]" value="1"{if $st.normalise} checked{/if}> {l s='Bring every criterion to the same scale (0 to 1) before weighing' d='Modules.Twizaallocation.Admin'}</label></div>
        </div>
        {if $st.salt}<input type="hidden" name="steps[{$i}][salt]" value="{$st.salt|escape:'html':'UTF-8'}">{/if}
      </fieldset>
      {/foreach}

      <div class="form-group">
        <label for="ts-note">{l s='Note for this version' d='Modules.Twizaallocation.Admin'}</label>
        <textarea class="form-control" id="ts-note" name="note" rows="2" maxlength="2000">{$ts_draft.note|escape:'html':'UTF-8'}</textarea>
      </div>

      <div class="panel-footer">
        <button type="submit" name="ts_op" value="save" class="btn btn-primary">{l s='Save the draft' d='Modules.Twizaallocation.Admin'}</button>
        <button type="submit" name="ts_op" value="add" class="btn btn-default">{l s='Add a step' d='Modules.Twizaallocation.Admin'}</button>
      </div>
    </form>

    <details>
      <summary>{l s='The draft as text (JSON), for those who prefer it' d='Modules.Twizaallocation.Admin'}</summary>
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_allocation_policy={$P.id_ts_allocation_policy|intval}">
        <div class="form-group">
          <label for="ts-json">{l s='Definition' d='Modules.Twizaallocation.Admin'}</label>
          <textarea class="form-control" id="ts-json" name="definition_json" rows="16" dir="ltr" spellcheck="false">{$ts_draft_json|escape:'html':'UTF-8'}</textarea>
        </div>
        <button type="submit" name="submitTsPolicyJson" value="1" class="btn btn-default">{l s='Save this text as the draft' d='Modules.Twizaallocation.Admin'}</button>
      </form>
    </details>

    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;id_ts_allocation_policy={$P.id_ts_allocation_policy|intval}" class="ts-inline-form"
          onsubmit="return window.confirm(this.getAttribute('data-ask'));" data-ask="{l s='Delete this draft? Its versions already published are kept.' d='Modules.Twizaallocation.Admin'}">
      <button type="submit" name="submitTsPolicyDeleteDraft" value="1" class="btn btn-default">{l s='Delete the draft' d='Modules.Twizaallocation.Admin'}</button>
    </form>
  {/if}
</div>

<div class="panel ts-alloc" id="ts-try">
  <div class="panel-heading"><i class="icon-play"></i> {l s='Try it on the observed demands' d='Modules.Twizaallocation.Admin'}</div>
  <p class="help-block">{l s='Each demand TWIZA has observed is put to two policies: the version you choose, and the one in force. Nothing is written, nobody is told, no order changes hands.' d='Modules.Twizaallocation.Admin'}</p>
  <p class="help-block">{l s='The candidates are those of today — today’s catalogue, stock and history: the same demands, as if they arrived now.' d='Modules.Twizaallocation.Admin'}</p>
  {if $ts_try_versions|@count > 0}
  <ul class="list-inline">
    {foreach from=$ts_try_versions item=tv}
      <li><a class="btn btn-default{if $ts_try == $tv.id} active{/if}" href="{$tv.url|escape:'html':'UTF-8'}"{if $ts_try == $tv.id} aria-current="true"{/if}>{if $tv.status == 'draft'}{l s='Try the draft' d='Modules.Twizaallocation.Admin'}{else}{l s='Try version' d='Modules.Twizaallocation.Admin'}{/if} v{$tv.number|intval}</a></li>
    {/foreach}
  </ul>
  {/if}

  {if $ts_replay}
    {if $ts_replay.refusal != ''}
      <div class="alert alert-warning" role="status">
        <p>{$ts_replay.refusal|escape:'html':'UTF-8'}</p>
        {if isset($ts_replay.faults)}<ul>{foreach from=$ts_replay.faults item=f}<li>{$f|escape:'html':'UTF-8'}</li>{/foreach}</ul>{/if}
      </div>
    {else}
      {assign var=R value=$ts_replay.result}
      <h2 class="ts-alloc-sub">{l s='Version %tried% beside %base% v%n%' d='Modules.Twizaallocation.Admin' sprintf=['%tried%' => $ts_replay.tried, '%base%' => $ts_replay.base_name, '%n%' => $ts_replay.base]}</h2>
      {if $ts_replay.no_scope}<p class="help-block">{l s='This policy does not say yet where it applies: it is tried on every demand.' d='Modules.Twizaallocation.Admin'}</p>
      {elseif !$ts_replay.everywhere}<p class="help-block">{l s='Only the demands its scope covers are tried: %n% others are left out.' d='Modules.Twizaallocation.Admin' sprintf=['%n%' => $R.out_of_scope]}</p>{/if}
      {if $R.truncated}<p class="help-block">{l s='Only the %n% most recent demands are tried.' d='Modules.Twizaallocation.Admin' sprintf=['%n%' => $ts_replay.limit]}</p>{/if}
      {if $R.tried == 0}
        <div class="alert alert-info" role="status">{l s='No observed demand falls where this policy applies: there is nothing to compare.' d='Modules.Twizaallocation.Admin'}</div>
      {elseif $R.same + $R.different == 0}
        <div class="alert alert-info" role="status">{l s='None of these demands had a partner able to supply it: there is nothing to compare.' d='Modules.Twizaallocation.Admin'}</div>
      {elseif $R.different == 0 && $R.errors == 0}
        <div class="alert alert-info" role="status">{l s='On these demands, the two choose exactly the same partners.' d='Modules.Twizaallocation.Admin'}</div>
      {/if}
      <table class="table ts-try-summary">
        <caption class="sr-only">{l s='Summary' d='Modules.Twizaallocation.Admin'}</caption>
        <tbody>
          <tr><th scope="row">{l s='Demands tried' d='Modules.Twizaallocation.Admin'}</th><td>{$R.tried|intval}</td></tr>
          <tr><th scope="row">{l s='With no partner able to supply' d='Modules.Twizaallocation.Admin'}</th><td>{$R.no_eligible|intval}</td></tr>
          <tr><th scope="row">{l s='With a single possible partner' d='Modules.Twizaallocation.Admin'}</th><td>{$R.single|intval}</td></tr>
          <tr><th scope="row">{l s='With several possible partners' d='Modules.Twizaallocation.Admin'}</th><td>{$R.competitive|intval}</td></tr>
          <tr><th scope="row">{l s='Same partner chosen' d='Modules.Twizaallocation.Admin'}</th><td>{$R.same|intval}</td></tr>
          <tr><th scope="row"><strong>{l s='A different partner chosen' d='Modules.Twizaallocation.Admin'}</strong></th><td><strong>{$R.different|intval}</strong></td></tr>
          {if $R.errors > 0}<tr><th scope="row">{l s='The policy failed' d='Modules.Twizaallocation.Admin'}</th><td>{$R.errors|intval}</td></tr>{/if}
        </tbody>
      </table>

      {if $ts_replay.partners|@count > 0}
      <h3>{l s='Who would receive what' d='Modules.Twizaallocation.Admin'}</h3>
      <table class="table">
        <caption class="sr-only">{l s='Who would receive what' d='Modules.Twizaallocation.Admin'}</caption>
        <thead><tr>
          <th scope="col">{l s='Partner' d='Modules.Twizaallocation.Admin'}</th>
          <th scope="col">{l s='Could supply' d='Modules.Twizaallocation.Admin'}</th>
          <th scope="col">{l s='In force' d='Modules.Twizaallocation.Admin'}</th>
          <th scope="col">{l s='Tried' d='Modules.Twizaallocation.Admin'}</th>
          <th scope="col">{l s='Change' d='Modules.Twizaallocation.Admin'}</th>
        </tr></thead>
        <tbody>
          {foreach from=$ts_replay.partners item=p}
          <tr>
            <th scope="row">{$p.name|escape:'html':'UTF-8'}</th>
            <td>{$p.eligible|intval}</td>
            <td>{$p.base|intval}</td>
            <td>{$p.trial|intval}</td>
            <td dir="ltr">{if $p.delta > 0}+{$p.delta|intval}{elseif $p.delta < 0}−{$p.delta * -1}{else}0{/if}</td>
          </tr>
          {/foreach}
        </tbody>
      </table>
      {/if}

      {if $ts_replay.differences|@count > 0}
      <h3>{l s='The demands where they differ' d='Modules.Twizaallocation.Admin'}</h3>
      <table class="table">
        <caption class="sr-only">{l s='The demands where they differ' d='Modules.Twizaallocation.Admin'}</caption>
        <thead><tr>
          <th scope="col">{l s='Demand' d='Modules.Twizaallocation.Admin'}</th>
          <th scope="col">{l s='Product' d='Modules.Twizaallocation.Admin'}</th>
          <th scope="col">{l s='Possible partners' d='Modules.Twizaallocation.Admin'}</th>
          <th scope="col">{l s='In force' d='Modules.Twizaallocation.Admin'}</th>
          <th scope="col">{l s='Tried' d='Modules.Twizaallocation.Admin'}</th>
        </tr></thead>
        <tbody>
          {foreach from=$ts_replay.differences item=d}
          <tr>
            <th scope="row">#{$d.opportunity|intval} <small>{$d.seen|escape:'html':'UTF-8'}</small></th>
            <td>{$d.product_name|escape:'html':'UTF-8'} <small>(#{$d.product|intval})</small></td>
            <td>{$d.eligible|intval}</td>
            <td>{$d.base_name|escape:'html':'UTF-8'}</td>
            <td>{$d.trial_name|escape:'html':'UTF-8'}</td>
          </tr>
          {/foreach}
        </tbody>
      </table>
      {if $R.different > $ts_replay.differences|@count}<p class="help-block">{l s='The first %n% are listed.' d='Modules.Twizaallocation.Admin' sprintf=['%n%' => $ts_replay.differences|@count]}</p>{/if}
      {/if}
    {/if}
  {/if}
</div>

<script>
  (function () {
    /* Shows only the fields a step uses. Without this script, every field is
       shown and the form still works. */
    var steps = document.querySelectorAll('[data-ts-step]');
    var sync = function (step) {
      var kind = step.querySelector('[data-ts-kind]').value;
      var criterion = step.querySelector('[data-ts-criterion]').value;
      var parts = step.querySelectorAll('[data-ts-show], [data-ts-show-kind], [data-ts-show-criterion]');
      for (var i = 0; i < parts.length; i++) {
        var p = parts[i], show = true;
        if (p.hasAttribute('data-ts-show')) { show = p.getAttribute('data-ts-show').split(' ').indexOf(kind) !== -1; }
        if (p.hasAttribute('data-ts-show-kind')) { show = show && p.getAttribute('data-ts-show-kind') === kind; }
        if (p.hasAttribute('data-ts-show-criterion')) { show = show && kind !== 'score' && kind !== 'collapse' && p.getAttribute('data-ts-show-criterion') === criterion; }
        if (p.hasAttribute('data-ts-hide-criterion')) { show = show && p.getAttribute('data-ts-hide-criterion') !== criterion; }
        p.hidden = !show;
      }
    };
    for (var s = 0; s < steps.length; s++) {
      (function (step) {
        sync(step);
        step.querySelector('[data-ts-kind]').addEventListener('change', function () { sync(step); });
        step.querySelector('[data-ts-criterion]').addEventListener('change', function () { sync(step); });
      })(steps[s]);
    }
  })();
</script>
{/if}
