/* TWIZA Super Tags — a tag is an index OVER the categories (owner, 2026-10-06).

   A tag belongs to one TYPE, and the type says where its tags are shown.
   A tag is assigned to CATEGORIES, never to a product: a product carries the
   tags of its DEFAULT category. A category chooses its tags among its
   parent's (a top category, directly under the shop's home, among all).
   Never a semicolon inside a comment: the installer splits on them. */

CREATE TABLE IF NOT EXISTS `PREFIX_ts_stag_type` (
  `id_ts_stag_type` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `position` INT UNSIGNED NOT NULL DEFAULT 0,
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `place_marketplace` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `place_header` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `place_chips` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_stag_type`),
  UNIQUE KEY `uq_ts_stag_type_code` (`code`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_stag_type_lang` (
  `id_ts_stag_type` INT UNSIGNED NOT NULL,
  `id_lang` INT UNSIGNED NOT NULL,
  `name` VARCHAR(128) NOT NULL,
  PRIMARY KEY (`id_ts_stag_type`, `id_lang`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_stag` (
  `id_ts_stag` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_stag_type` INT UNSIGNED NOT NULL,
  `position` INT UNSIGNED NOT NULL DEFAULT 0,
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_stag`),
  KEY `idx_ts_stag_type` (`id_ts_stag_type`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_stag_lang` (
  `id_ts_stag` INT UNSIGNED NOT NULL,
  `id_lang` INT UNSIGNED NOT NULL,
  `name` VARCHAR(128) NOT NULL,
  `link_rewrite` VARCHAR(128) NOT NULL,
  `description` TEXT NULL,
  `meta_title` VARCHAR(255) NOT NULL DEFAULT '',
  `meta_description` VARCHAR(512) NOT NULL DEFAULT '',
  PRIMARY KEY (`id_ts_stag`, `id_lang`),
  KEY `idx_ts_stag_lang_rewrite` (`id_lang`, `link_rewrite`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* The assignment: this category carries this tag. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_stag_category` (
  `id_ts_stag` INT UNSIGNED NOT NULL,
  `id_category` INT UNSIGNED NOT NULL,
  `assigned_by_employee` INT UNSIGNED NOT NULL DEFAULT 0,
  `assigned_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_stag`, `id_category`),
  KEY `idx_ts_stag_category` (`id_category`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* Every assignment made or taken away, by whom and why (a cascade says so).
   The assignment table holds the present, this one the history. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_stag_log` (
  `id_ts_stag_log` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `action` VARCHAR(16) NOT NULL,
  `id_ts_stag` INT UNSIGNED NOT NULL,
  `id_category` INT UNSIGNED NOT NULL,
  `reason` VARCHAR(64) NOT NULL DEFAULT '',
  `id_employee` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_stag_log`),
  KEY `idx_ts_stag_log_category` (`id_category`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;
