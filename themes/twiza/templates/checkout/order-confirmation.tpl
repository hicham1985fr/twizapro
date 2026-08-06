{**
 * Child-theme override of classic's order-confirmation.tpl.
 *
 * Only the last block changes. `displayOrderConfirmation2` is where
 * ps_featuredproducts renders, and the theme's own widget override outputs a
 * bare `<div class="products">` of `tw-product-card.tpl` cards — grid only, by
 * design, because on the homepage the surrounding `tw-rail.tpl` supplies the
 * heading AND the `.twiza-home` scope that every `.product*` rule is written
 * against. Rendered straight from the hook there is no such wrapper, so eight
 * unstyled cards stacked full-width, ~3800px of them, under the order summary.
 *
 * So this block supplies what the rail would have: the scope class and a
 * heading. The hook output is captured first and the section is skipped when it
 * is empty, the same auto-hide `tw-rail.tpl` uses — a heading above an empty
 * grid reads as a broken shop.
 *
 * `.twiza-home` here is a STYLING scope, not a claim that this is a home page.
 * It is safe: the JS keyed on it either targets elements this markup does not
 * contain (`[data-count]`, the reveal BLOCKS/CARDS lists) or is a no-op here
 * (the anchor handler only hijacks same-page anchors, and « Commander » points
 * at another page).
 *}
{extends file='parent:checkout/order-confirmation.tpl'}

{block name='hook_order_confirmation_2'}
  {capture name='twOcSuggest'}{hook h='displayOrderConfirmation2'}{/capture}
  {if trim($smarty.capture.twOcSuggest) != ''}
    <section id="content-hook-order-confirmation-footer" class="twiza-home tw-ocsug">
      <div class="tw-ocsug__head">
        <h2>{if $language.iso_code == 'ar'}قد يعجبك أيضاً{else}Vous aimerez aussi{/if}</h2>
      </div>
      {$smarty.capture.twOcSuggest nofilter}
    </section>
  {/if}
{/block}
