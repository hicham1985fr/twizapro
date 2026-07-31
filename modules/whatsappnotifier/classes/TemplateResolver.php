<?php
/**
 * Template Resolver
 *
 * Resolves message templates by replacing placeholders with actual order data.
 * Supports both custom order-state templates and the global default template.
 *
 * @author    Your Company
 * @copyright 2025
 * @license   MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class TemplateResolver
{
    /**
     * Every placeholder the system knows about.
     *
     * @var string[]
     */
    private const AVAILABLE_VARIABLES = [
        '{customer_name}',
        '{customer_firstname}',
        '{customer_lastname}',
        '{customer_phone}',
        '{order_reference}',
        '{order_id}',
        '{order_status}',
        '{order_total}',
        '{order_date}',
        '{shop_name}',
        '{product_list}',
        '{product_name}',
    ];

    /**
     * Resolve a template into a ready-to-send message.
     *
     * @param Order       $order          Order object
     * @param Customer    $customer       Customer object
     * @param OrderState  $orderState     New order-state object
     * @param string|null $customTemplate Per-state template, or null → global default
     *
     * @return string  Fully-resolved message text
     */
    public function resolve(
        Order $order,
        Customer $customer,
        OrderState $orderState,
        ?string $customTemplate = null
    ): string {
        $template = $customTemplate ?? Configuration::get('WHATSAPP_DEFAULT_TEMPLATE');

        if (empty($template)) {
            $template = $this->getDefaultTemplate();
        }

        // ── order-status name in current language ──────────────────────
        $context         = Context::getContext();
        $orderStatusName = $this->resolveOrderStatusName($orderState, $context);

        // ── delivery-address phone (mobile preferred) ─────────────────
        $address = new Address((int) $order->id_address_delivery);
        $phone   = $address->phone_mobile ?: $address->phone;

        // ── product list ───────────────────────────────────────────────
        $currency    = new Currency((int) $order->id_currency);
        $productList = $this->buildProductList($order, $currency);

        // ── placeholder → value map ────────────────────────────────────
        $replacements = [
            '{customer_name}'      => trim($customer->firstname . ' ' . $customer->lastname),
            '{customer_firstname}' => $customer->firstname,
            '{customer_lastname}'  => $customer->lastname,
            '{customer_phone}'     => $phone,
            '{order_reference}'    => $order->reference,
            '{order_id}'           => (string) $order->id,
            '{order_status}'       => $orderStatusName,
            '{order_total}'        => Tools::displayPrice($order->total_paid, $currency),
            '{order_date}'         => Tools::displayDate($order->date_add, null, false),
            '{shop_name}'          => Configuration::get('PS_SHOP_NAME'),
            '{product_list}'       => $productList,
            '{product_name}'       => $this->buildFirstProductName($order),
        ];

        return str_replace(
            array_keys($replacements),
            array_values($replacements),
            $template
        );
    }

    // ────────────────────────────────────────────────────────────────────
    // Validation & helpers
    // ────────────────────────────────────────────────────────────────────

    /**
     * Light syntax check on a raw template string.
     *
     * @param string $template
     *
     * @return array  ['valid' => bool, 'errors' => [], 'warnings' => []]
     */
    public function validate(string $template): array
    {
        $result = [
            'valid'    => true,
            'errors'   => [],
            'warnings' => [],
        ];

        if (empty($template)) {
            $result['valid']    = false;
            $result['errors'][] = 'Template cannot be empty';
            return $result;
        }

        // warn on unknown placeholders
        preg_match_all('/\{([^}]+)\}/', $template, $matches);

        foreach ($matches[0] ?? [] as $variable) {
            if (!in_array($variable, self::AVAILABLE_VARIABLES)) {
                $result['warnings'][] = sprintf(
                    'Unknown variable: %s. Available: %s',
                    $variable,
                    implode(', ', self::AVAILABLE_VARIABLES)
                );
            }
        }

        if (strlen($template) > 4096) {
            $result['warnings'][] = 'Template is very long (' . strlen($template) . ' chars). '
                                  . 'WhatsApp may truncate it.';
        }

        return $result;
    }

    /**
     * @return string[]
     */
    public function getAvailableVariables(): array
    {
        return self::AVAILABLE_VARIABLES;
    }

    /**
     * Render a template with hard-coded sample data — useful in back-office previews.
     *
     * @param string $template
     *
     * @return string
     */
    public function preview(string $template): string
    {
        $sample = [
            '{customer_name}'      => 'John Doe',
            '{customer_firstname}' => 'John',
            '{customer_lastname}'  => 'Doe',
            '{customer_phone}'     => '+212600000000',
            '{order_reference}'    => 'ABCDEFGH',
            '{order_id}'           => '12345',
            '{order_status}'       => 'Shipped',
            '{order_total}'        => '$99.99',
            '{order_date}'         => date('Y-m-d'),
            '{shop_name}'          => Configuration::get('PS_SHOP_NAME') ?: 'My Shop',
            '{product_list}'       => "- T-shirt × 2 — $25.00\n- Jeans × 1 — $49.99",
        ];

        return str_replace(array_keys($sample), array_values($sample), $template);
    }

    /**
     * Return every placeholder actually present in a template string.
     *
     * @param string $template
     *
     * @return string[]
     */
    public function extractVariables(string $template): array
    {
        preg_match_all('/\{([^}]+)\}/', $template, $matches);
        return !empty($matches[0]) ? array_unique($matches[0]) : [];
    }

    /**
     * Strip tags and trim — safe for DB storage.
     *
     * @param string $template
     *
     * @return string
     */
    public function sanitize(string $template): string
    {
        return trim(strip_tags($template));
    }

    // ────────────────────────────────────────────────────────────────────
    // Private helpers
    // ────────────────────────────────────────────────────────────────────

    /**
     * Build a formatted product list string from order products.
     *
     * @param Order    $order
     * @param Currency $currency
     *
     * @return string  e.g. "- Product A × 2 — 50.00 MAD\n- Product B × 1 — 30.00 MAD"
     */
    private function buildFirstProductName(Order $order): string
    {
        $products = $order->getProducts();
        if (empty($products)) {
            return '';
        }
        $first = reset($products);
        return $first['product_name'] ?? '';
    }

    private function buildProductList(Order $order, Currency $currency): string
    {
        $products = $order->getProducts();
        $lines    = [];

        foreach ($products as $product) {
            $name     = $product['product_name'];
            $qty      = (int) $product['product_quantity'];
            $unitPrice = Tools::displayPrice($product['unit_price_tax_incl'], $currency);
            $totalPrice = Tools::displayPrice($product['total_price_tax_incl'], $currency);

            $lines[] = "- {$name} × {$qty} — {$unitPrice} (المجموع: {$totalPrice})";
        }

        return implode("\n", $lines);
    }

    /**
     * Pull the human-readable status label in the active language.
     *
     * OrderState->name is a language-indexed array in PS 8.  Falls back to
     * the default language, then to whatever entry exists first.
     *
     * @param OrderState $orderState
     * @param Context    $context
     *
     * @return string
     */
    private function resolveOrderStatusName(OrderState $orderState, Context $context): string
    {
        if (is_array($orderState->name)) {
            return $orderState->name[$context->language->id]
                ?? $orderState->name[Configuration::get('PS_LANG_DEFAULT')]
                ?? reset($orderState->name);
        }

        return (string) $orderState->name;
    }

    /**
     * Hardcoded fallback used when no template is configured at all.
     *
     * @return string
     */
    private function getDefaultTemplate(): string
    {
        return 'Hello {customer_name}, your order {order_reference} status has been updated to: {order_status}. Thank you for your purchase!';
    }
}
