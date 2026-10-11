{*
 * What you are owed (ADR-302). The DECIDED statements only — a statement
 * TWIZA is still preparing can still change and is not shown. Owners only,
 * as `SETTLEMENT` has been since SSP-1; an operator is told why.
 *
 * Every figure comes from the database; the page formats, it never adds.
 * Nothing here pays: TWIZA pays outside the platform and records it, and the
 * record is what appears under « Payments ».
 *}
{assign var=mo value=$ts_view.money}
{if !$mo.allowed}
  <div class="ts-space__note ts-space__note--muted">
    <p>{l s='Only an owner of your partner account can see what TWIZA owes you. Ask an owner, or TWIZA, if you need a figure.' d='Modules.Twizasolidarity.Shop'}</p>
  </div>
{elseif $mo.current}
  {assign var=st value=$mo.current}
  <p class="ts-space__back-inline"><a class="ts-space__link" href="{$mo.list_url|escape:'html':'UTF-8'}">{l s='All your statements' d='Modules.Twizasolidarity.Shop'}</a></p>

  <h3 class="ts-space__subtitle-h">{l s='Statement' d='Modules.Twizasolidarity.Shop'} <span class="ts-space__code">{$st.code|escape:'html':'UTF-8'}</span></h3>
  <p class="ts-space__footnote">{$st.period_start|date_format:'%Y-%m-%d'} – {$st.period_end|date_format:'%Y-%m-%d'} · {$st.status_label|escape:'html':'UTF-8'} · {$st.payment_label|escape:'html':'UTF-8'}</p>

  <div class="ts-space__stats" role="list">
    <div class="ts-space__stat" role="listitem"><span class="ts-space__stat-label">{l s='Goods' d='Modules.Twizasolidarity.Shop'}</span><span class="ts-space__stat-value ts-money">{$st.gross_amount_text|escape:'html':'UTF-8'}</span></div>
    <div class="ts-space__stat" role="listitem"><span class="ts-space__stat-label">{l s='Commission' d='Modules.Twizasolidarity.Shop'}</span><span class="ts-space__stat-value ts-money">{$st.commission_amount_text|escape:'html':'UTF-8'}</span></div>
    <div class="ts-space__stat" role="listitem"><span class="ts-space__stat-label">{l s='Adjustments' d='Modules.Twizasolidarity.Shop'}</span><span class="ts-space__stat-value ts-money">{$st.adjustment_amount_text|escape:'html':'UTF-8'}</span></div>
    <div class="ts-space__stat" role="listitem"><span class="ts-space__stat-label">{l s='Total owed' d='Modules.Twizasolidarity.Shop'}</span><span class="ts-space__stat-value ts-money">{$st.net_amount_text|escape:'html':'UTF-8'}</span></div>
    <div class="ts-space__stat" role="listitem"><span class="ts-space__stat-label">{l s='Recorded as paid' d='Modules.Twizasolidarity.Shop'}</span><span class="ts-space__stat-value ts-money">{$st.paid_amount_text|escape:'html':'UTF-8'}</span></div>
    <div class="ts-space__stat" role="listitem"><span class="ts-space__stat-label">{l s='Still to pay' d='Modules.Twizasolidarity.Shop'}</span><span class="ts-space__stat-value ts-money">{$st.remaining_amount_text|escape:'html':'UTF-8'}</span></div>
  </div>

  {if $st.lines}
    <h4 class="ts-money__h">{l s='Goods this statement pays for' d='Modules.Twizasolidarity.Shop'}</h4>
    <div class="ts-space__tablewrap"><table class="ts-space__table">
      <thead><tr><th>{l s='Product' d='Modules.Twizasolidarity.Shop'}</th><th>{l s='Quantity' d='Modules.Twizasolidarity.Shop'}</th><th>{l s='Unit price' d='Modules.Twizasolidarity.Shop'}</th><th>{l s='Amount' d='Modules.Twizasolidarity.Shop'}</th><th>{l s='Date' d='Modules.Twizasolidarity.Shop'}</th></tr></thead>
      <tbody>
        {foreach from=$st.lines item=l}
          <tr>
            <td class="ts-space__cell-title" data-label="{l s='Product' d='Modules.Twizasolidarity.Shop'}" dir="auto">{$l.product_name|escape:'html':'UTF-8'}</td>
            <td data-label="{l s='Quantity' d='Modules.Twizasolidarity.Shop'}">{$l.quantity|intval}</td>
            <td data-label="{l s='Unit price' d='Modules.Twizasolidarity.Shop'}" class="ts-money">{$l.unit_text|escape:'html':'UTF-8'}</td>
            <td data-label="{l s='Amount' d='Modules.Twizasolidarity.Shop'}" class="ts-money">{$l.amount_text|escape:'html':'UTF-8'}</td>
            <td data-label="{l s='Date' d='Modules.Twizasolidarity.Shop'}">{$l.occurred_at|date_format:'%Y-%m-%d'}</td>
          </tr>
        {/foreach}
      </tbody>
    </table></div>
  {/if}

  {if $st.accruals}
    <h4 class="ts-money__h">{l s='Commission on this statement' d='Modules.Twizasolidarity.Shop'}</h4>
    <div class="ts-space__tablewrap"><table class="ts-space__table">
      <thead><tr><th>{l s='For' d='Modules.Twizasolidarity.Shop'}</th><th>{l s='Base' d='Modules.Twizasolidarity.Shop'}</th><th>{l s='Rate' d='Modules.Twizasolidarity.Shop'}</th><th>{l s='Amount' d='Modules.Twizasolidarity.Shop'}</th><th>{l s='Date' d='Modules.Twizasolidarity.Shop'}</th></tr></thead>
      <tbody>
        {foreach from=$st.accruals item=a}
          <tr>
            <td class="ts-space__cell-title" data-label="{l s='For' d='Modules.Twizasolidarity.Shop'}">{$a.event_label|escape:'html':'UTF-8'}</td>
            <td data-label="{l s='Base' d='Modules.Twizasolidarity.Shop'}" class="ts-money">{$a.basis_text|escape:'html':'UTF-8'}</td>
            <td data-label="{l s='Rate' d='Modules.Twizasolidarity.Shop'}" dir="ltr">{$a.rate_text|default:'—'|escape:'html':'UTF-8'}</td>
            <td data-label="{l s='Amount' d='Modules.Twizasolidarity.Shop'}" class="ts-money">{$a.amount_text|escape:'html':'UTF-8'}</td>
            <td data-label="{l s='Date' d='Modules.Twizasolidarity.Shop'}">{$a.occurred_at|date_format:'%Y-%m-%d'}</td>
          </tr>
        {/foreach}
      </tbody>
    </table></div>
  {/if}

  {if $st.adjustments}
    <h4 class="ts-money__h">{l s='Adjustments' d='Modules.Twizasolidarity.Shop'}</h4>
    <ul class="ts-money__list">
      {foreach from=$st.adjustments item=a}
        <li><span class="ts-money">{$a.amount_text|escape:'html':'UTF-8'}</span> — {$a.type_label|escape:'html':'UTF-8'}{if $a.reason_note} · <span dir="auto">{$a.reason_note|escape:'html':'UTF-8'}</span>{/if}</li>
      {/foreach}
    </ul>
  {/if}

  <h4 class="ts-money__h">{l s='Payments recorded' d='Modules.Twizasolidarity.Shop'}</h4>
  {if $st.payments}
    <ul class="ts-money__list">
      {foreach from=$st.payments item=p}
        <li>{$p.paid_at|date_format:'%Y-%m-%d'} · <span class="ts-money">{$p.amount_text|escape:'html':'UTF-8'}</span> · {$p.method_label|escape:'html':'UTF-8'}{if $p.payment_reference} · <span class="ts-space__code">{$p.payment_reference|escape:'html':'UTF-8'}</span>{/if}</li>
      {/foreach}
    </ul>
  {else}
    <p class="ts-space__empty">{l s='No payment recorded on this statement yet.' d='Modules.Twizasolidarity.Shop'}</p>
  {/if}
  <p class="ts-space__footnote">{l s='TWIZA pays outside the platform and records each payment here. A question about this statement? Write to TWIZA from « Messages with TWIZA ».' d='Modules.Twizasolidarity.Shop'}</p>
{else}
  {if $mo.pending}
    <div class="ts-space__note">
      <h3 class="ts-space__note-title">{l s='Commission waiting for your next statement' d='Modules.Twizasolidarity.Shop'}: <span class="ts-money">{$mo.pending_total_text|escape:'html':'UTF-8'}</span></h3>
      <ul class="ts-money__list">
        {foreach from=$mo.pending item=a}
          <li>{$a.occurred_at|date_format:'%Y-%m-%d'} · {$a.event_label|escape:'html':'UTF-8'} · <span class="ts-money">{$a.amount_text|escape:'html':'UTF-8'}</span></li>
        {/foreach}
      </ul>
    </div>
  {/if}

  {if $mo.statements}
    <div class="ts-space__tablewrap">
      <table class="ts-space__table">
        <thead><tr>
          <th>{l s='Statement' d='Modules.Twizasolidarity.Shop'}</th>
          <th>{l s='Period' d='Modules.Twizasolidarity.Shop'}</th>
          <th>{l s='Total owed' d='Modules.Twizasolidarity.Shop'}</th>
          <th>{l s='Recorded as paid' d='Modules.Twizasolidarity.Shop'}</th>
          <th>{l s='Payment' d='Modules.Twizasolidarity.Shop'}</th>
        </tr></thead>
        <tbody>
          {foreach from=$mo.statements item=s}
            <tr>
              <td class="ts-space__cell-title" data-label="{l s='Statement' d='Modules.Twizasolidarity.Shop'}"><a class="ts-space__link" href="{$s.url|escape:'html':'UTF-8'}"><span class="ts-space__code">{$s.code|escape:'html':'UTF-8'}</span></a></td>
              <td data-label="{l s='Period' d='Modules.Twizasolidarity.Shop'}">{$s.period_start|date_format:'%Y-%m-%d'} – {$s.period_end|date_format:'%Y-%m-%d'}</td>
              <td data-label="{l s='Total owed' d='Modules.Twizasolidarity.Shop'}" class="ts-money">{$s.net_amount_text|escape:'html':'UTF-8'}</td>
              <td data-label="{l s='Recorded as paid' d='Modules.Twizasolidarity.Shop'}" class="ts-money">{$s.paid_amount_text|escape:'html':'UTF-8'}</td>
              <td data-label="{l s='Payment' d='Modules.Twizasolidarity.Shop'}">{$s.payment_label|escape:'html':'UTF-8'}</td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    </div>
  {else}
    <p class="ts-space__empty">{l s='No statement has been decided for you yet. A statement appears here once TWIZA has approved it.' d='Modules.Twizasolidarity.Shop'}</p>
  {/if}
{/if}
