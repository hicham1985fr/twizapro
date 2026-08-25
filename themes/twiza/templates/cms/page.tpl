{**
 * TWIZA Clair — CMS page router (child theme override of classic cms/page.tpl)
 *
 * Most CMS pages render their Back-Office HTML body as usual. A small set of
 * brand "experience" pages (Notre modèle, Territoires…) are instead rendered
 * from a dedicated, fully translatable theme template, keyed by the CMS id.
 *
 * WHICH id is a shop question, not a theme one, so the router asks the map:
 * $twiza_map is assigned by twizacontent on every front controller, and is
 * editable at BO ▸ Apparence ▸ Twiza — Contenu ▸ « Pages & catégories ».
 * Each `|default:` below is this shop's own id, so a shop running the theme
 * WITHOUT that module routes exactly as it always did. Degrading to today is
 * the floor; there is no arrangement here that produces a blank page.
 *
 * Shipped map: id 10 → Notre modèle · 11 → Khémisset · 12 → Bejaâd ·
 *       13 → Nos univers · 14 → Territoires (the hub page; 11 and 12 are
 *       the per-territory pages it links into) · 16 → Les créations TWIZA
 *       (the pre-territorial catalogue, reached from the Nos univers grid).
 *       Adding a page? Add the key in the module's mapDefaults() and a row in
 *       mapFields(), then branch on it here.
 *}
{extends file='page.tpl'}

{block name='page_title'}{$cms.meta_title}{/block}

{block name='page_content_container'}
  {if $cms.id == $twiza_map.modele|default:10}
    {include file='cms/_pages/notre-modele.tpl'}
  {elseif $cms.id == $twiza_map.khemisset|default:11}
    {include file='cms/_pages/territoire.tpl' terr='khemisset'}
  {elseif $cms.id == $twiza_map.bejaad|default:12}
    {include file='cms/_pages/territoire.tpl' terr='bejaad'}
  {elseif $cms.id == $twiza_map.univers|default:13}
    {include file='cms/_pages/notre-univers.tpl'}
  {elseif $cms.id == $twiza_map.territoires|default:14}
    {include file='cms/_pages/territoires.tpl'}
  {elseif $cms.id == $twiza_map.creations|default:16}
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
