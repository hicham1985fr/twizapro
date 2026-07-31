<?php
/**
 * AdminDeleteOrdersController
 *
 * Handles single-order AJAX deletion and bulk-order deletion.
 * All deletions cascade through related PS tables and restore stock.
 *
 * @author  Ali Bouhtak
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminDeleteOrdersController extends ModuleAdminController
{
    /** @var array Cache of table-existence checks */
    private $tableCache = [];

    public function __construct()
    {
        parent::__construct();
        $this->bootstrap = true;
    }

    /* ══════════════════════════ Routing ══════════════════════════════════════════════════════
     * PS auto-routing uses Tools::toCamelCase() which lowercases the action first, so
     * 'deleteOrder' → 'deleteorder' → method 'ajaxProcessDeleteorder' (wrong).
     * We override postProcess() to do explicit routing instead.
     * ══════════════════════════════════════════════════════════════════════════════════════════ */

    public function postProcess()
    {
        $action = Tools::getValue('action');

        if ($action === 'deleteOrder') {
            $this->ajaxProcessDeleteOrder();
            return;
        }

        if ($action === 'bulkDeleteOrders') {
            $this->ajaxProcessBulkDeleteOrders();
            return;
        }

        parent::postProcess();
    }

    public function ajaxProcessDeleteOrder()
    {
        $id_order       = (int) Tools::getValue('id_order');
        $delete_customer = (bool) Tools::getValue('delete_customer');

        if ($id_order < 1) {
            $this->sendJson(['success' => false]);
            return;
        }

        $result = $this->deleteOrder($id_order, $delete_customer);
        $this->sendJson($result);
    }

    public function ajaxProcessBulkDeleteOrders()
    {
        $raw = Tools::getValue('id_orders');

        if (!is_array($raw) || empty($raw)) {
            $this->sendJson(['success' => false, 'deleted' => 0, 'failed' => 0]);
            return;
        }

        $deleted = 0;
        $failed  = 0;

        foreach ($raw as $raw_id) {
            $id_order = (int) $raw_id;
            if ($id_order < 1) {
                continue;
            }
            $result = $this->deleteOrder($id_order, false);
            $result['success'] ? $deleted++ : $failed++;
        }

        $this->sendJson([
            'success' => true,
            'deleted' => $deleted,
            'failed'  => $failed,
        ]);
    }

    /* ══════════════════════════ Core delete logic ══════════════════════════ */

    /**
     * Permanently delete one order and all its related data.
     *
     * @param  int  $id_order
     * @param  bool $delete_customer  Also delete the customer if they have no other orders.
     * @return array ['success' => bool]
     */
    protected function deleteOrder($id_order, $delete_customer = false)
    {
        $id_order = (int) $id_order;

        $order = new Order($id_order);
        if (!Validate::isLoadedObject($order)) {
            PrestaShopLogger::addLog(
                'DeleteOrders: order #' . $id_order . ' not found — skipped.',
                2, null, 'Order', $id_order
            );
            return ['success' => false];
        }

        $id_cart     = (int) $order->id_cart;
        $id_customer = (int) $order->id_customer;
        $reference   = pSQL($order->reference);

        Db::getInstance()->execute('START TRANSACTION');

        try {
            /* 1. Restore stock BEFORE any row is deleted */
            $this->restoreStock($id_order);

            /* 2. Cascade delete all related rows */
            $this->deleteCascade($id_order, $id_cart, $reference);

            /* 3. Optionally delete the customer */
            if ($delete_customer && $id_customer > 0) {
                $remaining = (int) Db::getInstance()->getValue(
                    'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'orders`
                     WHERE `id_customer` = ' . $id_customer
                );
                if ($remaining === 0) {
                    $this->deleteCustomer($id_customer);
                }
            }

            Db::getInstance()->execute('COMMIT');
            return ['success' => true];

        } catch (Exception $e) {
            Db::getInstance()->execute('ROLLBACK');
            PrestaShopLogger::addLog(
                'DeleteOrders: failed to delete order #' . $id_order . ' — ' . $e->getMessage(),
                3, null, 'Order', $id_order
            );
            return ['success' => false];
        }
    }

    /* ══════════════════════════ Stock restoration ══════════════════════════ */

    /**
     * Increment stock_available quantities for every product/combination in the order.
     */
    protected function restoreStock($id_order)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT `id_product`, `id_product_attribute`, `product_quantity`
             FROM `' . _DB_PREFIX_ . 'order_detail`
             WHERE `id_order` = ' . (int) $id_order
        );

        if (empty($rows)) {
            return;
        }

        foreach ($rows as $row) {
            StockAvailable::updateQuantity(
                (int) $row['id_product'],
                (int) $row['id_product_attribute'],
                (int) $row['product_quantity']
            );
        }
    }

    /* ══════════════════════════ Cascade delete ══════════════════════════ */

    /**
     * Delete all rows related to $id_order in the correct dependency order.
     *
     * Tables that are critical (always exist in PS 1.7+) use direct execute().
     * Tables that are optional / version-dependent use safeDelete().
     */
    protected function deleteCascade($id_order, $id_cart, $reference)
    {
        $p = _DB_PREFIX_;
        $o = (int) $id_order;

        /* ── Order detail ── */
        $this->safeDelete(
            "DELETE FROM `{$p}order_detail_tax`
             WHERE `id_order_detail` IN (
                 SELECT `id_order_detail` FROM `{$p}order_detail` WHERE `id_order` = {$o}
             )"
        );
        Db::getInstance()->execute("DELETE FROM `{$p}order_detail` WHERE `id_order` = {$o}");

        /* ── Cart rules ── */
        Db::getInstance()->execute("DELETE FROM `{$p}order_cart_rule` WHERE `id_order` = {$o}");

        /* ── Invoices ── */
        $this->safeDelete(
            "DELETE FROM `{$p}order_invoice_tax`
             WHERE `id_order_invoice` IN (
                 SELECT `id_order_invoice` FROM `{$p}order_invoice` WHERE `id_order` = {$o}
             )"
        );
        $this->safeDelete(
            "DELETE FROM `{$p}order_invoice_payment` WHERE `id_order` = {$o}"
        );
        Db::getInstance()->execute("DELETE FROM `{$p}order_invoice` WHERE `id_order` = {$o}");

        /* ── Payments (linked by reference, not id_order) ── */
        if ($reference !== '') {
            Db::getInstance()->execute(
                "DELETE FROM `{$p}order_payment` WHERE `order_reference` = '{$reference}'"
            );
        }

        /* ── Slips / returns ── */
        $this->safeDelete(
            "DELETE FROM `{$p}order_slip_detail`
             WHERE `id_order_slip` IN (
                 SELECT `id_order_slip` FROM `{$p}order_slip` WHERE `id_order` = {$o}
             )"
        );
        $this->safeDelete("DELETE FROM `{$p}order_slip` WHERE `id_order` = {$o}");

        $this->safeDelete(
            "DELETE FROM `{$p}order_return_detail`
             WHERE `id_order_return` IN (
                 SELECT `id_order_return` FROM `{$p}order_return` WHERE `id_order` = {$o}
             )"
        );
        $this->safeDelete("DELETE FROM `{$p}order_return` WHERE `id_order` = {$o}");

        /* ── Carrier / history ── */
        Db::getInstance()->execute("DELETE FROM `{$p}order_carrier` WHERE `id_order` = {$o}");
        Db::getInstance()->execute("DELETE FROM `{$p}order_history` WHERE `id_order` = {$o}");

        /* ── Customer messages / threads ── */
        $this->safeDelete(
            "DELETE FROM `{$p}customer_message`
             WHERE `id_customer_thread` IN (
                 SELECT `id_customer_thread` FROM `{$p}customer_thread` WHERE `id_order` = {$o}
             )"
        );
        $this->safeDelete("DELETE FROM `{$p}customer_thread` WHERE `id_order` = {$o}");

        /* ── Cart ── */
        if ($id_cart > 0) {
            $c = (int) $id_cart;
            $this->safeDelete("DELETE FROM `{$p}cart_product`    WHERE `id_cart` = {$c}");
            $this->safeDelete("DELETE FROM `{$p}cart_cart_rule`  WHERE `id_cart` = {$c}");
            $this->safeDelete("DELETE FROM `{$p}cart`            WHERE `id_cart` = {$c}");
        }

        /* ── The order itself ── */
        Db::getInstance()->execute("DELETE FROM `{$p}orders` WHERE `id_order` = {$o}");
    }

    /* ══════════════════════════ Customer deletion ══════════════════════════ */

    /**
     * Remove a customer and their directly-owned address / guest records.
     * Called only when the customer has zero remaining orders.
     */
    protected function deleteCustomer($id_customer)
    {
        $id_customer = (int) $id_customer;
        $p = _DB_PREFIX_;

        $this->safeDelete("DELETE FROM `{$p}customer_message` WHERE `id_customer` = {$id_customer}");
        $this->safeDelete("DELETE FROM `{$p}customer_thread`  WHERE `id_customer` = {$id_customer}");
        $this->safeDelete("DELETE FROM `{$p}address`          WHERE `id_customer` = {$id_customer}");
        $this->safeDelete("DELETE FROM `{$p}guest`            WHERE `id_customer` = {$id_customer}");
        Db::getInstance()->execute("DELETE FROM `{$p}customer` WHERE `id_customer` = {$id_customer}");
    }

    /* ══════════════════════════ Helpers ══════════════════════════ */

    /**
     * Execute a DELETE that may target a table not present in every PS version.
     * Uses a savepoint so a missing-table error doesn't poison the outer transaction.
     */
    protected function safeDelete($sql)
    {
        $db = Db::getInstance();
        $db->execute('SAVEPOINT do_safe_delete');
        try {
            $db->execute($sql);
            $db->execute('RELEASE SAVEPOINT do_safe_delete');
        } catch (Exception $e) {
            $db->execute('ROLLBACK TO SAVEPOINT do_safe_delete');
            PrestaShopLogger::addLog(
                'DeleteOrders: optional delete skipped — ' . $e->getMessage(),
                1
            );
        }
    }

    /**
     * Output JSON and halt execution.
     */
    protected function sendJson($data)
    {
        header('Content-Type: application/json; charset=utf-8');
        die(json_encode($data));
    }
}
