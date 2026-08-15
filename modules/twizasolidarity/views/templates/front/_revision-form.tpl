{*
 * TWIZA Solidarity — the eight terms a cooperative may propose (SSP-3B).
 *
 * ONE FORM, USED TWICE: to start a proposal and to edit a draft. The only
 * difference is which action it carries and which values it is pre-filled
 * with, so the two paths cannot drift into offering different fields.
 *
 * WHAT IS NOT HERE, AND WILL NOT BE:
 * the sale price, the tax, the product, the combination, the cooperative,
 * the offer status, the eligibility, the active flag, the internal notes and
 * any quantity of stock. The controller reads eight named fields and the
 * validator and repository narrow again — a field added to this markup would
 * still not reach the database (ADR-215).
 *
 * The capacity input is deliberately allowed to be EMPTY, and empty is not
 * zero: "not stated" and "I can make none" are different sentences, and only
 * one of them is a way to stop supplying (D12).
 *}

<form class="ts-space__form ts-space__form--terms" method="post"
      action="{$ts_action_url|escape:'html':'UTF-8'}">

  <fieldset class="ts-space__fieldset">
    <legend class="ts-space__legend">{$legend|escape:'html':'UTF-8'}</legend>

    <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
    <input type="hidden" name="ts_offer_id" value="{$line.id|intval}">
    {if $line.revision}
      <input type="hidden" name="ts_revision_id" value="{$line.revision.id|intval}">
    {/if}

    <div class="ts-space__field">
      <label for="ts_price_{$line.id|intval}">
        {l s='Purchase price you propose' d='Modules.Twizasolidarity.Shop'}
        ({$line.currency|escape:'html':'UTF-8'})
      </label>
      <input type="number" step="0.000001" min="0" required
             id="ts_price_{$line.id|intval}"
             name="ts_purchase_price"
             value="{$values.purchase_price|string_format:"%.2f"}">
    </div>

    <div class="ts-space__field">
      <label for="ts_prepmin_{$line.id|intval}">{l s='Preparation days, minimum' d='Modules.Twizasolidarity.Shop'}</label>
      <input type="number" step="1" min="0" required
             id="ts_prepmin_{$line.id|intval}"
             name="ts_preparation_days_min"
             value="{if $values.preparation_days_min !== null}{$values.preparation_days_min|intval}{/if}">
    </div>

    <div class="ts-space__field">
      <label for="ts_prepmax_{$line.id|intval}">{l s='Preparation days, maximum' d='Modules.Twizasolidarity.Shop'}</label>
      <input type="number" step="1" min="0" required
             id="ts_prepmax_{$line.id|intval}"
             name="ts_preparation_days_max"
             value="{if $values.preparation_days_max !== null}{$values.preparation_days_max|intval}{/if}">
    </div>

    <div class="ts-space__field">
      <label for="ts_minqty_{$line.id|intval}">{l s='Minimum order quantity' d='Modules.Twizasolidarity.Shop'}</label>
      <input type="number" step="1" min="1" required
             id="ts_minqty_{$line.id|intval}"
             name="ts_minimum_quantity"
             value="{$values.minimum_quantity|intval}">
    </div>

    <div class="ts-space__field">
      <label for="ts_maxqty_{$line.id|intval}">{l s='Maximum order quantity' d='Modules.Twizasolidarity.Shop'}</label>
      <input type="number" step="1" min="1"
             id="ts_maxqty_{$line.id|intval}"
             name="ts_maximum_quantity"
             value="{if $values.maximum_quantity !== null}{$values.maximum_quantity|intval}{/if}">
      <small class="ts-space__hint">{l s='Leave empty for no maximum.' d='Modules.Twizasolidarity.Shop'}</small>
    </div>

    <div class="ts-space__field">
      <label for="ts_capqty_{$line.id|intval}">{l s='Production capacity' d='Modules.Twizasolidarity.Shop'}</label>
      <input type="number" step="1" min="1"
             id="ts_capqty_{$line.id|intval}"
             name="ts_production_capacity_quantity"
             value="{if $values.production_capacity_quantity !== null}{$values.production_capacity_quantity|intval}{/if}">
      <small class="ts-space__hint">
        {l s='Leave empty if you would rather not state it. It is planning information, never stock, and zero is not a way to stop supplying — ask TWIZA to suspend the offer instead.' d='Modules.Twizasolidarity.Shop'}
      </small>
    </div>

    <div class="ts-space__field">
      <label for="ts_capperiod_{$line.id|intval}">{l s='Capacity period' d='Modules.Twizasolidarity.Shop'}</label>
      <select id="ts_capperiod_{$line.id|intval}" name="ts_production_capacity_period">
        <option value="">{l s='not stated' d='Modules.Twizasolidarity.Shop'}</option>
        {foreach from=$ts_capacity_periods item=period}
          <option value="{$period|escape:'html':'UTF-8'}"
            {if $values.production_capacity_period == $period}selected{/if}>
            {$period|escape:'html':'UTF-8'}
          </option>
        {/foreach}
      </select>
    </div>

    <div class="ts-space__field">
      <label for="ts_mode_{$line.id|intval}">{l s='Supply mode' d='Modules.Twizasolidarity.Shop'}</label>
      <select id="ts_mode_{$line.id|intval}" name="ts_default_supply_mode" required>
        {foreach from=$ts_supply_modes item=mode}
          <option value="{$mode|escape:'html':'UTF-8'}"
            {if $values.default_supply_mode == $mode}selected{/if}>
            {$mode|escape:'html':'UTF-8'}
          </option>
        {/foreach}
      </select>
    </div>

    <p class="ts-space__form-note">
      {l s='TWIZA reviews every proposal. Nothing here changes what you supply under today.' d='Modules.Twizasolidarity.Shop'}
    </p>

    <button type="submit" name="ts_revision_action" value="{$action|escape:'html':'UTF-8'}"
            class="ts-space__button">
      {if $action == 'create'}
        {l s='Save as draft' d='Modules.Twizasolidarity.Shop'}
      {else}
        {l s='Save changes to your draft' d='Modules.Twizasolidarity.Shop'}
      {/if}
    </button>
  </fieldset>
</form>
