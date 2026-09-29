{*
 * Documents from TWIZA (ADR-301). Every link goes through this page's
 * controller, which asks who is asking before a byte leaves; a file is never
 * a public URL. A partner's own contract is shown to its owners.
 *}
{if $ts_view.documents.rows}
  <ul class="ts-docs">
    {foreach from=$ts_view.documents.rows item=doc}
      <li class="ts-docs__item">
        <a class="ts-docs__link" href="{$doc.url|escape:'html':'UTF-8'}" rel="nofollow">
          <span class="ts-docs__title" dir="auto">{$doc.title|escape:'html':'UTF-8'}</span>
          <span class="ts-docs__meta">
            {$ts_messaging.doc_categories[$doc.category]|default:''|escape:'html':'UTF-8'}
            {if $doc.is_yours} · <strong>{l s='For you only' d='Modules.Twizasolidarity.Shop'}</strong>{/if}
            · {$doc.size_kb|intval} KB · {$doc.published_at|date_format:'%Y-%m-%d'}
          </span>
          {if $doc.description}<span class="ts-docs__desc" dir="auto">{$doc.description|escape:'html':'UTF-8'}</span>{/if}
        </a>
      </li>
    {/foreach}
  </ul>
{else}
  <p class="ts-space__empty">{l s='TWIZA has not published a document for you yet.' d='Modules.Twizasolidarity.Shop'}</p>
{/if}
<p class="ts-space__footnote">
  {if $ts_view.membership.is_owner}
    {l s='Your own contract, when TWIZA publishes it, appears here marked « For you only ».' d='Modules.Twizasolidarity.Shop'}
  {else}
    {l s='Documents addressed to your partner alone, such as its contract, are shown to its owners.' d='Modules.Twizasolidarity.Shop'}
  {/if}
</p>
