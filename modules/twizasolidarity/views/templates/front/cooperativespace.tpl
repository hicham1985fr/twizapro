{*
 * TWIZA Solidarity — the cooperative area (SSP-2, extended by SSP-3B).
 *
 * Mostly a window. Since SSP-3B it has one door: a cooperative may PROPOSE new
 * commercial terms for one of its own approved offers. Nothing it posts becomes
 * operational — TWIZA reviews proposals, and that side of it is SSP-4.
 *
 * APPROVED AND PROPOSED ARE NEVER MIXED. The operational numbers stay in the
 * offers table where they have always been; a proposal appears in its own block,
 * labelled, with its own heading. A cooperative that misreads which price is in
 * force has been misled by this file.
 *
 * No business logic here. "Can this offer supply today" and "may this person
 * submit" are both decided in PHP and arrive as booleans; the template only
 * chooses words for them.
 *
 * A control the user may not use is NOT rendered disabled. That rule predates
 * SSP-3B and survives it: a greyed-out button is a promise, a sentence is a
 * fact. `$line.may.*` is the policy's answer, not a guess made here.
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

                {* ─── What TWIZA decided about the last proposal (SSP-4) ───
                   Shown once the pending block has gone, so the page does not
                   fall silent at the moment the answer arrives. The reason is
                   shown; which employee decided is not the cooperative's
                   business. *}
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
                  <tr class="ts-space__proposal-row">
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
                              {l s='Production capacity' d='Modules.Twizasolidarity.Shop'}:
                              {if $line.revision.proposed.production_capacity_quantity === null}
                                {l s='not stated' d='Modules.Twizasolidarity.Shop'}
                              {else}
                                {$line.revision.proposed.production_capacity_quantity|intval}
                                / {$line.revision.proposed.production_capacity_period|escape:'html':'UTF-8'}
                              {/if}
                            </li>
                            <li>
                              {l s='Supply mode' d='Modules.Twizasolidarity.Shop'}:
                              {$line.revision.proposed.default_supply_mode|escape:'html':'UTF-8'}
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
                            {include file='module:twizasolidarity/views/templates/front/_revision-form.tpl'
                                     line=$line
                                     action='update'
                                     values=$line.revision.proposed
                                     legend={l s='Edit your draft' d='Modules.Twizasolidarity.Shop'}}
                          {/if}
                        </div>

                      {elseif $line.may.create}
                        {include file='module:twizasolidarity/views/templates/front/_revision-form.tpl'
                                 line=$line
                                 action='create'
                                 values=$line
                                 legend={l s='Propose different terms' d='Modules.Twizasolidarity.Shop'}}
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



    {* ─────────── Physical stock at TWIZA, and what is on its way ───────────

       TWO COLUMNS THAT ARE NEVER ADDED. `physical` is counted at TWIZA and
       derived from the ledger. `in transit` is what the cooperative declared
       and nobody has opened a box to confirm. A combined total would be the
       most requested column on this page and the most misleading. *}
    {if $ts_view.inventory.granted}
      <section class="ts-space__panel">
        <h2 class="ts-space__panel-title">{l s='Your stock at TWIZA, product by product' d='Modules.Twizasolidarity.Shop'}</h2>

        {if $ts_view.inventory.physical|@count == 0 && $ts_view.inventory.in_transit|@count == 0}
          <p class="ts-space__empty">
            {l s='TWIZA is holding none of your stock, and nothing of yours is on its way.' d='Modules.Twizasolidarity.Shop'}
          </p>
        {else}
          <p>
            {l s='%physical% units counted at TWIZA across %points% sales point(s). %transit% units declared as sent and not yet counted.' sprintf=['%physical%' => $ts_view.inventory.physical_units, '%points%' => $ts_view.inventory.points, '%transit%' => $ts_view.inventory.in_transit_units] d='Modules.Twizasolidarity.Shop'}
          </p>
          <p>
            {l s='%sellable% units can be sold online right now. %reserved% units are held by orders in progress.' sprintf=['%sellable%' => $ts_view.inventory.sellable_units, '%reserved%' => $ts_view.inventory.reserved_units] d='Modules.Twizasolidarity.Shop'}
          </p>

          {if $ts_view.inventory.has_oversell}
            {* More is held than exists. Shown, not rounded away — the floored
               public figure cannot express it, which is exactly why the raw
               one is kept. *}
            <p class="ts-space__footnote">
              {l s='More units are held by orders than are currently in stock for one of your products. TWIZA has been notified; you do not need to do anything.' d='Modules.Twizasolidarity.Shop'}
            </p>
          {/if}

          {if $ts_view.inventory.has_negative}
            {* Surfaced, never smoothed: a negative balance is a ledger
               integrity problem and hiding it on the one screen somebody
               might notice it on would be the worst place to be tidy. *}
            <p class="ts-space__footnote">
              {l s='One of these balances is negative. That is a stock-record problem at TWIZA, not something you need to correct — please tell us about it.' d='Modules.Twizasolidarity.Shop'}
            </p>
          {/if}

          {if $ts_view.inventory.physical|@count > 0}
            <table class="ts-space__table">
              <thead>
                <tr>
                  <th>{l s='Product' d='Modules.Twizasolidarity.Shop'}</th>
                  <th>{l s='Sales point' d='Modules.Twizasolidarity.Shop'}</th>
                  <th>{l s='Counted at TWIZA' d='Modules.Twizasolidarity.Shop'}</th>
                  <th>{l s='Sellable online' d='Modules.Twizasolidarity.Shop'}</th>
                </tr>
              </thead>
              <tbody>
                {foreach from=$ts_view.inventory.physical item=row}
                  <tr>
                    <td>{$row.product_name|escape:'html':'UTF-8'}</td>
                    <td>{$row.sales_point_code|escape:'html':'UTF-8'}</td>
                    <td>{$row.physical_quantity|intval}</td>
                    {* Looked up per row rather than assumed equal to the
                       physical figure: eligibility already removed closed,
                       expired and quarantined stock, so the two differ. *}
                    <td>
                      {assign var=sellableQty value=0}
                      {foreach from=$ts_view.inventory.sellable item=s}
                        {if $s.id_ts_cooperative_product_offer == $row.id_ts_cooperative_product_offer && $s.id_ts_sales_point == $row.id_ts_sales_point}
                          {assign var=sellableQty value=$s.public_sellable}
                        {/if}
                      {/foreach}
                      {$sellableQty|intval}
                    </td>
                  </tr>
                {/foreach}
              </tbody>
            </table>
          {/if}

          {if $ts_view.inventory.in_transit|@count > 0}
            <h3 class="ts-space__panel-title">{l s='Declared as sent, not yet counted' d='Modules.Twizasolidarity.Shop'}</h3>
            <table class="ts-space__table">
              <thead>
                <tr>
                  <th>{l s='Product' d='Modules.Twizasolidarity.Shop'}</th>
                  <th>{l s='Sales point' d='Modules.Twizasolidarity.Shop'}</th>
                  <th>{l s='Declared' d='Modules.Twizasolidarity.Shop'}</th>
                </tr>
              </thead>
              <tbody>
                {foreach from=$ts_view.inventory.in_transit item=row}
                  <tr>
                    <td>{$row.product_name|escape:'html':'UTF-8'}</td>
                    <td>{$row.sales_point_code|escape:'html':'UTF-8'}</td>
                    <td>{$row.declared_quantity|intval}</td>
                  </tr>
                {/foreach}
              </tbody>
            </table>
          {/if}
        {/if}

        <p class="ts-space__footnote">
          {l s='Counted, in transit and sellable are three different numbers and are never added together. Sellable is what is left after orders in progress, and after stock that is expired, closed or quarantined has been set aside.' d='Modules.Twizasolidarity.Shop'}
        </p>
      </section>
    {/if}

    {* ─────────── Dispatches toward TWIZA (P17-D7.1) ───────────

       DECLARED IS NOT RECEIVED. Every quantity in this panel is what the
       cooperative SAID it sent. None of it is added to the stock figure
       above, and nothing here calls a unit available. *}
    {if $ts_view.dispatches.available}
      <section class="ts-space__panel">
        <h2 class="ts-space__panel-title">{l s='Your dispatches to TWIZA' d='Modules.Twizasolidarity.Shop'}</h2>

        {if $ts_view.dispatches.count == 0}
          <p class="ts-space__empty">
            {l s='You have not declared any dispatch yet.' d='Modules.Twizasolidarity.Shop'}
          </p>
        {else}
          <table class="ts-space__table">
            <thead>
              <tr>
                <th>{l s='Reference' d='Modules.Twizasolidarity.Shop'}</th>
                <th>{l s='Destination' d='Modules.Twizasolidarity.Shop'}</th>
                <th>{l s='Declared on' d='Modules.Twizasolidarity.Shop'}</th>
                <th>{l s='State' d='Modules.Twizasolidarity.Shop'}</th>
              </tr>
            </thead>
            <tbody>
              {foreach from=$ts_view.dispatches.rows item=row}
                <tr>
                  {* `point_code` is what `ShipmentRepository::search()` aliases
                     `p.code` to, and this table read `sales_point_code` — the
                     name three OTHER repositories use. The column was blank on
                     every shipment a cooperative has ever declared, and
                     `|default:''` is why nobody saw it: a missing field printed
                     as an empty cell instead of announcing itself.

                     An em dash now, the way `receiving.tpl` writes it, so an
                     absent value looks absent rather than looking like nothing
                     was ever sent anywhere. *}
                  <td>{$row.code|escape:'html':'UTF-8'}</td>
                  <td>{if $row.point_code}{$row.point_code|escape:'html':'UTF-8'}{else}—{/if}</td>
                  <td>{if $row.created_at}{$row.created_at|escape:'html':'UTF-8'}{else}—{/if}</td>
                  <td>{if $row.status}{$row.status|escape:'html':'UTF-8'}{else}—{/if}</td>
                </tr>
              {/foreach}
            </tbody>
          </table>
        {/if}

        <p class="ts-space__footnote">
          {l s='A declared dispatch is what you told TWIZA you sent. It becomes stock only once TWIZA has received and counted it.' d='Modules.Twizasolidarity.Shop'}
        </p>

        {* The button is hidden without the capability as a courtesy. The
           service re-asks on every submit, so hiding it is never the
           protection. *}
        {if $ts_view.dispatches.may_declare}
          <form class="ts-space__form" method="post"
                action="{$ts_action_url|escape:'html':'UTF-8'}">
            <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
            <input type="hidden" name="ts_dispatch_key"
                   value="{$ts_dispatch_key|escape:'html':'UTF-8'}">

            <label for="ts_dispatch_offer_id">{l s='Product' d='Modules.Twizasolidarity.Shop'}</label>
            <select id="ts_dispatch_offer_id" name="ts_dispatch_offer_id" required>
              {foreach from=$ts_dispatch_offers item=offer}
                <option value="{$offer.id_ts_cooperative_product_offer|intval}">
                  {$offer.product_name|default:$offer.code|escape:'html':'UTF-8'}
                </option>
              {/foreach}
            </select>

            <label for="ts_dispatch_point_id">{l s='TWIZA destination' d='Modules.Twizasolidarity.Shop'}</label>
            <select id="ts_dispatch_point_id" name="ts_dispatch_point_id" required>
              {foreach from=$ts_dispatch_points item=point}
                <option value="{$point.id_ts_sales_point|intval}">
                  {$point.code|escape:'html':'UTF-8'}
                </option>
              {/foreach}
            </select>

            <label for="ts_dispatch_quantity">{l s='Quantity sent' d='Modules.Twizasolidarity.Shop'}</label>
            <input id="ts_dispatch_quantity" name="ts_dispatch_quantity" type="number"
                   min="1" step="1" required>

            <button type="submit" name="ts_revision_action" value="dispatch_create"
                    class="btn btn-primary">
              {l s='Declare this dispatch' d='Modules.Twizasolidarity.Shop'}
            </button>
          </form>
        {/if}
      </section>
    {/if}

    {* ─────────── What TWIZA has asked for ───────────

       A REQUEST TO SUPPLY, NOT A CUSTOMER'S ORDER.

       Under `twiza_stock` the cooperative never ships to a buyer: goods go to
       a TWIZA sales point and TWIZA fulfils from there. So this table says
       what was asked of THEM and nothing about who is waiting for it — no
       name, no address, no phone, and no order number. The reference is the
       assignment's own fingerprint, which is not a sequence anyone can walk.

       The price and the delay are the ones agreed WHEN the line was assigned,
       not what the offer says today. *}
    {if $ts_view.orders.available}
      <section class="ts-space__panel">
        <h2 class="ts-space__panel-title">{l s='What TWIZA has asked you to supply' d='Modules.Twizasolidarity.Shop'}</h2>

        {if $ts_view.orders.lines|@count == 0}
          <p class="ts-space__empty">
            {l s='Nothing has been asked of you yet. A request appears here the moment TWIZA assigns one of its order lines to you.' d='Modules.Twizasolidarity.Shop'}
          </p>
        {else}
          <table class="ts-space__table">
            <thead>
              <tr>
                <th>{l s='Reference' d='Modules.Twizasolidarity.Shop'}</th>
                <th>{l s='Product' d='Modules.Twizasolidarity.Shop'}</th>
                <th>{l s='Quantity' d='Modules.Twizasolidarity.Shop'}</th>
                <th>{l s='Agreed price' d='Modules.Twizasolidarity.Shop'}</th>
                <th>{l s='Agreed delay' d='Modules.Twizasolidarity.Shop'}</th>
                <th>{l s='Asked on' d='Modules.Twizasolidarity.Shop'}</th>
                <th>{l s='State' d='Modules.Twizasolidarity.Shop'}</th>
              </tr>
            </thead>
            <tbody>
              {foreach from=$ts_view.orders.lines item=line}
                <tr>
                  <td><code>{$line.reference|escape:'html':'UTF-8'}</code></td>
                  <td>
                    {$line.product|escape:'html':'UTF-8'}
                    {if $line.offer_code}
                      <br><small>{$line.offer_code|escape:'html':'UTF-8'}</small>
                    {/if}
                  </td>
                  <td>{$line.quantity|intval}</td>
                  <td>
                    {if $line.price > 0}
                      {$line.price|string_format:'%.2f'} {$line.currency|escape:'html':'UTF-8'}
                    {else}
                      —
                    {/if}
                  </td>
                  <td>
                    {if $line.lead_min === null || $line.lead_max === null}
                      —
                    {else}
                      {l s='%min% to %max% days' sprintf=['%min%' => $line.lead_min, '%max%' => $line.lead_max] d='Modules.Twizasolidarity.Shop'}
                    {/if}
                  </td>
                  <td>{$line.requested_at|substr:0:10|escape:'html':'UTF-8'}</td>
                  <td>
                    {if $line.is_open}
                      <span class="ts-space__state ts-space__state--open">{l s='To supply' d='Modules.Twizasolidarity.Shop'}</span>
                    {elseif $line.is_done}
                      <span class="ts-space__state ts-space__state--done">{l s='Completed' d='Modules.Twizasolidarity.Shop'}</span>
                    {else}
                      <span class="ts-space__state">{l s='Closed' d='Modules.Twizasolidarity.Shop'}</span>
                    {/if}
                  </td>
                </tr>
              {/foreach}
            </tbody>
          </table>
        {/if}

        <p class="ts-space__footnote">
          {l s='You send the goods to TWIZA, not to the customer. This page never shows who ordered — that stays with TWIZA.' d='Modules.Twizasolidarity.Shop'}
        </p>
      </section>
    {/if}
    {* ─────────── What is not here yet ─────────── *}
    <section class="ts-space__panel ts-space__panel--muted">
      <h2 class="ts-space__panel-title">{l s='What you can do here' d='Modules.Twizasolidarity.Shop'}</h2>
      {* Three of the four lines here announced as "not available yet"
         things this page had since gained: editing an offer, proposing a
         product, and seeing what has been asked of you. A page that tells
         a cooperative it cannot do what it can do is worse than silent. *}
      <p>
        {l s='Everything else is arranged with your TWIZA contact.' d='Modules.Twizasolidarity.Shop'}
      </p>
      <ul class="ts-space__todo">
        <li>{l s='Seeing what you are owed — not available yet.' d='Modules.Twizasolidarity.Shop'}</li>
        <li>{l s='Accepting or declining a request yourself — not available yet.' d='Modules.Twizasolidarity.Shop'}</li>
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
