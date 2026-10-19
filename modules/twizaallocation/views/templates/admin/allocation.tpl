{*
 * TWIZA Allocation — « Répartiteur équitable ».
 *
 * The panel that stood on the TWIZA diagnostics screen until ADR-343.
 *}
{* ═══════════════════════════════════════════════════════════════════════════
   P17-B — OBSERVED ALLOCATION OPPORTUNITIES

   Read-only. There is deliberately NO action on this panel: no button to
   assign a seller, no apply, no confirm. TWIZA observes which cooperatives
   COULD have served a real demand; it chooses none of them (ADR-226).
   ═══════════════════════════════════════════════════════════════════════════ *}
{if isset($ts_opportunities) && $ts_opportunities.available}
<div class="panel">
  <div class="panel-heading">
    <i class="icon-eye"></i>
    {l s='Observed allocation opportunities' d='Modules.Twizaallocation.Admin'}
    {* The heading used to end with the raw mode value, so it read "Observed
       allocation opportunities observe". The state is worth showing; its
       internal spelling is not. *}
    {if $ts_opportunities.mode == 'observe'}
      <span class="ts-badge ts-ok">{l s='Recording' d='Modules.Twizaallocation.Admin'}</span>
    {else}
      <span class="ts-badge ts-warning">{l s='Not recording' d='Modules.Twizaallocation.Admin'}</span>
    {/if}
  </div>

  <p class="help-block">
    {l s='A record of which cooperatives could have supplied a real customer demand, and why each of the others could not. Nothing here assigns an order: no cooperative was chosen, and this panel offers no action that would choose one.' d='Modules.Twizaallocation.Admin'}
  </p>

  {if $ts_opportunities.mode != 'observe'}
    <div class="alert alert-info">
      {l s='Observation is switched off. Nothing is being recorded, and the rows below are historical.' d='Modules.Twizaallocation.Admin'}
    </div>
  {/if}

  {if $ts_opportunities.rows|@count == 0}
    <div class="alert alert-info">
      {l s='No opportunity has been observed yet.' d='Modules.Twizaallocation.Admin'}
    </div>
  {else}
  <table class="table">
    <thead>
      <tr>
        <th>#</th>
        <th>{l s='Order' d='Modules.Twizaallocation.Admin'}</th>
        <th>{l s='Line' d='Modules.Twizaallocation.Admin'}</th>
        <th>{l s='Product' d='Modules.Twizaallocation.Admin'}</th>
        <th>{l s='Qty' d='Modules.Twizaallocation.Admin'}</th>
        <th>{l s='Candidates' d='Modules.Twizaallocation.Admin'}</th>
        <th>{l s='Eligible' d='Modules.Twizaallocation.Admin'}</th>
        <th>{l s='Could serve' d='Modules.Twizaallocation.Admin'}</th>
        <th>{l s='Excluded, and why' d='Modules.Twizaallocation.Admin'}</th>
        <th>{l s='Locality' d='Modules.Twizaallocation.Admin'}</th>
        <th>{l s='Stage' d='Modules.Twizaallocation.Admin'}</th>
        <th>{l s='Seen' d='Modules.Twizaallocation.Admin'}</th>
        <th>{l s='Shadow' d='Modules.Twizaallocation.Admin'}</th>
      </tr>
    </thead>
    <tbody>
      {foreach from=$ts_opportunities.rows item=row}
      <tr>
        <td>{$row.id|escape:'html':'UTF-8'}</td>
        <td>{$row.id_order|escape:'html':'UTF-8'}</td>
        <td>{$row.id_order_detail|escape:'html':'UTF-8'}</td>
        <td>{$row.id_product|escape:'html':'UTF-8'}</td>
        <td>{$row.quantity|escape:'html':'UTF-8'}</td>
        <td>{$row.candidates|escape:'html':'UTF-8'}</td>
        <td>{$row.eligible|escape:'html':'UTF-8'}</td>
        <td>{$row.serveable|escape:'html':'UTF-8'}</td>
        <td><small>{$row.excluded|escape:'html':'UTF-8'}</small></td>
        <td><small>{$row.locality|escape:'html':'UTF-8'}</small></td>
        <td>{$row.stage|escape:'html':'UTF-8'}</td>
        <td><small>{$row.seen_at|escape:'html':'UTF-8'}</small></td>
        <td>{$row.shadow|escape:'html':'UTF-8'}</td>
      </tr>
      {/foreach}
    </tbody>
  </table>
  {/if}
</div>
{/if}
{if !isset($ts_opportunities) || !$ts_opportunities.available}
<div class="panel">
  <div class="alert alert-warning">
    {l s='The observation tables are missing: reinstall the module to create them.' d='Modules.Twizaallocation.Admin'}
  </div>
</div>
{/if}
