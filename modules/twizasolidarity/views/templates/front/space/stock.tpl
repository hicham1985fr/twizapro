{*
 * Your stock at TWIZA.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THREE NUMBERS THAT ARE NEVER ADDED.                                   │
 * │                                                                        │
 * │  COUNTED is what the TWIZA ledger records, derived from movements.     │
 * │  IN TRANSIT is what the cooperative declared and nobody has opened a   │
 * │  box to confirm. SELLABLE is what is left after orders in progress,    │
 * │  and after expired, closed and quarantined stock has been set aside.   │
 * │                                                                        │
 * │  A combined total would be the most requested column on this page and  │
 * │  the most misleading.                                                  │
 * └────────────────────────────────────────────────────────────────────────┘
 *}
{if $ts_view.stock.units == 0}
  <p class="ts-space__empty">
    {l s='TWIZA is not currently holding any of your stock.' d='Modules.Twizasolidarity.Shop'}
  </p>
{else}
  <p class="ts-space__lede">
    {l s='%units% units across %batches% batches, held in %locations% storage locations.' sprintf=['%units%' => $ts_view.stock.units, '%batches%' => $ts_view.stock.batches, '%locations%' => $ts_view.stock.locations] d='Modules.Twizasolidarity.Shop'}
  </p>
{/if}

{if $ts_view.inventory.granted}

  {if $ts_view.inventory.physical|@count == 0 && $ts_view.inventory.in_transit|@count == 0}
    {if $ts_view.stock.units != 0}
      <p class="ts-space__empty">
        {l s='TWIZA is holding none of your stock, and nothing of yours is on its way.' d='Modules.Twizasolidarity.Shop'}
      </p>
    {/if}
  {else}
    <p>
      {l s='%physical% units counted at TWIZA across %points% sales point(s). %transit% units declared as sent and not yet counted.' sprintf=['%physical%' => $ts_view.inventory.physical_units, '%points%' => $ts_view.inventory.points, '%transit%' => $ts_view.inventory.in_transit_units] d='Modules.Twizasolidarity.Shop'}
    </p>
    <p>
      {l s='%sellable% units can be sold online right now. %reserved% units are held by orders in progress.' sprintf=['%sellable%' => $ts_view.inventory.sellable_units, '%reserved%' => $ts_view.inventory.reserved_units] d='Modules.Twizasolidarity.Shop'}
    </p>

    {if $ts_view.inventory.has_oversell}
      {* More is held than exists. Shown, not rounded away — the floored public
         figure cannot express it, which is exactly why the raw one is kept. *}
      <p class="ts-space__footnote">
        {l s='More units are held by orders than are currently in stock for one of your products. TWIZA has been notified; you do not need to do anything.' d='Modules.Twizasolidarity.Shop'}
      </p>
    {/if}

    {if $ts_view.inventory.has_negative}
      {* Surfaced, never smoothed: a negative balance is a ledger integrity
         problem, and hiding it on the one screen somebody might notice it on
         would be the worst possible place to be tidy. *}
      <p class="ts-space__footnote">
        {l s='One of these balances is negative. That is a stock-record problem at TWIZA, not something you need to correct — please tell us about it.' d='Modules.Twizasolidarity.Shop'}
      </p>
    {/if}

    {if $ts_view.inventory.physical|@count > 0}
      <div class="ts-space__tablewrap">
        <table class="ts-space__table">
          <thead>
            <tr>
              <th scope="col">{l s='Product' d='Modules.Twizasolidarity.Shop'}</th>
              <th scope="col">{l s='Sales point' d='Modules.Twizasolidarity.Shop'}</th>
              <th scope="col">{l s='Counted at TWIZA' d='Modules.Twizasolidarity.Shop'}</th>
              <th scope="col">{l s='Sellable online' d='Modules.Twizasolidarity.Shop'}</th>
            </tr>
          </thead>
          <tbody>
            {foreach from=$ts_view.inventory.physical item=row}
              <tr>
                <td class="ts-space__cell-title" data-label="{l s='Product' d='Modules.Twizasolidarity.Shop'}">{$row.product_name|escape:'html':'UTF-8'}</td>
                <td data-label="{l s='Sales point' d='Modules.Twizasolidarity.Shop'}"><bdi class="ts-space__code">{$row.sales_point_code|escape:'html':'UTF-8'}</bdi></td>
                <td data-label="{l s='Counted at TWIZA' d='Modules.Twizasolidarity.Shop'}">{$row.physical_quantity|intval}</td>
                {* Looked up per row rather than assumed equal to the physical
                   figure: eligibility already removed closed, expired and
                   quarantined stock, so the two differ. *}
                <td data-label="{l s='Sellable online' d='Modules.Twizasolidarity.Shop'}">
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
      </div>
    {/if}

    {if $ts_view.inventory.in_transit|@count > 0}
      <h3 class="ts-space__subtitle-h">{l s='Declared as sent, not yet counted' d='Modules.Twizasolidarity.Shop'}</h3>
      <div class="ts-space__tablewrap">
        <table class="ts-space__table">
          <thead>
            <tr>
              <th scope="col">{l s='Product' d='Modules.Twizasolidarity.Shop'}</th>
              <th scope="col">{l s='Sales point' d='Modules.Twizasolidarity.Shop'}</th>
              <th scope="col">{l s='Declared' d='Modules.Twizasolidarity.Shop'}</th>
            </tr>
          </thead>
          <tbody>
            {foreach from=$ts_view.inventory.in_transit item=row}
              <tr>
                <td class="ts-space__cell-title" data-label="{l s='Product' d='Modules.Twizasolidarity.Shop'}">{$row.product_name|escape:'html':'UTF-8'}</td>
                <td data-label="{l s='Sales point' d='Modules.Twizasolidarity.Shop'}"><bdi class="ts-space__code">{$row.sales_point_code|escape:'html':'UTF-8'}</bdi></td>
                <td data-label="{l s='Declared' d='Modules.Twizasolidarity.Shop'}">{$row.declared_quantity|intval}</td>
              </tr>
            {/foreach}
          </tbody>
        </table>
      </div>
    {/if}
  {/if}

{/if}

<p class="ts-space__footnote">
  {l s='Counted, in transit and sellable are three different numbers and are never added together. Sellable is what is left after orders in progress, and after stock that is expired, closed or quarantined has been set aside.' d='Modules.Twizasolidarity.Shop'}
</p>
