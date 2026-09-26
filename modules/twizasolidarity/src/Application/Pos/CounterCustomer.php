<?php
/**
 * TWIZA Solidarity — the one customer record every counter sale is booked to.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A WALK-IN BUYER HAS NO ACCOUNT, AND INVENTING ONE PER SALE WOULD BE   │
 * │  WORSE THAN HAVING NONE.                                               │
 * │                                                                        │
 * │  Three options were weighed. A fresh anonymous customer per sale is    │
 * │  tidy in theory and produces hundreds of empty identity records that   │
 * │  look like people and are not. No PrestaShop order at all leaves the   │
 * │  cooperative's settlement with nothing to attach to and the sale       │
 * │  invisible to the accounts. One named generic record keeps the sale    │
 * │  visible where every other sale is, and claims no identity it does     │
 * │  not have.                                                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THE ADDRESS IS THE SHOP'S, NOT A BUYER'S
 *
 * PrestaShop wants a delivery and an invoice address on an order. A counter
 * sale is delivered by handing it over, so the truthful address is the point
 * of sale itself — the place the goods actually left. Writing a plausible
 * customer address there would be fabricating a destination.
 *
 * WHAT THIS DOES NOT RECORD
 *
 * No payment. On the owner's instruction the module records a handover, not a
 * transaction. The order carries the shop's ordinary payment label so it is
 * not silently special, and nothing here claims money changed hands — because
 * nothing here can verify that it did.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Pos;

use Twiza\Solidarity\Domain\Till\TillPolicy;

final class CounterCustomer
{
    /** Recognisable at a glance in a list of real customers. */
    public const EMAIL = 'comptoir@twiza.invalid';
    public const FIRSTNAME = 'Vente';
    public const LASTNAME = 'au comptoir';

    /**
     * The generic record, created once and found thereafter.
     *
     * The address is `.invalid` on purpose: it is reserved so that nothing can
     * ever route to it, which is the truth about a counter buyer — there is
     * nobody to write to. It also means this record can never be mistaken for
     * a reachable customer, and the invitation service already refuses such an
     * address outright.
     */
    public function id(): int
    {
        $existing = (int) \Db::getInstance()->getValue(
            'SELECT `id_customer` FROM `' . _DB_PREFIX_ . 'customer`
              WHERE `email` = \'' . pSQL(self::EMAIL) . '\' AND `deleted` = 0'
        );

        if ($existing > 0) {
            return $existing;
        }

        $customer = new \Customer();
        $customer->email = self::EMAIL;
        $customer->firstname = self::FIRSTNAME;
        $customer->lastname = self::LASTNAME;
        $customer->active = 1;
        $customer->passwd = \Tools::hash(\Tools::passwdGen(32, 'BOTH'));
        $customer->note = 'Generic record for over-the-counter sales. Not a person.';

        return $customer->add() ? (int) $customer->id : 0;
    }

    /* ── THE READ-ONLY PAIR ──
       `id()` and `addressId()` above CREATE what they cannot find, which is
       right for a sale and wrong for a quote. A screen that priced a basket
       would otherwise bring a customer record and an address into existence
       just by being looked at, and a cashier who opened the counter and
       walked away would have left rows behind.

       These two look and return 0. `CounterQuote` uses them; nothing else
       should need to. */

    public function existingId(): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT `id_customer` FROM `' . _DB_PREFIX_ . 'customer`
              WHERE `email` = \'' . pSQL(self::EMAIL) . '\' AND `deleted` = 0'
        );
    }

    public function existingAddressId(int $idSalesPoint): int
    {
        $idCustomer = $this->existingId();

        if ($idCustomer <= 0 || $idSalesPoint < 1) {
            return 0;
        }

        return (int) \Db::getInstance()->getValue(
            'SELECT `id_address` FROM `' . _DB_PREFIX_ . 'address`
              WHERE `id_customer` = ' . $idCustomer . '
                AND `alias` = \'' . pSQL('POS-' . $idSalesPoint) . '\' AND `deleted` = 0'
        );
    }

    /**
     * The address of a sales point, as this customer's.
     *
     * One per point, so an order shows where the sale physically happened
     * rather than a single head-office line that would be the same for every
     * counter in the country.
     */
    public function addressId(int $idSalesPoint): int
    {
        $idCustomer = $this->id();

        if ($idCustomer <= 0) {
            return 0;
        }

        $alias = 'POS-' . $idSalesPoint;

        $existing = (int) \Db::getInstance()->getValue(
            'SELECT `id_address` FROM `' . _DB_PREFIX_ . 'address`
              WHERE `id_customer` = ' . $idCustomer . '
                AND `alias` = \'' . pSQL($alias) . '\' AND `deleted` = 0'
        );

        if ($existing > 0) {
            return $existing;
        }

        $point = \Db::getInstance()->getRow(
            'SELECT `legal_name`, `address_line1`, `postal_code`, `id_ts_geo_city`
               FROM `' . _DB_PREFIX_ . 'ts_sales_point`
              WHERE `id_ts_sales_point` = ' . (int) $idSalesPoint
        );

        if (!$point) {
            return 0;
        }

        $address = new \Address();
        $address->id_customer = $idCustomer;
        $address->id_country = (int) \Configuration::get('PS_COUNTRY_DEFAULT');
        $address->alias = $alias;
        $address->firstname = self::FIRSTNAME;
        $address->lastname = self::LASTNAME;
        $address->address1 = (string) ($point['address_line1'] ?: $point['legal_name']);
        $address->postcode = (string) $point['postal_code'];
        $address->city = (string) ($point['legal_name'] ?: 'Point de vente');

        return $address->add() ? (int) $address->id : 0;
    }

    /**
     * Turn a basket into a PrestaShop order.
     *
     * Goes through Cart + validateOrder rather than writing order rows
     * directly: every consumer of an order — invoices, the order list, the
     * carrier, the module's own reconciliation — expects what validateOrder
     * produces, and a hand-built order is a shape that works until the first
     * thing reads a column nobody filled.
     *
     * THE COST OF DOING IT PROPERLY, STATED PLAINLY: validateOrder fires
     * `actionValidateOrder`. On this shop that hook reaches the WhatsApp
     * notifier. Its last successful send was 2026-05-18 and the 25 attempts
     * since have all failed, so nothing is expected to leave — but a row will
     * be written to `whatsapp_conversation` either way, and the caller should
     * read that table before and after the first real sale rather than trust
     * this paragraph.
     *
     * @return array{id_order?:int, id_cart?:int, message?:string, detail?:string}
     */
    /**
     * @param array<int, array{id_product:int, id_product_attribute:int, quantity:int}> $lines
     */
    public function createOrder(
        array $lines,
        int $idSalesPoint,
        int $idEmployee,
        ?string $discount = null
    ): array {
        if ($lines === []) {
            return ['message' => 'A counter order needs at least one line.'];
        }

        $idCustomer = $this->id();

        if ($idCustomer <= 0) {
            return ['message' => 'The counter customer record could not be created.'];
        }

        $idAddress = $this->addressId($idSalesPoint);

        if ($idAddress <= 0) {
            return ['message' => 'The sales point has no usable address.'];
        }

        /* ── LA LANGUE DU CONTEXTE EST EMPRUNTÉE, PAS PRISE ──
           La suite doit basculer le contexte partagé sur la langue de la
           BOUTIQUE : `Cart::updateQty()` et `validateOrder()` lisent le
           contexte ambiant, et une commande appartient à la langue de la
           boutique, pas à celle du caissier.

           Mais ce contexte est celui de la REQUÊTE, et il n'était jamais
           rendu. Constaté en salle : l'écran du caissier en français, puis
           l'écran de confirmation entièrement en arabe — nom du produit
           compris — puis le français de retour à la requête suivante. Ce
           n'était pas un défaut de traduction : c'était cette ligne, et tout
           ce qui se rendait après elle dans la même requête.

           D'où la délégation : huit sorties possibles plus les exceptions, et
           `finally` est la seule forme qui les couvre toutes. */
        $context = \Context::getContext();

        /* Les quatre champs que la suite emprunte, et qu'elle empruntait sans
           les rendre. La langue est celle qui s'est vue en salle ; le client
           « comptoir » et l'employé comptaient tout autant, puisque ce qui se
           rend après la vente dans la MÊME requête les lit. */
        $borrowed = [
            'language' => $context->language,
            'customer' => $context->customer,
            'currency' => $context->currency,
            'employee' => $context->employee,
        ];

        try {
            return $this->buildAndValidate($context, $lines, $idSalesPoint, $idEmployee, $discount, $idCustomer, $idAddress);
        } finally {
            $context->language = $borrowed['language'];
            $context->customer = $borrowed['customer'];
            $context->currency = $borrowed['currency'];
            $context->employee = $borrowed['employee'];
        }
    }

    /**
     * Le panier, la commande, et le contexte que PrestaShop exige pour les
     * construire. Appelé UNIQUEMENT par `createOrder()`, qui rend la langue du
     * contexte quoi qu'il arrive ici.
     *
     * @param array<int, array<string, mixed>> $lines
     *
     * @return array<string, mixed>
     */
    private function buildAndValidate(
        \Context $context,
        array $lines,
        int $idSalesPoint,
        int $idEmployee,
        ?string $discount,
        int $idCustomer,
        int $idAddress
    ): array {

        /* ── THE CONTEXT IS BUILT BEFORE THE CART, NOT AFTER ──
           `Cart::updateQty()` fires `actionCartUpdateQuantityBefore`, and the
           modules on it reach `Context::getComputingPrecision()`, which needs a
           currency. Setting the context afterwards — which is what this method
           did first — throws before the product is ever added. It happened to
           surface on the command line; inside an admin request the context is
           already populated and the same code would have worked by accident,
           which is the worse of the two outcomes. */
        $context->customer = new \Customer($idCustomer);
        $context->currency = new \Currency((int) \Configuration::get('PS_CURRENCY_DEFAULT'));
        $context->language = new \Language((int) \Configuration::get('PS_LANG_DEFAULT'));

        /* PrestaShop's own stock movement, written inside validateOrder, has a
           NOT NULL `id_employee`. Without this the INSERT fails after the order
           row already exists, which is how the first two attempts left orders
           in state 0 — rows that are not orders. The employee is the cashier,
           passed in, never invented here. */
        if ($idEmployee > 0) {
            $context->employee = new \Employee($idEmployee);
        }

        $cart = new \Cart();
        $cart->id_customer = $idCustomer;
        $cart->id_address_delivery = $idAddress;
        $cart->id_address_invoice = $idAddress;
        $cart->id_lang = (int) \Configuration::get('PS_LANG_DEFAULT');
        $cart->id_currency = (int) \Configuration::get('PS_CURRENCY_DEFAULT');
        $cart->id_shop = (int) $context->shop->id;
        $cart->id_carrier = (int) \Configuration::get('PS_CARRIER_DEFAULT');
        $cart->recyclable = 0;
        $cart->gift = 0;

        if (!$cart->add()) {
            return ['message' => 'The counter cart could not be created.'];
        }

        /* ── EVERY LINE, NOT THE FIRST ──
           This took one product and one quantity until a kiosk list arrived
           with three. The reservation, the fulfilment and their item tables
           were already plural; the CART was the last single-line thing in the
           chain, and a basket sold here would have become an order with one
           line while the ledger took out three. */
        foreach ($lines as $line) {
            $idProduct = (int) $line['id_product'];
            $idAttribute = (int) $line['id_product_attribute'];
            $quantity = (int) $line['quantity'];

            if (!$cart->updateQty($quantity, $idProduct, $idAttribute > 0 ? $idAttribute : null)) {
                return ['message' => 'That product could not be added to the counter cart.'];
            }
        }

        /* ── THE DISCOUNT, APPLIED BY PRESTASHOP ──
           A cart rule, because PrestaShop owns what a customer pays
           (ADR-020): the reduction, the tax on it and `total_discounts`
           are its arithmetic and not this module's. What this module
           records is the DECISION — who authorized it and why —
           in `ts_pos_discount`, beside the rule's id so the two can
           never be told apart by guesswork later.

           Applied AFTER every line and BEFORE `validateOrder`, because a
           rule added to an empty cart reduces nothing and one added
           afterwards reduces an order that has already been totalled. */
        $idCartRule = 0;

        if ($discount !== null && $discount !== '') {
            $idCartRule = $this->applyDiscount($cart, $discount, $idSalesPoint);

            if ($idCartRule < 1) {
                return ['message' => 'The discount could not be applied to the counter cart.'];
            }
        }

        /* validateOrder reads the cart off the context, not the argument. */
        $context->cart = $cart;

        /* ── WHICH MODULE THE ORDER IS BOOKED AGAINST ──
           `validateOrder` refuses an inactive module outright, and this shop
           sells cash on delivery: ps_cashondelivery carries 71 of its orders
           and quickorder the other 1,565. ps_checkpayment is installed and
           switched off, which is why the first attempt here failed with
           « Payment module is not active ».

           Cash on delivery is also the honest label for a counter sale: the
           goods and the money change hands at the same moment. It records no
           payment in this module — the order simply is not special. */
        $payment = \Module::getInstanceByName('ps_cashondelivery');

        if (!$payment || !$payment->active) {
            return ['message' => 'The cash-on-delivery module is not available to book the order against.'];
        }

        try {
            $payment->validateOrder(
                (int) $cart->id,
                /* Delivered, not « in preparation ». A counter sale is handed
                   over in the same instant it is created; there is nothing to
                   prepare, and booking it as preparing would put an order in a
                   queue that nobody is going to work. It also avoids a second
                   state change, and therefore a second notifier hook. */
                (int) \Configuration::get('PS_OS_DELIVERED'),
                (float) $cart->getOrderTotal(true, \Cart::BOTH),
                'Vente au comptoir',
                null,
                [],
                (int) $cart->id_currency,
                false,
                $context->customer->secure_key
            );
        } catch (\Throwable $e) {
            /* The sentence and the exception text are two fields, not one
               concatenation: a message built by gluing an English fragment to
               a PHP exception can never match a translation unit, and the
               screen would print that one line in English on an Arabic page.
               The detail still reaches the employee — it is the only thing
               that says WHY PrestaShop refused. */
            return [
                'message' => 'PrestaShop refused the counter order.',
                'detail' => $e->getMessage(),
            ];
        }

        $idOrder = (int) \Order::getIdByCartId((int) $cart->id);

        if ($idOrder <= 0) {
            return ['message' => 'The order was not created from the counter cart.'];
        }

        /* ── THE TOTAL, FIXED AS A STRING AT THE BOUNDARY ──
           `getOrderTotal()` returns a float and `validateOrder()` demands one,
           so the amount is a float for exactly as long as PrestaShop's API
           requires and not one line longer. It leaves here as a scale-6
           string, and the till never reads it back out of `orders` — a drawer
           reconciling against a figure PrestaShop recomputed would be
           reconciling against the same number twice (`TillPolicy`'s header). */
        return [
            'id_order' => $idOrder,
            'id_cart' => (int) $cart->id,
            'total' => TillPolicy::normalise((string) $cart->getOrderTotal(true, \Cart::BOTH)),
            /* 0 when no discount was asked for. The caller records the
               decision against this id; absent means there was none. */
            'id_cart_rule' => $idCartRule,
        ];
    }

    /**
     * A cart rule for exactly this sale, used once and never again.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  NOT A VOUCHER. A COUNTER DISCOUNT IS A ONE-TIME DECISION AND  │
     * │  THE RULE IS SHAPED TO MAKE IT IMPOSSIBLE TO BE ANYTHING ELSE. │
     * │                                                                │
     * │  Bound to the counter customer, quantity 1, one per user, no   │
     * │  partial use, and a code nobody could type by accident. It     │
     * │  cannot be reused, cannot be found by a shopper, and cannot    │
     * │  leak into the front office.                                   │
     * └────────────────────────────────────────────────────────────────┘
     *
     * Returns the rule's id, or 0.
     */
    private function applyDiscount(\Cart $cart, string $amount, int $idSalesPoint): int
    {
        $now = time();

        try {
            $rule = new \CartRule();
            $rule->id_customer = (int) $cart->id_customer;
            $rule->date_from = date('Y-m-d H:i:s', $now - 60);
            /* Long enough that a slow order cannot outlive it, short
               enough that a rule left behind by a failure expires on its
               own rather than sitting in the catalogue forever. */
            $rule->date_to = date('Y-m-d H:i:s', $now + 3600);
            $rule->quantity = 1;
            $rule->quantity_per_user = 1;
            $rule->partial_use = 0;
            $rule->priority = 1;
            $rule->code = 'TS-POS-' . $idSalesPoint . '-' . $now . '-' . $cart->id;
            $rule->reduction_amount = (float) $amount;
            /* TAX INCLUDED, to match the figure the screen showed and the
               figure the cashier took a tender against. */
            $rule->reduction_tax = 1;
            $rule->reduction_currency = (int) $cart->id_currency;
            $rule->free_shipping = 0;
            $rule->active = 1;

            foreach (\Language::getLanguages(false) as $language) {
                $rule->name[(int) $language['id_lang']] = 'Remise au comptoir';
            }

            if (!$rule->add()) {
                return 0;
            }

            if (!$cart->addCartRule((int) $rule->id)) {
                /* The rule exists and the cart refused it. Deleting it is
                   the only way this does not leave a usable voucher in the
                   catalogue for an hour. */
                $rule->delete();

                return 0;
            }

            return (int) $rule->id;
        } catch (\Throwable $e) {
            return 0;
        }
    }
}
