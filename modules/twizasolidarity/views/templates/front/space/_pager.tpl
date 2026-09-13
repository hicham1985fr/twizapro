{*
 * One pager, for every paginated section.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A PAGE THAT SHOWS 25 OF 36 HAS TO SAY « OF 36 ».                      │
 * │                                                                        │
 * │  The old space had no pager and a hidden `LIMIT 200` in the repository:│
 * │  a cooperative with more offers than that was shown a shortened list   │
 * │  and told nothing at all. Silence is the failure mode this file exists │
 * │  to remove.                                                            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Renders nothing at all when there is one page — a pager that says « 1 / 1 »
 * is furniture, not information.
 *
 * The two URLs are built in PHP through `getModuleLink()`, so nothing typed
 * into the address bar is carried into the link offered next.
 *}
{if $ts_section.paginated && $ts_section.last_page > 1}
  <nav class="ts-space__pager" aria-label="{l s='Pages' d='Modules.Twizasolidarity.Shop'}">
    {if $ts_section.previous_url}
      <a class="ts-space__pager-link" rel="prev"
         href="{$ts_section.previous_url|escape:'html':'UTF-8'}">
        {l s='Previous' d='Modules.Twizasolidarity.Shop'}
      </a>
    {else}
      <span class="ts-space__pager-link is-spent">{l s='Previous' d='Modules.Twizasolidarity.Shop'}</span>
    {/if}

    <span class="ts-space__pager-state">
      {l s='Page %page% of %last%, %total% in all'
         sprintf=['%page%' => $ts_section.page|intval,
                  '%last%' => $ts_section.last_page|intval,
                  '%total%' => $ts_section.total|intval]
         d='Modules.Twizasolidarity.Shop'}
    </span>

    {if $ts_section.next_url}
      <a class="ts-space__pager-link" rel="next"
         href="{$ts_section.next_url|escape:'html':'UTF-8'}">
        {l s='Next' d='Modules.Twizasolidarity.Shop'}
      </a>
    {else}
      <span class="ts-space__pager-link is-spent">{l s='Next' d='Modules.Twizasolidarity.Shop'}</span>
    {/if}
  </nav>
{/if}
