{*
 * The overview — the landing section.
 *
 * Four figures and what is not here yet. Every figure comes from the shell, so
 * this section costs nothing beyond the page it sits on: five queries, against
 * the eighty-three every load used to cost.
 *
 * The three « not available yet » lines were four, and three of them announced
 * as unavailable things the space had since gained. A page that tells a
 * cooperative it cannot do what it can do is worse than a silent one.
 *}
<div class="ts-space__stats" role="list">
  <div class="ts-space__stat" role="listitem">
    <span class="ts-space__stat-value">{$ts_view.offers.total|intval}</span>
    <span class="ts-space__stat-label">{l s='Your product offers' d='Modules.Twizasolidarity.Shop'}</span>
  </div>
  <div class="ts-space__stat" role="listitem">
    <span class="ts-space__stat-value">{$ts_view.offers.supply_ready|intval}</span>
    <span class="ts-space__stat-label">{l s='Ready to supply today' d='Modules.Twizasolidarity.Shop'}</span>
  </div>
  <div class="ts-space__stat" role="listitem">
    <span class="ts-space__stat-value">{$ts_view.stock.units|intval}</span>
    <span class="ts-space__stat-label">{l s='Units recorded in the TWIZA ledger' d='Modules.Twizasolidarity.Shop'}</span>
  </div>
  <div class="ts-space__stat" role="listitem">
    <span class="ts-space__stat-value">{$ts_view.orders.open|intval}</span>
    <span class="ts-space__stat-label">{l s='Open supply requests' d='Modules.Twizasolidarity.Shop'}</span>
  </div>
</div>

<p class="ts-space__footnote">
  {l s='"Ready to supply today" counts your offers that could serve a customer right now. It is not a stock figure, and production capacity is never counted as stock.' d='Modules.Twizasolidarity.Shop'}
</p>

<div class="ts-space__note ts-space__note--muted">
  <h3 class="ts-space__note-title">{l s='What you can do here' d='Modules.Twizasolidarity.Shop'}</h3>
  <p>{l s='Everything else is arranged with your TWIZA contact.' d='Modules.Twizasolidarity.Shop'}</p>
  <ul class="ts-space__todo">
    <li>{l s='Seeing what you are owed — not available yet.' d='Modules.Twizasolidarity.Shop'}</li>
    <li>{l s='Accepting or declining a request yourself — not available yet.' d='Modules.Twizasolidarity.Shop'}</li>
  </ul>
</div>
