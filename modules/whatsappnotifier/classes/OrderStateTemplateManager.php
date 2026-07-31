<?php
/**
 * Order State Template Manager
 *
 * Manages WhatsApp message templates for different order states.
 * Handles database operations for storing and retrieving templates.
 *
 * @author    Your Company
 * @copyright 2025
 * @license   MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class OrderStateTemplateManager
{
    /**
     * Base table name without prefix.
     *
     * Rules:
     *   raw SQL (SELECT / DELETE as text) → prepend _DB_PREFIX_ yourself
     *   Db::insert / update / delete      → pass this bare, PS adds prefix
     *
     * @var string
     */
    private const TABLE_NAME = 'whatsapp_order_state_template';

    /**
     * Save or update a template for an order state.
     *
     * @param int    $idOrderState    Order state ID
     * @param int    $idShop          Shop ID
     * @param bool   $enabled         Whether WhatsApp is enabled for this state
     * @param string $messageTemplate Message template content
     *
     * @return bool
     *
     * @throws Exception On database error
     */
    public function saveTemplate(
        int $idOrderState,
        int $idShop,
        bool $enabled,
        string $messageTemplate
    ): bool {
        if ($idOrderState <= 0 || $idShop <= 0) {
            throw new Exception('Invalid order state or shop ID');
        }

        $db = Db::getInstance();

        $existingTemplate = $this->getTemplate($idOrderState, $idShop);

        $data = [
            'id_order_state'   => (int) $idOrderState,
            'id_shop'          => (int) $idShop,
            'enabled'          => (int) $enabled,
            'message_template' => pSQL($messageTemplate, true),
            'date_upd'         => date('Y-m-d H:i:s'),
        ];

        if ($existingTemplate) {
            $where = sprintf(
                'id_order_state = %d AND id_shop = %d',
                (int) $idOrderState,
                (int) $idShop
            );
            // Db::update() auto-prepends _DB_PREFIX_ — bare name only
            $result = $db->update(self::TABLE_NAME, $data, $where);
        } else {
            $data['date_add'] = date('Y-m-d H:i:s');
            // Db::insert() auto-prepends _DB_PREFIX_ — bare name only
            $result = $db->insert(self::TABLE_NAME, $data);
        }

        if (!$result) {
            throw new Exception('Failed to save template to database');
        }

        return true;
    }

    /**
     * Get template for an order state.
     *
     * @param int $idOrderState Order state ID
     * @param int $idShop       Shop ID
     *
     * @return array|null Template row or null if not found
     */
    public function getTemplate(int $idOrderState, int $idShop): ?array
    {
        if ($idOrderState <= 0 || $idShop <= 0) {
            return null;
        }

        $db = Db::getInstance();

        // Raw SQL → we add _DB_PREFIX_ ourselves
        $sql = sprintf(
            'SELECT * FROM `%s` WHERE id_order_state = %d AND id_shop = %d',
            _DB_PREFIX_ . self::TABLE_NAME,
            (int) $idOrderState,
            (int) $idShop
        );

        $result = $db->getRow($sql);

        return $result ?: null;
    }

    /**
     * Get all templates for a shop, indexed by order-state ID.
     *
     * @param int $idShop Shop ID
     *
     * @return array
     */
    public function getAllTemplates(int $idShop): array
    {
        if ($idShop <= 0) {
            return [];
        }

        $db = Db::getInstance();

        // Raw SQL → we add _DB_PREFIX_ ourselves
        $sql = sprintf(
            'SELECT * FROM `%s` WHERE id_shop = %d ORDER BY id_order_state ASC',
            _DB_PREFIX_ . self::TABLE_NAME,
            (int) $idShop
        );

        $results = $db->executeS($sql);

        if (!$results) {
            return [];
        }

        $templates = [];
        foreach ($results as $row) {
            $templates[(int) $row['id_order_state']] = $row;
        }

        return $templates;
    }

    /**
     * Delete template for an order state.
     *
     * @param int $idOrderState Order state ID
     * @param int $idShop       Shop ID
     *
     * @return bool
     */
    public function deleteTemplate(int $idOrderState, int $idShop): bool
    {
        if ($idOrderState <= 0 || $idShop <= 0) {
            return false;
        }

        $db = Db::getInstance();

        $where = sprintf(
            'id_order_state = %d AND id_shop = %d',
            (int) $idOrderState,
            (int) $idShop
        );

        // Db::delete() auto-prepends _DB_PREFIX_ — bare name only
        return $db->delete(self::TABLE_NAME, $where);
    }

    /**
     * Check whether WhatsApp is enabled for a given order state.
     * Returns false when no template row exists — messages are only
     * sent for states where the admin has explicitly enabled the checkbox.
     *
     * @param int $idOrderState
     * @param int $idShop
     *
     * @return bool
     */
    public function isEnabledForState(int $idOrderState, int $idShop): bool
    {
        $template = $this->getTemplate($idOrderState, $idShop);

        if (!$template) {
            return false;
        }

        return (bool) $template['enabled'];
    }

    /**
     * Get the custom message template string for an order state.
     * Returns null when no custom template is set (caller falls back to default).
     *
     * @param int $idOrderState
     * @param int $idShop
     *
     * @return string|null
     */
    public function getMessageTemplate(int $idOrderState, int $idShop): ?string
    {
        $template = $this->getTemplate($idOrderState, $idShop);

        if (!$template || empty($template['message_template'])) {
            return null;
        }

        return $template['message_template'];
    }

    /**
     * Bulk-import templates.
     *
     * @param array $templates Array of template data arrays
     * @param int   $idShop    Shop ID
     *
     * @return array  ['success' => int, 'errors' => string[]]
     */
    public function bulkImport(array $templates, int $idShop): array
    {
        $result = [
            'success' => 0,
            'errors'  => [],
        ];

        foreach ($templates as $template) {
            try {
                if (!isset($template['id_order_state'])) {
                    throw new Exception('Missing id_order_state in template data');
                }

                $this->saveTemplate(
                    (int)    $template['id_order_state'],
                    $idShop,
                    (bool)   ($template['enabled']          ?? true),
                    (string) ($template['message_template'] ?? '')
                );

                ++$result['success'];
            } catch (Exception $e) {
                $result['errors'][] = sprintf(
                    'Order State %d: %s',
                    $template['id_order_state'] ?? 0,
                    $e->getMessage()
                );
            }
        }

        return $result;
    }

    /**
     * Export all templates for a shop.
     *
     * @param int $idShop
     *
     * @return array
     */
    public function export(int $idShop): array
    {
        $templates = $this->getAllTemplates($idShop);
        $export    = [];

        foreach ($templates as $row) {
            $export[] = [
                'id_order_state'   => (int)  $row['id_order_state'],
                'enabled'          => (bool) $row['enabled'],
                'message_template' => $row['message_template'],
            ];
        }

        return $export;
    }
}
