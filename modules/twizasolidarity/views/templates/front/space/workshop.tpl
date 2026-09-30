{*
 * Your workshop (ADR-314) — for production units.
 *
 * « Déclarer l'atelier, les équipements et les personnes mobilisées » and
 * « sans descendre sous le prix minimum accepté par l'unité » (Profils
 * Twiza.xlsx). TWIZA checks a workshop before relying on it; the latest
 * checked declaration is shown first. The lowest price accepted per offer is
 * proposed here and applied by TWIZA: from then on no price below it can be
 * saved on the offer. Owners declare; members read.
 *}
{if !$ts_view.workshop.may_view}
  <p class="ts-space__empty">{l s='This section is for production units.' d='Modules.Twizasolidarity.Shop'}</p>
{else}
  <h3 class="ts-space__subtitle-h">{l s='The workshop TWIZA relies on' d='Modules.Twizasolidarity.Shop'}</h3>
  {if $ts_view.workshop.verified}
    {assign var=v value=$ts_view.workshop.verified}
    <div class="ts-space__card">
      <ul class="ts-space__proposal-list">
        <li>{l s='Place' d='Modules.Twizasolidarity.Shop'}: <span dir="auto">{$v.locality|escape:'html':'UTF-8'}</span> · {$v.premises_label|escape:'html':'UTF-8'}{if $v.surface_m2} · <bdi>{$v.surface_m2|intval} m²</bdi>{/if}</li>
        <li>{l s='People working in it' d='Modules.Twizasolidarity.Shop'}: {$v.people_total|intval}{if $v.people_women !== null} · {l s='of whom women' d='Modules.Twizasolidarity.Shop'}: {$v.people_women|intval}{/if}</li>
        <li>{l s='Equipment' d='Modules.Twizasolidarity.Shop'}: <span dir="auto">{$v.equipment|escape:'html':'UTF-8'}</span></li>
        {if $v.processes}<li>{l s='How you work' d='Modules.Twizasolidarity.Shop'}: <span dir="auto">{$v.processes|escape:'html':'UTF-8'}</span></li>{/if}
        <li>{l s='Checked by TWIZA on' d='Modules.Twizasolidarity.Shop'} <bdi>{$v.reviewed_at|truncate:10:''|escape:'html':'UTF-8'}</bdi></li>
      </ul>
    </div>
  {else}
    <p class="ts-space__empty">{l s='TWIZA has not checked a workshop of yours yet. Declare it below; TWIZA checks it by a visit, photographs or a call.' d='Modules.Twizasolidarity.Shop'}</p>
  {/if}

  {if $ts_view.workshop.workshops}
    <ul class="ts-space__cards">
      {foreach from=$ts_view.workshop.workshops item=w}
        {if $w.status != 'verified' || !$ts_view.workshop.verified || $w.id_ts_partner_workplace_declaration != $ts_view.workshop.verified.id_ts_partner_workplace_declaration}
          <li class="ts-space__card">
            <div class="ts-space__card-head">
              <h3 class="ts-space__card-title" dir="auto">{$w.locality|escape:'html':'UTF-8'}</h3>
              <bdi class="ts-space__card-code">{$w.code|escape:'html':'UTF-8'}</bdi>
              <span class="ts-space__state{if $w.status == 'submitted'} ts-space__state--open{elseif $w.status == 'verified'} ts-space__state--done{/if}">{$w.status_label|escape:'html':'UTF-8'}</span>
            </div>
            <p class="ts-space__card-text">{$w.premises_label|escape:'html':'UTF-8'} · {l s='People working in it' d='Modules.Twizasolidarity.Shop'}: {$w.people_total|intval}</p>
            {if $w.review_reason}<p class="ts-space__card-text" dir="auto"><strong>{l s='TWIZA' d='Modules.Twizasolidarity.Shop'}:</strong> {$w.review_reason|escape:'html':'UTF-8'}</p>{/if}
            {if $w.status == 'submitted' && $ts_view.workshop.may_declare}
              <form class="ts-space__form" method="post" action="{$ts_action_url|escape:'html':'UTF-8'}">
                <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
                <input type="hidden" name="section" value="workshop">
                <input type="hidden" name="ts_declaration" value="{$w.id_ts_partner_workplace_declaration|intval}">
                <button type="submit" name="ts_revision_action" value="workshop_withdraw" class="ts-space__button ts-space__button--quiet">{l s='Withdraw this declaration' d='Modules.Twizasolidarity.Shop'}</button>
              </form>
            {/if}
          </li>
        {/if}
      {/foreach}
    </ul>
  {/if}

  {if $ts_view.workshop.may_declare && !$ts_view.workshop.waiting}
    {* Folded once a workshop is checked: a change is the exception. *}
    {if $ts_view.workshop.verified}<details class="ts-space__details"><summary class="ts-space__button ts-space__button--quiet">{l s='Declare a change to your workshop' d='Modules.Twizasolidarity.Shop'}</summary>{/if}
    <form class="ts-space__form ts-space__form--block" method="post" action="{$ts_action_url|escape:'html':'UTF-8'}">
      <h4 class="ts-space__subtitle-h">{if $ts_view.workshop.verified}{l s='Declare a change to your workshop' d='Modules.Twizasolidarity.Shop'}{else}{l s='Declare your workshop' d='Modules.Twizasolidarity.Shop'}{/if}</h4>
      <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
      <input type="hidden" name="section" value="workshop">
      <input type="hidden" name="ts_thread_key" value="{$ts_thread_key|escape:'html':'UTF-8'}">
      <div class="ts-space__field">
        <label for="ts_ws_locality">{l s='Where the workshop is' d='Modules.Twizasolidarity.Shop'}</label>
        <input id="ts_ws_locality" name="ts_ws_locality" type="text" maxlength="120" required dir="auto">
      </div>
      <div class="ts-space__field">
        <label for="ts_ws_premises">{l s='Premises' d='Modules.Twizasolidarity.Shop'}</label>
        <select id="ts_ws_premises" name="ts_ws_premises" required>
          {foreach from=$ts_view.workshop.premises key=k item=p}<option value="{$k|escape:'html':'UTF-8'}">{$p|escape:'html':'UTF-8'}</option>{/foreach}
        </select>
      </div>
      <div class="ts-space__field">
        <label for="ts_ws_surface">{l s='Surface in m² (optional)' d='Modules.Twizasolidarity.Shop'}</label>
        <input id="ts_ws_surface" name="ts_ws_surface" type="number" min="1" step="1">
      </div>
      <div class="ts-space__field">
        <label for="ts_ws_equipment">{l s='Main equipment' d='Modules.Twizasolidarity.Shop'}</label>
        <textarea id="ts_ws_equipment" name="ts_ws_equipment" rows="3" maxlength="1000" required dir="auto"></textarea>
      </div>
      <div class="ts-space__field ts-space__field--pair">
        <span class="ts-space__field-legend">{l s='People working in it' d='Modules.Twizasolidarity.Shop'}</span>
        <label class="ts-space__sublabel" for="ts_ws_people">{l s='in all' d='Modules.Twizasolidarity.Shop'}</label>
        <input id="ts_ws_people" name="ts_ws_people" type="number" min="1" step="1" required>
        <label class="ts-space__sublabel" for="ts_ws_women">{l s='of whom women (optional)' d='Modules.Twizasolidarity.Shop'}</label>
        <input id="ts_ws_women" name="ts_ws_women" type="number" min="0" step="1">
      </div>
      <div class="ts-space__field">
        <label for="ts_ws_processes">{l s='How you work: steps, materials, controls (optional)' d='Modules.Twizasolidarity.Shop'}</label>
        <textarea id="ts_ws_processes" name="ts_ws_processes" rows="3" maxlength="1000" dir="auto"></textarea>
      </div>
      <button type="submit" name="ts_revision_action" value="workshop_declare" class="ts-space__button">{l s='Send the declaration' d='Modules.Twizasolidarity.Shop'}</button>
    </form>
    {if $ts_view.workshop.verified}</details>{/if}
  {/if}

  <h3 class="ts-space__subtitle-h">{l s='The lowest price you accept' d='Modules.Twizasolidarity.Shop'}</h3>
  <p class="ts-space__card-text">{l s='For each approved offer: once TWIZA applies it, no price below it can be saved on the offer — not even a volume price.' d='Modules.Twizasolidarity.Shop'}</p>
  {if $ts_view.workshop.floors}
    <ul class="ts-space__cards">
      {foreach from=$ts_view.workshop.floors item=f}
        <li class="ts-space__card">
          <div class="ts-space__card-head">
            <h3 class="ts-space__card-title" dir="auto">{$f.product_name|escape:'html':'UTF-8'}</h3>
            <bdi class="ts-space__card-code">{$f.code|escape:'html':'UTF-8'}</bdi>
          </div>
          <ul class="ts-space__proposal-list">
            <li>{l s='Price TWIZA pays' d='Modules.Twizasolidarity.Shop'}: <span class="ts-money">{$f.price_text|escape:'html':'UTF-8'}</span></li>
            <li>{l s='Lowest price accepted' d='Modules.Twizasolidarity.Shop'}: {if $f.floor_text}<span class="ts-money">{$f.floor_text|escape:'html':'UTF-8'}</span>{else}{l s='none' d='Modules.Twizasolidarity.Shop'}{/if}</li>
            {if $f.declaration_status}
              <li>{l s='Your last proposal' d='Modules.Twizasolidarity.Shop'}: {if $f.declared_text}<span class="ts-money">{$f.declared_text|escape:'html':'UTF-8'}</span>{else}{l s='remove the floor' d='Modules.Twizasolidarity.Shop'}{/if} — {$f.status_label|escape:'html':'UTF-8'}</li>
            {/if}
          </ul>
          {if $f.review_reason}<p class="ts-space__card-text" dir="auto"><strong>{l s='TWIZA' d='Modules.Twizasolidarity.Shop'}:</strong> {$f.review_reason|escape:'html':'UTF-8'}</p>{/if}
          {if $ts_view.workshop.may_floor}
            {if $f.declaration_status == 'submitted'}
              <form class="ts-space__form" method="post" action="{$ts_action_url|escape:'html':'UTF-8'}">
                <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
                <input type="hidden" name="section" value="workshop">
                <input type="hidden" name="ts_declaration" value="{$f.declaration_id|intval}">
                <button type="submit" name="ts_revision_action" value="floor_withdraw" class="ts-space__button ts-space__button--quiet">{l s='Withdraw this declaration' d='Modules.Twizasolidarity.Shop'}</button>
              </form>
            {else}
              <form class="ts-space__form" method="post" action="{$ts_action_url|escape:'html':'UTF-8'}">
                <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
                <input type="hidden" name="section" value="workshop">
                <input type="hidden" name="ts_thread_key" value="{$ts_thread_key|escape:'html':'UTF-8'}">
                <input type="hidden" name="ts_floor_offer" value="{$f.id_offer|intval}">
                <div class="ts-space__field">
                  <label for="ts_floor_price_{$f.id_offer|intval}">{l s='Lowest price you accept, per unit (MAD) — empty to remove it' d='Modules.Twizasolidarity.Shop'}</label>
                  <input id="ts_floor_price_{$f.id_offer|intval}" name="ts_floor_price" type="text" inputmode="decimal" dir="ltr">
                </div>
                <div class="ts-space__field">
                  <label for="ts_floor_note_{$f.id_offer|intval}">{l s='A word for TWIZA (optional)' d='Modules.Twizasolidarity.Shop'}</label>
                  <input id="ts_floor_note_{$f.id_offer|intval}" name="ts_floor_note" type="text" maxlength="500" dir="auto">
                </div>
                <button type="submit" name="ts_revision_action" value="floor_propose" class="ts-space__button">{l s='Propose to TWIZA' d='Modules.Twizasolidarity.Shop'}</button>
              </form>
            {/if}
          {/if}
        </li>
      {/foreach}
    </ul>
  {else}
    <p class="ts-space__empty">{l s='You have no approved offer yet. A floor is set on an approved offer.' d='Modules.Twizasolidarity.Shop'}</p>
  {/if}
{/if}
