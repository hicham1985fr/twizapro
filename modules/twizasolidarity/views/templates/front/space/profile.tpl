{*
 * Your profile (ADR-301).
 *
 * TWO FORMS, TWO FATES. Contact details apply at once — they are the
 * partner's to keep right. Legal and bank details are PROPOSED: TWIZA checks
 * them against the documents first, and until then the checked value stays.
 * The account number is never shown whole here: the last four digits say
 * which account it is. Only an owner may propose bank details.
 *}
{assign var=pf value=$ts_view.profile.data}
{if !$pf}
  <p class="ts-space__empty">{l s='Your profile cannot be shown right now.' d='Modules.Twizasolidarity.Shop'}</p>
{else}

  {* ─────────── Contact details: applied at once ─────────── *}
  <form class="ts-space__form ts-space__form--block ts-profile" method="post" action="{$ts_action_url|escape:'html':'UTF-8'}">
    <h3 class="ts-space__subtitle-h">{l s='Contact details' d='Modules.Twizasolidarity.Shop'}</h3>
    <p class="ts-space__footnote">{l s='You keep these up to date yourselves. They apply as soon as you save.' d='Modules.Twizasolidarity.Shop'}</p>
    <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
    <input type="hidden" name="section" value="profile">
    <div class="ts-profile__grid">
      {foreach from=['display_name', 'phone', 'email', 'website', 'address_line1', 'address_line2', 'postal_code'] item=f}
        <div class="ts-space__field">
          <label for="ts_{$f}">{$ts_messaging.fields[$f]|escape:'html':'UTF-8'}</label>
          <input id="ts_{$f}" name="ts_{$f}" type="{if $f == 'email'}email{elseif $f == 'website'}url{elseif $f == 'phone'}tel{else}text{/if}" value="{$pf[$f]|escape:'html':'UTF-8'}" dir="auto">
        </div>
      {/foreach}
    </div>
    <div class="ts-space__field">
      <label for="ts_short_description">{$ts_messaging.fields.short_description|escape:'html':'UTF-8'}</label>
      <textarea id="ts_short_description" name="ts_short_description" rows="3" dir="auto">{$pf.short_description|escape:'html':'UTF-8'}</textarea>
    </div>
    <button type="submit" name="ts_revision_action" value="profile_contact" class="ts-space__button">{l s='Save the contact details' d='Modules.Twizasolidarity.Shop'}</button>
  </form>

  {* ─────────── Legal and bank details: checked by TWIZA ─────────── *}
  <form class="ts-space__form ts-space__form--block ts-profile" method="post" action="{$ts_action_url|escape:'html':'UTF-8'}">
    <h3 class="ts-space__subtitle-h">{l s='Legal and bank details' d='Modules.Twizasolidarity.Shop'}</h3>
    <p class="ts-space__footnote">{l s='A change here is sent to TWIZA, which checks it against your documents before it applies. Until then the details already checked stay in force.' d='Modules.Twizasolidarity.Shop'}</p>
    <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
    <input type="hidden" name="section" value="profile">
    <div class="ts-profile__grid">
      {foreach from=['legal_name', 'ice', 'registration_number', 'tax_identifier'] item=f}
        <div class="ts-space__field">
          <label for="ts_{$f}">{$ts_messaging.fields[$f]|escape:'html':'UTF-8'}</label>
          <input id="ts_{$f}" name="ts_{$f}" type="text" value="{$pf[$f]|escape:'html':'UTF-8'}" dir="auto">
        </div>
      {/foreach}
    </div>

    {if $ts_view.membership.is_owner}
      <h4 class="ts-profile__sub">{l s='Where TWIZA pays you' d='Modules.Twizasolidarity.Shop'}</h4>
      <div class="ts-profile__grid">
        <div class="ts-space__field">
          <label for="ts_bank_holder">{$ts_messaging.fields.bank_holder|escape:'html':'UTF-8'}</label>
          <input id="ts_bank_holder" name="ts_bank_holder" type="text" value="{$pf.bank_holder|escape:'html':'UTF-8'}" dir="auto">
        </div>
        <div class="ts-space__field">
          <label for="ts_bank_name">{$ts_messaging.fields.bank_name|escape:'html':'UTF-8'}</label>
          <input id="ts_bank_name" name="ts_bank_name" type="text" value="{$pf.bank_name|escape:'html':'UTF-8'}" dir="auto">
        </div>
        <div class="ts-space__field">
          <label for="ts_bank_rib">{$ts_messaging.fields.bank_rib|escape:'html':'UTF-8'}{if $pf.bank_rib_masked} <span class="ts-space__code">{$pf.bank_rib_masked|escape:'html':'UTF-8'}</span>{/if}</label>
          <input id="ts_bank_rib" name="ts_bank_rib" type="text" inputmode="numeric" autocomplete="off" dir="ltr"
                 placeholder="{l s='24 digits — leave empty to keep the current one' d='Modules.Twizasolidarity.Shop'}">
        </div>
      </div>
    {else}
      <p class="ts-space__footnote">
        {l s='Bank details' d='Modules.Twizasolidarity.Shop'}: {if $pf.bank_rib_masked}<span class="ts-space__code">{$pf.bank_rib_masked|escape:'html':'UTF-8'}</span>{else}—{/if}.
        {l s='Only an owner can change the bank details.' d='Modules.Twizasolidarity.Shop'}
      </p>
    {/if}
    <button type="submit" name="ts_revision_action" value="profile_reviewed" class="ts-space__button">{l s='Send to TWIZA for checking' d='Modules.Twizasolidarity.Shop'}</button>
  </form>

  {if $pf.pending_changes || $pf.recent_decisions}
    <div class="ts-space__tablewrap">
      <table class="ts-space__table">
        <thead><tr>
          <th>{l s='Detail' d='Modules.Twizasolidarity.Shop'}</th>
          <th>{l s='Proposed value' d='Modules.Twizasolidarity.Shop'}</th>
          <th>{l s='Status' d='Modules.Twizasolidarity.Shop'}</th>
        </tr></thead>
        <tbody>
          {foreach from=$pf.pending_changes item=ch}
            <tr class="is-attention">
              <td data-label="{l s='Detail' d='Modules.Twizasolidarity.Shop'}">{$ts_messaging.fields[$ch.field]|default:$ch.field|escape:'html':'UTF-8'}</td>
              <td data-label="{l s='Proposed value' d='Modules.Twizasolidarity.Shop'}" dir="auto">{$ch.proposed_value|escape:'html':'UTF-8'}</td>
              <td data-label="{l s='Status' d='Modules.Twizasolidarity.Shop'}">{l s='Waiting for TWIZA' d='Modules.Twizasolidarity.Shop'}</td>
            </tr>
          {/foreach}
          {foreach from=$pf.recent_decisions item=ch}
            <tr>
              <td data-label="{l s='Detail' d='Modules.Twizasolidarity.Shop'}">{$ts_messaging.fields[$ch.field]|default:$ch.field|escape:'html':'UTF-8'}</td>
              <td data-label="{l s='Proposed value' d='Modules.Twizasolidarity.Shop'}" dir="auto">{$ch.proposed_value|escape:'html':'UTF-8'}</td>
              <td data-label="{l s='Status' d='Modules.Twizasolidarity.Shop'}">
                {if $ch.status == 'approved'}{l s='Approved' d='Modules.Twizasolidarity.Shop'}{else}{l s='Rejected' d='Modules.Twizasolidarity.Shop'}{if $ch.review_reason} — <span dir="auto">{$ch.review_reason|escape:'html':'UTF-8'}</span>{/if}{/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    </div>
  {/if}

  {* ─────────── Conflict of interest ─────────── *}
  <form class="ts-space__form ts-space__form--block ts-profile" method="post" action="{$ts_action_url|escape:'html':'UTF-8'}">
    <h3 class="ts-space__subtitle-h">{l s='Conflict of interest' d='Modules.Twizasolidarity.Shop'}</h3>
    <p class="ts-space__footnote">{l s='Say whether you have a link with TWIZA, one of its employees or another partner that could influence your work with TWIZA. Each declaration is kept; a new one replaces the previous one without erasing it.' d='Modules.Twizasolidarity.Shop'}</p>
    <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
    <input type="hidden" name="section" value="profile">
    <div class="ts-space__field">
      <label class="ts-profile__choice"><input type="radio" name="ts_has_conflict" value="0" checked> {l s='We declare no conflict of interest.' d='Modules.Twizasolidarity.Shop'}</label>
      <label class="ts-profile__choice"><input type="radio" name="ts_has_conflict" value="1"> {l s='We declare the following conflict of interest:' d='Modules.Twizasolidarity.Shop'}</label>
    </div>
    <div class="ts-space__field">
      <textarea name="ts_statement" rows="3" maxlength="2000" dir="auto" aria-label="{l s='Conflict of interest' d='Modules.Twizasolidarity.Shop'}"></textarea>
    </div>
    <button type="submit" name="ts_revision_action" value="declaration_create" class="ts-space__button">{l s='Record the declaration' d='Modules.Twizasolidarity.Shop'}</button>

    {if $ts_view.profile.declarations}
      <ul class="ts-profile__declarations">
        {foreach from=$ts_view.profile.declarations item=d name=decl}
          <li{if $smarty.foreach.decl.first} class="is-current"{/if}>
            <time datetime="{$d.declared_at|escape:'html':'UTF-8'}">{$d.declared_at|date_format:'%Y-%m-%d'}</time>
            · {$d.declared_by_name|escape:'html':'UTF-8'} ·
            {if $d.has_conflict}{l s='Conflict declared' d='Modules.Twizasolidarity.Shop'}: <span dir="auto">{$d.statement|escape:'html':'UTF-8'}</span>{else}{l s='No conflict' d='Modules.Twizasolidarity.Shop'}{/if}
          </li>
        {/foreach}
      </ul>
    {/if}
  </form>

  {* ─────────── Specialities (ADR-318): declared, then approved by TWIZA ─────────── *}
  {assign var=sp value=$ts_view.profile.specialities}
  {if $sp && $sp.may_view}
    <h3 class="ts-space__subtitle-h">{l s='Your specialities' d='Modules.Twizasolidarity.Shop'}</h3>
    <p class="ts-space__footnote">{l s='TWIZA puts a product out to the producers whose specialities cover it. A speciality counts once TWIZA has approved it.' d='Modules.Twizasolidarity.Shop'}</p>
    {if $sp.held_names}
      <ul class="ts-space__proposal-list">
        {foreach from=$sp.held_names item=n}<li dir="auto">{$n|escape:'html':'UTF-8'}</li>{/foreach}
      </ul>
    {else}
      <p class="ts-space__empty">{l s='No speciality approved yet.' d='Modules.Twizasolidarity.Shop'}</p>
    {/if}
    {if $sp.declarations}
      <ul class="ts-space__cards">
        {foreach from=$sp.declarations item=d}
          <li class="ts-space__card">
            <p class="ts-space__card-text"><strong>{$d.action_label|escape:'html':'UTF-8'}</strong> — <span dir="auto">{$d.category_label|escape:'html':'UTF-8'}</span> · <span class="ts-space__state{if $d.status == 'submitted'} ts-space__state--open{elseif $d.status == 'approved'} ts-space__state--done{/if}">{$d.status_label|escape:'html':'UTF-8'}</span></p>
            {if $d.review_reason}<p class="ts-space__card-text" dir="auto"><strong>{l s='TWIZA' d='Modules.Twizasolidarity.Shop'}:</strong> {$d.review_reason|escape:'html':'UTF-8'}</p>{/if}
            {if $d.status == 'submitted' && $sp.may_declare}
              <form class="ts-space__form" method="post" action="{$ts_action_url|escape:'html':'UTF-8'}">
                <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
                <input type="hidden" name="section" value="profile">
                <input type="hidden" name="ts_declaration" value="{$d.id_ts_speciality_declaration|intval}">
                <button type="submit" name="ts_revision_action" value="speciality_withdraw" class="ts-space__button ts-space__button--quiet">{l s='Withdraw this declaration' d='Modules.Twizasolidarity.Shop'}</button>
              </form>
            {/if}
          </li>
        {/foreach}
      </ul>
    {/if}
    {if $sp.may_declare && $sp.suggested}
      <h4 class="ts-space__subtitle-h">{l s='Suggested from your products' d='Modules.Twizasolidarity.Shop'}</h4>
      <p class="ts-space__footnote">{l s='The categories of the products you already offer to TWIZA. Declare those that are really your craft; TWIZA approves them.' d='Modules.Twizasolidarity.Shop'}</p>
      <ul class="ts-space__cards">
        {foreach from=$sp.suggested item=g}
          <li class="ts-space__card">
            <form class="ts-space__form" method="post" action="{$ts_action_url|escape:'html':'UTF-8'}">
              <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
              <input type="hidden" name="section" value="profile">
              <input type="hidden" name="ts_thread_key" value="{$ts_thread_key|escape:'html':'UTF-8'}">
              <input type="hidden" name="ts_spec_action" value="add">
              <input type="hidden" name="ts_spec_category" value="{$g.id|intval}">
              <span dir="auto">{$g.label|escape:'html':'UTF-8'}</span>
              <small class="ts-space__footnote">{l s='%count% of your products' sprintf=['%count%' => $g.products|intval] d='Modules.Twizasolidarity.Shop'}</small>
              <button type="submit" name="ts_revision_action" value="speciality_declare" class="ts-space__button ts-space__button--quiet">{l s='Declare it' d='Modules.Twizasolidarity.Shop'}</button>
            </form>
          </li>
        {/foreach}
      </ul>
    {/if}
    {if $sp.may_declare}
      <form class="ts-space__form ts-space__form--block" method="post" action="{$ts_action_url|escape:'html':'UTF-8'}">
        <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
        <input type="hidden" name="section" value="profile">
        <input type="hidden" name="ts_thread_key" value="{$ts_thread_key|escape:'html':'UTF-8'}">
        <div class="ts-space__field">
          <label for="ts_spec_action">{l s='Add or remove' d='Modules.Twizasolidarity.Shop'}</label>
          <select id="ts_spec_action" name="ts_spec_action">
            <option value="add">{l s='Add a speciality' d='Modules.Twizasolidarity.Shop'}</option>
            <option value="remove">{l s='Remove a speciality' d='Modules.Twizasolidarity.Shop'}</option>
          </select>
        </div>
        <div class="ts-space__field">
          <label for="ts_spec_category">{l s='Category' d='Modules.Twizasolidarity.Shop'}</label>
          <select id="ts_spec_category" name="ts_spec_category" required>
            {foreach from=$sp.groups key=parent item=cats}
              <optgroup label="{$parent|escape:'html':'UTF-8'}">
                {foreach from=$cats item=c}<option value="{$c.id|intval}">{$c.name|escape:'html':'UTF-8'}</option>{/foreach}
              </optgroup>
            {/foreach}
          </select>
        </div>
        <div class="ts-space__field">
          <label for="ts_spec_note">{l s='What you make in it (optional)' d='Modules.Twizasolidarity.Shop'}</label>
          <input id="ts_spec_note" name="ts_spec_note" type="text" maxlength="500" dir="auto">
        </div>
        <button type="submit" name="ts_revision_action" value="speciality_declare" class="ts-space__button">{l s='Send the declaration' d='Modules.Twizasolidarity.Shop'}</button>
      </form>
    {/if}
  {/if}
{/if}
