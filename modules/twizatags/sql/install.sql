/* TWIZA Tags — where a main tag is offered as a door. Created by twizasolidarity first; kept, with its data, by ADR-328. */

CREATE TABLE IF NOT EXISTS `PREFIX_ts_tag_placement` (
  `id_ts_tag_placement` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_category_tag` INT UNSIGNED NOT NULL,
  `id_context` INT UNSIGNED NOT NULL DEFAULT 0,
  `position` INT UNSIGNED NOT NULL DEFAULT 0,
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `created_by_employee` INT UNSIGNED NOT NULL,
  `updated_by_employee` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_tag_placement`),
  UNIQUE KEY `uq_ts_tag_placement` (`id_category_tag`, `id_context`),
  KEY `idx_ts_tag_placement_context` (`id_context`, `active`, `position`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ADR-328 §5 — a seasonal collection's window (twizatags 1.1.0). Both days
   inclusive, either may be empty; `hidden_by_season` = this module switched
   the collection off for its season, the only case it may switch it back on. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_tag_season` (
  `id_category_tag` INT UNSIGNED NOT NULL,
  `starts_on` DATE NULL DEFAULT NULL,
  `ends_on` DATE NULL DEFAULT NULL,
  `hidden_by_season` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `updated_by_employee` INT UNSIGNED NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_category_tag`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

-- The inheritance rules of ADR-323, retired by ADR-328 and kept as history
-- (RuleHistoryRepository reads them). They were twizasolidarity's.

CREATE TABLE IF NOT EXISTS `PREFIX_ts_tag_rule` (
  `id_ts_tag_rule` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_category_tag` INT UNSIGNED NOT NULL,
  `id_category_source` INT UNSIGNED NOT NULL,
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `created_by_employee` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL,
  `withdrawn_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `withdrawn_at` DATETIME NULL DEFAULT NULL,
  `reactivated_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `reactivated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id_ts_tag_rule`),
  UNIQUE KEY `uq_ts_tag_rule` (`id_category_tag`, `id_category_source`),
  KEY `idx_ts_tag_rule_active` (`active`, `id_category_tag`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_tag_product_override` (
  `id_ts_tag_product_override` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_product` INT UNSIGNED NOT NULL,
  `id_category_tag` INT UNSIGNED NOT NULL,
  `mode` VARCHAR(8) NOT NULL,
  `reason` VARCHAR(255) NULL DEFAULT NULL,
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `created_by_employee` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL,
  `withdrawn_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `withdrawn_at` DATETIME NULL DEFAULT NULL,
  `live_key` VARCHAR(24) GENERATED ALWAYS AS (IF(`active` = 1, CONCAT(`id_product`, ':', `id_category_tag`), NULL)) STORED,
  PRIMARY KEY (`id_ts_tag_product_override`),
  UNIQUE KEY `uq_ts_tag_override_live` (`live_key`),
  KEY `idx_ts_tag_override_tag` (`id_category_tag`, `active`),
  KEY `idx_ts_tag_override_product` (`id_product`, `active`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_tag_inherited` (
  `id_ts_tag_inherited` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_product` INT UNSIGNED NOT NULL,
  `id_category_tag` INT UNSIGNED NOT NULL,
  `id_category_source` INT UNSIGNED NOT NULL,
  `origin` VARCHAR(8) NOT NULL,
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `held_at` DATETIME NOT NULL,
  `released_at` DATETIME NULL DEFAULT NULL,
  `release_reason` VARCHAR(16) NULL DEFAULT NULL,
  PRIMARY KEY (`id_ts_tag_inherited`),
  UNIQUE KEY `uq_ts_tag_inherited` (`id_product`, `id_category_tag`),
  KEY `idx_ts_tag_inherited_tag` (`id_category_tag`, `active`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;
