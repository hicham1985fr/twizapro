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
