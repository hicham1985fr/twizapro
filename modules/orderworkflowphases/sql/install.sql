CREATE TABLE IF NOT EXISTS `PREFIX_order_workflow_phase` (
    `id_phase` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
    `position` INT(11) UNSIGNED NOT NULL DEFAULT 0,
    `color` VARCHAR(7) NOT NULL DEFAULT '#3498db',
    `icon` VARCHAR(64) NOT NULL DEFAULT 'icon-circle',
    `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
    `is_final` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
    `is_error` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
    `requires_assignment` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
    `date_add` DATETIME NOT NULL,
    `date_upd` DATETIME NOT NULL,
    PRIMARY KEY (`id_phase`),
    KEY `idx_position` (`position`),
    KEY `idx_active` (`active`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_order_workflow_phase_lang` (
    `id_phase` INT(11) UNSIGNED NOT NULL,
    `id_lang` INT(11) UNSIGNED NOT NULL,
    `name` VARCHAR(128) NOT NULL,
    `description` TEXT,
    PRIMARY KEY (`id_phase`, `id_lang`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_order_workflow_phase_mapping` (
    `id_mapping` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
    `id_phase` INT(11) UNSIGNED NOT NULL,
    `id_order_state` INT(11) UNSIGNED NOT NULL,
    `role` ENUM('start','end','normal') NOT NULL DEFAULT 'normal',
    `is_terminal` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
    `next_phase_id` INT(11) UNSIGNED DEFAULT NULL,
    `date_add` DATETIME NOT NULL,
    PRIMARY KEY (`id_mapping`),
    UNIQUE KEY `idx_order_state` (`id_order_state`),
    KEY `idx_phase` (`id_phase`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_order_workflow_log` (
    `id_log` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
    `id_order` INT(11) UNSIGNED NOT NULL,
    `id_phase` INT(11) UNSIGNED NOT NULL,
    `id_phase_from` INT(11) UNSIGNED NOT NULL DEFAULT 0,
    `id_order_state` INT(11) UNSIGNED NOT NULL DEFAULT 0,
    `id_employee` INT(11) UNSIGNED NOT NULL DEFAULT 0,
    `note` TEXT,
    `action_type` ENUM('transition','start','end','terminal','denied','manual','system') NOT NULL DEFAULT 'transition',
    `id_state_from` INT(11) UNSIGNED NOT NULL DEFAULT 0,
    `id_state_to` INT(11) UNSIGNED NOT NULL DEFAULT 0,
    `date_add` DATETIME NOT NULL,
    PRIMARY KEY (`id_log`),
    KEY `idx_order` (`id_order`),
    KEY `idx_phase` (`id_phase`),
    KEY `idx_date` (`date_add`),
    KEY `idx_action` (`action_type`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_order_workflow_transition_rule` (
    `id_rule` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
    `id_phase_from` INT(11) UNSIGNED NOT NULL,
    `id_phase_to` INT(11) UNSIGNED NOT NULL,
    `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (`id_rule`),
    UNIQUE KEY `idx_transition` (`id_phase_from`, `id_phase_to`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_order_workflow_role_phase` (
    `id_role_phase` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
    `id_profile` INT(11) UNSIGNED NOT NULL,
    `id_phase` INT(11) UNSIGNED NOT NULL,
    `can_change_state` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
    `date_add` DATETIME NOT NULL,
    `date_upd` DATETIME NOT NULL,
    PRIMARY KEY (`id_role_phase`),
    UNIQUE KEY `idx_profile_phase` (`id_profile`, `id_phase`),
    KEY `idx_profile` (`id_profile`),
    KEY `idx_phase` (`id_phase`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_order_workflow_order_lifecycle` (
    `id_lifecycle` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
    `id_order` INT(11) UNSIGNED NOT NULL,
    `id_phase` INT(11) UNSIGNED NOT NULL,
    `phase_status` ENUM('active','completed','skipped','terminated') NOT NULL DEFAULT 'active',
    `started_at` DATETIME DEFAULT NULL,
    `ended_at` DATETIME DEFAULT NULL,
    `id_state_start` INT(11) UNSIGNED NOT NULL DEFAULT 0,
    `id_state_end` INT(11) UNSIGNED NOT NULL DEFAULT 0,
    `date_add` DATETIME NOT NULL,
    `date_upd` DATETIME NOT NULL,
    PRIMARY KEY (`id_lifecycle`),
    UNIQUE KEY `idx_order_phase` (`id_order`, `id_phase`),
    KEY `idx_order` (`id_order`),
    KEY `idx_phase_status` (`phase_status`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;
