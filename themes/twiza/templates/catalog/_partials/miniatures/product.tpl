{**
 * TWIZA Clair — every listing renders the theme's own product card.
 *
 * Child-theme override of classic's miniature. The 13 August Marketplace brief
 * asks the listing for a card that carries the artisan, an « Ajouter au panier »
 * button, a working Favoris heart and a uniform promo badge — all of which the
 * homepage card already had. Rather than grow a second card that drifts from the
 * first, the listing now renders the SAME partial, so the Marketplace, the
 * search results and the homepage rails cannot disagree about what a product
 * looks like.
 *
 * WHAT IS DELIBERATELY DROPPED from classic's markup:
 *   · the `<div class="js-product product">` wrapper — the theme card's own
 *     <article class="product"> becomes the grid child instead, and a nested
 *     `.product` inside `.product` would draw the card border twice;
 *   · `product-miniature` / `js-product-miniature` — blockwishlist's Vue bundle
 *     hunts for `js-product-miniature` and injects its own heart, which on this
 *     shop is a dead button (its modals ride `displayFooter`, a hook the bespoke
 *     footer does not call). Not wearing the class is what stops the injection;
 *     the card's own heart, wired to twizacontent's favorites endpoint, replaces
 *     it. See modules/twizacontent/controllers/front/favorites.php.
 *     Wearing it is not an option either way: the bundle does
 *     `miniature.querySelector('.thumbnail-container').append(button)` with no
 *     null check, so a miniature without classic's wrapper would throw and take
 *     the rest of the bundle down with it.
 *   · `quick-view` and the variant links — neither is part of the brief, and the
 *     quick-view modal rides `displayFooter` too.
 *
 * `productClasses` (the bootstrap col-* string classic passes) is ignored on
 * purpose: the listing grid is CSS grid, and the columns would fight it.
 *}
{block name='product_miniature_item'}
  {include file='_partials/tw-product-card.tpl' product=$product}
{/block}
