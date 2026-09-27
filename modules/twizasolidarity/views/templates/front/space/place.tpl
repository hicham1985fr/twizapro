{*
 * Your sales point — the vendeur exposant's or the exploitant's section.
 *
 * The point(s) whose `operator_partner_id` names this partner: what is
 * sellable on the shelves (AvailabilityService — the one sellability figure,
 * the same the kiosk and the counter read) and how many counter sales it
 * recorded in thirty days. Counts only: what the sales were worth is the
 * commission conversation the owner deferred.
 *}
{if $ts_view.place.points}
  {foreach from=$ts_view.place.points item=pt}
    <div class="ts-space__note">
      <h3 class="ts-space__note-title" dir="auto">{$pt.name|escape:'html':'UTF-8'}</h3>
      <p class="ts-space__footnote">{$pt.code|escape:'html':'UTF-8'}{if $pt.city_name} · {$pt.city_name|escape:'html':'UTF-8'}{/if}</p>
      <div class="ts-space__stats" role="list">
        <div class="ts-space__stat" role="listitem">
          <span class="ts-space__stat-value">{$pt.sellable_products|intval}</span>
          <span class="ts-space__stat-label">{l s='Products on the shelves' d='Modules.Twizasolidarity.Shop'}</span>
        </div>
        <div class="ts-space__stat" role="listitem">
          <span class="ts-space__stat-value">{$pt.sellable_units|intval}</span>
          <span class="ts-space__stat-label">{l s='Units available to sell' d='Modules.Twizasolidarity.Shop'}</span>
        </div>
        <div class="ts-space__stat" role="listitem">
          <span class="ts-space__stat-value">{$pt.sales.count|intval}</span>
          <span class="ts-space__stat-label">{l s='Counter sales in the last 30 days' d='Modules.Twizasolidarity.Shop'}</span>
        </div>
      </div>
      {if $pt.sales.last}
        <p class="ts-space__footnote">{l s='Last sale recorded:' d='Modules.Twizasolidarity.Shop'} {$pt.sales.last|date_format:'%Y-%m-%d'}</p>
      {/if}
    </div>
  {/foreach}
{else}
  <p class="ts-space__empty">{l s='No sales point is assigned to you yet. TWIZA links your point to your account.' d='Modules.Twizasolidarity.Shop'}</p>
{/if}
