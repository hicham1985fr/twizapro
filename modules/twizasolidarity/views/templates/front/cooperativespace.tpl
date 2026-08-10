{*
 * TWIZA Solidarity — the cooperative area (SSP-2).
 *
 * Read-only. There is no <form>, no <button> that submits, and no control that
 * changes anything — topic 598 asserts that against this file.
 *
 * No business logic here either. "Can this offer actually supply today" is
 * decided in CooperativeSpaceReadModel and arrives as a boolean; the template
 * only chooses a word for it.
 *
 * Features that do not exist yet are stated as sentences, never as disabled
 * buttons. A greyed-out control is a promise; a sentence is a fact.
 *}
{extends file='page.tpl'}

{block name='page_title'}
  {l s='Cooperative area' d='Modules.Twizasolidarity.Shop'}
{/block}

{block name='page_content'}
<div class="ts-space{if $ts_is_rtl} ts-space--rtl{/if}">

  {if !$ts_granted}

    {* ─────────── Refused, and told why ─────────── *}
    <div class="ts-space__notice ts-space__notice--denied" role="status">
      <p>{$ts_denied_message|escape:'html':'UTF-8'}</p>
      <p>
        <a class="ts-space__link" href="{$ts_account_url|escape:'html':'UTF-8'}">
          {l s='Back to your account' d='Modules.Twizasolidarity.Shop'}
        </a>
      </p>
    </div>

  {else}

    {assign var=ident value=$ts_view.identity}

    {* ─────────── Who you are here ─────────── *}
    <section class="ts-space__header">
      <h1 class="ts-space__title">{$ident.name|escape:'html':'UTF-8'}</h1>
      <p class="ts-space__subtitle">
        <span class="ts-space__code">{$ident.code|escape:'html':'UTF-8'}</span>
        {if $ident.city}<span class="ts-space__place">{$ident.city|escape:'html':'UTF-8'}</span>{/if}
        {if $ident.region}<span class="ts-space__place">{$ident.region|escape:'html':'UTF-8'}</span>{/if}
      </p>

      <ul class="ts-space__badges">
        <li class="ts-space__badge{if $ident.status == 'approved'} is-ok{/if}">
          {l s='Participation' d='Modules.Twizasolidarity.Shop'}:
          {if $ident.status == 'approved'}{l s='approved' d='Modules.Twizasolidarity.Shop'}
          {elseif $ident.status == 'suspended'}{l s='suspended' d='Modules.Twizasolidarity.Shop'}
          {elseif $ident.status == 'pending_review'}{l s='under review' d='Modules.Twizasolidarity.Shop'}
          {elseif $ident.status == 'draft'}{l s='draft' d='Modules.Twizasolidarity.Shop'}
          {else}{l s='archived' d='Modules.Twizasolidarity.Shop'}{/if}
        </li>
        <li class="ts-space__badge{if $ident.verification_status == 'verified'} is-ok{/if}">
          {l s='Verification' d='Modules.Twizasolidarity.Shop'}:
          {if $ident.verification_status == 'verified'}{l s='verified' d='Modules.Twizasolidarity.Shop'}
          {elseif $ident.verification_status == 'pending'}{l s='pending' d='Modules.Twizasolidarity.Shop'}
          {elseif $ident.verification_status == 'rejected'}{l s='rejected' d='Modules.Twizasolidarity.Shop'}
          {elseif $ident.verification_status == 'expired'}{l s='expired' d='Modules.Twizasolidarity.Shop'}
          {else}{l s='not verified' d='Modules.Twizasolidarity.Shop'}{/if}
        </li>
        <li class="ts-space__badge">
          {if $ts_view.membership.is_owner}
            {l s='Your role: owner' d='Modules.Twizasolidarity.Shop'}
          {else}
            {l s='Your role: operator' d='Modules.Twizasolidarity.Shop'}
          {/if}
        </li>
      </ul>
    </section>

    {* ─────────── The numbers ─────────── *}
    <section class="ts-space__grid" aria-label="{l s='Summary' d='Modules.Twizasolidarity.Shop'}">
      <div class="ts-space__stat">
        <span class="ts-space__stat-value">{$ts_view.offers.total|intval}</span>
        <span class="ts-space__stat-label">{l s='Your product offers' d='Modules.Twizasolidarity.Shop'}</span>
      </div>
      <div class="ts-space__stat">
        <span class="ts-space__stat-value">{$ts_view.offers.supply_ready|intval}</span>
        <span class="ts-space__stat-label">{l s='Ready to supply today' d='Modules.Twizasolidarity.Shop'}</span>
      </div>
      <div class="ts-space__stat">
        <span class="ts-space__stat-value">{$ts_view.stock.units|intval}</span>
        <span class="ts-space__stat-label">{l s='Units recorded in the TWIZA ledger' d='Modules.Twizasolidarity.Shop'}</span>
      </div>
      <div class="ts-space__stat">
        <span class="ts-space__stat-value">{$ts_view.team.total|intval}</span>
        <span class="ts-space__stat-label">{l s='People with access' d='Modules.Twizasolidarity.Shop'}</span>
      </div>
    </section>

    {* ─────────── Your offers ─────────── *}
    <section class="ts-space__panel">
      <h2 class="ts-space__panel-title">{l s='Your product offers' d='Modules.Twizasolidarity.Shop'}</h2>

      {if $ts_view.offers.total == 0}
        <p class="ts-space__empty">
          {l s='TWIZA has not recorded any product offer for your cooperative yet. Your TWIZA contact creates the first one with you.' d='Modules.Twizasolidarity.Shop'}
        </p>
      {else}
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
                  <td data-label="{l s='Product' d='Modules.Twizasolidarity.Shop'}">
                    {if $line.product_missing}
                      <em>{l s='This product is no longer in the catalogue' d='Modules.Twizasolidarity.Shop'}</em>
                    {else}
                      {$line.product_name|escape:'html':'UTF-8'}
                    {/if}
                  </td>
                  <td data-label="{l s='Your price' d='Modules.Twizasolidarity.Shop'}">
                    {$line.purchase_price|string_format:"%.2f"} {$line.currency|escape:'html':'UTF-8'}
                  </td>
                  <td data-label="{l s='Lead time' d='Modules.Twizasolidarity.Shop'}">
                    {if $line.preparation_days_max > 0}
                      {l s='%min%–%max% days' sprintf=['%min%' => $line.preparation_days_min, '%max%' => $line.preparation_days_max] d='Modules.Twizasolidarity.Shop'}
                    {else}
                      —
                    {/if}
                  </td>
                  <td data-label="{l s='Recorded status' d='Modules.Twizasolidarity.Shop'}">
                    {if $line.status == 'approved'}{l s='approved' d='Modules.Twizasolidarity.Shop'}
                    {elseif $line.status == 'pending_review'}{l s='under review' d='Modules.Twizasolidarity.Shop'}
                    {elseif $line.status == 'draft'}{l s='draft' d='Modules.Twizasolidarity.Shop'}
                    {elseif $line.status == 'suspended'}{l s='suspended' d='Modules.Twizasolidarity.Shop'}
                    {else}{l s='archived' d='Modules.Twizasolidarity.Shop'}{/if}
                  </td>
                  <td data-label="{l s='Can supply today' d='Modules.Twizasolidarity.Shop'}">
                    {if $line.supply_ready}
                      <span class="ts-space__yes">{l s='Yes' d='Modules.Twizasolidarity.Shop'}</span>
                    {elseif $line.product_withdrawn}
                      <span class="ts-space__no">{l s='No — TWIZA has withdrawn this product' d='Modules.Twizasolidarity.Shop'}</span>
                    {else}
                      <span class="ts-space__no">{l s='No' d='Modules.Twizasolidarity.Shop'}</span>
                    {/if}
                  </td>
                </tr>
              {/foreach}
            </tbody>
          </table>
        </div>

        <p class="ts-space__footnote">
          {l s='"Recorded status" is what TWIZA has agreed with you. "Can supply today" also takes into account whether the product is currently on sale.' d='Modules.Twizasolidarity.Shop'}
        </p>
      {/if}
    </section>

    {* ─────────── Your stock ─────────── *}
    <section class="ts-space__panel">
      <h2 class="ts-space__panel-title">{l s='Your stock at TWIZA' d='Modules.Twizasolidarity.Shop'}</h2>

      {if $ts_view.stock.units == 0}
        <p class="ts-space__empty">
          {l s='TWIZA is not currently holding any of your stock.' d='Modules.Twizasolidarity.Shop'}
        </p>
      {else}
        <p>
          {l s='%units% units across %batches% batches, held in %locations% storage locations.' sprintf=['%units%' => $ts_view.stock.units, '%batches%' => $ts_view.stock.batches, '%locations%' => $ts_view.stock.locations] d='Modules.Twizasolidarity.Shop'}
        </p>
      {/if}

      <p class="ts-space__footnote">
        {l s='This is what the TWIZA ledger records. It is not the same as what a customer can buy right now, and production capacity is never counted as stock.' d='Modules.Twizasolidarity.Shop'}
      </p>
    </section>

    {* ─────────── What is not here yet ─────────── *}
    <section class="ts-space__panel ts-space__panel--muted">
      <h2 class="ts-space__panel-title">{l s='What you can do here' d='Modules.Twizasolidarity.Shop'}</h2>
      <p>
        {l s='This area is read-only for now. Everything below is arranged with your TWIZA contact.' d='Modules.Twizasolidarity.Shop'}
      </p>
      <ul class="ts-space__todo">
        <li>{l s='Editing your offers and submitting them for review — not available yet.' d='Modules.Twizasolidarity.Shop'}</li>
        <li>{l s='Proposing a new product for the TWIZA catalogue — not available yet.' d='Modules.Twizasolidarity.Shop'}</li>
        <li>{l s='Seeing the orders assigned to you — not available yet.' d='Modules.Twizasolidarity.Shop'}</li>
        <li>{l s='Seeing what you are owed — not available yet.' d='Modules.Twizasolidarity.Shop'}</li>
      </ul>
    </section>

    <p class="ts-space__back">
      <a class="ts-space__link" href="{$ts_account_url|escape:'html':'UTF-8'}">
        {l s='Back to your account' d='Modules.Twizasolidarity.Shop'}
      </a>
    </p>

  {/if}

</div>
{/block}
