<?php
/**
 * TWIZA — « Commander à nouveau » lands on the cart, not on checkout.
 *
 * Brief « Modifications UX Compte Client » (13 août 2026), §3 and §4, restated
 * in §8 as the document's only ❌ Prioritaire:
 *
 *   « Ajouter les articles de l'ancienne commande au panier puis rediriger vers
 *     le panier pour validation avant checkout. »
 *
 * PrestaShop 8.2 duplicates the cart and then sends the customer straight to
 * `controller=order` — the first checkout step, which on this shop is the
 * address form. The customer never sees what was put in the basket, and the
 * first screen they get asks them to confirm a delivery address for a purchase
 * they have not yet agreed to.
 *
 * The duplication itself is core's and is kept verbatim, ownership check
 * included: `Order::getCartIdStatic()` is passed the logged-in customer's id,
 * so an order belonging to somebody else resolves to cart 0 and fails to load.
 * Only the destination changes.
 *
 * WHY THE CORE HANDLER IS NEUTRALISED RATHER THAN LEFT TO RUN: it is
 * `OrderControllerCore::postProcess()`, and it reacts to the same
 * `submitReorder` parameter we just consumed. On the success path we redirect
 * and it never runs; on the failure path we do fall through to it, and without
 * unsetting the parameter it would duplicate the cart a second time and stack a
 * second copy of the same error. Removing the parameter is what makes this an
 * interception rather than a duplicate.
 *
 * NOT COVERED: `thecheckout` carries its own reorder handler and would bypass
 * this one. It is disabled on this shop (ps_module.active = 0); if it is ever
 * switched on, its `checkAndMakeSubmitReorderRequest()` needs the same change.
 */
class OrderController extends OrderControllerCore
{
    public function postProcess()
    {
        $idOrder = (int) Tools::getValue('id_order');

        if (Tools::isSubmit('submitReorder') && $this->context->customer->isLogged() && $idOrder) {
            unset($_GET['submitReorder'], $_POST['submitReorder']);

            $oldCart = new Cart(Order::getCartIdStatic($idOrder, $this->context->customer->id));
            $duplication = $oldCart->duplicate();

            if (!$duplication || !Validate::isLoadedObject($duplication['cart'])) {
                $this->errors[] = $this->trans('Sorry. We cannot renew your order.', [], 'Shop.Notifications.Error');
            } elseif (!$duplication['success']) {
                $this->errors[] = $this->trans(
                    'Some items are no longer available, and we are unable to renew your order.',
                    [],
                    'Shop.Notifications.Error'
                );
            } else {
                $this->context->cookie->id_cart = $duplication['cart']->id;
                $context = $this->context;
                $context->cart = $duplication['cart'];
                CartRule::autoAddToCart($context);
                $this->context->cookie->write();

                Tools::redirect($this->context->link->getPageLink('cart', null, null, ['action' => 'show']));
            }
        }

        parent::postProcess();
    }
}
