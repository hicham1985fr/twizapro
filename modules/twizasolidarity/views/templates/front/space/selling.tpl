{*
 * Selling for TWIZA (ADR-315) — for revendeurs.
 *
 * The owner (2026-09-30): the revendeur is both supplier and seller; it is
 * paid a percentage of the online orders its link brings, once delivered,
 * recorded on its statements when its agreement provides it; it sees the
 * NUMBERS of those orders, never the customer. The link works on any TWIZA
 * page, for any product. Owners only: what the link brings is money.
 *}
{if !$ts_view.selling.may_view}
  <p class="ts-space__empty">{l s='Selling is handled by the owners of this space.' d='Modules.Twizasolidarity.Shop'}</p>
{else}
  <h3 class="ts-space__subtitle-h">{l s='Your selling link' d='Modules.Twizasolidarity.Shop'}</h3>
  {if $ts_view.selling.link}
    {if $ts_view.selling.link.disabled_at}
      <p class="ts-space__card-text"><strong>{l s='TWIZA has disabled your link.' d='Modules.Twizasolidarity.Shop'}</strong>{if $ts_view.selling.link.disable_reason} <span dir="auto">{$ts_view.selling.link.disable_reason|escape:'html':'UTF-8'}</span>{/if}</p>
    {else}
      <div class="ts-space__card">
        <p class="ts-space__card-text">{l s='Your code' d='Modules.Twizasolidarity.Shop'}: <bdi class="ts-space__card-code">{$ts_view.selling.link.code|escape:'html':'UTF-8'}</bdi></p>
        <div class="ts-space__field">
          <label for="ts_sell_home">{l s='A link to the TWIZA shop' d='Modules.Twizasolidarity.Shop'}</label>
          <input id="ts_sell_home" type="text" readonly dir="ltr" value="{$ts_view.selling.home_url|escape:'html':'UTF-8'}">
        </div>
        <p class="ts-space__footnote">{l s='Add « ?tw=%code% » to any TWIZA page you share. An order placed within 30 days of following your link is counted as yours — not an order you place yourself.' sprintf=['%code%' => $ts_view.selling.link.code] d='Modules.Twizasolidarity.Shop'}</p>
      </div>
    {/if}
  {elseif $ts_view.selling.may_create}
    <form class="ts-space__form" method="post" action="{$ts_action_url|escape:'html':'UTF-8'}">
      <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
      <input type="hidden" name="section" value="selling">
      <p class="ts-space__card-text">{l s='Ask for your selling link: a code that follows the customers you send to TWIZA. The commission on the orders it brings is set in your agreement.' d='Modules.Twizasolidarity.Shop'}</p>
      <button type="submit" name="ts_revision_action" value="seller_link_create" class="ts-space__button">{l s='Get my selling link' d='Modules.Twizasolidarity.Shop'}</button>
    </form>
  {/if}

  {if $ts_view.selling.link && !$ts_view.selling.link.disabled_at}
    <h3 class="ts-space__subtitle-h">{l s='Products to share' d='Modules.Twizasolidarity.Shop'}</h3>
    <form class="ts-space__form" method="get" action="{$ts_action_url|escape:'html':'UTF-8'}">
      <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
      <input type="hidden" name="section" value="selling">
      <div class="ts-space__field">
        <label for="ts_sell_q">{l s='Find a product by name' d='Modules.Twizasolidarity.Shop'}</label>
        <input id="ts_sell_q" name="q" type="search" maxlength="60" dir="auto" value="{$ts_view.selling.search|escape:'html':'UTF-8'}">
      </div>
      <button type="submit" class="ts-space__button ts-space__button--quiet">{l s='Search' d='Modules.Twizasolidarity.Shop'}</button>
    </form>
    {if $ts_view.selling.kit}
      <ul class="ts-space__cards">
        {foreach from=$ts_view.selling.kit item=p}
          <li class="ts-space__card ts-space__card--kit">
            {if $p.image}<img class="ts-space__kit-image" src="{$p.image|escape:'html':'UTF-8'}" alt="{$p.name|escape:'html':'UTF-8'}" loading="lazy" width="120" height="120">{/if}
            <div>
              <h4 class="ts-space__card-title" dir="auto">{$p.name|escape:'html':'UTF-8'}</h4>
              {if $p.summary}<p class="ts-space__card-text" dir="auto">{$p.summary|truncate:180:'…'|escape:'html':'UTF-8'}</p>{/if}
              <input type="text" readonly dir="ltr" aria-label="{l s='Link to share' d='Modules.Twizasolidarity.Shop'}" value="{$p.share_url|escape:'html':'UTF-8'}">
              {if $p.image}<a class="ts-space__link" href="{$p.image|escape:'html':'UTF-8'}" target="_blank" rel="noopener">{l s='The picture' d='Modules.Twizasolidarity.Shop'}</a>{/if}
            </div>
          </li>
        {/foreach}
      </ul>
    {else}
      <p class="ts-space__empty">{l s='No product matches this name.' d='Modules.Twizasolidarity.Shop'}</p>
    {/if}
  {/if}

  <h3 class="ts-space__subtitle-h">{l s='Orders your link brought' d='Modules.Twizasolidarity.Shop'}</h3>
  {if $ts_view.selling.orders}
    <p class="ts-space__card-text">
      {l s='Orders' d='Modules.Twizasolidarity.Shop'}: {$ts_view.selling.totals.orders|intval} ·
      {l s='Value' d='Modules.Twizasolidarity.Shop'}: <span class="ts-money">{$ts_view.selling.totals.value_text|escape:'html':'UTF-8'}</span> ·
      {l s='Commission recorded' d='Modules.Twizasolidarity.Shop'}: <span class="ts-money">{$ts_view.selling.totals.commission_text|escape:'html':'UTF-8'}</span>
    </p>
    <table class="ts-space__table">
      <thead><tr>
        <th scope="col">{l s='Date' d='Modules.Twizasolidarity.Shop'}</th>
        <th scope="col">{l s='Order' d='Modules.Twizasolidarity.Shop'}</th>
        <th scope="col">{l s='Quantity' d='Modules.Twizasolidarity.Shop'}</th>
        <th scope="col">{l s='Value' d='Modules.Twizasolidarity.Shop'}</th>
        <th scope="col">{l s='State' d='Modules.Twizasolidarity.Shop'}</th>
        <th scope="col">{l s='Commission' d='Modules.Twizasolidarity.Shop'}</th>
      </tr></thead>
      <tbody>
        {foreach from=$ts_view.selling.orders item=o}
          <tr>
            <td class="ts-space__cell-title" data-label="{l s='Date' d='Modules.Twizasolidarity.Shop'}"><bdi>{$o.attributed_at|truncate:10:''|escape:'html':'UTF-8'}</bdi></td>
            <td data-label="{l s='Order' d='Modules.Twizasolidarity.Shop'}"><bdi>{$o.reference|escape:'html':'UTF-8'}</bdi></td>
            <td data-label="{l s='Quantity' d='Modules.Twizasolidarity.Shop'}">{$o.quantity|intval}</td>
            <td data-label="{l s='Value' d='Modules.Twizasolidarity.Shop'}" class="ts-money">{$o.value_text|escape:'html':'UTF-8'}</td>
            <td data-label="{l s='State' d='Modules.Twizasolidarity.Shop'}">{$o.state_name|escape:'html':'UTF-8'}</td>
            <td data-label="{l s='Commission' d='Modules.Twizasolidarity.Shop'}" class="ts-money">{if $o.commission_text}{$o.commission_text|escape:'html':'UTF-8'}{else}—{/if}</td>
          </tr>
        {/foreach}
      </tbody>
    </table>
  {else}
    <p class="ts-space__empty">{l s='No order has come through your link yet.' d='Modules.Twizasolidarity.Shop'}</p>
  {/if}
  <p class="ts-space__footnote">{l s='You see the numbers of these orders, never the customer. The commission is earned when an order is delivered, on its products after discounts, and cancelled if the order is later cancelled or refunded.' d='Modules.Twizasolidarity.Shop'}</p>
{/if}
