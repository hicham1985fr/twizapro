{**
 * TWIZA Clair — CMS page router (child theme override of classic cms/page.tpl)
 *
 * Most CMS pages render their Back-Office HTML body as usual. A small set of
 * brand "experience" pages (Notre modèle, Territoires…) are instead rendered
 * from a dedicated, fully translatable theme template, keyed by the CMS id.
 *
 * Map: id 10 → Notre modèle · id 11 → Khémisset · id 12 → Bejaâd ·
 *       id 13 → Nos univers · id 14 → Territoires (the hub page; 11 and 12 are
 *       the per-territory pages it links into) · id 16 → Les créations TWIZA
 *       (the pre-territorial catalogue, reached from the Nos univers grid).
 *       Add new entries as more pages are built.
 *}
{extends file='page.tpl'}

{block name='page_title'}{$cms.meta_title}{/block}

{block name='page_content_container'}
  {if $cms.id == 10}
    {include file='cms/_pages/notre-modele.tpl'}
  {elseif $cms.id == 11}
    {include file='cms/_pages/territoire.tpl' terr='khemisset'}
  {elseif $cms.id == 12}
    {include file='cms/_pages/territoire.tpl' terr='bejaad'}
  {elseif $cms.id == 13}
    {include file='cms/_pages/notre-univers.tpl'}
  {elseif $cms.id == 14}
    {include file='cms/_pages/territoires.tpl'}
  {elseif $cms.id == 16}
    {include file='cms/_pages/creations.tpl'}
  {else}
    <section id="content" class="page-content page-cms page-cms-{$cms.id}">
      {block name='cms_content'}
        {$cms.content nofilter}
      {/block}
      {block name='hook_cms_dispute_information'}
        {hook h='displayCMSDisputeInformation'}
      {/block}
      {block name='hook_cms_print_button'}
        {hook h='displayCMSPrintButton'}
      {/block}
    </section>
  {/if}
{/block}
