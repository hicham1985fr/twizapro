{**
 * TWIZA Clair — order detail: one account of where the order is, not two.
 *
 * Brief « Modifications UX Compte Client » (13 août 2026) §4:
 *   « Suivi commande — double affichage du suivi — conserver une seule
 *     représentation claire, idéalement la timeline visuelle. »
 *
 * The two are: classic's « Suivez l'état de votre commande étape par étape »
 * table, and the horizontal timeline `orderworkflowphases` prints through
 * displayOrderDetail (its OWP_ENABLE_CUSTOMER_VIEW is on). Both list the same
 * states in the same order; the timeline is the one the brief keeps.
 *
 * The table is not deleted, it is made conditional. If the module is switched
 * off, uninstalled, or answers nothing for an order placed before its phases
 * existed, `$HOOK_DISPLAYORDERDETAIL` comes back empty and classic's table
 * takes over — an order whose status a customer cannot read anywhere would be
 * a worse defect than the one this fixes.
 *
 * Everything else on the page is classic's, unchanged.
 *}
{extends file='parent:customer/order-detail.tpl'}

{block name='order_history'}
  {if !($HOOK_DISPLAYORDERDETAIL|strip_tags|trim)}
    {$smarty.block.parent}
  {/if}
{/block}
