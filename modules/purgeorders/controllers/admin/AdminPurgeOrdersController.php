<?php
/**
 * AdminPurgeOrdersController
 *
 * Renders the order list page and handles AJAX delete requests.
 * All deletions cascade through every related PS table and restore stock.
 *
 * @author  Ali Bouhtak
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminPurgeOrdersController extends ModuleAdminController
{
    /** @var int Orders per page */
    const PER_PAGE = 20;

    public function __construct()
    {
        parent::__construct();
        $this->bootstrap = true;
    }

    /* ══════════════════════════ Routing ══════════════════════════════════════
     * postProcess() runs before initContent(), so AJAX requests are handled
     * here and exit early; non-AJAX requests fall through to initContent().
     * ══════════════════════════════════════════════════════════════════════ */

    public function postProcess()
    {
        $ajax_val = Tools::getValue('ajax');
        $action   = Tools::getValue('action');

        if ((int) $ajax_val !== 1) {
            return parent::postProcess();
        }

        if ($action === 'deleteOrder') {
            $this->ajaxProcessDeleteOrder();
            return;
        }

        if ($action === 'bulkDeleteOrders') {
            $this->ajaxProcessBulkDeleteOrders();
            return;
        }

        $this->sendJson(['success' => false, 'error' => 'Unknown action']);
    }

    /* ══════════════════════════ AJAX handlers ══════════════════════════════ */

    protected function ajaxProcessDeleteOrder()
    {
        $id_order = (int) Tools::getValue('id_order');
        if ($id_order < 1) {
            $this->sendJson(['success' => false, 'error' => 'Invalid order ID']);
        }
        $this->sendJson($this->deleteOrder($id_order));
    }

    protected function ajaxProcessBulkDeleteOrders()
    {
        $raw = Tools::getValue('id_orders');
        if (!is_array($raw) || empty($raw)) {
            $this->sendJson(['success' => false, 'deleted' => 0, 'failed' => 0, '_raw' => $raw]);
        }

        $deleted = 0;
        $failed  = 0;
        $results = [];

        foreach ($raw as $raw_id) {
            $id_order = (int) $raw_id;
            if ($id_order < 1) {
                continue;
            }
            $res = $this->deleteOrder($id_order);
            $res['success'] ? $deleted++ : $failed++;
            $results[$id_order] = $res;
        }

        $this->sendJson([
            'success'  => true,
            'deleted'  => $deleted,
            'failed'   => $failed,
            '_results' => $results,
        ]);
    }

    /* ══════════════════════════ Page render ══════════════════════════════== */

    public function initContent()
    {
        parent::initContent();

        /* ── Filters ── */
        $date_from      = Tools::getValue('date_from', '');
        $date_to        = Tools::getValue('date_to', '');
        $id_order_state = (int) Tools::getValue('id_order_state', 0);
        $q              = trim(Tools::getValue('q', ''));

        /* ── Pagination ── */
        $page     = max(1, (int) Tools::getValue('page', 1));
        $per_page = self::PER_PAGE;
        $offset   = ($page - 1) * $per_page;

        /* ── Data ── */
        $orders       = $this->getOrders($date_from, $date_to, $id_order_state, $q, $offset, $per_page);
        $total_orders = $this->countOrders($date_from, $date_to, $id_order_state, $q);
        $total_pages  = max(1, (int) ceil($total_orders / $per_page));
        $order_states = $this->getAllOrderStates();

        /* ── JS config ── */
        $ajax_url = $this->context->link->getAdminLink('AdminPurgeOrders');
        Media::addJsDef([
            'purgeorders_cfg' => [
                'ajax_url' => $ajax_url,
                'token'    => Tools::getAdminTokenLite('AdminPurgeOrders'),
            ],
        ]);

        /* ── Assets ── */
        $this->addJS(_MODULE_DIR_ . 'purgeorders/views/js/purgeorders.js');
        $this->addCSS(_MODULE_DIR_ . 'purgeorders/views/css/purgeorders.css');

        /* ── Template ── */
        $this->context->smarty->assign([
            'orders'          => $orders,
            'total_orders'    => $total_orders,
            'total_pages'     => $total_pages,
            'current_page'    => $page,
            'order_states'    => $order_states,
            'filter_date_from'=> $date_from,
            'filter_date_to'  => $date_to,
            'filter_state'    => $id_order_state,
            'filter_q'        => $q,
            'page_url'        => $ajax_url,
        ]);

        $this->setTemplate('list.tpl');
    }

    /* ══════════════════════════ Query helpers ══════════════════════════════ */

    protected function getOrders($date_from, $date_to, $id_order_state, $q, $offset, $per_page)
    {
        $p    = _DB_PREFIX_;
        $lang = (int) $this->context->language->id;

        $where = $this->buildWhere($date_from, $date_to, $id_order_state, $q);

        $sql = "
            SELECT o.id_order, o.reference, o.date_add,
                   CONCAT(c.firstname, ' ', c.lastname) AS customer_name,
                   o.total_paid_tax_incl,
                   COALESCE(osl.name, os.color) AS state_name,
                   os.color AS state_color
            FROM `{$p}orders` o
            LEFT JOIN `{$p}customer` c     ON c.id_customer    = o.id_customer
            LEFT JOIN `{$p}order_state` os ON os.id_order_state = o.current_state
            LEFT JOIN `{$p}order_state_lang` osl
                   ON osl.id_order_state = o.current_state
                  AND osl.id_lang = {$lang}
            WHERE {$where}
            ORDER BY o.id_order DESC
            LIMIT " . (int) $offset . ', ' . (int) $per_page;

        return Db::getInstance()->executeS($sql) ?: [];
    }

    protected function countOrders($date_from, $date_to, $id_order_state, $q)
    {
        $p     = _DB_PREFIX_;
        $where = $this->buildWhere($date_from, $date_to, $id_order_state, $q);

        $sql = "
            SELECT COUNT(*)
            FROM `{$p}orders` o
            LEFT JOIN `{$p}customer` c ON c.id_customer = o.id_customer
            WHERE {$where}";

        return (int) Db::getInstance()->getValue($sql);
    }

    protected function buildWhere($date_from, $date_to, $id_order_state, $q)
    {
        $p       = _DB_PREFIX_;
        $clauses = ['1=1'];

        if ($date_from !== '') {
            $clauses[] = "o.date_add >= '" . pSQL($date_from) . " 00:00:00'";
        }
        if ($date_to !== '') {
            $clauses[] = "o.date_add <= '" . pSQL($date_to) . " 23:59:59'";
        }
        if ($id_order_state > 0) {
            $clauses[] = 'o.current_state = ' . (int) $id_order_state;
        }
        if ($q !== '') {
            $esc       = '%' . pSQL($q, true) . '%';
            $clauses[] = "(o.reference LIKE '{$esc}' OR CONCAT(c.firstname,' ',c.lastname) LIKE '{$esc}')";
        }

        return implode(' AND ', $clauses);
    }

    protected function getAllOrderStates()
    {
        $p    = _DB_PREFIX_;
        $lang = (int) $this->context->language->id;

        $sql = "
            SELECT os.id_order_state, osl.name, os.color
            FROM `{$p}order_state` os
            LEFT JOIN `{$p}order_state_lang` osl
                   ON osl.id_order_state = os.id_order_state
                  AND osl.id_lang = {$lang}
            WHERE os.deleted = 0
            ORDER BY osl.name ASC";

        return Db::getInstance()->executeS($sql) ?: [];
    }

    /* ══════════════════════════ Core delete logic ══════════════════════════ */

    /**
     * Permanently delete one order and all its related data.
     */
    protected function deleteOrder($id_order)
    {
        $id_order = (int) $id_order;
        $p        = _DB_PREFIX_;

        /* Direct DB query — avoids ObjectModel shop-context filtering */
        $row = Db::getInstance()->getRow(
            "SELECT `id_cart`, `reference`
             FROM `{$p}orders`
             WHERE `id_order` = {$id_order}"
        );

        if (empty($row)) {
            PrestaShopLogger::addLog(
                'PurgeOrders: order #' . $id_order . ' not found — skipped.',
                2, null, 'Order', $id_order
            );
            return ['success' => false];
        }

        $id_cart   = (int) $row['id_cart'];
        $reference = pSQL($row['reference']);
        $db        = Db::getInstance();

        /* Disable FK checks so third-party module tables with FK constraints
         * on orders never block the final DELETE. Re-enabled in both paths. */
        $db->execute('SET FOREIGN_KEY_CHECKS = 0');
        $db->execute('START TRANSACTION');

        try {
            $this->restoreStock($id_order);
            $this->deleteCascade($id_order, $id_cart, $reference);
            $db->execute('COMMIT');
            $db->execute('SET FOREIGN_KEY_CHECKS = 1');
            return ['success' => true];
        } catch (Exception $e) {
            $db->execute('ROLLBACK');
            $db->execute('SET FOREIGN_KEY_CHECKS = 1');
            PrestaShopLogger::addLog(
                'PurgeOrders: failed to delete order #' . $id_order . ' — ' . $e->getMessage(),
                3, null, 'Order', $id_order
            );
            return ['success' => false];
        }
    }

    /* ══════════════════════════ Stock restoration ══════════════════════════ */

    protected function restoreStock($id_order)
    {
        $p    = _DB_PREFIX_;

        /* qb0j_order_detail uses product_id / product_attribute_id (non-standard).
         * qb0j_stock_available uses the standard id_product / id_product_attribute. */
        $rows = Db::getInstance()->executeS(
            "SELECT `product_id`, `product_attribute_id`, `product_quantity`
             FROM `{$p}order_detail`
             WHERE `id_order` = " . (int) $id_order
        );

        if (empty($rows)) {
            return;
        }

        foreach ($rows as $row) {
            $id_product           = (int) $row['product_id'];
            $id_product_attribute = (int) $row['product_attribute_id'];
            $qty                  = (int) $row['product_quantity'];

            if ($id_product < 1 || $qty < 1) {
                continue;
            }

            /* Direct SQL avoids StockAvailable::updateQuantity() which internally
             * calls ServiceLocator::get() — that can throw RuntimeException when
             * the Symfony container is not fully booted in a module AJAX context. */
            Db::getInstance()->execute(
                "UPDATE `{$p}stock_available`
                 SET `quantity` = `quantity` + {$qty}
                 WHERE `id_product` = {$id_product}
                   AND `id_product_attribute` = {$id_product_attribute}"
            );
        }
    }

    /* ══════════════════════════ Cascade delete ══════════════════════════════
     * Tables are deleted in dependency order so foreign-key constraints
     * (if enabled) are never violated.
     * safeDelete() wraps optional / version-dependent tables in a SAVEPOINT
     * so a missing table never aborts the outer transaction.
     * ══════════════════════════════════════════════════════════════════════ */

    protected function deleteCascade($id_order, $id_cart, $reference)
    {
        $p  = _DB_PREFIX_;
        $o  = (int) $id_order;
        $db = Db::getInstance();

        $this->safeDelete(
            "DELETE FROM `{$p}order_detail_tax`
             WHERE `id_order_detail` IN (
                 SELECT `id_order_detail` FROM `{$p}order_detail` WHERE `id_order` = {$o}
             )"
        );

        $db->execute("DELETE FROM `{$p}order_detail` WHERE `id_order` = {$o}");

        $db->execute("DELETE FROM `{$p}order_cart_rule` WHERE `id_order` = {$o}");

        $this->safeDelete(
            "DELETE FROM `{$p}order_invoice_tax`
             WHERE `id_order_invoice` IN (
                 SELECT `id_order_invoice` FROM `{$p}order_invoice` WHERE `id_order` = {$o}
             )"
        );

        $this->safeDelete("DELETE FROM `{$p}order_invoice_payment` WHERE `id_order` = {$o}");

        $db->execute("DELETE FROM `{$p}order_invoice` WHERE `id_order` = {$o}");

        if ($reference !== '') {
            $db->execute(
                "DELETE FROM `{$p}order_payment` WHERE `order_reference` = '{$reference}'"
            );
        }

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

        $db->execute("DELETE FROM `{$p}order_carrier` WHERE `id_order` = {$o}");

        $db->execute("DELETE FROM `{$p}order_history` WHERE `id_order` = {$o}");

        $this->safeDelete(
            "DELETE FROM `{$p}customer_message`
             WHERE `id_customer_thread` IN (
                 SELECT `id_customer_thread` FROM `{$p}customer_thread` WHERE `id_order` = {$o}
             )"
        );

        $this->safeDelete("DELETE FROM `{$p}customer_thread` WHERE `id_order` = {$o}");

        if ($id_cart > 0) {
            $c = (int) $id_cart;
            $this->safeDelete("DELETE FROM `{$p}cart_product`   WHERE `id_cart` = {$c}");
            $this->safeDelete("DELETE FROM `{$p}cart_cart_rule` WHERE `id_cart` = {$c}");
            $this->safeDelete("DELETE FROM `{$p}cart`           WHERE `id_cart` = {$c}");
        }

        $result = $db->execute("DELETE FROM `{$p}orders` WHERE `id_order` = {$o}");
    }

    /* ══════════════════════════ Helpers ══════════════════════════════════== */

    /**
     * Execute a DELETE that may target a table absent in some PS versions.
     * A SAVEPOINT isolates any error so the outer transaction stays alive.
     */
    protected function safeDelete($sql)
    {
        $db = Db::getInstance();
        $db->execute('SAVEPOINT purge_safe');
        try {
            $db->execute($sql);
            $db->execute('RELEASE SAVEPOINT purge_safe');
        } catch (Exception $e) {
            $db->execute('ROLLBACK TO SAVEPOINT purge_safe');
            PrestaShopLogger::addLog(
                'PurgeOrders: optional delete skipped — ' . $e->getMessage(),
                1
            );
        }
    }

    protected function sendJson($data)
    {
        header('Content-Type: application/json; charset=utf-8');
        die(json_encode($data));
    }
}
