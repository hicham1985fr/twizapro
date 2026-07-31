-- =====================================================================
-- Order Workflow Phases v2.0.0 - Database Migration
-- EXTENDS existing tables, does NOT drop or reset data
-- =====================================================================

-- 1) Extend phase_mapping with role, is_terminal, next_phase_id
ALTER TABLE `PREFIX_order_workflow_phase_mapping`
    ADD COLUMN `role` ENUM('start','end','normal') NOT NULL DEFAULT 'normal' AFTER `id_order_state`,
    ADD COLUMN `is_terminal` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0 AFTER `role`,
    ADD COLUMN `next_phase_id` INT(11) UNSIGNED DEFAULT NULL AFTER `is_terminal`;

-- 2) Extend workflow_log with action_type, id_state_from, id_state_to
ALTER TABLE `PREFIX_order_workflow_log`
    ADD COLUMN `action_type` ENUM('transition','start','end','terminal','denied','manual','system') NOT NULL DEFAULT 'transition' AFTER `note`,
    ADD COLUMN `id_state_from` INT(11) UNSIGNED NOT NULL DEFAULT 0 AFTER `action_type`,
    ADD COLUMN `id_state_to` INT(11) UNSIGNED NOT NULL DEFAULT 0 AFTER `id_state_from`;

-- 3) Extend phase table with requires_assignment flag
ALTER TABLE `PREFIX_order_workflow_phase`
    ADD COLUMN `requires_assignment` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0 AFTER `is_error`;

-- 4) Role-to-phase permission table (replaces employee-based permissions)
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

-- 5) Phase lifecycle state tracking per order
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
