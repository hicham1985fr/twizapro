{*
 * Products you have proposed (SSP-5).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS SECTION IS THE DOOR THAT WAS MISSING.                            │
 * │                                                                        │
 * │  `postProcess()` has handled `proposal_create`, `proposal_update`,     │
 * │  `proposal_submit` and `proposal_withdraw` since SSP-5 shipped, and    │
 * │  `CooperativeProductProposalService` implements all four. No template  │
 * │  posted any of them: there was no form and no list anywhere on the     │
 * │  space, so the four actions were unreachable from the only surface a   │
 * │  cooperative has.                                                      │
 * │                                                                        │
 * │  That is why the database holds zero product proposals. Not because   │
 * │  nobody wanted one — because nobody could make one.                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT A PROPOSAL IS NOT. It creates no catalogue product, no offer and no
 * stock, and it is invisible to customers at every state before TWIZA
 * materialises it. Proposing is asking; the catalogue stays TWIZA's (D4,
 * ADR-207).
 *
 * No control is rendered disabled here either. `$line.may.*` is the service's
 * own answer, re-asked on every submit — hiding a button is a courtesy, never
 * the protection.
 *}
{if $ts_view.proposals.lines|@count == 0}

  <p class="ts-space__empty">
    {l s='You have not proposed any product yet.' d='Modules.Twizasolidarity.Shop'}
  </p>

{else}

  <p class="ts-space__lede">
    {l s='%open% of your %total% proposals are still being decided.'
       sprintf=['%open%' => $ts_view.proposals.open|intval,
                '%total%' => $ts_view.proposals.total|intval]
       d='Modules.Twizasolidarity.Shop'}
  </p>

  <ul class="ts-space__cards">
    {foreach from=$ts_view.proposals.lines item=line}
      <li class="ts-space__card">

        <div class="ts-space__card-head">
          <h3 class="ts-space__card-title">{$line.name|escape:'html':'UTF-8'}</h3>
          <span class="ts-space__card-code">{$line.code|escape:'html':'UTF-8'}</span>
          <span class="ts-space__state{if !$line.is_terminal} ts-space__state--open{/if}">
            {if $line.status == 'draft'}{l s='Draft — TWIZA has not seen it' d='Modules.Twizasolidarity.Shop'}
            {elseif $line.status == 'submitted'}{l s='Sent to TWIZA' d='Modules.Twizasolidarity.Shop'}
            {elseif $line.status == 'under_review'}{l s='Being reviewed' d='Modules.Twizasolidarity.Shop'}
            {elseif $line.status == 'changes_requested'}{l s='TWIZA has asked for changes' d='Modules.Twizasolidarity.Shop'}
            {elseif $line.status == 'approved'}{l s='Approved — awaiting the catalogue product' d='Modules.Twizasolidarity.Shop'}
            {elseif $line.status == 'materialized'}{l s='Now a product, with an offer of its own' d='Modules.Twizasolidarity.Shop'}
            {elseif $line.status == 'rejected'}{l s='Not accepted' d='Modules.Twizasolidarity.Shop'}
            {else}{l s='Withdrawn by you' d='Modules.Twizasolidarity.Shop'}{/if}
          </span>
        </div>

        {if $line.description}
          <p class="ts-space__card-text">{$line.description|escape:'html':'UTF-8'}</p>
        {/if}

        <ul class="ts-space__proposal-list">
          <li>
            {l s='Price' d='Modules.Twizasolidarity.Shop'}:
            {$line.price|string_format:"%.2f"} {$line.currency|escape:'html':'UTF-8'}
          </li>
          <li>
            {l s='Lead time' d='Modules.Twizasolidarity.Shop'}:
            {if $line.preparation_days_max === null}
              {l s='not stated' d='Modules.Twizasolidarity.Shop'}
            {else}
              {$line.preparation_days_min|intval}&ndash;{$line.preparation_days_max|intval}
              {l s='days' d='Modules.Twizasolidarity.Shop'}
            {/if}
          </li>
          <li>
            {if $ts_view.intermediary}{l s='Supply capacity' d='Modules.Twizasolidarity.Shop'}{else}{l s='Production capacity' d='Modules.Twizasolidarity.Shop'}{/if}:
            {if $line.capacity_quantity === null}
              {l s='not stated' d='Modules.Twizasolidarity.Shop'}
            {else}
              {$line.capacity_quantity|intval} / {$ts_messaging.periods[$line.capacity_period]|default:$line.capacity_period|escape:'html':'UTF-8'}
            {/if}
          </li>
          <li>
            {l s='Supply mode' d='Modules.Twizasolidarity.Shop'}:
            {$ts_messaging.supply_modes[$line.supply_mode]|default:$line.supply_mode|escape:'html':'UTF-8'}
          </li>
          {if $line.category_hint}
            <li>{l s='Where it belongs' d='Modules.Twizasolidarity.Shop'}: {$line.category_hint|escape:'html':'UTF-8'}</li>
          {/if}
          {if $line.maker}
            <li>{l s='Who makes it' d='Modules.Twizasolidarity.Shop'}: <span dir="auto">{$line.maker|escape:'html':'UTF-8'}</span></li>
          {/if}
          {if $line.reference}
            <li>{l s='Your own reference' d='Modules.Twizasolidarity.Shop'}: {$line.reference|escape:'html':'UTF-8'}</li>
          {/if}
        </ul>

        {* TWIZA's reason, which the cooperative reads. WHICH employee decided
           is not shown — that is TWIZA's internal record. *}
        {if $line.review_reason}
          <p class="ts-space__decision-reason" role="status">
            {$line.review_reason|escape:'html':'UTF-8'}
          </p>
        {/if}

        {if $line.materialized}
          <p class="ts-space__card-text">
            {l s='This proposal became a product. Its offer is in "Your product offers".' d='Modules.Twizasolidarity.Shop'}
          </p>
        {/if}

        {if $line.may.submit || $line.may.withdraw}
          <form class="ts-space__form" method="post"
                action="{$ts_action_url|escape:'html':'UTF-8'}">
            <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
            <input type="hidden" name="ts_proposal_id" value="{$line.id|intval}">
            {if $line.may.submit}
              <button type="submit" name="ts_revision_action" value="proposal_submit"
                      class="ts-space__button">
                {l s='Send this proposal to TWIZA' d='Modules.Twizasolidarity.Shop'}
              </button>
            {/if}
            {if $line.may.withdraw}
              <button type="submit" name="ts_revision_action" value="proposal_withdraw"
                      class="ts-space__button ts-space__button--quiet">
                {l s='Withdraw this proposal' d='Modules.Twizasolidarity.Shop'}
              </button>
            {/if}
          </form>
        {/if}

        {if $line.may.edit}
          {include file='module:twizasolidarity/views/templates/front/space/_proposal-form.tpl'
                   action='proposal_update'
                   proposal=$line
                   legend={l s='Edit this proposal' d='Modules.Twizasolidarity.Shop'}}
        {/if}

      </li>
    {/foreach}
  </ul>

{/if}

{if $ts_view.proposals.may_create}
  {include file='module:twizasolidarity/views/templates/front/space/_proposal-form.tpl'
           action='proposal_create'
           proposal=null
           legend={l s='Propose a product TWIZA does not carry yet' d='Modules.Twizasolidarity.Shop'}}
{/if}

<p class="ts-space__footnote">
  {l s='Proposing a product creates nothing. TWIZA decides whether to add it to the catalogue, and only then does an offer exist for you to supply against.' d='Modules.Twizasolidarity.Shop'}
</p>
