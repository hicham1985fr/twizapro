{**
 * TWIZA — « Contactez-nous ».
 *
 * WHY THIS FILE EXISTS: classic fills the page with
 * {hook h='displayContactContent'}, and ps_contactinfo is registered on THAT
 * hook as well as on displayContactLeftColumn. So the shop's address, phone and
 * mail were printed twice on one screen — once as the styled column on the
 * left, once again as a bare paragraph under the form, where nothing had asked
 * for them. Rendering the form widget directly drops the second copy.
 *
 * Deliberately not an unhook: ps_contactinfo's default template is the same one
 * the footer and the nav bar use, so taking the module off displayContactContent
 * in the back office is a shop-wide change made to fix one page. The theme is
 * the right place for a theme problem.
 *}
{extends file='page.tpl'}

{block name='page_header_container'}{/block}

{if $layout === 'layouts/layout-left-column.tpl'}
  {block name="left_column"}
    <div id="left-column" class="col-xs-12 col-md-4 col-lg-3">
      {hook h='displayContactLeftColumn'}
    </div>
  {/block}
{else if $layout === 'layouts/layout-right-column.tpl'}
  {block name="right_column"}
    <div id="right-column" class="col-xs-12 col-md-4 col-lg-3">
      {hook h='displayContactRightColumn'}
    </div>
  {/block}
{/if}

{block name='page_content'}
  {widget name='contactform' hook='displayContactContent'}
{/block}
