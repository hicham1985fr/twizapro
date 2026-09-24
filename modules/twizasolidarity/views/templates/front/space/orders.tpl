{*
 * What TWIZA has asked you to supply.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A REQUEST TO SUPPLY, NOT A CUSTOMER'S ORDER.                          │
 * │                                                                        │
 * │  Under `twiza_stock` the cooperative never ships to a buyer: goods go  │
 * │  to a TWIZA sales point and TWIZA fulfils from there. So this table    │
 * │  says what was asked of THEM and nothing about who is waiting for it — │
 * │  no name, no address, no phone, no order number. The reference is the  │
 * │  assignment's own fingerprint, which is not a sequence anyone can walk.│
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The price and the delay are the ones agreed WHEN the line was assigned, not
 * what the offer says today. Showing today's terms would quietly restate what
 * was agreed.
 *}
{if !$ts_view.orders.available}

  <p class="ts-space__empty">
    {l s='Supply requests are not available for your cooperative.' d='Modules.Twizasolidarity.Shop'}
  </p>

{elseif $ts_view.orders.lines|@count == 0}

  <p class="ts-space__empty">
    {l s='Nothing has been asked of you yet. A request appears here the moment TWIZA assigns one of its order lines to you.' d='Modules.Twizasolidarity.Shop'}
  </p>

{else}

  <div class="ts-space__tablewrap">
    <table class="ts-space__table">
      <thead>
        <tr>
          <th scope="col">{l s='Reference' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='Product' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='Quantity' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='Agreed price' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='Agreed delay' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='Asked on' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='State' d='Modules.Twizasolidarity.Shop'}</th>
        </tr>
      </thead>
      <tbody>
        {foreach from=$ts_view.orders.lines item=line}
          <tr>
            <td data-label="{l s='Reference' d='Modules.Twizasolidarity.Shop'}">
              <code class="ts-space__code">{$line.reference|escape:'html':'UTF-8'}</code>
            </td>
            <td data-label="{l s='Product' d='Modules.Twizasolidarity.Shop'}">
              {$line.product|escape:'html':'UTF-8'}
              {if $line.offer_code}
                <br><small>{$line.offer_code|escape:'html':'UTF-8'}</small>
              {/if}
            </td>
            <td data-label="{l s='Quantity' d='Modules.Twizasolidarity.Shop'}">{$line.quantity|intval}</td>
            <td data-label="{l s='Agreed price' d='Modules.Twizasolidarity.Shop'}">
              {if $line.price > 0}
                {$line.price|string_format:'%.2f'} {$line.currency|escape:'html':'UTF-8'}
              {else}
                &mdash;
              {/if}
            </td>
            <td data-label="{l s='Agreed delay' d='Modules.Twizasolidarity.Shop'}">
              {if $line.lead_min === null || $line.lead_max === null}
                &mdash;
              {else}
                {l s='%min% to %max% days' sprintf=['%min%' => $line.lead_min, '%max%' => $line.lead_max] d='Modules.Twizasolidarity.Shop'}
              {/if}
            </td>
            <td data-label="{l s='Asked on' d='Modules.Twizasolidarity.Shop'}">
              {$line.requested_at|substr:0:10|escape:'html':'UTF-8'}
            </td>
            <td data-label="{l s='State' d='Modules.Twizasolidarity.Shop'}">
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
  </div>

{/if}

<p class="ts-space__footnote">
  {l s='You send the goods to TWIZA, not to the customer. This page never shows who ordered — that stays with TWIZA.' d='Modules.Twizasolidarity.Shop'}
</p>
