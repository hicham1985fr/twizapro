/*
 * TWIZA Solidarity — schema version 2.
 *
 * PREFIX_     is replaced at runtime with _DB_PREFIX_   (never hard-coded).
 * ENGINE_TYPE is replaced at runtime with _MYSQL_ENGINE_ (InnoDB on this store).
 *
 * Every statement is CREATE TABLE IF NOT EXISTS, so this file is safe to run on
 * a fresh install AND as the additive step of an upgrade. It never drops or
 * alters an existing structure.
 *
 * Scope of schema 2: the technical registry (v1) plus geography and
 * cooperatives (v2). NO product, price, stock, sales point, order, fulfilment
 * or settlement structure -- those belong to P3 and later.
 */

/* ── v1 — technical registry ─────────────────────────────────────────────── */

CREATE TABLE IF NOT EXISTS `PREFIX_ts_schema_version` (
  `id_ts_schema_version` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `schema_version` VARCHAR(16) NOT NULL,
  `module_version` VARCHAR(32) NOT NULL,
  `applied_at` DATETIME NOT NULL,
  `note` VARCHAR(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id_ts_schema_version`),
  KEY `idx_applied_at` (`applied_at`),
  KEY `idx_schema_version` (`schema_version`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ── v2 — geography: region ──────────────────────────────────────────────── */

CREATE TABLE IF NOT EXISTS `PREFIX_ts_geo_region` (
  `id_ts_geo_region` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `position` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_geo_region`),
  UNIQUE KEY `uq_ts_geo_region_code` (`code`),
  KEY `idx_ts_geo_region_active` (`active`),
  KEY `idx_ts_geo_region_position` (`position`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_geo_region_lang` (
  `id_ts_geo_region` INT UNSIGNED NOT NULL,
  `id_lang` INT UNSIGNED NOT NULL,
  `name` VARCHAR(128) NOT NULL,
  PRIMARY KEY (`id_ts_geo_region`, `id_lang`),
  KEY `idx_ts_geo_region_lang_name` (`id_lang`, `name`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ── v2 — geography: province / prefecture ───────────────────────────────── */

CREATE TABLE IF NOT EXISTS `PREFIX_ts_geo_province` (
  `id_ts_geo_province` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_geo_region` INT UNSIGNED NOT NULL,
  `code` VARCHAR(32) NOT NULL,
  `area_type` VARCHAR(16) NOT NULL DEFAULT 'province',
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `position` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_geo_province`),
  UNIQUE KEY `uq_ts_geo_province_code` (`code`),
  KEY `idx_ts_geo_province_region` (`id_ts_geo_region`),
  KEY `idx_ts_geo_province_active` (`active`),
  KEY `idx_ts_geo_province_type` (`area_type`),
  KEY `idx_ts_geo_province_position` (`position`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_geo_province_lang` (
  `id_ts_geo_province` INT UNSIGNED NOT NULL,
  `id_lang` INT UNSIGNED NOT NULL,
  `name` VARCHAR(128) NOT NULL,
  PRIMARY KEY (`id_ts_geo_province`, `id_lang`),
  KEY `idx_ts_geo_province_lang_name` (`id_lang`, `name`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ── v2 — geography: city ────────────────────────────────────────────────── */

CREATE TABLE IF NOT EXISTS `PREFIX_ts_geo_city` (
  `id_ts_geo_city` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_geo_region` INT UNSIGNED NOT NULL,
  `id_ts_geo_province` INT UNSIGNED NULL DEFAULT NULL,
  `code` VARCHAR(32) NULL DEFAULT NULL,
  `postal_code` VARCHAR(16) NULL DEFAULT NULL,
  `latitude` DECIMAL(10,7) NULL DEFAULT NULL,
  `longitude` DECIMAL(10,7) NULL DEFAULT NULL,
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `position` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_geo_city`),
  UNIQUE KEY `uq_ts_geo_city_code` (`code`),
  KEY `idx_ts_geo_city_region` (`id_ts_geo_region`),
  KEY `idx_ts_geo_city_province` (`id_ts_geo_province`),
  KEY `idx_ts_geo_city_active` (`active`),
  KEY `idx_ts_geo_city_postal` (`postal_code`),
  KEY `idx_ts_geo_city_position` (`position`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_geo_city_lang` (
  `id_ts_geo_city` INT UNSIGNED NOT NULL,
  `id_lang` INT UNSIGNED NOT NULL,
  `name` VARCHAR(128) NOT NULL,
  PRIMARY KEY (`id_ts_geo_city`, `id_lang`),
  KEY `idx_ts_geo_city_lang_name` (`id_lang`, `name`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ── v2 — cooperative ────────────────────────────────────────────────────── */

CREATE TABLE IF NOT EXISTS `PREFIX_ts_cooperative` (
  `id_ts_cooperative` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `legal_name` VARCHAR(255) NOT NULL,
  `display_name_fallback` VARCHAR(255) NOT NULL DEFAULT '',
  `registration_number` VARCHAR(64) NULL DEFAULT NULL,
  `tax_identifier` VARCHAR(64) NULL DEFAULT NULL,
  `ice` VARCHAR(32) NULL DEFAULT NULL,
  `phone` VARCHAR(32) NULL DEFAULT NULL,
  `email` VARCHAR(255) NULL DEFAULT NULL,
  `website` VARCHAR(255) NULL DEFAULT NULL,
  `address_line1` VARCHAR(255) NULL DEFAULT NULL,
  `address_line2` VARCHAR(255) NULL DEFAULT NULL,
  `postal_code` VARCHAR(16) NULL DEFAULT NULL,
  `id_ts_geo_region` INT UNSIGNED NOT NULL,
  `id_ts_geo_province` INT UNSIGNED NULL DEFAULT NULL,
  `id_ts_geo_city` INT UNSIGNED NULL DEFAULT NULL,
  `latitude` DECIMAL(10,7) NULL DEFAULT NULL,
  `longitude` DECIMAL(10,7) NULL DEFAULT NULL,
  `status` VARCHAR(24) NOT NULL DEFAULT 'draft',
  `verification_status` VARCHAR(24) NOT NULL DEFAULT 'unverified',
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `external_source` VARCHAR(64) NULL DEFAULT NULL,
  `external_id` INT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_cooperative`),
  UNIQUE KEY `uq_ts_cooperative_code` (`code`),
  UNIQUE KEY `uq_ts_cooperative_external` (`external_source`, `external_id`),
  KEY `idx_ts_cooperative_region` (`id_ts_geo_region`),
  KEY `idx_ts_cooperative_province` (`id_ts_geo_province`),
  KEY `idx_ts_cooperative_city` (`id_ts_geo_city`),
  KEY `idx_ts_cooperative_status` (`status`),
  KEY `idx_ts_cooperative_verification` (`verification_status`),
  KEY `idx_ts_cooperative_active` (`active`),
  KEY `idx_ts_cooperative_external_source` (`external_source`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_cooperative_lang` (
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `id_lang` INT UNSIGNED NOT NULL,
  `display_name` VARCHAR(255) NOT NULL,
  `short_description` TEXT NULL DEFAULT NULL,
  PRIMARY KEY (`id_ts_cooperative`, `id_lang`),
  KEY `idx_ts_cooperative_lang_name` (`id_lang`, `display_name`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;
