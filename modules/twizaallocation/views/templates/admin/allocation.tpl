{*
 * TWIZA Allocation — « Répartiteur équitable ».
 *
 * The panel that stood on the TWIZA diagnostics screen until ADR-343.
 *}
{* ═══════════════════════════════════════════════════════════════════════════
   THE CRITERIA AND THEIR STATE (owner, 2026-10-19)

   Read-only, like the panel below it: no form, no button, no field. Every
   state comes from PolicyDescription, which reads the policy the operational
   allocator runs and the five settings — nothing here is written down.
   ═══════════════════════════════════════════════════════════════════════════ *}
{if isset($ts_criteria)}
<div class="panel ts-alloc" id="ts-allocation-criteria">
  <div class="panel-heading">
    <i class="icon-list-ol"></i>
    {l s='Allocation criteria' d='Modules.Twizaallocation.Admin'}
    {if $ts_criteria.policy.matches}
      <span class="badge badge-success">{l s='Approved policy in force' d='Modules.Twizaallocation.Admin'}</span>
    {else}
      <span class="badge badge-danger">{l s='Differs from the approved policy' d='Modules.Twizaallocation.Admin'}</span>
    {/if}
  </div>

  <p class="help-block">
    {l s='The criteria are the solidarity policy the owner approved. They apply in order: each step keeps the best placed partners and hands them to the next. No score is added up, so the reason a partner was not chosen can always be told. This screen shows them; it changes nothing. Changing a criterion is a new version of the policy, decided by the owner.' d='Modules.Twizaallocation.Admin'}
  </p>

  {if isset($ts_default_is_v1) && !$ts_default_is_v1}
    <div class="alert alert-warning" role="status">{l s='The default policy no longer runs these criteria: the owner put another of its versions in force.' d='Modules.Twizaallocation.Admin'} <a href="{$ts_policies_url|escape:'html':'UTF-8'}">{l s='See the policies in force' d='Modules.Twizaallocation.Admin'}</a></div>
  {/if}
  {if isset($ts_other_policies) && $ts_other_policies|@count > 0}
    <div class="alert alert-info" role="status">{l s='Other policies are in force for part of the orders: %list%. These criteria apply to the rest.' d='Modules.Twizaallocation.Admin' sprintf=['%list%' => $ts_other_policies_text]} <a href="{$ts_policies_url|escape:'html':'UTF-8'}">{l s='See the policies in force' d='Modules.Twizaallocation.Admin'}</a></div>
  {/if}

  {if !$ts_criteria.policy.matches}
    <div class="alert alert-danger" role="alert">
      {l s='The policy running now is not the approved one: the operational allocator refuses to allocate until they match again.' d='Modules.Twizaallocation.Admin'}
    </div>
  {/if}

  <p>
    {l s='Policy in force:' d='Modules.Twizaallocation.Admin'} <code>{$ts_criteria.policy.running|escape:'html':'UTF-8'}</code>
    {if !$ts_criteria.policy.matches}
      — {l s='approved:' d='Modules.Twizaallocation.Admin'} <code>{$ts_criteria.policy.approved|escape:'html':'UTF-8'}</code>
    {/if}
  </p>

  <table class="table">
    <caption>{l s='The criteria, in the order they apply' d='Modules.Twizaallocation.Admin'}</caption>
    <thead>
      <tr>
        <th scope="col">{l s='Step' d='Modules.Twizaallocation.Admin'}</th>
        <th scope="col">{l s='Criterion' d='Modules.Twizaallocation.Admin'}</th>
        <th scope="col">{l s='What it does' d='Modules.Twizaallocation.Admin'}</th>
        <th scope="col">{l s='State' d='Modules.Twizaallocation.Admin'}</th>
      </tr>
    </thead>
    <tbody>
      {foreach from=$ts_criteria.stages item=st}
      <tr>
        <td>{$st.order|escape:'html':'UTF-8'}</td>
        {if $st.key == 'eligibility'}
          <th scope="row">{l s='Eligibility' d='Modules.Twizaallocation.Admin'}</th>
          <td>{l s='The offer, the partner and the product are active and approved, the partner is verified, and holds any badge the product requires. A condition, never traded off.' d='Modules.Twizaallocation.Admin'}</td>
        {elseif $st.key == 'duplicate_collapse'}
          <th scope="row">{l s='One partner counts once' d='Modules.Twizaallocation.Admin'}</th>
          <td>{l s='A partner with several offers on the product is still one candidate.' d='Modules.Twizaallocation.Admin'}</td>
        {elseif $st.key == 'cold_start'}
          <th scope="row">{l s='Cold start' d='Modules.Twizaallocation.Admin'}</th>
          <td>{l s='A partner that was eligible and has never been chosen comes first. Being new is not enough: it must have been eligible before.' d='Modules.Twizaallocation.Admin'}</td>
        {elseif $st.key == 'fairness'}
          <th scope="row">{l s='Fairness' d='Modules.Twizaallocation.Admin'}</th>
          <td>{l s='The main rule: the partner most behind its fair share comes first — the orders it should have had, given the opportunities it was eligible for, minus those it had.' d='Modules.Twizaallocation.Admin'}</td>
        {elseif $st.key == 'badge_band'}
          <th scope="row">{l s='Badge preference' d='Modules.Twizaallocation.Admin'}</th>
          <td>{l s='When partners are almost level on fairness, a holder of a preferring badge comes first. It never overturns a clear gap.' d='Modules.Twizaallocation.Admin'}</td>
        {elseif $st.key == 'locality'}
          <th scope="row">{l s='Nearness' d='Modules.Twizaallocation.Admin'}</th>
          <td>{l s='A partner in the same city, province or region as the customer comes first. An unknown address neither helps nor harms anyone.' d='Modules.Twizaallocation.Admin'}</td>
        {elseif $st.key == 'lead_time'}
          <th scope="row">{l s='Declared preparation time' d='Modules.Twizaallocation.Admin'}</th>
          <td>{l s='The partner that declared the shorter preparation time comes first.' d='Modules.Twizaallocation.Admin'}</td>
        {elseif $st.key == 'capacity_margin'}
          <th scope="row">{l s='Spare capacity' d='Modules.Twizaallocation.Admin'}</th>
          <td>{l s='The partner with the most capacity beyond the quantity asked comes first.' d='Modules.Twizaallocation.Admin'}</td>
        {elseif $st.key == 'tie_break'}
          <th scope="row">{l s='Tie break' d='Modules.Twizaallocation.Admin'}</th>
          <td>{l s='Still level: the partner chosen least recently, then a fixed draw that gives the same answer every time.' d='Modules.Twizaallocation.Admin'}</td>
        {else}
          <th scope="row">{$st.key|escape:'html':'UTF-8'}</th>
          <td></td>
        {/if}
        <td>
          {if $st.state == 'always'}
            <span class="badge badge-success">{l s='Always applied' d='Modules.Twizaallocation.Admin'}</span>
          {elseif $st.state == 'on'}
            <span class="badge badge-success">{l s='On' d='Modules.Twizaallocation.Admin'}</span>
            {if $st.key == 'badge_band'}{l s='Band (orders owed): %band%' d='Modules.Twizaallocation.Admin' sprintf=['%band%' => $st.value]}{/if}
          {elseif $st.state == 'off'}
            <span class="badge">{l s='Off' d='Modules.Twizaallocation.Admin'}</span>
            {if $st.key == 'badge_band'}{l s='compared in the shadow only' d='Modules.Twizaallocation.Admin'}{/if}
          {elseif $st.state == 'after_fairness'}
            <span class="badge badge-success">{l s='After fairness' d='Modules.Twizaallocation.Admin'}</span>
          {elseif $st.state == 'before_fairness'}
            <span class="badge badge-warning">{l s='Before fairness' d='Modules.Twizaallocation.Admin'}</span>
          {elseif $st.key == 'cold_start'}
            {l s='Threshold (eligible opportunities): %count%' d='Modules.Twizaallocation.Admin' sprintf=['%count%' => $st.value]}
          {elseif $st.key == 'fairness'}
            {if $st.value == 'expected_shortfall'}{l s='Shortfall against the expected share' d='Modules.Twizaallocation.Admin'}
            {elseif $st.value == 'share_gap'}{l s='Gap between the share of orders and the share of opportunities' d='Modules.Twizaallocation.Admin'}
            {elseif $st.value == 'assignment_rate'}{l s='Orders per eligible opportunity' d='Modules.Twizaallocation.Admin'}
            {elseif $st.value == 'raw_count'}{l s='Orders received, without regard to opportunities' d='Modules.Twizaallocation.Admin'}
            {else}<code>{$st.value|escape:'html':'UTF-8'}</code>{/if}
          {else}
            <code>{$st.value|escape:'html':'UTF-8'}</code>
          {/if}
        </td>
      </tr>
      {/foreach}
    </tbody>
  </table>

  <h2 class="ts-alloc-sub">{l s='Never used to choose a partner' d='Modules.Twizaallocation.Admin'}</h2>
  <p class="help-block">{l s='Each of these would judge a partner by its performance or its sales. The owner refused them: the allocator shares out the opportunities, it does not rank the partners.' d='Modules.Twizaallocation.Admin'}</p>
  <ul>
    {foreach from=$ts_criteria.refused item=code}
      <li>
        {include file='./_performance_name.tpl' code=$code}
      </li>
    {/foreach}
  </ul>

  <h2 class="ts-alloc-sub">{l s='The five settings' d='Modules.Twizaallocation.Admin'}</h2>
  <table class="table">
    <caption>{l s='What they decide: when the allocator works and on what — never how it chooses' d='Modules.Twizaallocation.Admin'}</caption>
    <tbody>
      <tr>
        <th scope="row">{l s='Observation of orders' d='Modules.Twizaallocation.Admin'}</th>
        <td>{if $ts_criteria.settings.observation == 'observe'}<span class="badge badge-success">{l s='Recording' d='Modules.Twizaallocation.Admin'}</span>{else}<span class="badge badge-warning">{l s='Not recording' d='Modules.Twizaallocation.Admin'}</span>{/if}</td>
      </tr>
      <tr>
        <th scope="row">{l s='Operational allocator' d='Modules.Twizaallocation.Admin'}</th>
        <td>{if $ts_criteria.settings.operational}<span class="badge badge-warning">{l s='On: it assigns orders' d='Modules.Twizaallocation.Admin'}</span>{else}<span class="badge">{l s='Off: no order is assigned automatically' d='Modules.Twizaallocation.Admin'}</span>{/if}</td>
      </tr>
      <tr>
        <th scope="row">{l s='Trial scope' d='Modules.Twizaallocation.Admin'}</th>
        <td>{if $ts_criteria.settings.pilot_unbounded}{l s='Every opportunity' d='Modules.Twizaallocation.Admin'}{elseif $ts_criteria.settings.pilot_ids|@count > 0}{l s='Opportunities: %ids%' d='Modules.Twizaallocation.Admin' sprintf=['%ids%' => $ts_criteria.pilot_text]}{else}{l s='None' d='Modules.Twizaallocation.Admin'}{/if}</td>
      </tr>
      <tr>
        <th scope="row">{l s='Kinds of fulfilment allowed' d='Modules.Twizaallocation.Admin'}</th>
        <td>{foreach from=$ts_criteria.settings.modes item=mode name=modes}{if $mode == 'twiza_stock'}{l s='Stock held by TWIZA' d='Modules.Twizaallocation.Admin'}{elseif $mode == 'direct_cooperative'}{l s='Sent directly by the partner' d='Modules.Twizaallocation.Admin'}{else}<code>{$mode|escape:'html':'UTF-8'}</code>{/if}{if !$smarty.foreach.modes.last}, {/if}{/foreach}</td>
      </tr>
      <tr>
        <th scope="row">{l s='Shadow replay' d='Modules.Twizaallocation.Admin'}</th>
        <td>{l s='Never automatic: it is run by hand. Its setting is reserved, and nothing reads it (value: %value%).' d='Modules.Twizaallocation.Admin' sprintf=['%value%' => $ts_criteria.settings.shadow_policies_value]}</td>
      </tr>
    </tbody>
  </table>

  {if $ts_criteria.opportunities}
  <h2 class="ts-alloc-sub">{l s='Where the criteria make a difference' d='Modules.Twizaallocation.Admin'}</h2>
  <ul>
    <li>{l s='Observed opportunities: %count%' d='Modules.Twizaallocation.Admin' sprintf=['%count%' => $ts_criteria.opportunities.total]}</li>
    <li>{l s='With no eligible partner: %count%' d='Modules.Twizaallocation.Admin' sprintf=['%count%' => $ts_criteria.opportunities.zero_candidate]}</li>
    <li>{l s='With one eligible partner: %count%' d='Modules.Twizaallocation.Admin' sprintf=['%count%' => $ts_criteria.opportunities.one_candidate]}</li>
    <li>{l s='With several eligible partners: %count%' d='Modules.Twizaallocation.Admin' sprintf=['%count%' => $ts_criteria.opportunities.competitive]}</li>
  </ul>
  <p class="help-block">{l s='The criteria only change who is chosen where several eligible partners compete.' d='Modules.Twizaallocation.Admin'}</p>
  {/if}
</div>
{/if}

{* ═══════════════════════════════════════════════════════════════════════════
   P17-B — OBSERVED ALLOCATION OPPORTUNITIES

   Read-only. There is deliberately NO action on this panel: no button to
   assign a seller, no apply, no confirm. TWIZA observes which cooperatives
   COULD have served a real demand; it chooses none of them (ADR-226).
   ═══════════════════════════════════════════════════════════════════════════ *}
{if isset($ts_opportunities) && $ts_opportunities.available}
<div class="panel ts-alloc">
  <div class="panel-heading">
    <i class="icon-eye"></i>
    {l s='Observed allocation opportunities' d='Modules.Twizaallocation.Admin'}
    {* The heading used to end with the raw mode value, so it read "Observed
       allocation opportunities observe". The state is worth showing; its
       internal spelling is not. *}
    {if $ts_opportunities.mode == 'observe'}
      <span class="badge badge-success">{l s='Recording' d='Modules.Twizaallocation.Admin'}</span>
    {else}
      <span class="badge badge-warning">{l s='Not recording' d='Modules.Twizaallocation.Admin'}</span>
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
