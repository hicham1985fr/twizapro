/* TWIZA Universe — the geography (ADR-331). The eight ts_geo_* tables were
   created by twizasolidarity and are KEPT with their names and data; this
   module owns them now. CREATE TABLE IF NOT EXISTS: on this shop they exist. */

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

CREATE TABLE IF NOT EXISTS `PREFIX_ts_geo_alias` (
  `id_ts_geo_alias` INT UNSIGNED NOT NULL AUTO_INCREMENT,

  /* WHAT THIS ALIAS IS AN ALIAS FOR. `Rabat` is legitimately both a city and
     a prefecture, so a scope-less alias table would report a real duplicate
     as a collision and refuse a correct import. */
  `scope` VARCHAR(16) NOT NULL,
  `id_target` INT UNSIGNED NOT NULL,

  /* THE MATCHING KEY, stored already normalised so the resolver never
     normalises the reference at read time — 12 regions is cheap, several
     thousand localities on a checkout path is not (§22). */
  `alias_normalised` VARCHAR(128) NOT NULL,
  `alias_raw` VARCHAR(128) NOT NULL,

  /* Which script the alias is written in, so a test can prove that every
     cross-script match went through a row somebody accepted (§7). */
  `script` VARCHAR(8) NOT NULL DEFAULT 'latin',
  `source` VARCHAR(32) NOT NULL,
  `created_at` DATETIME NOT NULL,

  PRIMARY KEY (`id_ts_geo_alias`),
  /* §8 — "aliases must map to exactly one canonical geography target". The
     application checks it so the reason is readable, the index makes it true
     even when somebody bypasses the application. */
  UNIQUE KEY `uq_ts_geo_alias_key` (`scope`, `alias_normalised`),
  KEY `idx_ts_geo_alias_target` (`scope`, `id_target`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_geo_postcode` (
  `id_ts_geo_postcode` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `postcode` VARCHAR(8) NOT NULL,

  /* THE CHAIN, DENORMALISED ON PURPOSE. A postcode resolution is one array
     lookup and must not become a three-table join per address. The importer
     verifies the chain before it is written, so the copy cannot drift into a
     contradiction the way a cached join would. */
  `id_ts_geo_region` INT UNSIGNED NOT NULL,
  `id_ts_geo_province` INT UNSIGNED NULL DEFAULT NULL,
  `id_ts_geo_city` INT UNSIGNED NULL DEFAULT NULL,

  /* §9 — a postcode covering several localities keeps its region and gives up
     its city. `is_ambiguous = 1` with a non-NULL city is refused at write
     time, because that combination claims a precision the data does not have. */
  `is_ambiguous` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,

  `source` VARCHAR(32) NOT NULL,
  `created_at` DATETIME NOT NULL,

  PRIMARY KEY (`id_ts_geo_postcode`),
  UNIQUE KEY `uq_ts_geo_postcode` (`postcode`),
  KEY `idx_ts_geo_postcode_region` (`id_ts_geo_region`),
  KEY `idx_ts_geo_postcode_city` (`id_ts_geo_city`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ADR-331 — the finest level: a douar, a village, a ksar, a quarter. It
   hangs from a city / commune; its coordinates are optional. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_geo_locality` (
  `id_ts_geo_locality` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_geo_city` INT UNSIGNED NOT NULL,
  `kind` VARCHAR(16) NOT NULL DEFAULT 'douar',
  `latitude` DECIMAL(10,7) NULL DEFAULT NULL,
  `longitude` DECIMAL(10,7) NULL DEFAULT NULL,
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `position` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_geo_locality`),
  KEY `idx_ts_geo_locality_city` (`id_ts_geo_city`, `active`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_geo_locality_lang` (
  `id_ts_geo_locality` INT UNSIGNED NOT NULL,
  `id_lang` INT UNSIGNED NOT NULL,
  `name` VARCHAR(128) NOT NULL,
  PRIMARY KEY (`id_ts_geo_locality`, `id_lang`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ADR-331 step 2 — the univers. An entity, not a category: a name and a page
   per language, a geographic scope (one or more places at any level, or the
   country), the categories it admits, and its products. « Maroc » is the
   root (is_root = 1): the whole country, every category. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_universe` (
  `id_ts_universe` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(48) NOT NULL,
  `is_root` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `position` INT UNSIGNED NOT NULL DEFAULT 0,
  `hero_image` VARCHAR(255) NULL DEFAULT NULL,
  `id_feature_value` INT UNSIGNED NULL DEFAULT NULL,
  `created_by_employee` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_universe`),
  UNIQUE KEY `uq_ts_universe_code` (`code`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_universe_lang` (
  `id_ts_universe` INT UNSIGNED NOT NULL,
  `id_lang` INT UNSIGNED NOT NULL,
  `name` VARCHAR(128) NOT NULL,
  `link_rewrite` VARCHAR(128) NOT NULL,
  `tagline` VARCHAR(255) NULL DEFAULT NULL,
  `story` TEXT NULL,
  `meta_title` VARCHAR(255) NULL DEFAULT NULL,
  `meta_description` VARCHAR(512) NULL DEFAULT NULL,
  PRIMARY KEY (`id_ts_universe`, `id_lang`),
  KEY `idx_ts_universe_rewrite` (`id_lang`, `link_rewrite`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* The scope: [level, place]. level = country (id 0) | region | province | city | locality. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_universe_place` (
  `id_ts_universe` INT UNSIGNED NOT NULL,
  `level` VARCHAR(12) NOT NULL,
  `id_place` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id_ts_universe`, `level`, `id_place`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* The categories it admits, each with its subtree. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_universe_category` (
  `id_ts_universe` INT UNSIGNED NOT NULL,
  `id_category` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id_ts_universe`, `id_category`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* Its products. source = manual (put by a person) | rule (the engine, step 3). */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_universe_product` (
  `id_ts_universe` INT UNSIGNED NOT NULL,
  `id_product` INT UNSIGNED NOT NULL,
  `source` VARCHAR(8) NOT NULL DEFAULT 'manual',
  `created_by_employee` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_universe`, `id_product`),
  KEY `idx_ts_universe_product` (`id_product`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ADR-331 step 3 — a product the rule must never put in a univers: who, when, why. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_universe_exclusion` (
  `id_ts_universe` INT UNSIGNED NOT NULL,
  `id_product` INT UNSIGNED NOT NULL,
  `reason` VARCHAR(255) NOT NULL DEFAULT '',
  `created_by_employee` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_universe`, `id_product`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* Every run of the rule that wrote something, and what it wrote: the ledger a run is undone from. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_universe_run` (
  `id_ts_universe_run` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `trigger` VARCHAR(16) NOT NULL,
  `id_employee` INT UNSIGNED NOT NULL DEFAULT 0,
  `added` INT UNSIGNED NOT NULL DEFAULT 0,
  `removed` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `rolled_back_at` DATETIME NULL DEFAULT NULL,
  `rolled_back_by_employee` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id_ts_universe_run`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_universe_run_change` (
  `id_ts_universe_run` INT UNSIGNED NOT NULL,
  `id_ts_universe` INT UNSIGNED NOT NULL,
  `id_product` INT UNSIGNED NOT NULL,
  `action` VARCHAR(8) NOT NULL,
  PRIMARY KEY (`id_ts_universe_run`, `id_ts_universe`, `id_product`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ADR-331 step 3 (owner, option 1) — the product types a univers admits beside
   its categories: values of a product feature (« Type » = Zerbia, « Matière » = Cuivre). */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_universe_feature` (
  `id_ts_universe` INT UNSIGNED NOT NULL,
  `id_feature_value` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id_ts_universe`, `id_feature_value`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ADR-331 step 4 — a region's or a city's page: what an editor writes on the
   one template. What is computed (counts, univers, products, neighbours) is
   not stored. level = region | city. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_place_page` (
  `id_ts_place_page` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `level` VARCHAR(12) NOT NULL,
  `id_place` INT UNSIGNED NOT NULL,
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `hero_image` VARCHAR(255) NULL DEFAULT NULL,
  `created_by_employee` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_place_page`),
  UNIQUE KEY `uq_ts_place_page` (`level`, `id_place`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_place_page_lang` (
  `id_ts_place_page` INT UNSIGNED NOT NULL,
  `id_lang` INT UNSIGNED NOT NULL,
  `tagline` VARCHAR(255) NULL DEFAULT NULL,
  `story` TEXT NULL,
  `meta_title` VARCHAR(255) NULL DEFAULT NULL,
  `meta_description` VARCHAR(512) NULL DEFAULT NULL,
  PRIMARY KEY (`id_ts_place_page`, `id_lang`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* « Crafts and know-how »: cards on a place's page. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_place_card` (
  `id_ts_place_card` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_place_page` INT UNSIGNED NOT NULL,
  `position` INT UNSIGNED NOT NULL DEFAULT 0,
  `image` VARCHAR(255) NULL DEFAULT NULL,
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (`id_ts_place_card`),
  KEY `idx_ts_place_card_page` (`id_ts_place_page`, `position`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_place_card_lang` (
  `id_ts_place_card` INT UNSIGNED NOT NULL,
  `id_lang` INT UNSIGNED NOT NULL,
  `title` VARCHAR(128) NOT NULL DEFAULT '',
  `text` TEXT NULL,
  PRIMARY KEY (`id_ts_place_card`, `id_lang`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;
