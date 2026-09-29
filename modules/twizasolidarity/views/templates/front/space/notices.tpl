{*
 * News from TWIZA (ADR-300) — what TWIZA did that concerns this partner,
 * read from what happened: nothing is written to be shown here, so nothing
 * can be forgotten to be written.
 *
 * « New » is per person: after the moment THIS member last opened the page.
 * Opening it marks it read, after it has been shown — so the items still say
 * « new » here, and not on the next visit.
 *}
{include file='module:twizasolidarity/views/templates/front/space/_news.tpl' tsNewsItems=$ts_view.news.items}
<p class="ts-space__footnote">
  {l s='The last 90 days. Each line leads to the section that holds its detail.' d='Modules.Twizasolidarity.Shop'}
</p>
