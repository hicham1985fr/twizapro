<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class ConversationManager
{
    private string $table = 'whatsapp_conversation';

    /**
     * Save a message to the conversation table
     *
     * @param int         $idOrder
     * @param int         $idCustomer
     * @param string      $phone
     * @param string      $message
     * @param string      $direction       outgoing|incoming
     * @param string      $senderType      admin|customer|system
     * @param int|null    $idEmployee
     * @param string|null $messageId       External provider message ID
     * @param string      $status          pending|sent|delivered|read|failed
     *
     * @return int  Inserted row ID, or 0 on failure
     */
    public function saveMessage(
        int $idOrder,
        int $idCustomer,
        string $phone,
        string $message,
        string $direction,
        string $senderType,
        ?int $idEmployee = null,
        ?string $messageId = null,
        string $status = 'sent'
    ): int {
        // Prevent duplicate messages from webhook (same message_id)
        if ($messageId && $direction === 'incoming') {
            $exists = Db::getInstance()->getValue(
                'SELECT id_conversation FROM ' . _DB_PREFIX_ . $this->table
                . ' WHERE message_id = \'' . pSQL($messageId) . '\' AND direction = \'incoming\''
            );
            if ($exists) {
                return (int) $exists;
            }
        }

        $now = date('Y-m-d H:i:s');

        $data = [
            'id_order'     => (int) $idOrder,
            'id_customer'  => (int) $idCustomer,
            'phone_number' => pSQL($phone),
            'message_text' => pSQL($message),
            'direction'    => pSQL($direction),
            'sender_type'  => pSQL($senderType),
            'status'       => pSQL($status),
            'date_add'     => $now,
            'date_upd'     => $now,
        ];

        if ($idEmployee) {
            $data['id_employee'] = (int) $idEmployee;
        }

        if ($messageId) {
            $data['message_id'] = pSQL($messageId);
        }

        $result = Db::getInstance()->insert($this->table, $data);

        if ($result) {
            return (int) Db::getInstance()->Insert_ID();
        }

        return 0;
    }

    /**
     * Get all messages for an order, ordered chronologically
     */
    public function getConversation(int $idOrder): array
    {
        $sql = new DbQuery();
        $sql->select('c.*, e.firstname as employee_firstname, e.lastname as employee_lastname');
        $sql->from($this->table, 'c');
        $sql->leftJoin('employee', 'e', 'e.id_employee = c.id_employee');
        $sql->where('c.id_order = ' . (int) $idOrder);
        $sql->orderBy('c.date_add ASC');

        $results = Db::getInstance()->executeS($sql);

        return $results ?: [];
    }

    /**
     * Get conversation statistics for an order
     */
    public function getConversationStats(int $idOrder): array
    {
        $sql = new DbQuery();
        $sql->select('COUNT(*) as total');
        $sql->select('SUM(CASE WHEN direction = \'incoming\' THEN 1 ELSE 0 END) as incoming');
        $sql->select('SUM(CASE WHEN direction = \'outgoing\' THEN 1 ELSE 0 END) as outgoing');
        $sql->select('SUM(CASE WHEN direction = \'incoming\' AND status != \'read\' THEN 1 ELSE 0 END) as unread');
        $sql->select('MAX(date_add) as last_message_date');
        $sql->from($this->table);
        $sql->where('id_order = ' . (int) $idOrder);

        $result = Db::getInstance()->getRow($sql);

        return $result ?: [
            'total' => 0,
            'incoming' => 0,
            'outgoing' => 0,
            'unread' => 0,
            'last_message_date' => null,
        ];
    }

    /**
     * Find the most recent order associated with a phone number
     */
    /**
     * Find the most recent order where an admin sent a message to this phone.
     * This ensures customer replies go to the order the admin was chatting about.
     */
    public function findRecentOrderByPhone(string $phone): ?int
    {
        $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
        if (empty($cleanPhone)) {
            return null;
        }

        // Build phone variants for matching
        $phoneWithPlus = '+' . $cleanPhone;
        $conditions = [
            'phone_number = \'' . pSQL($cleanPhone) . '\'',
            'phone_number = \'' . pSQL($phoneWithPlus) . '\'',
        ];

        // Priority 1: Last order where ADMIN sent a message to this phone
        $sql = new DbQuery();
        $sql->select('id_order');
        $sql->from($this->table);
        $sql->where('(' . implode(' OR ', $conditions) . ')');
        $sql->where('direction = \'outgoing\'');
        $sql->where('sender_type IN (\'admin\', \'system\')');
        $sql->orderBy('date_add DESC');

        $result = Db::getInstance()->getValue($sql);
        if ($result) {
            return (int) $result;
        }

        // Priority 2: Fallback — any order with this phone in conversation
        $sql2 = new DbQuery();
        $sql2->select('id_order');
        $sql2->from($this->table);
        $sql2->where('(' . implode(' OR ', $conditions) . ')');
        $sql2->orderBy('date_add DESC');

        $result2 = Db::getInstance()->getValue($sql2);

        return $result2 ? (int) $result2 : null;
    }

    /**
     * Mark all incoming messages in a conversation as read
     */
    public function markConversationAsRead(int $idOrder): bool
    {
        return (bool) Db::getInstance()->update(
            $this->table,
            [
                'status'   => 'read',
                'date_upd' => date('Y-m-d H:i:s'),
            ],
            'id_order = ' . (int) $idOrder . ' AND direction = \'incoming\' AND status != \'read\''
        );
    }
}
