{*
 * TWIZA Solidarity — the quick-order contract block.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS PUBLISHES NO AVAILABILITY. NOT A NUMBER, NOT A BADGE.            │
 * │                                                                         │
 * │  It renders one hidden input and one listener. The customer sees        │
 * │  nothing, and nothing here tells them what is in stock — a quote is     │
 * │  not a promise, and a promise is exactly what a stock figure on a       │
 * │  product page would read as (ADR-094, ADR-102).                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The token goes into the POST body of the exact request that creates the
 * order, through the generic extension point quickorder 1.4.2 provides. It is
 * NOT in a URL, NOT in localStorage, and NOT logged (ADR-112).
 *
 * Each tab renders its own block with its own token, which is the whole point:
 * the cookie held one token for the whole browser, so a second tab silently
 * destroyed the first tab's binding.
 *}
<div class="ts-contract" data-ts-contract="1" hidden aria-hidden="true">
  <input type="hidden" id="ts_plan_token_field" value="{$ts_plan_token|escape:'html':'UTF-8'}">
  <input type="hidden" id="ts_contract_required_field" value="{if $ts_contract_required}1{else}0{/if}">
</div>

<script>
(function () {
    'use strict';

    /* Read once, into a closure. The value never touches localStorage, never
       reaches a URL, and is not logged — a token in a log is a token that can
       be replayed by whoever reads the log (ADR-109). */
    var slot = document.getElementById('ts_plan_token_field');
    var flag = document.getElementById('ts_contract_required_field');

    if (!slot || !slot.value) {
        return;
    }

    var token = slot.value;
    var required = flag && flag.value === '1';

    /* Once read, the DOM copy is cleared. It has served its purpose, and a
       token sitting in the page is one more place for an extension or a
       screenshot to find it. */
    slot.value = '';

    document.addEventListener('quickorder:beforeSubmit', function (event) {
        if (!event || !event.detail || !event.detail.fields) {
            return;
        }

        event.detail.fields.ts_plan_token = token;

        /* Tells the server this submission came from a page that PROMISED a
           plan, so a missing token here is a fault rather than ordinary
           traffic. Legacy product pages send neither field and are unaffected
           (ADR-114). */
        if (required) {
            event.detail.fields.ts_contract_required = '1';
        }
    });
}());
</script>
