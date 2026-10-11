{*
 * Your product offers (SSP-2), with the proposal door SSP-3B opened.
 *
 * APPROVED AND PROPOSED ARE NEVER MIXED. The operational numbers stay in the
 * table; a proposal appears in its own block, labelled, with its own heading.
 * A cooperative that misreads which price is in force has been misled by this
 * file.
 *
 * The figures in the lede are the WHOLE cooperative's, not this page's — a
 * header that said « 25 offers » on page one of two would be a lie told by
 * arithmetic. `total`, `supply_ready` and `by_status` are counted by one lean
 * query over every offer; `lines` is the current page and nothing more.
 *}
{if $ts_view.offers.total == 0}

  <p class="ts-space__empty">
    {l s='TWIZA has not recorded any product offer for you yet. Your TWIZA contact creates the first one with you.' d='Modules.Twizasolidarity.Shop'}
  </p>

{else}

  <p class="ts-space__lede">
    {l s='%ready% of your %total% offers could supply a customer today.'
       sprintf=['%ready%' => $ts_view.offers.supply_ready|intval,
                '%total%' => $ts_view.offers.total|intval]
       d='Modules.Twizasolidarity.Shop'}
  </p>

  <div class="ts-space__tablewrap">
    <table class="ts-space__table">
      <thead>
        <tr>
          <th scope="col">{l s='Product' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='Your price' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='Lead time' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='Recorded status' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='Can supply today' d='Modules.Twizasolidarity.Shop'}</th>
        </tr>
      </thead>
      <tbody>
        {foreach from=$ts_view.offers.lines item=line}
          <tr>
            <td class="ts-space__cell-title" data-label="{l s='Product' d='Modules.Twizasolidarity.Shop'}">
              {if $line.product_missing}
                <em>{l s='This product is no longer in the catalogue' d='Modules.Twizasolidarity.Shop'}</em>
              {else}
                {$line.product_name|escape:'html':'UTF-8'}
              {/if}
              {* BADGE-1. What TWIZA says about the PRODUCT, not about this
                 cooperative — a product here can be supplied by two, and the
                 badge belongs to the jar. Only what a customer actually sees
                 is shown, so this row and the storefront never disagree. *}
              {include file='module:twizabadges/views/templates/hook/badges.tpl'
                       badges=$line.badges|default:[]
                       label={l s='What TWIZA says about this product' d='Modules.Twizasolidarity.Shop'}}
            </td>
            <td class="ts-space__num" data-label="{l s='Your price' d='Modules.Twizasolidarity.Shop'}">
              <bdi>{$line.purchase_price|string_format:"%.2f"} {$line.currency|escape:'html':'UTF-8'}</bdi>
            </td>
            <td class="ts-space__num" data-label="{l s='Lead time' d='Modules.Twizasolidarity.Shop'}">
              {if $line.preparation_days_max > 0}
                {l s='%min%–%max% days' sprintf=['%min%' => $line.preparation_days_min, '%max%' => $line.preparation_days_max] d='Modules.Twizasolidarity.Shop'}
              {else}
                &mdash;
              {/if}
            </td>
            <td data-label="{l s='Recorded status' d='Modules.Twizasolidarity.Shop'}">
              <span class="ts-space__state{if $line.status == 'approved'} ts-space__state--done{elseif $line.status == 'pending_review' || $line.status == 'draft'} ts-space__state--open{elseif $line.status == 'suspended'} ts-space__state--no{/if}">
              {if $line.status == 'approved'}{l s='approved' d='Modules.Twizasolidarity.Shop'}
              {elseif $line.status == 'pending_review'}{l s='under review' d='Modules.Twizasolidarity.Shop'}
              {elseif $line.status == 'draft'}{l s='draft' d='Modules.Twizasolidarity.Shop'}
              {elseif $line.status == 'suspended'}{l s='suspended' d='Modules.Twizasolidarity.Shop'}
              {else}{l s='archived' d='Modules.Twizasolidarity.Shop'}{/if}
              </span>
            </td>
            <td data-label="{l s='Can supply today' d='Modules.Twizasolidarity.Shop'}">
              {if $line.supply_ready}
                <span class="ts-space__state ts-space__state--done">{l s='Yes' d='Modules.Twizasolidarity.Shop'}</span>
              {elseif $line.product_withdrawn}
                <span class="ts-space__state ts-space__state--no">{l s='No — TWIZA has withdrawn this product' d='Modules.Twizasolidarity.Shop'}</span>
              {else}
                <span class="ts-space__state ts-space__state--no">{l s='No' d='Modules.Twizasolidarity.Shop'}</span>
              {/if}
            </td>
          </tr>

          {* ─── What TWIZA decided about the last proposal (SSP-4) ───
             Shown once the pending block has gone, so the page does not fall
             silent at the moment the answer arrives. The reason is shown;
             which employee decided is not the cooperative's business. *}
          {if $line.last_decision && !$line.revision}
            <tr class="ts-space__decision-row">
              <td colspan="5">
                <div class="ts-space__decision" role="status">
                  <p class="ts-space__decision-head">
                    {if $line.last_decision.is_approved}
                      <strong>{l s='Your proposal was approved.' d='Modules.Twizasolidarity.Shop'}</strong>
                      {l s='The terms above are the approved ones and are now in force.' d='Modules.Twizasolidarity.Shop'}
                    {elseif $line.last_decision.is_rejected}
                      <strong>{l s='Your proposal was not accepted.' d='Modules.Twizasolidarity.Shop'}</strong>
                      {l s='The terms above are unchanged. You can prepare a new proposal.' d='Modules.Twizasolidarity.Shop'}
                    {elseif $line.last_decision.is_conflict}
                      <strong>{l s='Your proposal was superseded.' d='Modules.Twizasolidarity.Shop'}</strong>
                      {l s='TWIZA changed this offer after you prepared it, so nothing was applied. The terms above are the current ones, and you can prepare a new proposal from them.' d='Modules.Twizasolidarity.Shop'}
                    {else}
                      <strong>{l s='You withdrew your last proposal.' d='Modules.Twizasolidarity.Shop'}</strong>
                    {/if}
                  </p>
                  {if $line.last_decision.reason}
                    <p class="ts-space__decision-reason">{$line.last_decision.reason|escape:'html':'UTF-8'}</p>
                  {/if}
                  {if $line.last_decision.decided_at}
                    <p class="ts-space__decision-when">{$line.last_decision.decided_at|escape:'html':'UTF-8'}</p>
                  {/if}
                </div>
              </td>
            </tr>
          {/if}

          {if $line.revision || $line.may.create}
            <tr class="ts-space__proposal-row{if !$line.revision} is-quiet{/if}">
              <td colspan="5">

                {if $line.revision}
                  <div class="ts-space__proposal" role="group"
                       aria-label="{l s='Proposed terms' d='Modules.Twizasolidarity.Shop'}">

                    <p class="ts-space__proposal-head">
                      <strong>{l s='Proposed terms — not in force' d='Modules.Twizasolidarity.Shop'}</strong>
                      <span class="ts-space__proposal-state">{$line.revision.code|escape:'html':'UTF-8'}</span>
                    </p>

                    <p class="ts-space__proposal-note">
                      {if $line.revision.is_draft}
                        {l s='This is your draft. TWIZA has not seen it yet, and the terms above are the ones in force.' d='Modules.Twizasolidarity.Shop'}
                      {else}
                        {l s='Sent to TWIZA for review. Until TWIZA approves it, the terms above stay in force.' d='Modules.Twizasolidarity.Shop'}
                      {/if}
                    </p>

                    <ul class="ts-space__proposal-list">
                      <li>
                        {l s='Price' d='Modules.Twizasolidarity.Shop'}:
                        {$line.revision.proposed.purchase_price|string_format:"%.2f"} {$line.currency|escape:'html':'UTF-8'}
                      </li>
                      <li>
                        {l s='Lead time' d='Modules.Twizasolidarity.Shop'}:
                        {$line.revision.proposed.preparation_days_min|intval}–{$line.revision.proposed.preparation_days_max|intval}
                        {l s='days' d='Modules.Twizasolidarity.Shop'}
                      </li>
                      <li>
                        {l s='Order quantity' d='Modules.Twizasolidarity.Shop'}:
                        {l s='from %min%' sprintf=['%min%' => $line.revision.proposed.minimum_quantity|intval] d='Modules.Twizasolidarity.Shop'}
                        {if $line.revision.proposed.maximum_quantity !== null}
                          {l s='up to %max%' sprintf=['%max%' => $line.revision.proposed.maximum_quantity|intval] d='Modules.Twizasolidarity.Shop'}
                        {/if}
                      </li>
                      <li>
                        {if $ts_view.intermediary}{l s='Supply capacity' d='Modules.Twizasolidarity.Shop'}{else}{l s='Production capacity' d='Modules.Twizasolidarity.Shop'}{/if}:
                        {if $line.revision.proposed.production_capacity_quantity === null}
                          {l s='not stated' d='Modules.Twizasolidarity.Shop'}
                        {else}
                          {$line.revision.proposed.production_capacity_quantity|intval}
                          / {$ts_messaging.periods[$line.revision.proposed.production_capacity_period]|default:$line.revision.proposed.production_capacity_period|escape:'html':'UTF-8'}
                        {/if}
                      </li>
                      <li>
                        {l s='Supply mode' d='Modules.Twizasolidarity.Shop'}:
                        {$ts_messaging.supply_modes[$line.revision.proposed.default_supply_mode]|default:$line.revision.proposed.default_supply_mode|escape:'html':'UTF-8'}
                      </li>
                    </ul>

                    {if $line.revision.base_moved}
                      <p class="ts-space__proposal-warning" role="status">
                        {l s='TWIZA has changed this offer since you prepared this proposal. TWIZA will ask you to prepare a new one.' d='Modules.Twizasolidarity.Shop'}
                      </p>
                    {/if}

                    {if $line.may.submit || $line.may.withdraw}
                      <form class="ts-space__form" method="post"
                            action="{$ts_action_url|escape:'html':'UTF-8'}">
                        <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
                        <input type="hidden" name="ts_revision_id" value="{$line.revision.id|intval}">
                        {if $line.may.submit}
                          <button type="submit" name="ts_revision_action" value="submit"
                                  class="ts-space__button">
                            {l s='Send to TWIZA for review' d='Modules.Twizasolidarity.Shop'}
                          </button>
                        {/if}
                        {if $line.may.withdraw}
                          <button type="submit" name="ts_revision_action" value="withdraw"
                                  class="ts-space__button ts-space__button--quiet">
                            {l s='Withdraw this proposal' d='Modules.Twizasolidarity.Shop'}
                          </button>
                        {/if}
                      </form>
                    {/if}

                    {if $line.may.edit}
                      <details class="ts-fold">
                        <summary class="ts-space__button ts-space__button--quiet">{l s='Edit your draft' d='Modules.Twizasolidarity.Shop'}</summary>
                        {include file='module:twizasolidarity/views/templates/front/_revision-form.tpl'
                                 line=$line
                                 action='update'
                                 values=$line.revision.proposed
                                 legend={l s='Edit your draft' d='Modules.Twizasolidarity.Shop'}}
                      </details>
                    {/if}
                  </div>

                {elseif $line.may.create}
                  {* 2026-10-11 — folded behind its button: five offers drew five
                     open forms of nine boxes each, 6 271px for five lines. *}
                  <details class="ts-fold">
                    <summary class="ts-space__button ts-space__button--quiet">{l s='Propose different terms' d='Modules.Twizasolidarity.Shop'}</summary>
                    {include file='module:twizasolidarity/views/templates/front/_revision-form.tpl'
                             line=$line
                             action='create'
                             values=$line
                             legend={l s='Propose different terms' d='Modules.Twizasolidarity.Shop'}}
                  </details>
                {/if}

              </td>
            </tr>
          {/if}
        {/foreach}
      </tbody>
    </table>
  </div>

  <p class="ts-space__footnote">
    {l s='"Recorded status" is what TWIZA has agreed with you. "Can supply today" also takes into account whether the product is currently on sale.' d='Modules.Twizasolidarity.Shop'}
  </p>

  <p class="ts-space__footnote">
    {l s='You can propose different terms at any time. Nothing you propose changes what is in force: TWIZA reviews it first, and until then your offer keeps supplying under the terms above.' d='Modules.Twizasolidarity.Shop'}
  </p>

{/if}

{* ADR-309 — who makes each product, for a revendeur or an agrégateur. The
   maker is written on the offer by TWIZA once it has checked the declaration
   — a revendeur's with an invoice or a purchase note; an agrégateur's names a
   producer of its network (ADR-321). It is TWIZA's record of supply: the
   product page never names a maker (owner, 2026-09-30). *}
{if $ts_view.offers.makers}
  <h3 class="ts-space__subtitle-h">{l s='Who makes each of your products' d='Modules.Twizasolidarity.Shop'}</h3>
  <div class="ts-space__tablewrap">
    <table class="ts-space__table">
      <thead><tr>
        <th scope="col">{l s='Product' d='Modules.Twizasolidarity.Shop'}</th>
        <th scope="col">{l s='Maker recorded by TWIZA' d='Modules.Twizasolidarity.Shop'}</th>
        <th scope="col">{l s='Your latest declaration' d='Modules.Twizasolidarity.Shop'}</th>
      </tr></thead>
      <tbody>
        {foreach from=$ts_view.offers.makers item=m}
          <tr>
            <td data-label="{l s='Product' d='Modules.Twizasolidarity.Shop'}">{$m.product_name|escape:'html':'UTF-8'}<br><small>{$m.code|escape:'html':'UTF-8'}</small></td>
            <td data-label="{l s='Maker recorded by TWIZA' d='Modules.Twizasolidarity.Shop'}">{if $m.maker_verified_at}<span dir="auto">{$m.maker_name|escape:'html':'UTF-8'}</span>{if $m.type_label} · {$m.type_label|escape:'html':'UTF-8'}{/if}{else}&mdash;{/if}</td>
            <td data-label="{l s='Your latest declaration' d='Modules.Twizasolidarity.Shop'}">{if $m.declaration_code}<span dir="auto">{$m.declared_maker|escape:'html':'UTF-8'}</span> · <span class="ts-space__state{if $m.declaration_status == 'submitted'} ts-space__state--open{/if}">{$m.declaration_label|escape:'html':'UTF-8'}</span>{if $m.review_reason}<br><small dir="auto">{$m.review_reason|escape:'html':'UTF-8'}</small>{/if}{else}&mdash;{/if}</td>
          </tr>
        {/foreach}
      </tbody>
    </table>
  </div>

  {if $ts_view.offers.may_declare_maker}
    <form class="ts-space__form ts-space__form--block" method="post" enctype="multipart/form-data" action="{$ts_action_url|escape:'html':'UTF-8'}">
      <h4 class="ts-space__subtitle-h">{l s='Declare the maker of a product' d='Modules.Twizasolidarity.Shop'}</h4>
      <p class="ts-space__hint">{if $ts_view.offers.network}{l s='TWIZA records which producer of your network makes each product. Choose it, say how it is made; a proof is optional.' d='Modules.Twizasolidarity.Shop'}{else}{l s='TWIZA records who makes each product it buys from you. Name the workshop, artisan or producer, say how it is made, and attach the proof of where it comes from.' d='Modules.Twizasolidarity.Shop'}{/if}</p>
      <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
      <input type="hidden" name="section" value="offers">
      <input type="hidden" name="ts_thread_key" value="{$ts_thread_key|escape:'html':'UTF-8'}">
      <div class="ts-space__field">
        <label for="ts_maker_offer">{l s='Product' d='Modules.Twizasolidarity.Shop'}</label>
        <select id="ts_maker_offer" name="ts_maker_offer" required>
          <option value="">—</option>
          {foreach from=$ts_view.offers.makers item=m}<option value="{$m.id_offer|intval}">{$m.product_name|escape:'html':'UTF-8'} ({$m.code|escape:'html':'UTF-8'})</option>{/foreach}
        </select>
      </div>
      <div class="ts-space__field">
        <label for="{if $ts_view.offers.network}ts_maker_partner{else}ts_maker_name{/if}">{l s='Who makes it?' d='Modules.Twizasolidarity.Shop'}</label>
        {if $ts_view.offers.network}
          <select id="ts_maker_partner" name="ts_maker_partner" required>
            {foreach from=$ts_view.offers.network item=n}<option value="{$n.id_producer|intval}">{$n.name|escape:'html':'UTF-8'} ({$n.code|escape:'html':'UTF-8'})</option>{/foreach}
          </select>
        {else}
          <input id="ts_maker_name" name="ts_maker_name" type="text" maxlength="160" required dir="auto">
        {/if}
      </div>
      <div class="ts-space__field">
        <label for="ts_maker_locality">{l s='Where (optional)' d='Modules.Twizasolidarity.Shop'}</label>
        <input id="ts_maker_locality" name="ts_maker_locality" type="text" maxlength="120" dir="auto">
      </div>
      <div class="ts-space__field">
        <span class="ts-space__field-legend">{l s='How it is made' d='Modules.Twizasolidarity.Shop'}</span>
        {foreach from=$ts_view.offers.type_options key=k item=label}
          <label class="ts-profile__choice"><input type="radio" name="ts_maker_type" value="{$k|escape:'html':'UTF-8'}" required> {$label|escape:'html':'UTF-8'}</label>
        {/foreach}
      </div>
      <div class="ts-space__field">
        <label for="ts_maker_proof">{l s='Proof of provenance (invoice or purchase note — PDF, JPG or PNG, 10 MB at most)' d='Modules.Twizasolidarity.Shop'}</label>
        <input id="ts_maker_proof" name="ts_maker_proof" type="file" accept=".pdf,.jpg,.jpeg,.png"{if !$ts_view.offers.network} required{/if}>
      </div>
      <div class="ts-space__field">
        <label for="ts_maker_note">{l s='A word for TWIZA (optional)' d='Modules.Twizasolidarity.Shop'}</label>
        <textarea id="ts_maker_note" name="ts_maker_note" rows="2" maxlength="1000" dir="auto"></textarea>
      </div>
      <button type="submit" name="ts_revision_action" value="maker_declare" class="ts-space__button">{l s='Send the declaration' d='Modules.Twizasolidarity.Shop'}</button>
    </form>
  {/if}
{/if}
