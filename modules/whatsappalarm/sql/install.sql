CREATE TABLE IF NOT EXISTS `{prefix}whatsapp_alarm_alert` (
    `id_alarm_alert`  INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
    `id_order`        INT(11) UNSIGNED NOT NULL,
    `alert_type`      ENUM('new_order','stale_l1','stale_l2','summary') NOT NULL,
    `sent_at`         DATETIME NOT NULL,
    `phones_sent_to`  TEXT NOT NULL COMMENT 'JSON array of phone numbers',
    `message_preview` VARCHAR(500) NOT NULL DEFAULT '',
    PRIMARY KEY (`id_alarm_alert`),
    UNIQUE KEY `uq_order_type` (`id_order`, `alert_type`),
    INDEX `idx_sent_at` (`sent_at`),
    INDEX `idx_order` (`id_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
