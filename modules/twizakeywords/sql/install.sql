/* TWIZA Keywords — the search words a product inherits (CPS §7, R4, R8, R9).

   Two tables were twizasolidarity's (ts_taxonomy_word, ts_taxonomy_exclusion)
   and are KEPT with their names and data: this module owns them now. Three are
   new. CREATE TABLE IF NOT EXISTS throughout, and never a semicolon inside a
   comment: the installer splits statements on them. */

/* A word somebody decided may not be inherited (CPS §16-2). Absent means
   inheritable, so the table holds decisions, never an inventory. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_taxonomy_word` (
  `id_ts_taxonomy_word` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `word` VARCHAR(128) NOT NULL,
  `inheritable` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `policy_version` VARCHAR(32) NOT NULL DEFAULT '',
  `note_internal` VARCHAR(255) NOT NULL DEFAULT '',
  `decided_by_employee` INT UNSIGNED NOT NULL,
  `decided_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_taxonomy_word`),
  UNIQUE KEY `uq_ts_taxonomy_word` (`word`),
  KEY `idx_ts_taxonomy_word_inheritable` (`inheritable`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* R8 — one product refuses one word. Revoked, never deleted: the record that a
   word was refused survives the decision to allow it again. One LIVE exclusion
   per (product, word), by the generated column. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_taxonomy_exclusion` (
  `id_ts_taxonomy_exclusion` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_product` INT UNSIGNED NOT NULL,
  `word` VARCHAR(128) NOT NULL,
  `reason` VARCHAR(255) NOT NULL DEFAULT '',
  `policy_version` VARCHAR(32) NOT NULL DEFAULT '',
  `excluded_by_employee` INT UNSIGNED NOT NULL,
  `excluded_at` DATETIME NOT NULL,
  `revoked_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `revoked_at` DATETIME NULL DEFAULT NULL,
  `revoke_reason` VARCHAR(255) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  `live_product_key` INT UNSIGNED
      GENERATED ALWAYS AS (IF(`revoked_at` IS NULL, `id_product`, NULL)) STORED,
  PRIMARY KEY (`id_ts_taxonomy_exclusion`),
  UNIQUE KEY `uq_ts_taxonomy_exclusion` (`live_product_key`, `word`),
  KEY `idx_ts_taxonomy_exclusion_word` (`word`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* The words a SOURCE hands down to its products: a category (its subtree),
   a feature value (Type Hanbel, Origine Boujaad), a term found in a product's
   name, or a source another module answers for (a univers). id_lang 0 = every
   language. A word taken out is stamped removed, never deleted, and one LIVE
   row per (source, language, word) by the generated column. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_keyword_source` (
  `id_ts_keyword_source` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `source_type` VARCHAR(32) NOT NULL,
  `source_id` INT UNSIGNED NOT NULL,
  `id_lang` INT UNSIGNED NOT NULL DEFAULT 0,
  `word` VARCHAR(128) NOT NULL,
  `word_key` VARCHAR(128) NOT NULL,
  `added_by_employee` INT UNSIGNED NOT NULL DEFAULT 0,
  `added_at` DATETIME NOT NULL,
  `removed_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `removed_at` DATETIME NULL DEFAULT NULL,
  `live_source_key` VARCHAR(64)
      GENERATED ALWAYS AS (IF(`removed_at` IS NULL, CONCAT(`source_type`, ':', `source_id`, ':', `id_lang`), NULL)) STORED,
  PRIMARY KEY (`id_ts_keyword_source`),
  UNIQUE KEY `uq_ts_keyword_source_live` (`live_source_key`, `word_key`),
  KEY `idx_ts_keyword_source_source` (`source_type`, `source_id`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* A term looked for in a product's NAME, at word boundaries, in every
   language (« argan » in « Huile d'Argan »). Its words are ts_keyword_source
   rows of type name_term. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_keyword_term` (
  `id_ts_keyword_term` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `term` VARCHAR(64) NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_keyword_term`),
  UNIQUE KEY `uq_ts_keyword_term` (`term`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* Every word the engine ever wrote. A tag whose word is here may be taken out
   when no source hands it down any more (T08). A tag a PERSON typed is never
   here, so the engine never touches it. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_keyword_managed` (
  `word_key` VARCHAR(128) NOT NULL,
  `origin` VARCHAR(16) NOT NULL DEFAULT 'engine',
  `first_written_at` DATETIME NOT NULL,
  PRIMARY KEY (`word_key`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;
