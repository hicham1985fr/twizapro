/*
 * TWIZA Solidarity — P1 technical schema.
 *
 * ONE table only, and it holds no business data.
 * PREFIX_     is replaced at runtime with _DB_PREFIX_  (never hard-coded).
 * ENGINE_TYPE is replaced at runtime with _MYSQL_ENGINE_ (InnoDB on this store).
 *
 * Business entity tables belong to P2 and later. Do not add them here.
 */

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
