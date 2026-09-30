{*
 * One form, for creating a product proposal and for editing a draft.
 *
 * The field names are `ts_` + the name `ProductProposalValidator` declares as
 * editable, because `postedProposal()` reads them back that way:
 *
 *     foreach (ProductProposalValidator::editableFields() as $field) {
 *         $fields[$field] = Tools::getValue('ts_' . $field, null);
 *     }
 *
 * So a field renamed here and not there stops arriving, silently, and the
 * validator sees an absent value rather than a wrong one. Topic 920 asserts
 * the two lists still match.
 *
 * `currency_iso` is deliberately NOT a field. It is not a cooperative choice;
 * the controller states it so the validator sees a complete payload.
 *
 * ABSENT AND EMPTY STAY DISTINCT. An unstated capacity is not a capacity of
 * zero, which is why the number inputs carry no `value` when the proposal has
 * none — an empty input posts '', which the controller turns back into null.
 *
 * @param string      action    proposal_create | proposal_update
 * @param array|null  proposal  the row being edited, or null when creating
 * @param string      legend    the heading
 *}
<form class="ts-space__form ts-space__form--block" method="post"
      action="{$ts_action_url|escape:'html':'UTF-8'}">

  <h3 class="ts-space__subtitle-h">{$legend|escape:'html':'UTF-8'}</h3>

  <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
  {if $proposal}
    <input type="hidden" name="ts_proposal_id" value="{$proposal.id|intval}">
  {/if}

  <div class="ts-space__field">
    <label for="ts_proposed_name_{if $proposal}{$proposal.id|intval}{else}new{/if}">
      {l s='What is it' d='Modules.Twizasolidarity.Shop'}
    </label>
    <input id="ts_proposed_name_{if $proposal}{$proposal.id|intval}{else}new{/if}"
           name="ts_proposed_name" type="text" maxlength="128" required
           value="{if $proposal}{$proposal.name|escape:'html':'UTF-8'}{/if}">
  </div>

  <div class="ts-space__field">
    <label for="ts_proposed_description_{if $proposal}{$proposal.id|intval}{else}new{/if}">
      {l s='Describe it' d='Modules.Twizasolidarity.Shop'}
    </label>
    <textarea id="ts_proposed_description_{if $proposal}{$proposal.id|intval}{else}new{/if}"
              name="ts_proposed_description" rows="4">{if $proposal}{$proposal.description|escape:'html':'UTF-8'}{/if}</textarea>
  </div>

  <div class="ts-space__field">
    <label for="ts_proposed_category_hint_{if $proposal}{$proposal.id|intval}{else}new{/if}">
      {l s='Where it belongs, in your words' d='Modules.Twizasolidarity.Shop'}
    </label>
    <input id="ts_proposed_category_hint_{if $proposal}{$proposal.id|intval}{else}new{/if}"
           name="ts_proposed_category_hint" type="text" maxlength="128"
           value="{if $proposal}{$proposal.category_hint|escape:'html':'UTF-8'}{/if}">
    <small class="ts-space__hint">
      {l s='A hint, not a decision. TWIZA places the product in its catalogue.' d='Modules.Twizasolidarity.Shop'}
    </small>
  </div>

  <div class="ts-space__field">
    <label for="ts_cooperative_reference_{if $proposal}{$proposal.id|intval}{else}new{/if}">
      {l s='Your own reference' d='Modules.Twizasolidarity.Shop'}
    </label>
    <input id="ts_cooperative_reference_{if $proposal}{$proposal.id|intval}{else}new{/if}"
           name="ts_cooperative_reference" type="text" maxlength="64"
           value="{if $proposal}{$proposal.reference|escape:'html':'UTF-8'}{/if}">
  </div>

  {* Schema 48 — only a partner that sells what others make is asked who
     makes it; for everybody else the service empties the field anyway. *}
  {if $ts_view.intermediary}
  <div class="ts-space__field">
    <label for="ts_proposed_maker_name_{if $proposal}{$proposal.id|intval}{else}new{/if}">
      {l s='Who makes it?' d='Modules.Twizasolidarity.Shop'}
    </label>
    <input id="ts_proposed_maker_name_{if $proposal}{$proposal.id|intval}{else}new{/if}"
           name="ts_proposed_maker_name" type="text" maxlength="160" required
           value="{if $proposal}{$proposal.maker|escape:'html':'UTF-8'}{/if}">
    <small class="ts-space__hint">
      {l s='The workshop, the artisan or the producer that makes it, as customers should read it. Needed before the proposal is sent.' d='Modules.Twizasolidarity.Shop'}
    </small>
  </div>
  {/if}

  <div class="ts-space__field">
    <label for="ts_requested_purchase_price_{if $proposal}{$proposal.id|intval}{else}new{/if}">
      {l s='The price you ask TWIZA to pay you' d='Modules.Twizasolidarity.Shop'}
    </label>
    <input id="ts_requested_purchase_price_{if $proposal}{$proposal.id|intval}{else}new{/if}"
           name="ts_requested_purchase_price" type="number" min="0" step="0.01" required
           value="{if $proposal}{$proposal.price|string_format:'%.2f'}{/if}">
    <small class="ts-space__hint">
      {l s='What TWIZA pays you, not what a customer pays. TWIZA sets the retail price.' d='Modules.Twizasolidarity.Shop'}
    </small>
  </div>

  <div class="ts-space__field ts-space__field--pair">
    <span class="ts-space__field-legend">{l s='Lead time' d='Modules.Twizasolidarity.Shop'}</span>
    <label class="ts-space__sublabel"
           for="ts_preparation_days_min_{if $proposal}{$proposal.id|intval}{else}new{/if}">
      {l s='from, in days' d='Modules.Twizasolidarity.Shop'}
    </label>
    <input id="ts_preparation_days_min_{if $proposal}{$proposal.id|intval}{else}new{/if}"
           name="ts_preparation_days_min" type="number" min="0" step="1"
           value="{if $proposal && $proposal.preparation_days_min !== null}{$proposal.preparation_days_min|intval}{/if}">
    <label class="ts-space__sublabel"
           for="ts_preparation_days_max_{if $proposal}{$proposal.id|intval}{else}new{/if}">
      {l s='to, in days' d='Modules.Twizasolidarity.Shop'}
    </label>
    <input id="ts_preparation_days_max_{if $proposal}{$proposal.id|intval}{else}new{/if}"
           name="ts_preparation_days_max" type="number" min="0" step="1"
           value="{if $proposal && $proposal.preparation_days_max !== null}{$proposal.preparation_days_max|intval}{/if}">
    <small class="ts-space__hint">
      {l s='How long you need to prepare it. This is not a delivery promise to a customer.' d='Modules.Twizasolidarity.Shop'}
    </small>
  </div>

  <div class="ts-space__field ts-space__field--pair">
    <span class="ts-space__field-legend">{if $ts_view.intermediary}{l s='Supply capacity' d='Modules.Twizasolidarity.Shop'}{else}{l s='Production capacity' d='Modules.Twizasolidarity.Shop'}{/if}</span>
    <label class="ts-space__sublabel"
           for="ts_production_capacity_quantity_{if $proposal}{$proposal.id|intval}{else}new{/if}">
      {l s='how many' d='Modules.Twizasolidarity.Shop'}
    </label>
    <input id="ts_production_capacity_quantity_{if $proposal}{$proposal.id|intval}{else}new{/if}"
           name="ts_production_capacity_quantity" type="number" min="0" step="1"
           value="{if $proposal && $proposal.capacity_quantity !== null}{$proposal.capacity_quantity|intval}{/if}">
    <label class="ts-space__sublabel"
           for="ts_production_capacity_period_{if $proposal}{$proposal.id|intval}{else}new{/if}">
      {l s='per' d='Modules.Twizasolidarity.Shop'}
    </label>
    <select id="ts_production_capacity_period_{if $proposal}{$proposal.id|intval}{else}new{/if}"
            name="ts_production_capacity_period">
      <option value="">{l s='not stated' d='Modules.Twizasolidarity.Shop'}</option>
      <option value="day"{if $proposal && $proposal.capacity_period == 'day'} selected{/if}>{l s='day' d='Modules.Twizasolidarity.Shop'}</option>
      <option value="week"{if $proposal && $proposal.capacity_period == 'week'} selected{/if}>{l s='week' d='Modules.Twizasolidarity.Shop'}</option>
      <option value="month"{if $proposal && $proposal.capacity_period == 'month'} selected{/if}>{l s='month' d='Modules.Twizasolidarity.Shop'}</option>
    </select>
    <small class="ts-space__hint">
      {l s='Planning information. Capacity is never counted as stock and never becomes a quantity a customer can buy.' d='Modules.Twizasolidarity.Shop'}
    </small>
  </div>

  <div class="ts-space__field">
    <label for="ts_default_supply_mode_{if $proposal}{$proposal.id|intval}{else}new{/if}">
      {l s='Supply mode' d='Modules.Twizasolidarity.Shop'}
    </label>
    <select id="ts_default_supply_mode_{if $proposal}{$proposal.id|intval}{else}new{/if}"
            name="ts_default_supply_mode" required>
      <option value="consignment"{if !$proposal || $proposal.supply_mode == 'consignment'} selected{/if}>
        {l s='Consignment — you send it, TWIZA pays when it sells' d='Modules.Twizasolidarity.Shop'}
      </option>
      <option value="purchased"{if $proposal && $proposal.supply_mode == 'purchased'} selected{/if}>
        {l s='Purchased — TWIZA buys it from you on arrival' d='Modules.Twizasolidarity.Shop'}
      </option>
      <option value="made_to_order"{if $proposal && $proposal.supply_mode == 'made_to_order'} selected{/if}>
        {if $ts_view.intermediary}{l s='Made to order — the maker makes it once it is asked for' d='Modules.Twizasolidarity.Shop'}{else}{l s='Made to order — you make it once it is asked for' d='Modules.Twizasolidarity.Shop'}{/if}
      </option>
    </select>
  </div>

  <button type="submit" name="ts_revision_action" value="{$action|escape:'html':'UTF-8'}"
          class="ts-space__button">
    {if $action == 'proposal_create'}
      {l s='Save this proposal as a draft' d='Modules.Twizasolidarity.Shop'}
    {else}
      {l s='Save your changes' d='Modules.Twizasolidarity.Shop'}
    {/if}
  </button>

  <p class="ts-space__hint">
    {l s='Saving keeps it as a draft. Nothing reaches TWIZA until you send it.' d='Modules.Twizasolidarity.Shop'}
  </p>
</form>
