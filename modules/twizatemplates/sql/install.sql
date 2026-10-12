/* TWIZA Templates — the module's own tables. Business data: an uninstall
   never drops them. One statement per block, `;` then a newline. */

CREATE TABLE IF NOT EXISTS `PREFIX_ts_product_template` (
  `id_ts_product_template` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `id_category_default` INT(10) UNSIGNED NULL DEFAULT NULL,
  `id_tax_rules_group` INT(10) UNSIGNED NULL DEFAULT NULL,
  `visibility` VARCHAR(16) NULL DEFAULT NULL,
  `product_condition` VARCHAR(16) NULL DEFAULT NULL,
  `weight` DECIMAL(20,6) NULL DEFAULT NULL,
  `position` INT(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_by_employee` INT(10) UNSIGNED NOT NULL DEFAULT 0,
  `updated_by_employee` INT(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_product_template`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_product_template_lang` (
  `id_ts_product_template` INT(10) UNSIGNED NOT NULL,
  `id_lang` INT(10) UNSIGNED NOT NULL,
  `name` VARCHAR(128) NOT NULL DEFAULT '',
  `description_short` TEXT NULL,
  `description` MEDIUMTEXT NULL,
  PRIMARY KEY (`id_ts_product_template`, `id_lang`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_product_template_item` (
  `id_ts_product_template_item` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_product_template` INT(10) UNSIGNED NOT NULL,
  `kind` VARCHAR(32) NOT NULL,
  `ref_id` INT(10) UNSIGNED NOT NULL,
  `ref_parent` INT(10) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id_ts_product_template_item`),
  UNIQUE KEY `template_kind_ref` (`id_ts_product_template`, `kind`, `ref_id`),
  KEY `kind_ref` (`kind`, `ref_id`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_product_template_product` (
  `id_product` INT(10) UNSIGNED NOT NULL,
  `id_ts_product_template` INT(10) UNSIGNED NOT NULL,
  `applied_at` DATETIME NOT NULL,
  `applied_by_employee` INT(10) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id_product`),
  KEY `template` (`id_ts_product_template`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_product_template_run` (
  `id_ts_product_template_run` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_product_template` INT(10) UNSIGNED NOT NULL,
  `kind` VARCHAR(16) NOT NULL DEFAULT 'apply',
  `status` VARCHAR(16) NOT NULL DEFAULT 'running',
  `total` INT(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_by_employee` INT(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_product_template_run`),
  KEY `template` (`id_ts_product_template`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_product_template_run_item` (
  `id_ts_product_template_run_item` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_product_template_run` INT(10) UNSIGNED NOT NULL,
  `id_product` INT(10) UNSIGNED NOT NULL,
  `state` VARCHAR(16) NOT NULL DEFAULT 'pending',
  `before_json` MEDIUMTEXT NULL,
  `added_json` TEXT NULL,
  `message` VARCHAR(255) NULL DEFAULT NULL,
  PRIMARY KEY (`id_ts_product_template_run_item`),
  UNIQUE KEY `run_product` (`id_ts_product_template_run`, `id_product`),
  KEY `run_state` (`id_ts_product_template_run`, `state`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
