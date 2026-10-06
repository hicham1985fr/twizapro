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
  `partner_kind` VARCHAR(24) NOT NULL DEFAULT 'unspecified',
  `display_name_fallback` VARCHAR(255) NOT NULL DEFAULT '',

  /* ── Who actually made the goods, when this partner did not ──

     Written by TWIZA, never by the partner: `ProfileFieldPolicy` lists both
     under `governanceFields()`, because a declaration that the declarer can
     write itself is a self-certification, and the whole point of the column
     is that it backs something the SHOP says on a page.

     Either form answers the question. The id points at a partner already in
     the directory; the name is for a workshop that is not, and demanding a
     row for one would push an employee into inventing a partner. Both empty
     means nobody has said — which is what blocks the offer and the claim
     (ADR-291, `ProducerDisclosure`). */
  `actual_producer_name` VARCHAR(255) NOT NULL DEFAULT '',
  `actual_producer_partner_id` INT UNSIGNED NULL DEFAULT NULL,
  /* Schema 44 — « enregistrer l'origine du référencement » (Profils Twiza.xlsx):
     the référenceur who brought this partner, and when. A partner id, not a
     foreign key: the référenceur is itself a row of this table. */
  `referred_by_partner_id` INT UNSIGNED NULL DEFAULT NULL,
  `referred_at` DATETIME NULL DEFAULT NULL,
  /* Schema 45 — written ONCE, the first time the partner is activated
     (approved · verified · active · one approved active offer). It is what
     generates a référenceur's bonus, and never moves again. */
  `activated_at` DATETIME NULL DEFAULT NULL,
  /* Schema 47 (ADR-301) — where TWIZA pays this partner. REVIEWED fields:
     a partner proposes them, an employee checks them against the bank
     document and approves; a proposal never overwrites what was checked.
     Shown masked in the partner's space. Nothing reads them to move money:
     payment is still recorded by hand (ADR-161, amended by ADR-301). */
  `bank_holder` VARCHAR(128) NULL DEFAULT NULL,
  `bank_name` VARCHAR(128) NULL DEFAULT NULL,
  `bank_rib` VARCHAR(24) NULL DEFAULT NULL,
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
  KEY `idx_ts_cooperative_kind` (`partner_kind`),
  KEY `idx_ts_cooperative_referrer` (`referred_by_partner_id`),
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

/* ── v3 — sales points ───────────────────────────────────────────────────── */

CREATE TABLE IF NOT EXISTS `PREFIX_ts_sales_point` (
  `id_ts_sales_point` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `point_type` VARCHAR(24) NOT NULL DEFAULT 'shop',
  `legal_name` VARCHAR(255) NULL DEFAULT NULL,
  `phone` VARCHAR(32) NULL DEFAULT NULL,
  `email` VARCHAR(255) NULL DEFAULT NULL,
  `address_line1` VARCHAR(255) NOT NULL DEFAULT '',
  `address_line2` VARCHAR(255) NULL DEFAULT NULL,
  `postal_code` VARCHAR(16) NULL DEFAULT NULL,
  `id_ts_geo_region` INT UNSIGNED NOT NULL,
  `id_ts_geo_province` INT UNSIGNED NULL DEFAULT NULL,
  `id_ts_geo_city` INT UNSIGNED NULL DEFAULT NULL,
  `latitude` DECIMAL(10,7) NULL DEFAULT NULL,
  `longitude` DECIMAL(10,7) NULL DEFAULT NULL,
  `timezone` VARCHAR(64) NOT NULL DEFAULT 'Africa/Casablanca',
  `can_sell_in_store` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `can_store_stock` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `can_fulfill_orders` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `can_receive_stock` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `can_handle_pickup` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `can_handle_returns` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `status` VARCHAR(24) NOT NULL DEFAULT 'draft',
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  /* Schema 44 — the partner who runs this point when TWIZA does not: a
     vendeur exposant in its own place, or an exploitant running a TWIZA
     Corner/Store. NULL = TWIZA runs it. */
  `operator_partner_id` INT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_sales_point`),
  UNIQUE KEY `uq_ts_sales_point_code` (`code`),
  KEY `idx_ts_sales_point_region` (`id_ts_geo_region`),
  KEY `idx_ts_sales_point_province` (`id_ts_geo_province`),
  KEY `idx_ts_sales_point_city` (`id_ts_geo_city`),
  KEY `idx_ts_sales_point_status` (`status`),
  KEY `idx_ts_sales_point_active` (`active`),
  KEY `idx_ts_sales_point_type` (`point_type`),
  KEY `idx_ts_sales_point_operator` (`operator_partner_id`),
  KEY `idx_ts_sales_point_store` (`can_store_stock`),
  KEY `idx_ts_sales_point_fulfil` (`can_fulfill_orders`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_sales_point_lang` (
  `id_ts_sales_point` INT UNSIGNED NOT NULL,
  `id_lang` INT UNSIGNED NOT NULL,
  `name` VARCHAR(255) NOT NULL,
  `short_description` TEXT NULL DEFAULT NULL,
  `customer_instructions` TEXT NULL DEFAULT NULL,
  PRIMARY KEY (`id_ts_sales_point`, `id_lang`),
  KEY `idx_ts_sales_point_lang_name` (`id_lang`, `name`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ── v3 — weekly opening hours ───────────────────────────────────────────── */

CREATE TABLE IF NOT EXISTS `PREFIX_ts_sales_point_hours` (
  `id_ts_sales_point_hours` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_sales_point` INT UNSIGNED NOT NULL,
  `weekday` TINYINT(1) UNSIGNED NOT NULL,
  `opens_at` TIME NULL DEFAULT NULL,
  `closes_at` TIME NULL DEFAULT NULL,
  `is_closed` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `position` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id_ts_sales_point_hours`),
  UNIQUE KEY `uq_ts_hours_point_weekday` (`id_ts_sales_point`, `weekday`),
  KEY `idx_ts_hours_point` (`id_ts_sales_point`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ── v3 — storage locations ──────────────────────────────────────────────── */

CREATE TABLE IF NOT EXISTS `PREFIX_ts_storage_location` (
  `id_ts_storage_location` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_sales_point` INT UNSIGNED NOT NULL,
  `code` VARCHAR(32) NOT NULL,
  `location_type` VARCHAR(24) NOT NULL DEFAULT 'general',
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `position` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_storage_location`),
  UNIQUE KEY `uq_ts_storage_point_code` (`id_ts_sales_point`, `code`),
  KEY `idx_ts_storage_point` (`id_ts_sales_point`),
  KEY `idx_ts_storage_type` (`location_type`),
  KEY `idx_ts_storage_active` (`active`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_storage_location_lang` (
  `id_ts_storage_location` INT UNSIGNED NOT NULL,
  `id_lang` INT UNSIGNED NOT NULL,
  `name` VARCHAR(255) NOT NULL,
  `description` TEXT NULL DEFAULT NULL,
  PRIMARY KEY (`id_ts_storage_location`, `id_lang`),
  KEY `idx_ts_storage_lang_name` (`id_lang`, `name`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ── v4 — cooperative product offers ─────────────────────────────────────── */

/*
 * An OFFER, not a product and not stock.
 *
 * "Cooperative X can supply product P (optionally combination C) on these
 * acquisition, preparation and eligibility terms." It carries no quantity on
 * hand, no batch, no sales point and no storage location — those are P5's.
 *
 * `id_product` and `id_product_attribute` reference PrestaShop rows but carry
 * NO database foreign key: the module never constrains a core table (ADR-041).
 * A product deleted in PrestaShop leaves an offer that diagnostics report and
 * that can never be active — it is not silently repaired.
 *
 * `id_product_attribute` uses 0, not NULL, for a product-level offer. MariaDB
 * treats NULLs as distinct in a UNIQUE index, so NULL would permit unlimited
 * duplicate general offers. 0 is PrestaShop's own "no combination" sentinel
 * and makes the UNIQUE index below actually unique (ADR-043).
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_cooperative_product_offer` (
  `id_ts_cooperative_product_offer` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `id_product` INT UNSIGNED NOT NULL,
  `id_product_attribute` INT UNSIGNED NOT NULL DEFAULT 0,
  `purchase_price` DECIMAL(20,6) NOT NULL DEFAULT 0.000000,

  /* ── The figure this producer said it will not go below ──

     `Profils Twiza.xlsx`, Unité de production artisanale: « Une tarification
     par volume peut être prévue sans descendre sous le prix minimum accepté
     par l'unité. » Volume pricing is allowed; this column is what makes it
     allowed rather than a promise nobody can hold anyone to.

     NULL, NOT 0, AND THE DIFFERENCE IS 875 OFFERS. Nobody having stated a
     floor and a floor of zero are different facts, and 875 of the 915 offers
     carry a purchase price of 0 because nobody has priced the catalogue yet.
     A default of 0 would read as « this producer accepts nothing », which is
     false and, once the catalogue is priced, would stop being noticeable.

     It lives on the OFFER and never on a revision: a revision proposes a
     price, and the floor is the figure already accepted. Compared with bcmath,
     never a float — `ProducerPriceFloor`. */
  `minimum_accepted_price` DECIMAL(20,6) NULL DEFAULT NULL,
  `currency_iso` CHAR(3) NOT NULL DEFAULT 'MAD',
  `minimum_quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `maximum_quantity` INT UNSIGNED NULL DEFAULT NULL,
  /* P17-D2.1 — NULLABLE, and no default. Absence means the cooperative
     declared nothing; 0 means it declared same-day. NOT NULL DEFAULT 0 made
     those two states identical, so a blank form field became a promise. */
  `preparation_days_min` INT UNSIGNED NULL DEFAULT NULL,
  `preparation_days_max` INT UNSIGNED NULL DEFAULT NULL,
  `production_capacity_quantity` INT UNSIGNED NULL DEFAULT NULL,
  `production_capacity_period` VARCHAR(8) NULL DEFAULT NULL,
  `default_supply_mode` VARCHAR(16) NOT NULL DEFAULT 'consignment',

  /* P17-D6.1 — WHO is expected to carry out the fulfilment, which is not
     what supply mode asks (that is: on what TERMS TWIZA holds the goods).
     NULL means undeclared; there is deliberately no DEFAULT, so the schema
     never chooses the operating model for a seller (ADR-264). */
  `fulfilment_execution_mode` VARCHAR(32) NULL DEFAULT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'draft',
  `eligibility_status` VARCHAR(16) NOT NULL DEFAULT 'unchecked',
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `notes_internal` TEXT NULL DEFAULT NULL,
  /* Schema 53 (ADR-309) — who makes it, as an employee verified it from the
     intermediary's declaration and proof. Empty for a partner that makes
     what it supplies. */
  `maker_name` VARCHAR(160) NULL DEFAULT NULL,
  /* Schema 60 (ADR-321) — the network producer, when an agrégateur named one. */
  `maker_partner_id` INT UNSIGNED NULL DEFAULT NULL,
  `production_type` VARCHAR(16) NULL DEFAULT NULL,
  `maker_verified_at` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_cooperative_product_offer`),
  UNIQUE KEY `uq_ts_offer_code` (`code`),
  UNIQUE KEY `uq_ts_offer_coop_product_attr` (`id_ts_cooperative`, `id_product`, `id_product_attribute`),
  KEY `idx_ts_offer_cooperative` (`id_ts_cooperative`),
  KEY `idx_ts_offer_product` (`id_product`),
  KEY `idx_ts_offer_attribute` (`id_product_attribute`),
  KEY `idx_ts_offer_status` (`status`),
  KEY `idx_ts_offer_eligibility` (`eligibility_status`),
  KEY `idx_ts_offer_active` (`active`),
  KEY `idx_ts_offer_supply_mode` (`default_supply_mode`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * APPEND-ONLY. Rows are inserted and never updated or deleted (ADR-046).
 * There is no UPDATE or DELETE against this table anywhere in the module, and
 * the Back Office offers no control that could produce one.
 *
 * This is the acquisition price only. No customer-facing price is ever stored
 * here, or anywhere else in this module.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_offer_price_history` (
  `id_ts_offer_price_history` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_cooperative_product_offer` INT UNSIGNED NOT NULL,
  `old_price` DECIMAL(20,6) NULL DEFAULT NULL,
  `new_price` DECIMAL(20,6) NOT NULL,
  `currency_iso` CHAR(3) NOT NULL DEFAULT 'MAD',
  `changed_by_employee` INT UNSIGNED NOT NULL DEFAULT 0,

  /* v20 — PROVENANCE, NOT IDENTITY (SSP-4).

     Which cooperative proposal this operational price came from, when it
     came from one. The ACTOR is still the employee: a cooperative proposes
     a number and the price becomes operational because a named employee
     approved it, so `changed_by_employee` stays truthful and `ActorType` is
     not widened (ADR-204, ADR-217, ADR-219).

     NULL for every row written before SSP-4 and for every row the back
     office form writes directly, and those rows stay exactly as legible as
     they were. Nothing is backfilled — a historical price with an invented
     revision behind it would be provenance nobody can check. */
  `id_ts_offer_revision` INT UNSIGNED NULL DEFAULT NULL,

  `reason` VARCHAR(255) NULL DEFAULT NULL,
  `changed_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_offer_price_history`),
  KEY `idx_ts_price_history_offer` (`id_ts_cooperative_product_offer`),
  KEY `idx_ts_price_history_changed` (`changed_at`),
  KEY `idx_ts_price_history_revision` (`id_ts_offer_revision`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ── v5 — stock batches and the append-only stock ledger ─────────────────── */

/*
 * A BATCH is a receipt of goods with FROZEN economics.
 *
 * The `*_snapshot` columns are copied from the offer at creation and never
 * re-read from it afterwards (ADR-054). Editing an offer's price, or archiving
 * it entirely, does not change a batch that already exists — a batch received
 * at 12.50 stays a batch received at 12.50, because that is what will be
 * settled.
 *
 * There is deliberately NO quantity column here. The quantity of a batch is
 * SUM(quantity_delta) over its movements and nothing else (ADR-053).
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_stock_batch` (
  `id_ts_stock_batch` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `id_ts_cooperative_product_offer` INT UNSIGNED NOT NULL,
  `id_ts_cooperative_snapshot` INT UNSIGNED NOT NULL,
  `id_product_snapshot` INT UNSIGNED NOT NULL,
  `id_product_attribute_snapshot` INT UNSIGNED NOT NULL DEFAULT 0,
  `purchase_price_snapshot` DECIMAL(20,6) NOT NULL,
  `currency_iso_snapshot` CHAR(3) NOT NULL DEFAULT 'MAD',
  `supply_mode_snapshot` VARCHAR(16) NOT NULL,
  `supplier_lot_reference` VARCHAR(64) NULL DEFAULT NULL,
  `production_date` DATE NULL DEFAULT NULL,
  `expiry_date` DATE NULL DEFAULT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'draft',
  `block_reason` VARCHAR(255) NULL DEFAULT NULL,
  `notes_internal` TEXT NULL DEFAULT NULL,
  `created_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_stock_batch`),
  UNIQUE KEY `uq_ts_batch_code` (`code`),
  KEY `idx_ts_batch_offer` (`id_ts_cooperative_product_offer`),
  KEY `idx_ts_batch_cooperative` (`id_ts_cooperative_snapshot`),
  KEY `idx_ts_batch_product` (`id_product_snapshot`),
  KEY `idx_ts_batch_attribute` (`id_product_attribute_snapshot`),
  KEY `idx_ts_batch_status` (`status`),
  KEY `idx_ts_batch_expiry` (`expiry_date`),
  KEY `idx_ts_batch_lot` (`supplier_lot_reference`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * THE LEDGER. APPEND-ONLY (ADR-053).
 *
 * There is no UPDATE and no ordinary DELETE against this table anywhere in the
 * module. A mistake is corrected by posting a COMPENSATING movement that
 * references the original through `reverses_movement_id` — never by editing or
 * removing what was already recorded.
 *
 * `quantity_delta` is a SIGNED integer: inbound positive, outbound negative,
 * never zero. The balance of anything is the SUM of the deltas that apply to
 * it, computed on demand. No mutable balance is stored anywhere (ADR-053).
 *
 * `idempotency_key` is UNIQUE, which is what makes a retried request safe: the
 * second insert simply cannot happen (ADR-057).
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_stock_movement` (
  `id_ts_stock_movement` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_stock_batch` INT UNSIGNED NOT NULL,
  `id_ts_storage_location` INT UNSIGNED NOT NULL,
  `movement_type` VARCHAR(32) NOT NULL,
  `quantity_delta` INT NOT NULL,
  `idempotency_key` VARCHAR(128) NOT NULL,
  `payload_fingerprint` CHAR(64) NOT NULL,
  `correlation_key` VARCHAR(128) NULL DEFAULT NULL,
  `reference_type` VARCHAR(16) NULL DEFAULT NULL,
  `reference_id` INT UNSIGNED NULL DEFAULT NULL,
  `reference_line_id` INT UNSIGNED NULL DEFAULT NULL,
  `reverses_movement_id` INT UNSIGNED NULL DEFAULT NULL,
  `reason_code` VARCHAR(32) NULL DEFAULT NULL,
  `reason_note` VARCHAR(255) NULL DEFAULT NULL,
  `actor_type` VARCHAR(16) NOT NULL DEFAULT 'system',
  `actor_id` INT UNSIGNED NULL DEFAULT NULL,
  `occurred_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_stock_movement`),
  UNIQUE KEY `uq_ts_movement_idempotency` (`idempotency_key`),
  KEY `idx_ts_movement_batch` (`id_ts_stock_batch`),
  KEY `idx_ts_movement_location` (`id_ts_storage_location`),
  KEY `idx_ts_movement_batch_location` (`id_ts_stock_batch`, `id_ts_storage_location`),
  KEY `idx_ts_movement_type` (`movement_type`),
  KEY `idx_ts_movement_correlation` (`correlation_key`),
  KEY `idx_ts_movement_reverses` (`reverses_movement_id`),
  KEY `idx_ts_movement_occurred` (`occurred_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ═══════════════════════════════════════════════════════════════════════════
   P6 — RECEIVING, QUALITY INSPECTION AND RECEIPT POSTING (schema 6)

   ┌────────────────────────────────────────────────────────────────────────┐
   │  NOTHING IN THESE SIX TABLES IS STOCK.                                  │
   │                                                                         │
   │  A shipment is an expectation. A receiving line is what someone counted │
   │  on the dock. An inspection is a judgement about it. Stock exists only  │
   │  once a session is COMMITTED and `receipt_in` movements are written to  │
   │  `ts_stock_movement` (ADR-073, ADR-074).                                │
   │                                                                         │
   │  So there is no quantity column here that any report should sum as      │
   │  "stock". What is on hand is, as ever, SUM(quantity_delta).             │
   └────────────────────────────────────────────────────────────────────────┘

   No foreign keys and no cascades, as everywhere else in this module:
   integrity is enforced by the application and audited by the diagnostics.
   ═══════════════════════════════════════════════════════════════════════ */

/*
 * A consignment expected at, or arrived at, one sales point.
 *
 * It carries no authoritative total. How much was expected is the SUM of its
 * items; how much has arrived is derived from the committed receiving lines.
 * A stored total would be a second source of truth, and the two would drift.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_stock_shipment` (
  `id_ts_stock_shipment` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(64) NOT NULL,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `id_ts_sales_point` INT UNSIGNED NOT NULL,
  `shipment_type` VARCHAR(32) NOT NULL,
  `external_reference` VARCHAR(128) NULL DEFAULT NULL,
  `expected_at` DATE NULL DEFAULT NULL,
  `shipped_at` DATE NULL DEFAULT NULL,
  `arrived_at` DATETIME NULL DEFAULT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'draft',
  `notes_internal` TEXT NULL DEFAULT NULL,
  `created_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_stock_shipment`),
  UNIQUE KEY `uq_ts_shipment_code` (`code`),
  KEY `idx_ts_shipment_cooperative` (`id_ts_cooperative`),
  KEY `idx_ts_shipment_point` (`id_ts_sales_point`),
  KEY `idx_ts_shipment_status` (`status`),
  KEY `idx_ts_shipment_expected` (`expected_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * One expected product on a shipment, identified by the OFFER.
 *
 * The offer is what fixes the economics the batch will later freeze — price,
 * currency, supply mode — so a line without one could not produce a batch
 * (ADR-054). Product and combination are read from the offer, never stored
 * again here.
 *
 * The lot and dates are what the cooperative SAID it was sending. What was
 * actually received is snapshotted again on the receiving line, because the
 * two are regularly different and the ledger must record the second.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_stock_shipment_item` (
  `id_ts_stock_shipment_item` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_stock_shipment` INT UNSIGNED NOT NULL,
  `id_ts_cooperative_product_offer` INT UNSIGNED NOT NULL,
  `expected_quantity` INT UNSIGNED NOT NULL,
  `supplier_lot_reference` VARCHAR(64) NULL DEFAULT NULL,
  `production_date` DATE NULL DEFAULT NULL,
  `expiry_date` DATE NULL DEFAULT NULL,
  `notes_internal` TEXT NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_stock_shipment_item`),
  KEY `idx_ts_shipment_item_shipment` (`id_ts_stock_shipment`),
  KEY `idx_ts_shipment_item_offer` (`id_ts_cooperative_product_offer`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * One attempt to receive a shipment.
 *
 * `idempotency_key` is UNIQUE and is the identity of the whole commit: every
 * batch code and every movement key the commit produces is derived from it, so
 * a replayed commit computes the same strings and finds its own earlier work
 * instead of doing it twice (ADR-082).
 *
 * A shipment may have several sessions over time — a lorry that arrives in two
 * halves is normal — but only one ACTIVE at once (ADR-083).
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_receiving_session` (
  `id_ts_receiving_session` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(64) NOT NULL,
  `id_ts_stock_shipment` INT UNSIGNED NOT NULL,
  `id_ts_sales_point` INT UNSIGNED NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'draft',
  `started_by_employee` INT UNSIGNED NOT NULL,
  `started_at` DATETIME NOT NULL,
  `completed_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `completed_at` DATETIME NULL DEFAULT NULL,
  `idempotency_key` VARCHAR(128) NOT NULL,
  `notes_internal` TEXT NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_receiving_session`),
  UNIQUE KEY `uq_ts_receiving_session_code` (`code`),
  UNIQUE KEY `uq_ts_receiving_session_idempotency` (`idempotency_key`),
  KEY `idx_ts_receiving_session_shipment` (`id_ts_stock_shipment`),
  KEY `idx_ts_receiving_session_point` (`id_ts_sales_point`),
  KEY `idx_ts_receiving_session_status` (`status`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * What was counted for one shipment item in one session, and what was decided.
 *
 * The invariant this table exists to hold:
 *
 *     accepted + quarantined + rejected = received
 *
 * `shortage_quantity` and `excess_quantity` are STORED but never submitted:
 * they are recomputed from expected and received on every write. A submitted
 * shortage is an opinion; a derived one is arithmetic.
 *
 * The `*_snapshot` columns freeze the lot and dates as they were on the goods
 * that actually arrived, which is what the batch will carry — not what the
 * shipment item predicted.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_receiving_line` (
  `id_ts_receiving_line` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_receiving_session` INT UNSIGNED NOT NULL,
  `id_ts_stock_shipment_item` INT UNSIGNED NOT NULL,
  `id_ts_storage_location_accepted` INT UNSIGNED NULL DEFAULT NULL,
  `id_ts_storage_location_quarantine` INT UNSIGNED NULL DEFAULT NULL,
  `received_quantity` INT UNSIGNED NOT NULL DEFAULT 0,
  `accepted_quantity` INT UNSIGNED NOT NULL DEFAULT 0,
  `quarantined_quantity` INT UNSIGNED NOT NULL DEFAULT 0,
  `rejected_quantity` INT UNSIGNED NOT NULL DEFAULT 0,
  `shortage_quantity` INT UNSIGNED NOT NULL DEFAULT 0,
  `excess_quantity` INT UNSIGNED NOT NULL DEFAULT 0,
  `supplier_lot_reference_snapshot` VARCHAR(64) NULL DEFAULT NULL,
  `production_date_snapshot` DATE NULL DEFAULT NULL,
  `expiry_date_snapshot` DATE NULL DEFAULT NULL,
  `notes_internal` TEXT NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_receiving_line`),
  UNIQUE KEY `uq_ts_receiving_line_session_item` (`id_ts_receiving_session`, `id_ts_stock_shipment_item`),
  KEY `idx_ts_receiving_line_session` (`id_ts_receiving_session`),
  KEY `idx_ts_receiving_line_item` (`id_ts_stock_shipment_item`),
  KEY `idx_ts_receiving_line_accepted_loc` (`id_ts_storage_location_accepted`),
  KEY `idx_ts_receiving_line_quarantine_loc` (`id_ts_storage_location_quarantine`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * The quality judgement on one receiving line.
 *
 * One per line, which is why the index is UNIQUE: a line with two inspections
 * has two verdicts, and the commit would have to guess which one counts.
 *
 * `overall_decision` must AGREE with the quantities on the line. An inspector
 * who writes "accept" while the line quarantines half the load has described
 * two different arrivals (ADR-080).
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_quality_inspection` (
  `id_ts_quality_inspection` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_receiving_line` INT UNSIGNED NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
  `overall_decision` VARCHAR(32) NULL DEFAULT NULL,
  `inspected_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `inspected_at` DATETIME NULL DEFAULT NULL,
  `notes_internal` TEXT NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_quality_inspection`),
  UNIQUE KEY `uq_ts_inspection_line` (`id_ts_receiving_line`),
  KEY `idx_ts_inspection_status` (`status`),
  KEY `idx_ts_inspection_decision` (`overall_decision`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * One observation recorded during an inspection.
 *
 * `finding_code` comes from a closed list. Free text lives in `description`,
 * but the code is fixed, because a finding that cannot be counted cannot be
 * acted on: "how often does this cooperative send damaged packaging" is a
 * question a free-text column can never answer.
 *
 * `quantity_affected` is NULL for findings that describe the consignment
 * rather than a quantity of goods — a missing document affects no units.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_quality_inspection_finding` (
  `id_ts_quality_inspection_finding` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_quality_inspection` INT UNSIGNED NOT NULL,
  `finding_code` VARCHAR(32) NOT NULL,
  `severity` VARCHAR(16) NOT NULL DEFAULT 'info',
  `quantity_affected` INT UNSIGNED NULL DEFAULT NULL,
  `description` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_quality_inspection_finding`),
  KEY `idx_ts_finding_inspection` (`id_ts_quality_inspection`),
  KEY `idx_ts_finding_code` (`finding_code`),
  KEY `idx_ts_finding_severity` (`severity`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * ─────────────────────────────────────────────────────────────────────────
 *  P8 — CART AND ORDER CONTEXT (schema 7)
 * ─────────────────────────────────────────────────────────────────────────
 *
 * A CONTEXT IS NOT A RESERVATION (ADR-102).
 *
 * Nothing in these three tables holds stock, promises stock, or prevents
 * anyone else from buying the same units. They record what a customer was
 * TOLD and what they ASKED FOR, so that when an order appears we can say
 * which quote it came from. Two customers can hold two contexts for the last
 * jar, and both quotes are honest — availability was a fact about the moment
 * it was calculated, not a claim about the future.
 *
 * There is deliberately no `quantity_reserved` column anywhere below. Adding
 * one would make this a reservation table with a misleading name.
 *
 * NO CUSTOMER PERSONAL DATA (ADR-109). No name, phone, email, address or IP.
 * PrestaShop already stores all of it and is the place a deletion request is
 * honoured; a second copy here would be a second place to forget.
 */

/*
 * One shopping intention: who is asking, through what channel, for delivery
 * how, and until when the answer stands.
 *
 * `context_token_hash` is a HASH. The plaintext token is returned to the
 * caller once and stored nowhere (ADR-104), so this column is useless to
 * anyone who obtains a database dump.
 *
 * `id_cart` is nullable because the quick-order flow creates its cart during
 * submission — at quote time there is nothing to point at. It is UNIQUE when
 * present: one cart, one context.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_cart_context` (
  `id_ts_cart_context` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_cart` INT UNSIGNED NULL DEFAULT NULL,
  `context_token_hash` CHAR(64) NOT NULL,
  `context_status` VARCHAR(24) NOT NULL DEFAULT 'draft',

  `sales_channel` VARCHAR(24) NOT NULL,
  `origin_sales_point_id` INT UNSIGNED NULL DEFAULT NULL,
  `kiosk_device_id` VARCHAR(64) NULL DEFAULT NULL,

  `fulfillment_mode` VARCHAR(24) NOT NULL,
  `fulfillment_policy` VARCHAR(32) NOT NULL,

  `origin_region_id` INT UNSIGNED NULL DEFAULT NULL,
  `pickup_sales_point_id` INT UNSIGNED NULL DEFAULT NULL,

  `availability_policy_version` VARCHAR(32) NOT NULL,
  `availability_calculated_at` DATETIME NOT NULL,

  `plan_version` VARCHAR(16) NOT NULL DEFAULT 'TS_PLAN_V1',
  `expires_at` DATETIME NOT NULL,
  `consumed_at` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_cart_context`),
  /* One token, one context. The database refuses a collision rather than
     leaving two rows for one secret. */
  UNIQUE KEY `uq_ts_cart_context_token` (`context_token_hash`),
  /* One cart, one context — enforced here, not by a check in PHP that a
     concurrent request could race past. */
  UNIQUE KEY `uq_ts_cart_context_cart` (`id_cart`),
  KEY `idx_ts_cart_context_status` (`context_status`),
  KEY `idx_ts_cart_context_channel` (`sales_channel`),
  KEY `idx_ts_cart_context_expires` (`expires_at`),
  KEY `idx_ts_cart_context_consumed` (`consumed_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * What was quoted, for one product line, frozen at one instant.
 *
 * Every `quoted_*` column is a SNAPSHOT — what availability said at
 * `availability_calculated_at`, not a live figure and not a claim that the
 * stock is still there. Re-reading them later tells you what the customer was
 * shown, which is exactly what a dispute needs and exactly what a fulfilment
 * decision must NOT use.
 *
 * There is no batch id, no cooperative allocation, no location: choosing
 * which units serve this line is P9's job, and recording a guess here would
 * be a decision made by the wrong phase (ADR-102).
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_cart_item_plan` (
  `id_ts_cart_item_plan` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_cart_context` INT UNSIGNED NOT NULL,

  `id_product` INT UNSIGNED NOT NULL,
  /* 0 means "the product itself", the same sentinel P4 and P7A use. */
  `id_product_attribute` INT UNSIGNED NOT NULL DEFAULT 0,
  `requested_quantity` INT UNSIGNED NOT NULL,

  `quoted_status` VARCHAR(32) NOT NULL,
  `quoted_physical_quantity` INT NOT NULL DEFAULT 0,
  `quoted_sellable_candidate` INT NOT NULL DEFAULT 0,
  `quoted_future_supply_type` VARCHAR(32) NULL DEFAULT NULL,

  `quoted_preparation_days_min` INT UNSIGNED NULL DEFAULT NULL,
  `quoted_preparation_days_max` INT UNSIGNED NULL DEFAULT NULL,
  /* Always 0 in P8. A preparation range is not a delivery promise
     (ADR-092b), and this column exists to keep saying so. */
  `quoted_is_delivery_promise` TINYINT(1) NOT NULL DEFAULT 0,

  `availability_policy_version` VARCHAR(32) NOT NULL,
  `availability_calculated_at` DATETIME NOT NULL,

  `plan_payload_hash` CHAR(64) NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_cart_item_plan`),
  KEY `idx_ts_item_plan_context` (`id_ts_cart_context`),
  KEY `idx_ts_item_plan_product` (`id_product`, `id_product_attribute`),
  KEY `idx_ts_item_plan_hash` (`plan_payload_hash`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * The binding between a real PrestaShop order and the context it came from.
 *
 * Written ONLY after the order exists. Both unique keys matter and they say
 * different things: one order cannot consume two contexts, and one context
 * cannot serve two orders. Together they are what makes a replayed token
 * impossible rather than merely unlikely (ADR-105).
 *
 * The snapshot columns are COPIED from the context rather than joined. A join
 * would show today's context; this table has to show what was true when the
 * order was placed, even if the context row is later corrected.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_order_context` (
  `id_ts_order_context` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_order` INT UNSIGNED NOT NULL,
  `id_cart` INT UNSIGNED NOT NULL,
  `id_ts_cart_context` INT UNSIGNED NOT NULL,

  `plan_payload_hash` CHAR(64) NOT NULL,
  `sales_channel` VARCHAR(24) NOT NULL,
  `fulfillment_mode` VARCHAR(24) NOT NULL,
  `fulfillment_policy` VARCHAR(32) NOT NULL,

  `availability_policy_version` VARCHAR(32) NOT NULL,
  `availability_calculated_at` DATETIME NOT NULL,

  /* HOW the token reached us: 'post' (authoritative) or 'legacy_cookie'
     (deprecated). Typed rather than noted, because a migration off the cookie
     that nobody can count is a migration nobody can finish (ADR-113). */
  `token_transport` VARCHAR(16) NOT NULL DEFAULT 'post',
  `attachment_status` VARCHAR(16) NOT NULL DEFAULT 'attached',
  `attached_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_order_context`),
  UNIQUE KEY `uq_ts_order_context_order` (`id_order`),
  UNIQUE KEY `uq_ts_order_context_context` (`id_ts_cart_context`),
  KEY `idx_ts_order_context_cart` (`id_cart`),
  KEY `idx_ts_order_context_channel` (`sales_channel`),
  KEY `idx_ts_order_context_transport` (`token_transport`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * Attachment attempts that did NOT produce a binding.
 *
 * A separate table on purpose. `ts_order_context` means "this order is
 * integrated"; putting failures in it with a status column would mean every
 * future query had to remember to filter, and one that forgot would report
 * refused orders as attached.
 *
 * `id_order` is NOT unique here: a double submission produces two orders and
 * two rows, which is precisely the evidence we want to keep.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_order_context_failure` (
  `id_ts_order_context_failure` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_order` INT UNSIGNED NULL DEFAULT NULL,
  `id_cart` INT UNSIGNED NULL DEFAULT NULL,
  `id_ts_cart_context` INT UNSIGNED NULL DEFAULT NULL,
  /* The token FINGERPRINT — twelve characters of the hash, never the token
     and never the whole hash (ADR-109). Enough to match a row by eye. */
  `token_fingerprint` VARCHAR(16) NULL DEFAULT NULL,
  `failure_code` VARCHAR(48) NOT NULL,
  `token_transport` VARCHAR(16) NOT NULL DEFAULT 'none',
  `sales_channel` VARCHAR(24) NULL DEFAULT NULL,
  `detail` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_order_context_failure`),
  KEY `idx_ts_ocf_order` (`id_order`),
  KEY `idx_ts_ocf_context` (`id_ts_cart_context`),
  KEY `idx_ts_ocf_code` (`failure_code`),
  KEY `idx_ts_ocf_created` (`created_at`),
  KEY `idx_ts_ocf_transport` (`token_transport`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * ─────────────────────────────────────────────────────────────────────────
 *  P9 — RESERVATIONS AND BATCH ALLOCATION (schema 9)
 * ─────────────────────────────────────────────────────────────────────────
 *
 * A RESERVATION IS NOT A MOVEMENT (ADR-118).
 *
 * Nothing below writes to the ledger, and nothing below changes what is
 * physically on a shelf. A reservation is a temporary CLAIM on quantity the
 * ledger already holds: it reduces what anybody else may reserve, and it
 * reduces nothing else.
 *
 *     ledger_balance      unchanged by a reservation
 *     physical_on_hand    unchanged by a reservation
 *     stock_available     never written, at all (ADR-097, ADR-126)
 *     free_to_reserve     ledger_balance − active allocations
 *
 * There is deliberately no `quantity_delta` column anywhere here. That column
 * belongs to the ledger, and putting one in a reservation table would make
 * this a second, quieter ledger that nobody reconciles.
 *
 * NO CUSTOMER PERSONAL DATA (ADR-109), exactly as in P8.
 */

/*
 * One customer's temporary claim, for one cart context.
 *
 * `confirmed` means an order exists and owns this reservation. It does NOT
 * mean stock has left: that is `consumed`, and only P10 writes it, when a
 * `sale_out` movement is actually posted.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_stock_reservation` (
  `id_ts_stock_reservation` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `id_ts_cart_context` INT UNSIGNED NOT NULL,
  `id_cart` INT UNSIGNED NULL DEFAULT NULL,
  `id_ts_order_context` INT UNSIGNED NULL DEFAULT NULL,
  `reservation_status` VARCHAR(16) NOT NULL DEFAULT 'pending',

  `sales_channel` VARCHAR(24) NOT NULL,
  `availability_policy_version` VARCHAR(32) NOT NULL,
  `allocation_policy_version` VARCHAR(32) NOT NULL,

  /* The same key with the same payload returns the same reservation; the
     same key with a DIFFERENT payload is a conflict, not a second attempt
     (the P5 idempotency discipline). */
  `idempotency_key` VARCHAR(64) NOT NULL,
  `payload_hash` CHAR(64) NOT NULL,

  `expires_at` DATETIME NOT NULL,
  `confirmed_at` DATETIME NULL DEFAULT NULL,
  `released_at` DATETIME NULL DEFAULT NULL,
  `release_reason` VARCHAR(48) NULL DEFAULT NULL,

  `created_by_actor_type` VARCHAR(24) NOT NULL DEFAULT 'system',
  `created_by_actor_id` INT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_stock_reservation`),
  UNIQUE KEY `uq_ts_reservation_code` (`code`),
  /* One key, one reservation. The database refuses a replay rather than
     leaving two rows holding the same stock twice. */
  UNIQUE KEY `uq_ts_reservation_idempotency` (`idempotency_key`),
  KEY `idx_ts_reservation_context` (`id_ts_cart_context`),
  KEY `idx_ts_reservation_order_context` (`id_ts_order_context`),
  /* The index the free-to-reserve query lives on: status plus expiry is
     exactly how a holding reservation is recognised. */
  KEY `idx_ts_reservation_status_expiry` (`reservation_status`, `expires_at`),
  KEY `idx_ts_reservation_cart` (`id_cart`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * What was asked for, and what was actually held, per product line.
 *
 * `reserved + unreserved = requested`, always. Two columns rather than one
 * signed number, because "we held four of your six" and "we held six and owe
 * you minus two" are different sentences and only one of them is meaningful.
 *
 * NO BATCH IDs HERE. Which batches serve the line is an allocation, and lives
 * in its own table — a line can be served by several batches, and squeezing
 * that into this row would mean either a nullable batch column that is
 * usually wrong or a comma-separated list nobody can join on.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_stock_reservation_item` (
  `id_ts_stock_reservation_item` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_stock_reservation` INT UNSIGNED NOT NULL,
  `id_ts_cart_item_plan` INT UNSIGNED NOT NULL,

  `id_product` INT UNSIGNED NOT NULL,
  /* 0 means "the product itself" — the same sentinel P4, P7A and P8 use. */
  `id_product_attribute` INT UNSIGNED NOT NULL DEFAULT 0,
  `requested_quantity` INT UNSIGNED NOT NULL,
  `reserved_quantity` INT UNSIGNED NOT NULL DEFAULT 0,
  `unreserved_quantity` INT UNSIGNED NOT NULL DEFAULT 0,

  `reservation_result` VARCHAR(32) NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_stock_reservation_item`),
  KEY `idx_ts_reservation_item_reservation` (`id_ts_stock_reservation`),
  KEY `idx_ts_reservation_item_plan` (`id_ts_cart_item_plan`),
  KEY `idx_ts_reservation_item_product` (`id_product`, `id_product_attribute`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * Which units, from which batch, in which location.
 *
 * This is the table `free_to_reserve` subtracts from, so its accuracy is
 * what stops two customers being sold the same jar.
 *
 * IMMUTABLE while the reservation holds (ADR-125). Releasing does not delete
 * these rows: the reservation's status stops them counting, and the history
 * of what was allocated to whom survives. A deleted allocation is a question
 * nobody can answer afterwards.
 *
 * `allocation_rank` and `allocation_reason` exist so a person can see WHY
 * these units and not others, without re-deriving the whole ranking
 * (ADR-122).
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_batch_allocation` (
  `id_ts_batch_allocation` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_stock_reservation` INT UNSIGNED NOT NULL,
  `id_ts_stock_reservation_item` INT UNSIGNED NOT NULL,

  `id_ts_stock_batch` INT UNSIGNED NOT NULL,
  `id_ts_storage_location` INT UNSIGNED NOT NULL,
  `allocated_quantity` INT UNSIGNED NOT NULL,

  `allocation_rank` SMALLINT UNSIGNED NOT NULL,
  `allocation_reason` VARCHAR(32) NOT NULL,
  `allocation_policy_version` VARCHAR(32) NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_batch_allocation`),
  KEY `idx_ts_allocation_reservation` (`id_ts_stock_reservation`),
  KEY `idx_ts_allocation_item` (`id_ts_stock_reservation_item`),
  /* The join the free-to-reserve query makes, batch and location together. */
  KEY `idx_ts_allocation_batch_location` (`id_ts_stock_batch`, `id_ts_storage_location`),
  KEY `idx_ts_allocation_rank` (`id_ts_stock_reservation`, `allocation_rank`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ═══════════════════════════════════════════════════════════════════════════
   P10 — ORDER FULFILLMENT AND ALLOCATED STOCK CONSUMPTION (schema 10)

   ┌────────────────────────────────────────────────────────────────────────┐
   │  A FULFILLMENT EXPLAINS. A `sale_out` MOVEMENT PROVES.                  │
   │                                                                         │
   │  These three tables say how an order is to be served, from which batch  │
   │  and in which location. NONE of them is stock. What is on hand is, as   │
   │  in every phase since P5, SUM(quantity_delta) in the ledger.            │
   │                                                                         │
   │  So `planned_quantity` is a plan and `consumed_quantity` is a MIRROR of │
   │  the movements that were actually posted — never a number a person may  │
   │  type. If the two ever disagree, the movements are right and a          │
   │  diagnostic says so (ADR-128).                                          │
   └────────────────────────────────────────────────────────────────────────┘

   Planning writes nothing to the ledger. Marking an order ready writes
   nothing to the ledger. Stock leaves when a person confirms that goods
   physically left TWIZA custody — handover, pickup, or dispatch — and not a
   moment earlier (ADR-131).

   No foreign keys and no cascades, as everywhere else: integrity is enforced
   by the application and audited by the diagnostics.
   ═══════════════════════════════════════════════════════════════════════ */

/*
 * How one order is to be served.
 *
 * It carries no quantity of its own. How much was planned is the SUM of its
 * items; how much has left is derived from the `sale_out` movements. A total
 * stored here would be a third source of truth and would drift from both.
 *
 * `id_ts_stock_reservation` is NOT NULL and not optional: a fulfillment
 * exists because a confirmed reservation already decided which units serve
 * this order. Planning does not choose stock — it copies a decision that was
 * made, under a lock, when the customer was told they had it (ADR-129).
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_order_fulfillment` (
  `id_ts_order_fulfillment` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `id_order` INT UNSIGNED NOT NULL,
  `id_ts_order_context` INT UNSIGNED NOT NULL,
  `id_ts_stock_reservation` INT UNSIGNED NOT NULL,
  `id_ts_sales_point` INT UNSIGNED NOT NULL,

  `fulfillment_type` VARCHAR(32) NOT NULL,
  `fulfillment_status` VARCHAR(24) NOT NULL DEFAULT 'draft',
  /* The same vocabulary as the cart and order context `fulfillment_mode`.
     A fulfillment that promises pickup for an order placed for delivery is
     not a variation, it is a contradiction, and the planner refuses it. */
  `delivery_mode` VARCHAR(24) NOT NULL,

  `operation_key` VARCHAR(64) NOT NULL,
  `payload_hash` CHAR(64) NOT NULL,

  `ready_at` DATETIME NULL DEFAULT NULL,
  `completed_at` DATETIME NULL DEFAULT NULL,
  `cancelled_at` DATETIME NULL DEFAULT NULL,
  `failure_code` VARCHAR(48) NULL DEFAULT NULL,
  `failure_note` VARCHAR(255) NULL DEFAULT NULL,

  `created_by_actor_type` VARCHAR(24) NOT NULL DEFAULT 'system',
  `created_by_actor_id` INT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_order_fulfillment`),
  UNIQUE KEY `uq_ts_fulfillment_code` (`code`),
  /* One key, one fulfillment. A replayed hook finds its own earlier plan
     rather than planning the same order twice. */
  UNIQUE KEY `uq_ts_fulfillment_operation` (`operation_key`),
  /* THE RULE THAT MATTERS MOST HERE: one primary fulfillment per order
     context. Two would each believe they own the same reservation, and the
     second consumption would find the stock already gone. */
  UNIQUE KEY `uq_ts_fulfillment_context` (`id_ts_order_context`),
  UNIQUE KEY `uq_ts_fulfillment_reservation` (`id_ts_stock_reservation`),
  KEY `idx_ts_fulfillment_order` (`id_order`),
  KEY `idx_ts_fulfillment_status` (`fulfillment_status`),
  KEY `idx_ts_fulfillment_point` (`id_ts_sales_point`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * One order line, as it will be served.
 *
 * `id_order_detail` and `id_ts_stock_reservation_item` are both required and
 * both exact. A fulfillment item that matches the order line only by product
 * would happily serve the wrong line of a two-line order, and the customer
 * would receive the right jar against the wrong promise.
 *
 * The product snapshot is kept because a catalogue can change under a plan.
 * It is evidence of what was planned, not a second catalogue.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_fulfillment_item` (
  `id_ts_fulfillment_item` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_order_fulfillment` INT UNSIGNED NOT NULL,
  `id_order_detail` INT UNSIGNED NOT NULL,
  `id_ts_stock_reservation_item` INT UNSIGNED NOT NULL,

  `id_product_snapshot` INT UNSIGNED NOT NULL,
  /* 0 means "the product itself" — the same sentinel P4, P7A, P8 and P9 use. */
  `id_product_attribute_snapshot` INT UNSIGNED NOT NULL DEFAULT 0,
  `requested_quantity` INT UNSIGNED NOT NULL,
  `planned_quantity` INT UNSIGNED NOT NULL DEFAULT 0,
  /* DERIVED from the `sale_out` movements, never typed. */
  `consumed_quantity` INT UNSIGNED NOT NULL DEFAULT 0,

  `item_status` VARCHAR(24) NOT NULL DEFAULT 'planned',
  `ready_at` DATETIME NULL DEFAULT NULL,
  `completed_at` DATETIME NULL DEFAULT NULL,
  `failure_code` VARCHAR(48) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_fulfillment_item`),
  UNIQUE KEY `uq_ts_fulfillment_item_detail` (`id_ts_order_fulfillment`, `id_order_detail`),
  KEY `idx_ts_fulfillment_item_fulfillment` (`id_ts_order_fulfillment`),
  KEY `idx_ts_fulfillment_item_reservation_item` (`id_ts_stock_reservation_item`),
  KEY `idx_ts_fulfillment_item_product` (`id_product_snapshot`, `id_product_attribute_snapshot`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * WHICH UNITS, FROZEN AT PLANNING TIME.
 *
 * The allocations already live in `ts_batch_allocation`, so copying them here
 * looks like duplication. It is not. That table belongs to the reservation
 * and its rows answer "what is being held right now"; these rows answer "what
 * was this order planned against", and the two questions come apart the
 * moment a reservation changes status. Reading the live table at consumption
 * time would mean posting `sale_out` against whatever it says THEN — which is
 * how an order quietly gets served from a batch nobody planned (ADR-130).
 *
 * `consumed_quantity` mirrors the movements. It is the join between the plan
 * and the ledger, and the diagnostics compare the two in both directions.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_fulfillment_allocation` (
  `id_ts_fulfillment_allocation` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_fulfillment_item` INT UNSIGNED NOT NULL,
  `id_ts_batch_allocation` INT UNSIGNED NOT NULL,

  `id_ts_stock_batch` INT UNSIGNED NOT NULL,
  `id_ts_storage_location` INT UNSIGNED NOT NULL,
  `allocated_quantity` INT UNSIGNED NOT NULL,
  `consumed_quantity` INT UNSIGNED NOT NULL DEFAULT 0,

  `allocation_rank` SMALLINT UNSIGNED NOT NULL,
  `allocation_reason` VARCHAR(32) NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_fulfillment_allocation`),
  /* One reservation allocation is copied into one fulfillment allocation.
     A second copy would be consumed twice. */
  UNIQUE KEY `uq_ts_fulfillment_allocation_source` (`id_ts_batch_allocation`),
  KEY `idx_ts_fulfillment_allocation_item` (`id_ts_fulfillment_item`),
  KEY `idx_ts_fulfillment_allocation_batch_location` (`id_ts_stock_batch`, `id_ts_storage_location`),
  KEY `idx_ts_fulfillment_allocation_rank` (`id_ts_fulfillment_item`, `allocation_rank`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ═══════════════════════════════════════════════════════════════════════════
   P11 — REPLENISHMENT REQUESTS AND STOCK SUPPLY PLANNING (schema 11)

   ┌────────────────────────────────────────────────────────────────────────┐
   │  A REQUEST IS NOT STOCK, AND IT IS NOT A PURCHASE.                      │
   │                                                                         │
   │  Nothing in these six tables is on a shelf. A policy is a threshold. A  │
   │  need is a calculation. A request is somebody asking a cooperative to   │
   │  make or send something. NONE of it changes the ledger, availability,   │
   │  `stock_available`, a batch, or a customer reservation.                 │
   │                                                                         │
   │  Goods become stock at exactly one place, unchanged since P6: a         │
   │  COMMITTED receiving session posting `receipt_in` (ADR-150).            │
   └────────────────────────────────────────────────────────────────────────┘

   And no money moves. There is a quoted price here and it is a SNAPSHOT of
   what an offer said at approval — evidence of the terms agreed, not an
   invoice, not a settlement, and not an amount anybody is owed (ADR-147).

   No foreign keys and no cascades, as everywhere else: integrity is enforced
   by the application and audited by the diagnostics.
   ═══════════════════════════════════════════════════════════════════════ */

/*
 * When one sales point should re-order one product.
 *
 * Keyed on product + COMBINATION + sales point. Not on product alone: a shop
 * that is out of the 500g jars is out of them whatever the 1kg shelf looks
 * like, and a policy that could not tell them apart would order the wrong
 * thing (ADR-141).
 *
 * The cooperative is deliberately ABSENT. A need says "this point needs this
 * many of that product". Who supplies it is a separate decision, made later,
 * by a person — and building the supplier into the need would decide it in
 * advance and call it arithmetic (ADR-141).
 *
 * These are PLANNING values. Not one of them is a quantity on a shelf.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_replenishment_policy` (
  `id_ts_replenishment_policy` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `id_product` INT UNSIGNED NOT NULL,
  /* 0 means "the product itself" — the same sentinel P4, P7A, P8, P9 and
     P10 use. Changing it here would make five phases disagree. */
  `id_product_attribute` INT UNSIGNED NOT NULL DEFAULT 0,
  `id_ts_sales_point` INT UNSIGNED NOT NULL,

  `reorder_point` INT UNSIGNED NOT NULL DEFAULT 0,
  `target_stock_level` INT UNSIGNED NOT NULL,
  `minimum_order_quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `maximum_order_quantity` INT UNSIGNED NULL DEFAULT NULL,
  `review_period_days` INT UNSIGNED NULL DEFAULT NULL,

  `policy_status` VARCHAR(16) NOT NULL DEFAULT 'draft',
  `policy_version` VARCHAR(32) NOT NULL,
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,

  `created_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_replenishment_policy`),
  UNIQUE KEY `uq_ts_replenishment_policy_code` (`code`),
  /* ONE ACTIVE POLICY PER PRODUCT / COMBINATION / POINT. Two would each
     compute a need from the same free stock, and both would be ordered.
     The `active` column is part of the key so the history of superseded
     policies survives alongside the one in force. */
  UNIQUE KEY `uq_ts_replenishment_policy_scope` (`id_product`, `id_product_attribute`, `id_ts_sales_point`, `active`),
  KEY `idx_ts_replenishment_policy_point` (`id_ts_sales_point`),
  KEY `idx_ts_replenishment_policy_product` (`id_product`, `id_product_attribute`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * What the arithmetic said, at one instant, and why.
 *
 * IMMUTABLE. Every input is snapshotted beside the answer, so a suggestion of
 * eleven can be re-derived six weeks later without re-running anything. A
 * stored suggestion with no stored inputs is a number nobody can argue with,
 * which is worse than no number at all (ADR-142).
 *
 * `stale_inbound_snapshot` is recorded SEPARATELY from `expected_inbound`
 * and is NOT part of projected supply. A shipment that was promised two
 * months ago and never arrived is not supply; counting it forever is how a
 * shop convinces itself it has stock coming that nobody is sending (ADR-143).
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_replenishment_need` (
  `id_ts_replenishment_need` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `id_ts_replenishment_policy` INT UNSIGNED NOT NULL,

  `calculation_status` VARCHAR(16) NOT NULL DEFAULT 'calculated',
  `calculated_at` DATETIME NOT NULL,
  `policy_version` VARCHAR(32) NOT NULL,

  `sellable_candidate_snapshot` INT NOT NULL DEFAULT 0,
  `active_reserved_snapshot` INT NOT NULL DEFAULT 0,
  `free_to_reserve_snapshot` INT NOT NULL DEFAULT 0,
  `expected_inbound_snapshot` INT NOT NULL DEFAULT 0,
  `stale_inbound_snapshot` INT NOT NULL DEFAULT 0,
  `projected_supply_snapshot` INT NOT NULL DEFAULT 0,
  `suggested_quantity` INT UNSIGNED NOT NULL DEFAULT 0,

  `need_payload_hash` CHAR(64) NOT NULL,

  `resolved_at` DATETIME NULL DEFAULT NULL,
  `resolution_type` VARCHAR(24) NULL DEFAULT NULL,
  `resolution_reference_id` INT UNSIGNED NULL DEFAULT NULL,

  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_replenishment_need`),
  UNIQUE KEY `uq_ts_replenishment_need_code` (`code`),
  /* The same policy, the same inputs, the same day: one row. A screen that
     is refreshed twice must not leave two needs for somebody to reconcile. */
  UNIQUE KEY `uq_ts_replenishment_need_payload` (`id_ts_replenishment_policy`, `need_payload_hash`),
  KEY `idx_ts_replenishment_need_policy` (`id_ts_replenishment_policy`),
  KEY `idx_ts_replenishment_need_resolved` (`resolved_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * Somebody asking a cooperative to supply something.
 *
 * NOT a purchase order, NOT a commitment, NOT an acknowledgement that the
 * cooperative agreed. It is TWIZA's side of a conversation, and the statuses
 * say which part of the conversation it is in.
 *
 * A request is approved by a PERSON. There is no path — none — from a
 * calculated need to an approved request without an employee id on the row
 * (ADR-144).
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_replenishment_request` (
  `id_ts_replenishment_request` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `id_ts_sales_point` INT UNSIGNED NOT NULL,

  `request_status` VARCHAR(32) NOT NULL DEFAULT 'draft',
  `request_source` VARCHAR(24) NOT NULL DEFAULT 'manual',
  `priority` VARCHAR(16) NOT NULL DEFAULT 'normal',

  `requested_by_employee` INT UNSIGNED NOT NULL,
  `requested_at` DATETIME NOT NULL,

  `approved_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `approved_at` DATETIME NULL DEFAULT NULL,

  `cancelled_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `cancelled_at` DATETIME NULL DEFAULT NULL,
  `cancellation_reason` VARCHAR(255) NULL DEFAULT NULL,

  `operation_key` VARCHAR(64) NOT NULL,
  `payload_hash` CHAR(64) NOT NULL,

  `notes_internal` TEXT NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_replenishment_request`),
  UNIQUE KEY `uq_ts_replenishment_request_code` (`code`),
  /* One key, one request. A double-clicked button asks once. */
  UNIQUE KEY `uq_ts_replenishment_request_operation` (`operation_key`),
  KEY `idx_ts_replenishment_request_point` (`id_ts_sales_point`),
  KEY `idx_ts_replenishment_request_status` (`request_status`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * One product on a request, and the commercial terms as they stood.
 *
 * The quoted columns are FROZEN AT APPROVAL. When the cooperative later
 * raises its price, the approved request keeps saying what was agreed —
 * because "what did we agree" and "what does the offer say today" are
 * different questions, and only the first one settles a dispute (ADR-147).
 *
 * They are snapshots, NOT an amount owed. Nothing here is a settlement.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_replenishment_request_item` (
  `id_ts_replenishment_request_item` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_replenishment_request` INT UNSIGNED NOT NULL,
  `id_ts_replenishment_need` INT UNSIGNED NULL DEFAULT NULL,

  `id_product` INT UNSIGNED NOT NULL,
  `id_product_attribute` INT UNSIGNED NOT NULL DEFAULT 0,

  `requested_quantity` INT UNSIGNED NOT NULL,
  `approved_quantity` INT UNSIGNED NULL DEFAULT NULL,

  /* Optional in draft, REQUIRED before approval: an approved request with no
     offer names no cooperative, and nobody can convert it. */
  `id_ts_cooperative_product_offer` INT UNSIGNED NULL DEFAULT NULL,

  `quoted_purchase_price` DECIMAL(20,6) NULL DEFAULT NULL,
  `quoted_currency_iso` CHAR(3) NULL DEFAULT NULL,
  `quoted_supply_mode` VARCHAR(16) NULL DEFAULT NULL,
  `quoted_preparation_days_min` INT UNSIGNED NULL DEFAULT NULL,
  `quoted_preparation_days_max` INT UNSIGNED NULL DEFAULT NULL,

  `item_status` VARCHAR(24) NOT NULL DEFAULT 'draft',
  `selection_reason` VARCHAR(48) NULL DEFAULT NULL,

  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_replenishment_request_item`),
  /* One line per product and combination per request. Two lines for the same
     jar would be ordered twice. */
  UNIQUE KEY `uq_ts_replenishment_item_scope` (`id_ts_replenishment_request`, `id_product`, `id_product_attribute`),
  KEY `idx_ts_replenishment_item_request` (`id_ts_replenishment_request`),
  KEY `idx_ts_replenishment_item_offer` (`id_ts_cooperative_product_offer`),
  KEY `idx_ts_replenishment_item_need` (`id_ts_replenishment_need`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * Which shipment a request line became.
 *
 * A relation table rather than a column on either side, because the link is
 * evidence in its own right: it is what stops a request being converted
 * twice, and it survives after both sides have moved on.
 *
 * Append-only. Nothing updates or deletes a link.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_replenishment_shipment_link` (
  `id_ts_replenishment_shipment_link` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_replenishment_request` INT UNSIGNED NOT NULL,
  `id_ts_replenishment_request_item` INT UNSIGNED NOT NULL,
  `id_ts_stock_shipment` INT UNSIGNED NOT NULL,
  `id_ts_stock_shipment_item` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_replenishment_shipment_link`),
  /* ONE LINK PER REQUEST ITEM. This is what makes conversion idempotent at
     the database level rather than only in the service. */
  UNIQUE KEY `uq_ts_replenishment_link_item` (`id_ts_replenishment_request_item`),
  KEY `idx_ts_replenishment_link_request` (`id_ts_replenishment_request`),
  KEY `idx_ts_replenishment_link_shipment` (`id_ts_stock_shipment`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * "The rest of this shipment is not coming."
 *
 * P6 has no way to close the remainder of a partially received shipment, so
 * the outstanding quantity counts as expected supply forever. This table is
 * the smallest thing that fixes it: an APPEND-ONLY record that a person
 * decided the remainder will not arrive.
 *
 * A separate table rather than columns on the shipment, deliberately. P6's
 * lifecycle is accepted and in use; adding mutable state to it would mean
 * changing a phase that is already reviewed. An append-only side table
 * changes nothing that exists (ADR-146).
 *
 * IT CREATES NO STOCK, alters no committed receiving, and deletes no item.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_shipment_remainder_closure` (
  `id_ts_shipment_remainder_closure` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_stock_shipment` INT UNSIGNED NOT NULL,
  `id_ts_stock_shipment_item` INT UNSIGNED NOT NULL,
  `closed_quantity` INT UNSIGNED NOT NULL,
  `closure_reason` VARCHAR(48) NOT NULL,
  `closure_note` VARCHAR(255) NULL DEFAULT NULL,
  `closed_by_employee` INT UNSIGNED NOT NULL,
  `closed_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_shipment_remainder_closure`),
  /* One closure per item. Closing twice would subtract the remainder twice
     and could drive the outstanding quantity negative. */
  UNIQUE KEY `uq_ts_shipment_closure_item` (`id_ts_stock_shipment_item`),
  KEY `idx_ts_shipment_closure_shipment` (`id_ts_stock_shipment`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ═══════════════════════════════════════════════════════════════════════════
   P12 — COOPERATIVE SETTLEMENTS AND FINANCIAL RECONCILIATION (schema 12)

   ┌────────────────────────────────────────────────────────────────────────┐
   │  MONEY IS OWED BECAUSE GOODS LEFT, AND FOR NO OTHER REASON.             │
   │                                                                         │
   │  Not because an order was placed, not because stock was reserved, not   │
   │  because a shipment was expected, and not because a cooperative was     │
   │  asked for something. A settlement line exists because a `sale_out`     │
   │  movement exists — a person confirmed that goods physically left        │
   │  TWIZA custody — and each such movement is settled EXACTLY ONCE         │
   │  (ADR-155).                                                             │
   └────────────────────────────────────────────────────────────────────────┘

   THE PRICE COMES FROM THE BATCH, FROZEN. Not from the offer as it stands
   today, not from the retail price, not from a replenishment quote. The batch
   recorded what those particular units cost when they entered the ledger, and
   that is the only figure that describes the units that actually left
   (ADR-156).

   NO MONEY MOVES. Nothing here talks to a bank, stores an account number, or
   executes a transfer. Recording a payment records that somebody paid; it does
   not pay (ADR-161).

   DECIMAL(20,6) EVERYWHERE, and every sum is computed in SQL or with bcmath.
   A float would make two identical statements disagree by a centime, and a
   cooperative would be right to ask which one was true (ADR-159).

   No foreign keys and no cascades, as everywhere else.
   ═══════════════════════════════════════════════════════════════════════ */

/*
 * A window of time somebody decided to settle.
 *
 * A period names no cooperative. It says "everything that left between these
 * dates"; who is owed for it falls out of the batches those movements came
 * from. Building the cooperative into the period would decide the grouping
 * before the arithmetic ran.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_settlement_period` (
  `id_ts_settlement_period` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `period_start` DATETIME NOT NULL,
  /* EXCLUSIVE. `period_start <= occurred_at < period_end` — one documented
     rule, so a movement at midnight belongs to exactly one period and never
     to both or neither (ADR-158). */
  `period_end` DATETIME NOT NULL,

  `period_status` VARCHAR(24) NOT NULL DEFAULT 'draft',
  `policy_version` VARCHAR(32) NOT NULL,

  `opened_by_employee` INT UNSIGNED NOT NULL,
  `opened_at` DATETIME NOT NULL,
  `closed_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `closed_at` DATETIME NULL DEFAULT NULL,

  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_settlement_period`),
  UNIQUE KEY `uq_ts_settlement_period_code` (`code`),
  KEY `idx_ts_settlement_period_status` (`period_status`),
  KEY `idx_ts_settlement_period_window` (`period_start`, `period_end`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * What one cooperative is owed for one period.
 *
 * `gross_amount`, `adjustment_amount` and `net_amount` are DERIVED — recomputed
 * from the lines and the adjustments, never typed. A total somebody can edit
 * is a total that will eventually disagree with the lines beneath it, and the
 * cooperative reading it has no way to tell which is right (ADR-159).
 *
 * The cooperative is a SNAPSHOT id taken from the batch. A cooperative that
 * has since been suspended or archived is still owed for goods that left
 * while it was trading — changing a status today cannot erase a debt from
 * last month (ADR-163).
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_settlement_statement` (
  `id_ts_settlement_statement` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `id_ts_settlement_period` INT UNSIGNED NOT NULL,
  `id_ts_cooperative_snapshot` INT UNSIGNED NOT NULL,

  `statement_status` VARCHAR(24) NOT NULL DEFAULT 'draft',
  /* MAD only in V1. A second currency is a conversion policy nobody has
     decided, and a settlement is the worst place to guess one. */
  `currency_iso` CHAR(3) NOT NULL DEFAULT 'MAD',
  `policy_version` VARCHAR(32) NOT NULL,

  `gross_amount` DECIMAL(20,6) NOT NULL DEFAULT 0.000000,
  `commission_amount` DECIMAL(20,6) NOT NULL DEFAULT 0.000000,
  `adjustment_amount` DECIMAL(20,6) NOT NULL DEFAULT 0.000000,
  `net_amount` DECIMAL(20,6) NOT NULL DEFAULT 0.000000,

  `eligible_quantity` INT UNSIGNED NOT NULL DEFAULT 0,
  `line_count` INT UNSIGNED NOT NULL DEFAULT 0,

  `calculated_at` DATETIME NOT NULL,
  `reviewed_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `reviewed_at` DATETIME NULL DEFAULT NULL,
  `approved_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `approved_at` DATETIME NULL DEFAULT NULL,

  `payment_status` VARCHAR(32) NOT NULL DEFAULT 'unpaid',
  `paid_at` DATETIME NULL DEFAULT NULL,
  `payment_reference` VARCHAR(128) NULL DEFAULT NULL,

  /* NULL until approval, and frozen at it. A statement nobody has agreed
     has no fingerprint, and writing a placeholder would put a value there
     that a reader could mistake for a real one. Once approved it is set, and
     if the content changes afterwards the hash stops matching — a diagnostic
     says so rather than the change passing silently (ADR-160). */
  `payload_hash` CHAR(64) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_settlement_statement`),
  UNIQUE KEY `uq_ts_settlement_statement_code` (`code`),
  /* ONE STATEMENT PER COOPERATIVE, PERIOD AND CURRENCY. Two would each hold
     part of what is owed, and whichever was paid first would look complete. */
  UNIQUE KEY `uq_ts_settlement_statement_scope`
      (`id_ts_settlement_period`, `id_ts_cooperative_snapshot`, `currency_iso`),
  KEY `idx_ts_settlement_statement_cooperative` (`id_ts_cooperative_snapshot`),
  KEY `idx_ts_settlement_statement_status` (`statement_status`),
  KEY `idx_ts_settlement_statement_payment` (`payment_status`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * One `sale_out` movement, priced.
 *
 * The movement is the evidence; everything else on the row is a snapshot
 * copied beside it so the line can be read years later without joining to
 * anything that may have changed.
 *
 * `quantity` is POSITIVE here while the movement stays negative in the ledger.
 * They describe the same event from two directions: the ledger lost three
 * jars, the cooperative is owed for three jars. Storing a negative quantity on
 * an invoice line would be arithmetic nobody could read aloud.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_settlement_line` (
  `id_ts_settlement_line` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_settlement_statement` INT UNSIGNED NOT NULL,

  `id_ts_stock_movement` INT UNSIGNED NOT NULL,
  `id_ts_stock_batch` INT UNSIGNED NOT NULL,
  `id_ts_fulfillment_allocation` INT UNSIGNED NULL DEFAULT NULL,
  `id_ts_order_fulfillment` INT UNSIGNED NULL DEFAULT NULL,
  /* Informational. A settlement is owed for goods that left, and it stays
     owed whatever later happens to the order they left for. */
  `id_order` INT UNSIGNED NULL DEFAULT NULL,
  `id_order_detail` INT UNSIGNED NULL DEFAULT NULL,

  `id_ts_cooperative_snapshot` INT UNSIGNED NOT NULL,
  `id_product_snapshot` INT UNSIGNED NOT NULL,
  `id_product_attribute_snapshot` INT UNSIGNED NOT NULL DEFAULT 0,

  `quantity` INT UNSIGNED NOT NULL,
  `unit_purchase_price` DECIMAL(20,6) NOT NULL,
  `currency_iso` CHAR(3) NOT NULL DEFAULT 'MAD',
  `line_amount` DECIMAL(20,6) NOT NULL,

  `supply_mode_snapshot` VARCHAR(16) NOT NULL,
  `eligibility_reason` VARCHAR(48) NOT NULL,
  `policy_version` VARCHAR(32) NOT NULL,

  `occurred_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_settlement_line`),
  /* THE MOST IMPORTANT INDEX IN THIS PHASE. One `sale_out` movement is
     settled exactly once, enforced by the database and not only by the
     service. Settling one twice pays a cooperative twice for one jar, and
     nothing downstream would ever notice (ADR-157). */
  UNIQUE KEY `uq_ts_settlement_line_movement` (`id_ts_stock_movement`),
  KEY `idx_ts_settlement_line_statement` (`id_ts_settlement_statement`),
  KEY `idx_ts_settlement_line_batch` (`id_ts_stock_batch`),
  KEY `idx_ts_settlement_line_cooperative` (`id_ts_cooperative_snapshot`),
  KEY `idx_ts_settlement_line_occurred` (`occurred_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * A deliberate correction, with a name on it.
 *
 * The ONLY way a statement total departs from the sum of its lines. A line is
 * never edited: a line says what a movement was worth, and that does not
 * change because somebody disagreed about it. A disagreement is a separate
 * fact, recorded separately, with a reason and an employee (ADR-159).
 *
 * Append-only. `amount` is always POSITIVE and the type carries the sign, so
 * a negative credit cannot quietly become a debit.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_settlement_adjustment` (
  `id_ts_settlement_adjustment` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_settlement_statement` INT UNSIGNED NOT NULL,

  `adjustment_type` VARCHAR(32) NOT NULL,
  `amount` DECIMAL(20,6) NOT NULL,
  `currency_iso` CHAR(3) NOT NULL DEFAULT 'MAD',
  `reason_code` VARCHAR(48) NOT NULL,
  `reason_note` VARCHAR(255) NULL DEFAULT NULL,

  `reference_type` VARCHAR(24) NULL DEFAULT NULL,
  `reference_id` INT UNSIGNED NULL DEFAULT NULL,

  `created_by_employee` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_settlement_adjustment`),
  KEY `idx_ts_settlement_adjustment_statement` (`id_ts_settlement_statement`),
  KEY `idx_ts_settlement_adjustment_type` (`adjustment_type`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * A record that somebody paid. NOT a payment.
 *
 * Nothing in TWIZA moves money. This table says an employee observed a
 * transfer happening elsewhere and wrote down its reference. There is no
 * account number here, no IBAN, no credential — storing those would make this
 * module a payment system, and it is not one (ADR-161).
 *
 * Append-only, and the payment STATUS is derived from the sum of these rows
 * against the net amount. A status somebody could set directly would let a
 * statement be marked paid with nothing recorded against it.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_settlement_payment` (
  `id_ts_settlement_payment` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_settlement_statement` INT UNSIGNED NOT NULL,

  `amount` DECIMAL(20,6) NOT NULL,
  `currency_iso` CHAR(3) NOT NULL DEFAULT 'MAD',
  `payment_method` VARCHAR(32) NOT NULL,
  `payment_reference` VARCHAR(128) NULL DEFAULT NULL,
  `paid_at` DATETIME NOT NULL,

  `recorded_by_employee` INT UNSIGNED NOT NULL,
  `notes_internal` TEXT NULL DEFAULT NULL,

  /* Derived from the statement, the amount and the reference, so a
     double-clicked button records one payment. */
  `operation_key` VARCHAR(64) NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_settlement_payment`),
  UNIQUE KEY `uq_ts_settlement_payment_operation` (`operation_key`),
  KEY `idx_ts_settlement_payment_statement` (`id_ts_settlement_statement`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ═══════════════════════════════════════════════════════════════════════════
 * SCHEMA 13 — THE REVERSE PATH (P13)
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A REVERSAL NEVER ERASES THE ORIGINAL EVENT.                            │
 * │                                                                         │
 * │  The order context stays. The reservation stays. The fulfillment stays. │
 * │  The `sale_out` stays. The settlement line stays. The approved          │
 * │  statement stays. Every table below EXPLAINS a reversal; not one of     │
 * │  them lets anything undo what already happened (ADR-172).               │
 * └────────────────────────────────────────────────────────────────────────┘
 * ═══════════════════════════════════════════════════════════════════════════
 */

/*
 * A request to undo part of an order, and the record of what was decided.
 *
 * `id_order` is an ID and nothing else. No name, no email, no address — the
 * customer's details live in PrestaShop and are not copied here (ADR-181).
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_cancellation_case` (
  `id_ts_cancellation_case` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,

  `id_order` INT UNSIGNED NOT NULL,
  `id_ts_order_context` INT UNSIGNED NULL DEFAULT NULL,
  `id_ts_stock_reservation` INT UNSIGNED NULL DEFAULT NULL,
  `id_ts_order_fulfillment` INT UNSIGNED NULL DEFAULT NULL,

  `cancellation_type` VARCHAR(40) NOT NULL,
  `case_status` VARCHAR(24) NOT NULL DEFAULT 'draft',
  `reason_code` VARCHAR(48) NOT NULL,
  `reason_note` VARCHAR(255) NULL DEFAULT NULL,

  /* Who asked. `customer` here means an employee recorded that a customer
     asked — there is no customer-facing portal in V1. */
  `requested_by_actor_type` VARCHAR(16) NOT NULL DEFAULT 'employee',
  `requested_by_actor_id` INT UNSIGNED NULL DEFAULT NULL,
  `requested_at` DATETIME NOT NULL,

  `approved_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `approved_at` DATETIME NULL DEFAULT NULL,

  `resolved_at` DATETIME NULL DEFAULT NULL,
  `resolution_type` VARCHAR(40) NULL DEFAULT NULL,
  `failure_code` VARCHAR(48) NULL DEFAULT NULL,

  /* Derived from the order, the type and the scope — never from the clock, so
     a double-clicked button opens one case. */
  `operation_key` VARCHAR(64) NOT NULL,
  /* NULL until approval. An unapproved case has no agreed shape. */
  `payload_hash` CHAR(64) NULL DEFAULT NULL,

  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_cancellation_case`),
  UNIQUE KEY `uq_ts_cancellation_case_code` (`code`),
  UNIQUE KEY `uq_ts_cancellation_case_operation` (`operation_key`),
  KEY `idx_ts_cancellation_case_order` (`id_order`),
  KEY `idx_ts_cancellation_case_context` (`id_ts_order_context`),
  KEY `idx_ts_cancellation_case_fulfillment` (`id_ts_order_fulfillment`),
  KEY `idx_ts_cancellation_case_reservation` (`id_ts_stock_reservation`),
  KEY `idx_ts_cancellation_case_status` (`case_status`),
  KEY `idx_ts_cancellation_case_type` (`cancellation_type`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * Permission for a specific quantity to come back.
 *
 * It creates NO stock and NO financial credit. It is permission, and expiry
 * takes the permission away without touching the ledger (ADR-174).
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_return_authorization` (
  `id_ts_return_authorization` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,

  `id_ts_cancellation_case` INT UNSIGNED NOT NULL,
  `id_order` INT UNSIGNED NOT NULL,
  `id_ts_order_fulfillment` INT UNSIGNED NOT NULL,
  `id_ts_fulfillment_item` INT UNSIGNED NOT NULL,

  `authorization_status` VARCHAR(24) NOT NULL DEFAULT 'draft',
  `authorized_quantity` INT UNSIGNED NOT NULL,
  `expires_at` DATETIME NULL DEFAULT NULL,

  `authorized_by_employee` INT UNSIGNED NOT NULL,
  `authorized_at` DATETIME NOT NULL,

  `operation_key` VARCHAR(64) NOT NULL,
  `payload_hash` CHAR(64) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_return_authorization`),
  UNIQUE KEY `uq_ts_return_authorization_code` (`code`),
  UNIQUE KEY `uq_ts_return_authorization_operation` (`operation_key`),
  KEY `idx_ts_return_authorization_case` (`id_ts_cancellation_case`),
  KEY `idx_ts_return_authorization_fulfillment` (`id_ts_order_fulfillment`),
  KEY `idx_ts_return_authorization_item` (`id_ts_fulfillment_item`),
  KEY `idx_ts_return_authorization_status` (`authorization_status`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* Goods physically arriving back at a sales point. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_customer_return` (
  `id_ts_customer_return` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,

  `id_ts_return_authorization` INT UNSIGNED NOT NULL,
  `id_ts_sales_point` INT UNSIGNED NOT NULL,

  `return_status` VARCHAR(24) NOT NULL DEFAULT 'expected',
  `received_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `received_at` DATETIME NULL DEFAULT NULL,
  `completed_at` DATETIME NULL DEFAULT NULL,

  `operation_key` VARCHAR(64) NOT NULL,
  `payload_hash` CHAR(64) NULL DEFAULT NULL,
  `notes_internal` TEXT NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_customer_return`),
  UNIQUE KEY `uq_ts_customer_return_code` (`code`),
  UNIQUE KEY `uq_ts_customer_return_operation` (`operation_key`),
  KEY `idx_ts_customer_return_authorization` (`id_ts_return_authorization`),
  KEY `idx_ts_customer_return_point` (`id_ts_sales_point`),
  KEY `idx_ts_customer_return_status` (`return_status`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * One returned line, against the exact allocation the goods left on.
 *
 * INVARIANT: accepted + quarantined + damaged + rejected = returned.
 * Enforced in the domain, checked by diagnostics, and never assumed.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_customer_return_item` (
  `id_ts_customer_return_item` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_customer_return` INT UNSIGNED NOT NULL,
  `id_ts_fulfillment_item` INT UNSIGNED NOT NULL,
  `id_ts_fulfillment_allocation` INT UNSIGNED NOT NULL,

  `returned_quantity` INT UNSIGNED NOT NULL,
  `accepted_quantity` INT UNSIGNED NOT NULL DEFAULT 0,
  `quarantined_quantity` INT UNSIGNED NOT NULL DEFAULT 0,
  `damaged_quantity` INT UNSIGNED NOT NULL DEFAULT 0,
  `rejected_quantity` INT UNSIGNED NOT NULL DEFAULT 0,

  `id_ts_storage_location_accepted` INT UNSIGNED NULL DEFAULT NULL,
  `id_ts_storage_location_quarantine` INT UNSIGNED NULL DEFAULT NULL,
  `id_ts_storage_location_damaged` INT UNSIGNED NULL DEFAULT NULL,

  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_customer_return_item`),
  /* One line per allocation per return: a second would be committed twice. */
  UNIQUE KEY `uq_ts_customer_return_item_scope`
    (`id_ts_customer_return`, `id_ts_fulfillment_allocation`),
  KEY `idx_ts_customer_return_item_return` (`id_ts_customer_return`),
  KEY `idx_ts_customer_return_item_fitem` (`id_ts_fulfillment_item`),
  KEY `idx_ts_customer_return_item_allocation` (`id_ts_fulfillment_allocation`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * The judgement that decides where returned goods go.
 *
 * Returned stock is NEVER sellable merely because it arrived (ADR-175).
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_return_inspection` (
  `id_ts_return_inspection` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_customer_return` INT UNSIGNED NOT NULL,
  `id_ts_customer_return_item` INT UNSIGNED NOT NULL,

  `inspection_status` VARCHAR(24) NOT NULL DEFAULT 'pending',
  `decision` VARCHAR(24) NULL DEFAULT NULL,

  `inspected_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `inspected_at` DATETIME NULL DEFAULT NULL,
  `notes_internal` TEXT NULL DEFAULT NULL,

  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_return_inspection`),
  /* One inspection per returned line. */
  UNIQUE KEY `uq_ts_return_inspection_item` (`id_ts_customer_return_item`),
  KEY `idx_ts_return_inspection_return` (`id_ts_customer_return`),
  KEY `idx_ts_return_inspection_status` (`inspection_status`),
  KEY `idx_ts_return_inspection_decision` (`decision`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_return_inspection_finding` (
  `id_ts_return_inspection_finding` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_return_inspection` INT UNSIGNED NOT NULL,

  `finding_code` VARCHAR(32) NOT NULL,
  `affected_quantity` INT UNSIGNED NOT NULL DEFAULT 0,
  `note` VARCHAR(255) NULL DEFAULT NULL,

  `recorded_by_employee` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_return_inspection_finding`),
  UNIQUE KEY `uq_ts_return_finding_scope` (`id_ts_return_inspection`, `finding_code`),
  KEY `idx_ts_return_finding_inspection` (`id_ts_return_inspection`),
  KEY `idx_ts_return_finding_code` (`finding_code`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * A credit against what a cooperative was owed.
 *
 * APPEND-ONLY. It does not touch the settlement line it credits, and it does
 * not touch the statement that line sits on — least of all a paid one. It is a
 * new obligation in the opposite direction (ADR-178, ADR-179).
 *
 * `unit_purchase_price` is copied from the ORIGINAL LINE, not looked up. The
 * price that was owed is the price that is credited.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_settlement_reversal` (
  `id_ts_settlement_reversal` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,

  `id_ts_settlement_line` INT UNSIGNED NOT NULL,
  `id_ts_stock_movement_return` INT UNSIGNED NULL DEFAULT NULL,
  `id_ts_customer_return` INT UNSIGNED NULL DEFAULT NULL,
  `id_ts_cancellation_case` INT UNSIGNED NOT NULL,

  `reversal_type` VARCHAR(40) NOT NULL,
  `quantity` INT UNSIGNED NOT NULL,
  `unit_purchase_price` DECIMAL(20,6) NOT NULL,
  `currency_iso` CHAR(3) NOT NULL DEFAULT 'MAD',
  `amount` DECIMAL(20,6) NOT NULL,

  `reversal_status` VARCHAR(24) NOT NULL DEFAULT 'draft',
  `policy_version` VARCHAR(32) NOT NULL,
  `reason_code` VARCHAR(48) NOT NULL,
  `reason_note` VARCHAR(255) NULL DEFAULT NULL,

  `approved_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `approved_at` DATETIME NULL DEFAULT NULL,

  /* Where the credit is settled. NULL until an operator directs it. */
  `id_ts_settlement_statement_credit` INT UNSIGNED NULL DEFAULT NULL,

  `operation_key` VARCHAR(64) NOT NULL,
  `payload_hash` CHAR(64) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_settlement_reversal`),
  UNIQUE KEY `uq_ts_settlement_reversal_code` (`code`),
  UNIQUE KEY `uq_ts_settlement_reversal_operation` (`operation_key`),
  /* ONE credit per return movement, in the whole system. The same physical
     return cannot be paid for twice (ADR-180). */
  UNIQUE KEY `uq_ts_settlement_reversal_movement` (`id_ts_stock_movement_return`),
  KEY `idx_ts_settlement_reversal_line` (`id_ts_settlement_line`),
  KEY `idx_ts_settlement_reversal_case` (`id_ts_cancellation_case`),
  KEY `idx_ts_settlement_reversal_return` (`id_ts_customer_return`),
  KEY `idx_ts_settlement_reversal_status` (`reversal_status`),
  KEY `idx_ts_settlement_reversal_credit` (`id_ts_settlement_statement_credit`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ═══════════════════════════════════════════════════════════════════════════
 * SCHEMA 14 — STOCK COEXISTENCE (P14)
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE TABLE, AND IT RECORDS A MEASUREMENT.                               │
 * │                                                                         │
 * │  TWIZA still writes nothing to `stock_available`. What it writes here   │
 * │  is what the two systems said, on a given day, so a divergence can be   │
 * │  TRACKED rather than only glanced at — a gap that is the same size next │
 * │  month is a different problem from one that doubles (ADR-188).          │
 * └────────────────────────────────────────────────────────────────────────┘
 * ═══════════════════════════════════════════════════════════════════════════
 */

CREATE TABLE IF NOT EXISTS `PREFIX_ts_stock_parity_snapshot` (
  `id_ts_stock_parity_snapshot` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,

  /* The row this measurement is about. `id_product_attribute` 0 means "the
     product itself" — the same sentinel P4, P5, P7A, P8 and P13 use. */
  `id_product` INT UNSIGNED NOT NULL,
  `id_product_attribute` INT UNSIGNED NOT NULL DEFAULT 0,
  `id_shop` INT UNSIGNED NOT NULL DEFAULT 1,

  /* What each side said. Both are recorded even when they agree, because a
     snapshot that only kept disagreements could not show a gap closing. */
  `twiza_physical` INT NOT NULL DEFAULT 0,
  `twiza_sellable` INT NOT NULL DEFAULT 0,
  `twiza_excluded` INT NOT NULL DEFAULT 0,
  `prestashop_quantity` INT NOT NULL DEFAULT 0,

  /* Derived, and stored so a historical row keeps the meaning it had when it
     was taken rather than the meaning today's code would give it. */
  `classification` VARCHAR(48) NOT NULL,
  `divergence_magnitude` INT UNSIGNED NOT NULL DEFAULT 0,
  `risk` VARCHAR(16) NOT NULL DEFAULT 'none',
  `tracked_by_twiza` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `depends_on_stock` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,

  `policy_version` VARCHAR(32) NOT NULL,
  `coexistence_mode` VARCHAR(32) NOT NULL DEFAULT 'observe',

  /* Derived from the run and the row, never from the clock, so a replayed
     measurement records one snapshot rather than two. */
  `operation_key` VARCHAR(64) NOT NULL,
  `measured_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `measured_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_stock_parity_snapshot`),
  UNIQUE KEY `uq_ts_stock_parity_operation` (`operation_key`),
  KEY `idx_ts_stock_parity_product` (`id_product`, `id_product_attribute`),
  KEY `idx_ts_stock_parity_classification` (`classification`),
  KEY `idx_ts_stock_parity_measured` (`measured_at`),
  KEY `idx_ts_stock_parity_code` (`code`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ═══════════════════════════════════════════════════════════════════════════
   P15 — PUBLICATION: the governed write to `stock_available`.

   P14 measured the gap and could not close it. These two tables are how it is
   closed: a PLAN an operator can read before anything moves, and a LINE per
   row recording what was there before, what was put there, and why.

   `previous_quantity` is the reason this is reversible. `operation_key` is the
   reason applying twice writes once. `observed_quantity` is the reason a plan
   that has gone stale refuses instead of overwriting somebody else's work.
   ═══════════════════════════════════════════════════════════════════════════ */

CREATE TABLE IF NOT EXISTS `PREFIX_ts_stock_publication` (
  `id_ts_stock_publication` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,

  /* Derived from the plan, never from the clock, so a replayed request
     produces one publication rather than two. */
  `operation_key` VARCHAR(64) NOT NULL,

  `status` VARCHAR(24) NOT NULL DEFAULT 'draft',
  `coexistence_mode` VARCHAR(32) NOT NULL,
  `policy_version` VARCHAR(32) NOT NULL,
  `id_shop` INT UNSIGNED NOT NULL DEFAULT 0,

  /* Counted, because "it worked" is not a measurement. Planned is what the
     plan contained; applied, skipped and failed must add up to it. */
  `planned_lines` INT UNSIGNED NOT NULL DEFAULT 0,
  `applied_lines` INT UNSIGNED NOT NULL DEFAULT 0,
  `skipped_lines` INT UNSIGNED NOT NULL DEFAULT 0,
  `failed_lines` INT UNSIGNED NOT NULL DEFAULT 0,
  `reverted_lines` INT UNSIGNED NOT NULL DEFAULT 0,

  /* Units, signed, so the size of the correction is on the record and not
     recomputed later from figures that have since moved. */
  `units_before` INT NOT NULL DEFAULT 0,
  `units_after` INT NOT NULL DEFAULT 0,
  `units_delta` INT NOT NULL DEFAULT 0,

  /* Who did each thing. Planning and approving are deliberately separate
     columns: a publication carries the name of whoever authorised the write,
     not merely of whoever asked for the report. */
  `planned_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `approved_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `applied_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `reverted_by_employee` INT UNSIGNED NULL DEFAULT NULL,

  `planned_at` DATETIME NOT NULL,
  `approved_at` DATETIME NULL DEFAULT NULL,
  `applied_at` DATETIME NULL DEFAULT NULL,
  `reverted_at` DATETIME NULL DEFAULT NULL,

  /* Independent verification: the parity run taken before the write and the
     one taken after it. A publication that claims to have closed a gap can be
     checked against a measurement it did not produce. */
  /* P16 — when the claim was taken, and by which run.

     `apply()` writes the claim before the first quantity moves. Without a time
     on it, nobody can tell a publication that is running right now from one
     whose process died twenty minutes ago, and recovery would be free to race
     a run that is merely slow. */
  `claimed_at` DATETIME NULL DEFAULT NULL,
  `claim_token` VARCHAR(64) NULL DEFAULT NULL,

  /* How many times this publication has been recovered, and by whom. The count
     is what the next attempt's operation key is derived from, so it is not a
     statistic — it is the identity of the attempt. */
  `recovery_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `last_recovered_at` DATETIME NULL DEFAULT NULL,
  `recovered_by_employee` INT UNSIGNED NULL DEFAULT NULL,

  `parity_run_before` VARCHAR(32) NULL DEFAULT NULL,
  `parity_run_after` VARCHAR(32) NULL DEFAULT NULL,

  `note` VARCHAR(255) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_stock_publication`),
  UNIQUE KEY `uq_ts_stock_publication_code` (`code`),
  UNIQUE KEY `uq_ts_stock_publication_operation` (`operation_key`),
  KEY `idx_ts_stock_publication_status` (`status`),
  KEY `idx_ts_stock_publication_planned` (`planned_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_stock_publication_line` (
  `id_ts_stock_publication_line` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_stock_publication` INT UNSIGNED NOT NULL,

  /* One key per (publication, product, combination, shop). UNIQUE, so a
     retried apply cannot produce a second line for the same row. */
  `operation_key` VARCHAR(64) NOT NULL,

  `id_product` INT UNSIGNED NOT NULL,
  `id_product_attribute` INT UNSIGNED NOT NULL DEFAULT 0,
  `id_shop` INT UNSIGNED NOT NULL DEFAULT 1,

  /* What TWIZA held when the plan was made. Stored in full, not just the
     sellable figure, so a line explains itself without a second query. */
  `twiza_physical` INT NOT NULL DEFAULT 0,
  `twiza_sellable` INT NOT NULL DEFAULT 0,
  `twiza_excluded` INT NOT NULL DEFAULT 0,

  /* `previous_quantity` is read at PLAN time and is what a revert restores.
     `observed_quantity` is read again at APPLY time: if the shop has moved in
     between, the plan is stale for that row and the row is skipped rather
     than overwritten. */
  `previous_quantity` INT NOT NULL DEFAULT 0,
  `observed_quantity` INT NULL DEFAULT NULL,
  `new_quantity` INT NOT NULL DEFAULT 0,
  `delta` INT NOT NULL DEFAULT 0,

  `classification` VARCHAR(48) NOT NULL,
  `risk` VARCHAR(16) NOT NULL DEFAULT 'none',
  `depends_on_stock` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `tracked_by_twiza` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,

  /* The decision and the reason for it, on every line including the ones that
     were applied. "Why did this row change?" and "why did that one not?" are
     the same question and get the same kind of answer. */
  `decision` VARCHAR(16) NOT NULL DEFAULT 'skip',
  `reason` VARCHAR(64) NOT NULL DEFAULT '',

  `applied` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `applied_at` DATETIME NULL DEFAULT NULL,
  `failure` VARCHAR(160) NOT NULL DEFAULT '',

  `reverted` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `reverted_at` DATETIME NULL DEFAULT NULL,
  `restored_quantity` INT NULL DEFAULT NULL,

  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_stock_publication_line`),
  UNIQUE KEY `uq_ts_stock_publication_line_operation` (`operation_key`),
  KEY `idx_ts_stock_publication_line_pub` (`id_ts_stock_publication`),
  KEY `idx_ts_stock_publication_line_product` (`id_product`, `id_product_attribute`),
  KEY `idx_ts_stock_publication_line_decision` (`decision`),
  KEY `idx_ts_stock_publication_line_applied` (`applied`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ═══════════════════════════════════════════════════════════════════════════
   P16 — RECOVERY: what was done to finish a publication that stopped.

   A publication that lost its transaction to a third-party listener and then
   died is stranded: `apply()` refuses it because the status is no longer
   `approved`, and `revert()` cannot restore the lines the crashed run wrote
   but never marked. The quantity is on the shop front with nothing recording
   it (ADR-197).

   One row per recovery attempt. `operation_key` is derived from the
   publication code and the attempt number, and is UNIQUE — so a replayed
   request records one attempt rather than two, and a second attempt is a
   deliberate second attempt rather than an accident.

   `lines_already_done` is the measurement that matters: rows the crashed run
   had already written, which recovery ADOPTED instead of writing again.
   ═══════════════════════════════════════════════════════════════════════════ */

CREATE TABLE IF NOT EXISTS `PREFIX_ts_stock_publication_recovery` (
  `id_ts_stock_publication_recovery` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_stock_publication` INT UNSIGNED NOT NULL,

  /* The code as well as the id. A recovery is read long after the fact, often
     from a log line that carries the code and nothing else. */
  `code` VARCHAR(32) NOT NULL,
  `operation_key` VARCHAR(64) NOT NULL,
  `attempt_number` INT UNSIGNED NOT NULL DEFAULT 1,

  `policy_version` VARCHAR(32) NOT NULL,
  `status_before` VARCHAR(24) NOT NULL,
  `status_after` VARCHAR(24) NOT NULL DEFAULT '',

  /* How stale the claim was when recovery took it. Recorded because the grace
     period is a judgement call, and the next person to change it should be
     able to see what the real ages looked like. */
  `claim_age_seconds` INT UNSIGNED NULL DEFAULT NULL,

  /* Outstanding when the attempt started, then what became of them. Written
     plus adopted plus skipped plus failed must equal pending. */
  `lines_pending` INT UNSIGNED NOT NULL DEFAULT 0,
  `lines_written` INT UNSIGNED NOT NULL DEFAULT 0,
  `lines_already_done` INT UNSIGNED NOT NULL DEFAULT 0,
  `lines_skipped` INT UNSIGNED NOT NULL DEFAULT 0,
  `lines_failed` INT UNSIGNED NOT NULL DEFAULT 0,
  `units_delta` INT NOT NULL DEFAULT 0,

  `outcome` VARCHAR(32) NOT NULL DEFAULT '',
  `id_employee` INT UNSIGNED NOT NULL,
  `started_at` DATETIME NOT NULL,
  `finished_at` DATETIME NULL DEFAULT NULL,
  `note` VARCHAR(255) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_stock_publication_recovery`),
  UNIQUE KEY `uq_ts_stock_publication_recovery_operation` (`operation_key`),
  KEY `idx_ts_stock_publication_recovery_pub` (`id_ts_stock_publication`),
  KEY `idx_ts_stock_publication_recovery_code` (`code`),
  KEY `idx_ts_stock_publication_recovery_started` (`started_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ═══════════════════════════════════════════════════════════════════════════
   SSP-1 — WHO MAY ACT FOR A COOPERATIVE, AND WHAT HAPPENED WHEN THEY TRIED.

   Two tables, and between them they are the whole of SSP-1. Neither holds
   business data: one is a membership, the other is evidence.

   `ts_cooperative_user` maps an existing PrestaShop customer to a cooperative.
   It stores no credential of any kind — no password, no hash, no salt, no
   token. PrestaShop remains the authentication authority and this table only
   answers what PrestaShop cannot: *which cooperative is this person allowed to
   act for* (ADR-203, D2).

   `ts_ssp_audit_event` is append-only. Nothing in the module updates or
   deletes a row in it, and the uninstall policy keeps it for the same reason
   it keeps the ledger: an access-control record whose absence cannot be
   distinguished from an access that never happened is not a record.

   Neither table carries `id_shop`. The ledger has no shop dimension (ADR-200)
   and a membership that did would be the first place a second shop could
   arrive by accident.
   ═══════════════════════════════════════════════════════════════════════════ */

CREATE TABLE IF NOT EXISTS `PREFIX_ts_cooperative_user` (
  `id_ts_cooperative_user` INT UNSIGNED NOT NULL AUTO_INCREMENT,

  /* The two sides of the relation. `id_customer` is a PrestaShop id and is
     deliberately NOT a foreign key: the module holds snapshots and ids across
     that boundary everywhere else, and a real FK would make a GDPR erasure in
     PrestaShop fail rather than cascade — which is the opposite of what
     ADR-109 wants. `access_customer_missing` reports a dangling id instead. */
  `id_customer` INT UNSIGNED NOT NULL,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,

  /* `owner` or `operator`. Validated in the domain, stored as text so a role
     added later does not need a migration to be readable. */
  `role` VARCHAR(24) NOT NULL,

  /* Two fields, not one, and they answer different questions. `active` is
     "may this resolve today"; `revoked_at` is "when did it stop, and did it
     ever". A revocation that only flipped a flag would leave no evidence of
     when access was withdrawn, which is the first thing an investigation
     asks. */
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `revoked_at` DATETIME NULL DEFAULT NULL,
  `revoked_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `revoke_reason` VARCHAR(255) NOT NULL DEFAULT '',

  /* Who let them in. Always an employee — there is no code path that grants a
     membership from a customer session, and `access_grant_without_employee`
     asserts it (ADR-210). */
  `granted_by_employee` INT UNSIGNED NOT NULL,
  `granted_at` DATETIME NOT NULL,
  `note` VARCHAR(255) NOT NULL DEFAULT '',

  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,

  /* The cardinality rule, enforced by the database rather than by remembering.
     SSP-0 left the question open and ADR-210 refused to guess; the product
     owner has now decided it — one active membership per customer, many
     customers per cooperative (ADR-211).

     A partial unique index would say this directly, and MySQL has none. This
     is the smallest pattern that does: the column is the customer id WHILE the
     row is live and NULL once it is not, and a UNIQUE index ignores NULLs. So
     a second live membership is refused by the engine, while any number of
     revoked ones coexist and the history survives.

     Verified on this installation's MariaDB 11.8 before it was written: second
     active insert refused (1062), two revoked rows accepted, reactivating a
     second row while one is live also refused. */
  `active_customer_key` INT UNSIGNED
      GENERATED ALWAYS AS (IF(`active` = 1 AND `revoked_at` IS NULL, `id_customer`, NULL)) STORED,

  PRIMARY KEY (`id_ts_cooperative_user`),

  /* One row per (customer, cooperative) — a customer never has two rows for
     the same cooperative, live or revoked. */
  UNIQUE KEY `uq_ts_cooperative_user_pair` (`id_customer`, `id_ts_cooperative`),

  /* And at most one LIVE row per customer, whichever cooperative it names. */
  UNIQUE KEY `uq_ts_cooperative_user_active` (`active_customer_key`),

  KEY `idx_ts_cooperative_user_customer` (`id_customer`, `active`),
  KEY `idx_ts_cooperative_user_coop` (`id_ts_cooperative`, `active`),
  KEY `idx_ts_cooperative_user_granted` (`granted_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_ssp_audit_event` (
  `id_ts_ssp_audit_event` INT UNSIGNED NOT NULL AUTO_INCREMENT,

  /* Derived, and UNIQUE, so a replayed request records one event rather than
     two — the same idempotency shape the publication path uses. */
  `operation_key` VARCHAR(64) NOT NULL,

  `action` VARCHAR(48) NOT NULL,

  /* The actor. A customer id and a cooperative id, and nothing else about the
     person: no name, no email, no address, no IP. PrestaShop holds all of
     that and is where an erasure is honoured (ADR-109, ADR-206). */
  `id_customer` INT UNSIGNED NOT NULL DEFAULT 0,
  `id_ts_cooperative` INT UNSIGNED NOT NULL DEFAULT 0,
  `role` VARCHAR(24) NOT NULL DEFAULT '',

  /* Set when an employee did it, 0 when a visitor triggered it. Both cases
     are real and telling them apart is most of the value of the table. */
  `id_employee` INT UNSIGNED NOT NULL DEFAULT 0,

  /* What was aimed at. `resource_type` comes from OwnedResource, so an event
     naming something unclassified is itself a finding. */
  `resource_type` VARCHAR(48) NOT NULL DEFAULT '',
  `resource_id` INT UNSIGNED NOT NULL DEFAULT 0,

  /* Granted or refused, and why. The refusal reason is the field an incident
     is actually read through. */
  `outcome` VARCHAR(16) NOT NULL,
  `reason` VARCHAR(64) NOT NULL DEFAULT '',

  /* The policy that decided, so a rule change does not silently reinterpret
     old evidence. */
  `policy_version` VARCHAR(32) NOT NULL DEFAULT '',

  `occurred_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,

  PRIMARY KEY (`id_ts_ssp_audit_event`),
  UNIQUE KEY `uq_ts_ssp_audit_event_operation` (`operation_key`),
  KEY `idx_ts_ssp_audit_event_actor` (`id_customer`, `occurred_at`),
  KEY `idx_ts_ssp_audit_event_coop` (`id_ts_cooperative`, `occurred_at`),
  KEY `idx_ts_ssp_audit_event_resource` (`resource_type`, `resource_id`),
  KEY `idx_ts_ssp_audit_event_when` (`occurred_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ── v19 — cooperative-proposed revisions to an offer's terms (SSP-3B) ───── */

/*
   A PROPOSAL, NOT AN OFFER.

   The cooperative writes here; `ts_cooperative_product_offer` is untouched
   while a revision is pending, so the approved terms keep supplying and none
   of the five SSP-3A eligibility consumers has to change (ADR-208, ADR-212,
   ADR-213). Nothing in this table is ever operational. SSP-4 promotes an
   approved revision onto the offer; SSP-3B ships no path that reaches
   `approved`, `rejected` or `conflict`.

   A FULL PROPOSED TERM SET, NOT FIELD DELTAS. Every other proposed-or-frozen
   fact in this module is stored whole — batch snapshots, settlement lines,
   publication lines, `quoted_purchase_price` — and a delta table would need a
   decoder per field while making staleness harder to detect, not easier.

   NO FOREIGN KEYS, matching the module throughout: ids are held across
   boundaries and integrity is asserted by diagnostics, so a deletion reports
   rather than cascades.
*/
CREATE TABLE IF NOT EXISTS `PREFIX_ts_cooperative_product_offer_revision` (
  `id_ts_offer_revision` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,

  `id_ts_cooperative_product_offer` INT UNSIGNED NOT NULL,

  /* Denormalised from the offer so the tenant predicate never depends on a
     join somebody remembered to write. `revision_cooperative_mismatch`
     reports the two disagreeing rather than trusting them to agree. */
  `id_ts_cooperative` INT UNSIGNED NOT NULL,

  `revision_status` VARCHAR(16) NOT NULL DEFAULT 'draft',

  /* ── The eight revisable commercial terms (D6). Same types as the offer,
        so a promotion in SSP-4 is a copy and not a conversion. ─────────── */
  `purchase_price` DECIMAL(20,6) NOT NULL DEFAULT 0.000000,
  `minimum_quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `maximum_quantity` INT UNSIGNED NULL DEFAULT NULL,
  /* P17-D2.1 — NULLABLE, and no default. Absence means the cooperative
     declared nothing; 0 means it declared same-day. NOT NULL DEFAULT 0 made
     those two states identical, so a blank form field became a promise. */
  `preparation_days_min` INT UNSIGNED NULL DEFAULT NULL,
  `preparation_days_max` INT UNSIGNED NULL DEFAULT NULL,
  `production_capacity_quantity` INT UNSIGNED NULL DEFAULT NULL,
  `production_capacity_period` VARCHAR(8) NULL DEFAULT NULL,
  `default_supply_mode` VARCHAR(16) NOT NULL DEFAULT 'consignment',

  /* P17-D6.1 — WHO is expected to carry out the fulfilment, which is not
     what supply mode asks (that is: on what TERMS TWIZA holds the goods).
     NULL means undeclared; there is deliberately no DEFAULT, so the schema
     never chooses the operating model for a seller (ADR-264). */
  `fulfilment_execution_mode` VARCHAR(32) NULL DEFAULT NULL,

  /* The base offer's terms as they stood when this revision was created.
     SSP-4 recomputes it under lock and refuses on mismatch rather than
     merging a stale proposal over newer accepted facts (ADR-216).
     NOT `updated_at`: that moves when the cooperative cascade clears
     `active`, which changes no term under review. */
  `base_fingerprint` CHAR(64) NOT NULL,

  /* Who, from the SSP side. Customer ids only — no name, no email, no
     address, no IP. PrestaShop holds those and honours erasure there
     (ADR-109, ADR-206). */
  `created_by_customer` INT UNSIGNED NOT NULL,
  `submitted_by_customer` INT UNSIGNED NULL DEFAULT NULL,
  `submitted_at` DATETIME NULL DEFAULT NULL,
  `withdrawn_at` DATETIME NULL DEFAULT NULL,

  /* Reserved for SSP-4, written by nothing in SSP-3B. Present now because a
     column added later would have to be nullable anyway, and because the
     review screen's contract is easier to review before it is built. */
  `decided_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `decided_at` DATETIME NULL DEFAULT NULL,
  `decision_reason` VARCHAR(255) NOT NULL DEFAULT '',

  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,

  /* ONE PENDING REVISION PER OFFER, ENFORCED BY THE ENGINE (D7).

     The same pattern ADR-211 proved on this installation's MariaDB 11.8 for
     membership cardinality: MySQL has no partial unique index, so the column
     holds the offer id WHILE the revision is pending and NULL once it is
     not, and a UNIQUE index ignores NULLs. Any number of terminal revisions
     coexist; a second pending one is refused with 1062.

     The state list here must equal OfferRevisionStatus::nonTerminal(). A test
     pins them against each other — if they drift, the database stops
     enforcing what the domain believes. */
  `pending_offer_key` INT UNSIGNED
      GENERATED ALWAYS AS (IF(`revision_status` IN ('draft','submitted'),
                              `id_ts_cooperative_product_offer`, NULL)) STORED,

  PRIMARY KEY (`id_ts_offer_revision`),
  UNIQUE KEY `uq_ts_offer_revision_code` (`code`),
  UNIQUE KEY `uq_ts_offer_revision_pending` (`pending_offer_key`),
  KEY `idx_ts_offer_revision_offer` (`id_ts_cooperative_product_offer`, `revision_status`),
  KEY `idx_ts_offer_revision_coop` (`id_ts_cooperative`, `revision_status`),
  KEY `idx_ts_offer_revision_created` (`created_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ── v21 — cooperative product proposals (SSP-5) ─────────────────────────── */

/*
   A PROPOSAL IS NOT A PRODUCT, AND NEVER BECOMES ONE BY ITSELF.

   A cooperative describes a product it would like TWIZA to carry and the terms
   on which it could supply it. TWIZA decides whether it wants the product; a
   TWIZA EMPLOYEE then creates or selects the canonical PrestaShop product BY
   HAND and links it here. The module does not INSERT into `ps_product`
   (D1, ADR-207) — every one of the 16 active products sits on a US-DC 6% tax
   group that a code-created product would silently inherit.

   Three approvals stay independent (ADR-205): the cooperative, the proposal,
   and the offer. `materialized` seeds a DRAFT offer and nothing more.

   NO FOREIGN KEYS, matching the module throughout: ids are held across
   boundaries and integrity is asserted by diagnostics, so a catalogue deletion
   reports rather than cascades.
*/
CREATE TABLE IF NOT EXISTS `PREFIX_ts_product_proposal` (
  `id_ts_product_proposal` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `status` VARCHAR(24) NOT NULL DEFAULT 'draft',

  /* ── What the cooperative is describing. Enough for a decision, and no
        more — canonical catalogue truth lives in PrestaShop afterwards. ── */
  `proposed_name` VARCHAR(128) NOT NULL DEFAULT '',
  `proposed_description` TEXT NULL DEFAULT NULL,
  `proposed_category_hint` VARCHAR(128) NULL DEFAULT NULL,
  `cooperative_reference` VARCHAR(64) NULL DEFAULT NULL,
  /* Schema 48 — who makes it, when the partner does not: required at
     submission from a revendeur or an agrégateur, empty otherwise. */
  `proposed_maker_name` VARCHAR(160) NULL DEFAULT NULL,

  /* ── What it is asking for. The same terms an offer carries, because an
        approved proposal seeds a draft offer from exactly these. ── */
  `requested_purchase_price` DECIMAL(20,6) NOT NULL DEFAULT 0.000000,
  `currency_iso` CHAR(3) NOT NULL DEFAULT 'MAD',
  /* P17-D2.1 — NULLABLE, and no default. Absence means the cooperative
     declared nothing; 0 means it declared same-day. NOT NULL DEFAULT 0 made
     those two states identical, so a blank form field became a promise. */
  `preparation_days_min` INT UNSIGNED NULL DEFAULT NULL,
  `preparation_days_max` INT UNSIGNED NULL DEFAULT NULL,
  `production_capacity_quantity` INT UNSIGNED NULL DEFAULT NULL,
  `production_capacity_period` VARCHAR(8) NULL DEFAULT NULL,
  `default_supply_mode` VARCHAR(16) NOT NULL DEFAULT 'consignment',

  /* ── The cooperative side. Customer ids only: no name, no email, no
        address, no IP (ADR-109, ADR-206). ── */
  `created_by_customer` INT UNSIGNED NOT NULL,
  `submitted_by_customer` INT UNSIGNED NULL DEFAULT NULL,
  `submitted_at` DATETIME NULL DEFAULT NULL,
  `withdrawn_at` DATETIME NULL DEFAULT NULL,

  /* ── TWIZA's decision. `review_reason` is what the cooperative reads. ── */
  `reviewed_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `reviewed_at` DATETIME NULL DEFAULT NULL,
  `review_reason` VARCHAR(255) NOT NULL DEFAULT '',

  /* ── Materialisation: the canonical product an EMPLOYEE linked, and the
        draft offer it seeded. Both nullable, because both are absent for
        every state before `materialized` and stay absent forever for a
        proposal that was rejected or withdrawn. ── */
  `resulting_id_product` INT UNSIGNED NULL DEFAULT NULL,
  `resulting_id_ts_cooperative_product_offer` INT UNSIGNED NULL DEFAULT NULL,
  `materialized_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `materialized_at` DATETIME NULL DEFAULT NULL,

  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,

  /* ONE OPEN PROPOSAL PER COOPERATIVE PER NAME, ENFORCED BY THE ENGINE.

     A cooperative with two live proposals for the same idea gives TWIZA two
     things to review, and one of them is stale before it is read. MySQL has no
     partial unique index, so the column carries a hash of the cooperative and
     the name WHILE the proposal is open and NULL once it is terminal — the
     pattern ADR-211 proved for membership and ADR-213 reused for revisions.
     Any number of terminal proposals coexist, and the history survives.

     The state list here must equal ProductProposalStatus::open(). A test holds
     the two against each other. */
  `open_proposal_key` CHAR(64)
      GENERATED ALWAYS AS (
          IF(`status` IN ('draft','submitted','under_review','changes_requested','approved'),
             SHA2(CONCAT(`id_ts_cooperative`, '|', LOWER(TRIM(`proposed_name`))), 256),
             NULL)
      ) STORED,

  PRIMARY KEY (`id_ts_product_proposal`),
  UNIQUE KEY `uq_ts_proposal_code` (`code`),
  UNIQUE KEY `uq_ts_proposal_open` (`open_proposal_key`),

  /* A canonical product is materialised from at most one proposal. Two
     proposals resolving to one product would make the catalogue row's
     provenance ambiguous, and NULL is ignored by a UNIQUE index so every
     unmaterialised proposal coexists. */
  UNIQUE KEY `uq_ts_proposal_resulting_product` (`resulting_id_product`),

  KEY `idx_ts_proposal_cooperative` (`id_ts_cooperative`, `status`),
  KEY `idx_ts_proposal_status` (`status`),
  KEY `idx_ts_proposal_offer` (`resulting_id_ts_cooperative_product_offer`),
  KEY `idx_ts_proposal_created` (`created_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ═══════════════════════════════════════════════════════════════════════════
   P17-B — THE REAL ALLOCATION OPPORTUNITY RECORD (schema 22)

   ┌────────────────────────────────────────────────────────────────────────┐
   │  AN OPPORTUNITY IS NOT AN ASSIGNMENT.                                  │
   │                                                                        │
   │  These tables record that a real demand existed and which cooperatives │
   │  COULD have served it. Nothing here selects anybody, and no column is  │
   │  named as though it did.                                               │
   └────────────────────────────────────────────────────────────────────────┘

   WHY A TWIZA-OWNED TABLE RATHER THAN A COLUMN ON ps_order_detail

   Adding a seller column to a PrestaShop order line would make an observation
   look like an order fact, and would put research data inside the table the
   shop's own invoicing reads. The opportunity is TWIZA's, append-only, and
   removable with the module.

   WHY THE FACTS ARE COPIED RATHER THAN JOINED

   P17-C proved fairness cannot be recomputed from mutable rows: an offer's
   price, a cooperative's status and a batch's stock all move, and a fairness
   figure that changes retroactively is not evidence. Every candidate row is a
   SNAPSHOT of what was true at the instant the customer asked.
   ═══════════════════════════════════════════════════════════════════════════ */

CREATE TABLE IF NOT EXISTS `PREFIX_ts_allocation_opportunity` (
  `id_ts_allocation_opportunity` INT UNSIGNED NOT NULL AUTO_INCREMENT,

  /* WHERE THE DEMAND CAME FROM. Source ids only — never a copy of the
     customer. Traceability runs through `id_order`, which the shop already
     owns, so this table never becomes a second customer database (§19). */
  `source_type` VARCHAR(24) NOT NULL,
  `id_order` INT UNSIGNED NULL DEFAULT NULL,
  `id_order_detail` INT UNSIGNED NULL DEFAULT NULL,
  `id_cart` INT UNSIGNED NULL DEFAULT NULL,
  `id_product` INT UNSIGNED NOT NULL,
  `id_product_attribute` INT UNSIGNED NOT NULL DEFAULT 0,
  `requested_quantity` INT UNSIGNED NOT NULL DEFAULT 1,

  /* THE ECONOMIC SIZE OF THE OPPORTUNITY, as the shop recorded it. Needed
     because P17-C proved opportunity fairness and value fairness are
     different questions. */
  `line_value_tax_excl` DECIMAL(20,6) NOT NULL DEFAULT 0.000000,
  `currency_iso` VARCHAR(3) NOT NULL DEFAULT 'MAD',

  /* GEOGRAPHY AS ACTUALLY KNOWN. The raw fields are kept coarse deliberately
     — country and postcode classify; they do not identify. The street address
     is never read (§10).

     P17-B.2 gave this block a resolver, so `customer_region_resolved` can now
     hold a value — but only alongside the provenance that produced it.
     `locality_resolution` carries the CONFIDENCE CLASS (`exact_postcode`,
     `exact_city`, `ambiguous`, `unresolved`, …) and `locality_reason` the
     sentence behind it, because §15's question — "why did this address become
     Region X?" — cannot be answered by an id on its own (ADR-239).

     Every P17-B.2 column is NULLable and NULL means "recorded before the
     resolver existed", which is a fact about the observation rather than about
     the customer. Nothing is backfilled (ADR-241). */
  `customer_id_country` INT UNSIGNED NULL DEFAULT NULL,
  `customer_id_state` INT UNSIGNED NULL DEFAULT NULL,
  `customer_postcode` VARCHAR(16) NULL DEFAULT NULL,
  `customer_region_resolved` INT UNSIGNED NULL DEFAULT NULL,
  `locality_resolution` VARCHAR(24) NOT NULL DEFAULT 'unresolved',
  `customer_province_resolved` INT UNSIGNED NULL DEFAULT NULL,
  `customer_city_resolved` INT UNSIGNED NULL DEFAULT NULL,
  `customer_country_supported` TINYINT(1) UNSIGNED NULL DEFAULT NULL,
  `locality_source` VARCHAR(24) NULL DEFAULT NULL,
  `locality_reason` VARCHAR(64) NULL DEFAULT NULL,
  `locality_ambiguous` TINYINT(1) UNSIGNED NULL DEFAULT NULL,
  `locality_resolver_version` VARCHAR(48) NULL DEFAULT NULL,

  /* WHAT WAS FOUND. */
  `candidate_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `eligible_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `serveable_count` INT UNSIGNED NOT NULL DEFAULT 0,

  /* PROVENANCE. Which rules produced this record, so a later reader can tell
     an old observation from a new one rather than assuming they are alike. */
  `observation_mode` VARCHAR(16) NOT NULL,
  `observation_policy_version` VARCHAR(48) NOT NULL,
  `eligibility_policy_version` VARCHAR(48) NOT NULL,
  `integration_version` VARCHAR(48) NOT NULL,

  /* THE STAGE MODEL. `stage` is the furthest point reached. The three outcome
     timestamps are WRITE-ONCE: every update carries `IS NULL` in its WHERE,
     so an outcome can be filled but never rewritten (§6). */
  `stage` VARCHAR(24) NOT NULL DEFAULT 'demand_seen',
  `demand_seen_at` DATETIME NOT NULL,
  `confirmed_at` DATETIME NULL DEFAULT NULL,
  `cancelled_at` DATETIME NULL DEFAULT NULL,
  `delivered_at` DATETIME NULL DEFAULT NULL,
  `outcome_order_state` INT UNSIGNED NULL DEFAULT NULL,

  /* IDEMPOTENCY. One opportunity per source line per opening stage, whatever
     a replayed hook does. Enforced by the engine, not by the caller. */
  `operation_key` VARCHAR(64) NOT NULL,

  `created_at` DATETIME NOT NULL,

  PRIMARY KEY (`id_ts_allocation_opportunity`),
  UNIQUE KEY `uq_ts_opportunity_operation` (`operation_key`),
  KEY `idx_ts_opportunity_order` (`id_order`, `id_order_detail`),
  KEY `idx_ts_opportunity_product` (`id_product`, `id_product_attribute`),
  KEY `idx_ts_opportunity_stage` (`stage`, `demand_seen_at`),
  KEY `idx_ts_opportunity_seen` (`demand_seen_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_allocation_candidate` (
  `id_ts_allocation_candidate` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_allocation_opportunity` INT UNSIGNED NOT NULL,

  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `id_ts_cooperative_product_offer` INT UNSIGNED NOT NULL,

  /* THE CANONICAL VERDICT, STORED VERBATIM. `eligibility_reason` holds
     `OfferSupplyEligibility`'s own word — `cooperative_not_verified`,
     `offer_not_approved` — never a paraphrase, so a future reader can group
     exclusions by the rule that produced them (ADR-212). */
  `is_eligible` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `eligibility_reason` VARCHAR(48) NULL DEFAULT NULL,

  /* THE SECOND QUESTION: could it serve THIS demand, NOW. */
  `outcome` VARCHAR(32) NOT NULL,
  `outcome_reason` VARCHAR(48) NULL DEFAULT NULL,

  /* SNAPSHOT FACTS. Copied, never joined — see the header's note. A NULL here
     means the fact was genuinely unavailable, which is evidence about the
     system rather than about the seller. */
  `snapshot_purchase_price` DECIMAL(20,6) NULL DEFAULT NULL,
  `snapshot_supply_mode` VARCHAR(24) NULL DEFAULT NULL,
  `snapshot_minimum_quantity` INT UNSIGNED NULL DEFAULT NULL,
  `snapshot_maximum_quantity` INT UNSIGNED NULL DEFAULT NULL,
  `snapshot_preparation_days_min` INT UNSIGNED NULL DEFAULT NULL,
  `snapshot_preparation_days_max` INT UNSIGNED NULL DEFAULT NULL,
  `snapshot_declared_capacity` INT UNSIGNED NULL DEFAULT NULL,
  `snapshot_capacity_period` VARCHAR(16) NULL DEFAULT NULL,
  `snapshot_sellable_stock` INT UNSIGNED NULL DEFAULT NULL,
  `snapshot_seller_region` INT UNSIGNED NULL DEFAULT NULL,
  `locality_fact` VARCHAR(24) NOT NULL DEFAULT 'unresolved',

  /* FAIRNESS HISTORY AS IT STOOD. Zero on the first observation, and that is
     correct: fairness history starts when observation starts, and no
     pre-P17-B allocation is fabricated (ADR-227). */
  `prior_opportunity_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `prior_serveable_count` INT UNSIGNED NOT NULL DEFAULT 0,

  /* Deterministic enumeration order, recorded so a replay is comparable.
     OBSERVATIONAL ONLY — it is not a rank and confers nothing. */
  `enumeration_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0,

  `created_at` DATETIME NOT NULL,

  PRIMARY KEY (`id_ts_allocation_candidate`),
  UNIQUE KEY `uq_ts_candidate_offer` (`id_ts_allocation_opportunity`, `id_ts_cooperative_product_offer`),
  KEY `idx_ts_candidate_cooperative` (`id_ts_cooperative`, `is_eligible`),
  KEY `idx_ts_candidate_outcome` (`outcome`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_allocation_shadow` (
  `id_ts_allocation_shadow` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_allocation_opportunity` INT UNSIGNED NOT NULL,

  /* ┌──────────────────────────────────────────────────────────────────┐
     │  EXPERIMENTAL · NON-OPERATIONAL · SHADOW ONLY.                   │
     │                                                                  │
     │  A row here is what a P17-C policy WOULD have said. It selected  │
     │  nobody, obliged nobody and changed nothing. The column is named │
     │  `would_select_id_ts_cooperative` so no query can read it as an  │
     │  assignment by accident.                                         │
     └──────────────────────────────────────────────────────────────────┘ */
  `policy_id` VARCHAR(48) NOT NULL,
  `policy_version` VARCHAR(48) NOT NULL,
  `policy_parameters` VARCHAR(255) NULL DEFAULT NULL,

  `would_select_id_ts_cooperative` INT UNSIGNED NULL DEFAULT NULL,
  `outcome` VARCHAR(32) NOT NULL,
  `explanation` VARCHAR(255) NULL DEFAULT NULL,

  `created_at` DATETIME NOT NULL,

  PRIMARY KEY (`id_ts_allocation_shadow`),
  UNIQUE KEY `uq_ts_shadow_policy` (`id_ts_allocation_opportunity`, `policy_id`),
  KEY `idx_ts_shadow_policy` (`policy_id`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ═══════════════════════════════════════════════════════════════════════════
   SSP-2B — VENDOR CAPABILITIES, SPECIALISATION AND PROFILE REVIEW (schema 23)

   ┌────────────────────────────────────────────────────────────────────────┐
   │  THREE SPARSE TABLES. NONE OF THEM ADDS A COLUMN TO `ts_cooperative`,  │
   │  AND NONE OF THEM STORES A DEFAULT.                                    │
   └────────────────────────────────────────────────────────────────────────┘

   The marketplace default for every capability lives in code, versioned, in
   `MarketplaceCapability::defaults()`. These tables hold only DEVIATIONS —
   so an empty table means "everybody is on marketplace terms", which is both
   the truth today and the desired steady state (ADR-230).
   ═══════════════════════════════════════════════════════════════════════════ */

CREATE TABLE IF NOT EXISTS `PREFIX_ts_cooperative_capability` (
  `id_ts_cooperative_capability` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,

  /* `resource:action` — the key `CooperativeAction::matrix()` already uses.
     There is no second vocabulary (ADR-229). */
  `capability` VARCHAR(64) NOT NULL,

  /* `enable` or `disable` ONLY. "default" is the ABSENCE of a row, never a
     stored value, or a cooperative on marketplace terms would be
     indistinguishable from one somebody deliberately reset. */
  `override_state` VARCHAR(16) NOT NULL,

  /* WHO, WHEN AND WHY. An override with no employee behind it is a
     permission nobody granted, and a diagnostic reports one. */
  `granted_by_employee` INT UNSIGNED NOT NULL,
  `reason` VARCHAR(255) NULL DEFAULT NULL,

  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,

  PRIMARY KEY (`id_ts_cooperative_capability`),
  /* One statement per capability per cooperative. Two rows disagreeing about
     the same question is a state the database refuses to hold. */
  UNIQUE KEY `uq_ts_capability_pair` (`id_ts_cooperative`, `capability`),
  KEY `idx_ts_capability_cooperative` (`id_ts_cooperative`),
  KEY `idx_ts_capability_key` (`capability`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_cooperative_category` (
  `id_ts_cooperative_category` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,

  /* A NATIVE PrestaShop category id. The catalogue taxonomy is not
     duplicated — TWIZA owns the catalogue, and a second tree would be a
     second answer to "what is this product" (ADR-224's habit, applied to
     categories). */
  `id_category` INT UNSIGNED NOT NULL,

  /* WHO SAID SO. A specialisation is descriptive, so the cooperative
     maintains it directly; the column records that rather than implying an
     approval that did not happen. */
  `declared_by_customer` INT UNSIGNED NULL DEFAULT NULL,
  `declared_by_employee` INT UNSIGNED NULL DEFAULT NULL,

  `created_at` DATETIME NOT NULL,

  PRIMARY KEY (`id_ts_cooperative_category`),
  UNIQUE KEY `uq_ts_coop_category` (`id_ts_cooperative`, `id_category`),
  KEY `idx_ts_coop_category_cat` (`id_category`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_cooperative_profile_change` (
  `id_ts_cooperative_profile_change` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,

  /* ONE FIELD PER ROW. A batched "profile change" would have to be approved
     or refused whole, and an employee who accepts a corrected ICE should not
     be forced to accept a region change in the same click. */
  `field` VARCHAR(48) NOT NULL,

  /* The verified value AS IT STOOD when the change was proposed. Kept so an
     approval can be shown to have replaced something specific, and so a
     rejected proposal leaves the old value provably untouched. */
  `current_value` VARCHAR(255) NULL DEFAULT NULL,
  `proposed_value` VARCHAR(255) NULL DEFAULT NULL,

  `status` VARCHAR(16) NOT NULL DEFAULT 'pending',
  `requested_by_customer` INT UNSIGNED NOT NULL,
  `requested_at` DATETIME NOT NULL,
  `reviewed_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `reviewed_at` DATETIME NULL DEFAULT NULL,
  `review_reason` VARCHAR(255) NULL DEFAULT NULL,

  /* ONE PENDING CHANGE PER FIELD PER COOPERATIVE, enforced by MariaDB with
     the ADR-211 generated-column pattern: the key carries a value while the
     row is pending and NULL once it is decided, and a UNIQUE index ignores
     NULLs — so any number of decided proposals for the same field coexist,
     which is what keeping evidence means. */
  `pending_key` CHAR(64)
      GENERATED ALWAYS AS (
          IF(`status` = 'pending',
             SHA2(CONCAT(`id_ts_cooperative`, '|', `field`), 256),
             NULL)
      ) STORED,

  `created_at` DATETIME NOT NULL,

  PRIMARY KEY (`id_ts_cooperative_profile_change`),
  UNIQUE KEY `uq_ts_profile_change_pending` (`pending_key`),
  KEY `idx_ts_profile_change_coop` (`id_ts_cooperative`, `status`),
  KEY `idx_ts_profile_change_status` (`status`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ── v24 — geography reference: alias and postcode (P17-B.2) ──────────────
   Two tables, and neither replaces the region/province/city model that has
   existed since schema 2. That model is adequate (§3); what was missing was
   any way to get from what a customer TYPED to an entry inside it.

   Both are EMPTY on install, and stay empty until an owner-accepted dataset
   is imported. An empty reference means the resolver answers `unresolved`,
   which is the truth about this installation rather than a fault (ADR-238). */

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
     application checks it so the reason is readable; the index makes it true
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

/* ─────────────────────────────────────────────────────────────────────────
   P17-B.1 — the order outcome log.

   APPEND-ONLY. Nothing in the application updates or deletes a row here.
   A correction is a NEW row that contradicts an old one, and both survive:
   the point of the log is to make an earlier reading of an order legible
   after the reading has changed.

   It records FACTS AND ATTRIBUTION SEPARATELY, because an order status says
   what happened and never says who caused it. Seven of this store's states
   are cancellations and only two of them name a party.
   ───────────────────────────────────────────────────────────────────────── */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_order_outcome` (
  `id_ts_order_outcome` INT UNSIGNED NOT NULL AUTO_INCREMENT,

  /* WHAT THE FACT IS ABOUT. `scope` is 'order' for everything this phase
     produces; 'line' and 'fulfilment' exist so that finer granularity later
     is an added row rather than a migration of every row already written. */
  `scope` VARCHAR(16) NOT NULL DEFAULT 'order',
  `id_order` INT UNSIGNED NOT NULL,
  `id_order_detail` INT UNSIGNED NULL DEFAULT NULL,

  /* WHERE IT CAME FROM. The state and the history event are kept so that a
     recorded fact can be traced back to the exact moment that produced it —
     16 orders visit the same state twice, and without the event id the second
     visit would be indistinguishable from the first. */
  `id_order_state` INT UNSIGNED NULL DEFAULT NULL,
  `id_order_history` INT UNSIGNED NULL DEFAULT NULL,

  `outcome` VARCHAR(48) NOT NULL,
  `attribution` VARCHAR(32) NOT NULL,

  /* DOUBT, CARRIED. Without this column a certain reading and a disputed one
     are the same row, and everything downstream counts them alike. */
  `confidence` VARCHAR(24) NOT NULL,
  `provenance` VARCHAR(40) NOT NULL,
  `map_version` VARCHAR(48) NOT NULL,

  /* THE SELLER, IF THERE GENUINELY WAS ONE. Nullable because for every order
     in this store there is not: production holds zero fulfilment and zero
     settlement lines, the only two places an order can acquire a seller.
     `seller_involved` is stored rather than inferred from `id_seller` so that
     "a seller was involved but is not identified" remains expressible. */
  `id_seller` INT UNSIGNED NULL DEFAULT NULL,
  `seller_involved` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,

  /* WHEN THE FACT HAPPENED, which is not when it was recorded. */
  `observed_at` DATETIME NOT NULL,
  `recorded_at` DATETIME NOT NULL,
  `recorded_by_actor_type` VARCHAR(16) NOT NULL DEFAULT 'system',
  `recorded_by_actor_id` INT UNSIGNED NOT NULL DEFAULT 0,

  /* IDEMPOTENCY, ENFORCED BY THE DATABASE. Re-observation is a duplicate key,
     not an application-level check that a second process could race. */
  `fingerprint` CHAR(40) NOT NULL,

  PRIMARY KEY (`id_ts_order_outcome`),
  UNIQUE KEY `uq_ts_order_outcome_fingerprint` (`fingerprint`),
  KEY `idx_ts_order_outcome_order` (`id_order`, `scope`),
  KEY `idx_ts_order_outcome_fact` (`outcome`, `confidence`),
  KEY `idx_ts_order_outcome_seller` (`id_seller`, `seller_involved`),
  KEY `idx_ts_order_outcome_observed` (`observed_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ─────────────────────────────────────────────────────────────────────────
   P17-B.1R — structured cancellation decisions.

   APPEND-ONLY, and keyed to the ORDER-HISTORY EVENT rather than the order:
   16 of this store's orders revisit a state, so one order can hold more than
   one cancellation and they may have happened for different reasons.

   SEPARATE from ts_order_outcome on purpose. That log records what the
   governed map read from a state, automatically. This records what a PERSON
   decided about a specific event. Different provenance, different actor,
   different version, different lifetime.

   The responsible party is DERIVED from the governed policy at write time and
   never taken from the caller — a reason is not a responsibility.
   ───────────────────────────────────────────────────────────────────────── */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_order_outcome_decision` (
  `id_ts_order_outcome_decision` INT UNSIGNED NOT NULL AUTO_INCREMENT,

  /* THE EVENT. `id_order_history` is the narrowest truthful anchor; the order
     and state are denormalised for reporting and are never the identity. */
  `id_order` INT UNSIGNED NOT NULL,
  `id_order_history` INT UNSIGNED NOT NULL,
  `id_order_state` INT UNSIGNED NOT NULL,

  /* THE SIX FACTS, KEPT APART. */
  `reason_code` VARCHAR(48) NOT NULL,
  `responsible_party` VARCHAR(32) NOT NULL,
  `evidence_kind` VARCHAR(40) NOT NULL,
  `evidence_level` VARCHAR(24) NOT NULL,

  /* Complements structured evidence; never replaces it, and never decides a
     party. Required only for `other`. */
  `note` TEXT NULL DEFAULT NULL,

  /* WHICH VOCABULARY CLASSIFIED THIS, and which policy chose the party. */
  `taxonomy_version` VARCHAR(48) NOT NULL,
  `policy_version` VARCHAR(48) NOT NULL,

  /* WHO decided, derived from the authenticated context — never from a
     request parameter. */
  `actor_type` VARCHAR(16) NOT NULL,
  `actor_id` INT UNSIGNED NOT NULL DEFAULT 0,

  /* WHEN IT WAS RECORDED. Deliberately not "when it happened": the workflow
     supplies only one of those truthfully, and the event's own date_add
     already carries the other. */
  `recorded_at` DATETIME NOT NULL,

  /* Idempotency enforced by the database, not by an application check two
     concurrent submissions could both pass. */
  `fingerprint` CHAR(40) NOT NULL,

  PRIMARY KEY (`id_ts_order_outcome_decision`),
  UNIQUE KEY `uq_ts_outcome_decision_fingerprint` (`fingerprint`),
  KEY `idx_ts_outcome_decision_event` (`id_order_history`),
  KEY `idx_ts_outcome_decision_order` (`id_order`),
  KEY `idx_ts_outcome_decision_reason` (`reason_code`, `responsible_party`),
  KEY `idx_ts_outcome_decision_recorded` (`recorded_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ─────────────────────────────────────────────────────────────────────────
   P17-D0 — which cooperative was assigned which order line.

   THE GAP THIS CLOSES. The existing chain — fulfilment → item → allocation →
   batch → offer → cooperative — answers "whose stock was consumed", after the
   fact, and only when stock was involved. It cannot say who was SELECTED, when,
   by whom, from which offer, at what quantity, or in what state; and it cannot
   express made-to-order, where no batch exists.

   GRANULARITY IS THE ORDER LINE, on evidence: this store already has orders
   with more than one line, so an order→cooperative relation would be unable to
   describe them.

   APPEND-ONLY FOR SELLER IDENTITY. Moving work from cooperative A to B marks
   A superseded and inserts B pointing back at it. `id_ts_cooperative` is never
   updated in place, so "who held this line, and when" survives.
   ───────────────────────────────────────────────────────────────────────── */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_order_line_assignment` (
  `id_ts_order_line_assignment` INT UNSIGNED NOT NULL AUTO_INCREMENT,

  /* WHAT WAS ASSIGNED. The line is the unit; the order is denormalised for
     reporting and is never the identity. */
  `id_order` INT UNSIGNED NOT NULL,
  `id_order_detail` INT UNSIGNED NOT NULL,
  `id_product` INT UNSIGNED NOT NULL,
  `id_product_attribute` INT UNSIGNED NOT NULL DEFAULT 0,

  /* TO WHOM — explicit, never derived from a batch after the fact. */
  `id_ts_cooperative` INT UNSIGNED NOT NULL,

  /* THROUGH WHICH APPROVED OFFER, with its terms AS THEY WERE. An offer's
     price and supply mode may change tomorrow; what this assignment was made
     under must not change with them. */
  `id_ts_cooperative_product_offer` INT UNSIGNED NOT NULL,
  `purchase_price_snapshot` DECIMAL(20,6) NULL DEFAULT NULL,
  `currency_iso_snapshot` VARCHAR(3) NULL DEFAULT NULL,
  `supply_mode_snapshot` VARCHAR(32) NULL DEFAULT NULL,

  /* P17-D6.1 — WHO is expected to carry out the fulfilment, which is not
     what supply mode asks (that is: on what TERMS TWIZA holds the goods).
     NULL means undeclared; there is deliberately no DEFAULT, so the schema
     never chooses the operating model for a seller (ADR-264). */
  `fulfilment_execution_mode_snapshot` VARCHAR(32) NULL DEFAULT NULL,

  /* P17-D2 — WHAT THE COOPERATIVE HAD DECLARED IT COULD DO, at that instant.
     Neither of these constrains eligibility; both were shown to the operator
     who chose. Every one is NULLABLE WITH NO DEFAULT on purpose: NULL means
     nobody observed it, and a default of 0 would have turned every unobserved
     assignment into a measured capacity of none.

     The period travels with the quantity because "50" is not a capacity —
     fifty per day and fifty per month are different facts. Lead time is a
     pair because the offer model has no scalar for it. */
  `capacity_quantity_snapshot` INT UNSIGNED NULL DEFAULT NULL,
  `capacity_period_snapshot` VARCHAR(8) NULL DEFAULT NULL,
  `preparation_days_min_snapshot` INT UNSIGNED NULL DEFAULT NULL,
  `preparation_days_max_snapshot` INT UNSIGNED NULL DEFAULT NULL,

  `assigned_quantity` INT UNSIGNED NOT NULL,

  `assignment_status` VARCHAR(24) NOT NULL,

  /* THE RULE THAT PERMITTED IT, and the version of this phase's own policy. */
  `eligibility_policy_version` VARCHAR(48) NOT NULL,
  `assignment_policy_version` VARCHAR(48) NOT NULL,

  /* SUPERSESSION. The new row names the one it replaced; the old row is
     marked, never rewritten. */
  `id_supersedes` INT UNSIGNED NULL DEFAULT NULL,
  `superseded_at` DATETIME NULL DEFAULT NULL,
  `superseded_by_actor_id` INT UNSIGNED NULL DEFAULT NULL,

  /* WHO DECIDED. Derived from the authenticated context, never from a request. */
  `created_by_actor_type` VARCHAR(16) NOT NULL DEFAULT 'employee',
  `created_by_actor_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NULL DEFAULT NULL,

  /* ONE ACTIVE ASSIGNMENT PER LINE, ENFORCED BY THE DATABASE.

     MySQL has no partial unique index, so `active_line_key` carries the
     order-line id while the assignment is active and NULL once it is not.
     NULLs do not collide in a unique index, so any number of historical rows
     may exist per line and at most one live one — and two employees pressing
     Assign at the same moment cannot both win. */
  `active_line_key` INT UNSIGNED NULL DEFAULT NULL,

  `fingerprint` CHAR(40) NOT NULL,

  PRIMARY KEY (`id_ts_order_line_assignment`),
  UNIQUE KEY `uq_ts_assignment_active_line` (`active_line_key`),
  UNIQUE KEY `uq_ts_assignment_fingerprint` (`fingerprint`),
  KEY `idx_ts_assignment_line` (`id_order_detail`),
  KEY `idx_ts_assignment_order` (`id_order`),
  KEY `idx_ts_assignment_cooperative` (`id_ts_cooperative`, `assignment_status`),
  KEY `idx_ts_assignment_offer` (`id_ts_cooperative_product_offer`),
  KEY `idx_ts_assignment_supersedes` (`id_supersedes`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;


/* ═══════════════════════════════════════════════════════════════════════════
   P17-D6 — which employee may operate which sales point.

   Every other `id_ts_sales_point` column in this schema sits on an operational
   DOCUMENT. This is the only one that sits on a PERMISSION, which is why
   `ReceivingSessionService::start()` could ask nothing more than "is the
   employee id greater than zero" for three phases.
   ═══════════════════════════════════════════════════════════════════════════ */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_sales_point_user` (
  `id_ts_sales_point_user` INT UNSIGNED NOT NULL AUTO_INCREMENT,

  /* A PrestaShop employee id, deliberately NOT a foreign key — the same
     boundary rule `ts_cooperative_user` follows for `id_customer`. A real FK
     would make deleting an employee in PrestaShop fail rather than leave a
     dangling id this module can report and an operator can fix. */
  `id_employee` INT UNSIGNED NOT NULL,
  `id_ts_sales_point` INT UNSIGNED NOT NULL,

  /* Two fields, two questions: `active` is "may this resolve today",
     `revoked_at` is "when did it stop, and did it ever". */
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `revoked_at` DATETIME NULL DEFAULT NULL,
  `revoked_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `revoke_reason` VARCHAR(255) NOT NULL DEFAULT '',

  /* Who let them in. Always an employee: there is no path that grants a
     sales-point authorization from anything but an administrative act. */
  `granted_by_employee` INT UNSIGNED NOT NULL,
  `granted_at` DATETIME NOT NULL,
  `note` VARCHAR(255) NOT NULL DEFAULT '',

  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,

  /* THE CARDINALITY, ENFORCED BY THE ENGINE RATHER THAN BY REMEMBERING.

     Owner decision D-A wants many employees per point AND many points per
     employee, so this deliberately does NOT copy `ts_cooperative_user`'s
     one-live-row-per-customer key. What it copies is the shape that keeps
     history: the column carries the PAIR while the row is live and NULL once
     it is not, and a UNIQUE index ignores NULLs.

     So a second live grant for the same pair is refused by the database, while
     any number of revoked grants for that pair coexist beside it — which is
     what makes a grant/revoke/re-grant cycle auditable instead of an UPDATE
     that erases the last revocation. */
  `active_pair_key` VARCHAR(48)
      GENERATED ALWAYS AS (IF(`active` = 1 AND `revoked_at` IS NULL,
          CONCAT(`id_employee`, ':', `id_ts_sales_point`), NULL)) STORED,

  PRIMARY KEY (`id_ts_sales_point_user`),
  UNIQUE KEY `uq_ts_sales_point_user_active` (`active_pair_key`),
  KEY `idx_ts_sales_point_user_employee` (`id_employee`, `active`),
  KEY `idx_ts_sales_point_user_point` (`id_ts_sales_point`, `active`),
  KEY `idx_ts_sales_point_user_granted` (`granted_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;
/* ═══════════════════════════════════════════════════════════════════════════
   P17-E4 — THE OPERATIONAL ALLOCATION DECISION RECORD (schema 32)

   Why this table exists, when three allocation tables already do:

   `ts_allocation_opportunity` records what the demand was.
   `ts_allocation_candidate`   records who could have served it.
   `ts_allocation_shadow`      records what a policy WOULD have chosen.
   `ts_order_line_assignment`  records who now holds the line.

   None of them can answer "which approved policy made this authoritative, on
   what evidence, and was anybody actually passed over?". The assignment row
   deliberately carries no fairness fields — it is the same row whether an
   employee assigned by hand or the allocator did — so the provenance needs a
   home of its own rather than columns bolted onto a manual record.

   APPEND-ONLY, AND IT RECORDS FAILURES TOO. A revalidation that refused and a
   race that was lost are the evidence that the safety machinery ran. Keeping
   only successes would leave the allocator's most important behaviour
   invisible.

   `id_ts_order_line_assignment` is UNIQUE and NULL for every non-committed
   attempt — MariaDB ignores NULLs in a unique index — so one assignment can
   never acquire two provenance rows while any number of failed attempts sit
   beside it.
   ═══════════════════════════════════════════════════════════════════════════ */

CREATE TABLE IF NOT EXISTS `PREFIX_ts_allocation_decision` (
  `id_ts_allocation_decision` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_allocation_opportunity` INT UNSIGNED NOT NULL,
  `id_order` INT UNSIGNED NOT NULL,
  `id_order_detail` INT UNSIGNED NOT NULL,

  /* Set only on a committed outcome. NULL means nothing was made authoritative. */
  `id_ts_order_line_assignment` INT UNSIGNED NULL DEFAULT NULL,
  `selected_id_ts_cooperative` INT UNSIGNED NULL DEFAULT NULL,
  `selected_id_ts_cooperative_product_offer` INT UNSIGNED NULL DEFAULT NULL,

  /* Which approved policy produced this, and under which parameters. The
     fingerprint is part of the identity, so a parameter change cannot borrow
     the name of a decision it did not make. */
  `policy_id` VARCHAR(64) NOT NULL,
  `policy_version` VARCHAR(48) NOT NULL,
  `policy_parameters` VARCHAR(255) NULL DEFAULT NULL,
  `snapshot_fingerprint` VARCHAR(32) NOT NULL,

  `candidate_count` INT UNSIGNED NOT NULL,
  `eligible_count` INT UNSIGNED NOT NULL,

  /* Was anybody actually passed over? A sole eligible candidate is a foregone
     conclusion, not evidence about fairness, and the two must never be summed. */
  `competitive` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,

  `outcome` VARCHAR(32) NOT NULL,
  `explanation` VARCHAR(255) NULL DEFAULT NULL,

  /* Which attempt within the bounded retry produced this row. */
  `attempt` TINYINT UNSIGNED NOT NULL DEFAULT 1,

  `fulfilment_execution_mode_snapshot` VARCHAR(32) NULL DEFAULT NULL,

  `created_by_actor_type` VARCHAR(24) NOT NULL,
  `created_by_actor_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,

  PRIMARY KEY (`id_ts_allocation_decision`),
  UNIQUE KEY `uq_ts_decision_assignment` (`id_ts_order_line_assignment`),
  KEY `idx_ts_decision_opportunity` (`id_ts_allocation_opportunity`),
  KEY `idx_ts_decision_line` (`id_order_detail`),
  KEY `idx_ts_decision_outcome` (`outcome`),
  KEY `idx_ts_decision_cooperative` (`selected_id_ts_cooperative`, `outcome`),
  KEY `idx_ts_decision_policy` (`policy_id`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ── v35 — the kiosk device registry (P18) ───────────────────────────────── */

/*
 * A MACHINE STANDING IN A SHOWROOM.
 *
 * `ts_cart_context.kiosk_device_id` has existed since P8 and an integrity
 * check has refused a kiosk context without one since the same phase. Nothing
 * ever said which devices EXIST: the column held a free string, so a kiosk
 * estate could not answer « which machine sold that? » with anything better
 * than the string somebody typed. The entry that would have counted devices
 * against a sales point sat commented out in SalesPointRepository through
 * fifteen phases.
 *
 * WHY CONTEXTS KEEP REFERRING BY KEY, NOT BY ID
 *
 * `device_key` is what a context stores, exactly as it did before. A context
 * is a historical record: it must still name the machine that served it after
 * the machine is retired and its row is gone. An id would make that reference
 * break; a key makes it merely unresolvable, which a diagnostic can report.
 *
 * NO FOREIGN KEY to ts_sales_point, consistent with every other table here:
 * this module constrains nothing at the database level (ADR-041).
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_kiosk_device` (
  `id_ts_kiosk_device` INT UNSIGNED NOT NULL AUTO_INCREMENT,

  /* The showroom the machine physically stands in. */
  `id_ts_sales_point` INT UNSIGNED NOT NULL,

  /* What a context stores. Unique across the whole estate, not per point: a
     machine moved between showrooms keeps its identity, and two points must
     never both claim to own the key that appears on a historical context. */
  `device_key` VARCHAR(64) NOT NULL,

  /* For a person: « Kiosque entrée », « Borne fond de salle ». */
  `label` VARCHAR(128) NOT NULL,

  `device_status` VARCHAR(24) NOT NULL DEFAULT 'draft',
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,

  /* Written by the kiosk itself when it quotes. A showroom manager's first
     question about a dark screen is « when did it last do anything? », and
     without this the answer is a guess. NULL means « never seen ». */
  `last_seen_at` DATETIME NULL DEFAULT NULL,

  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,

  PRIMARY KEY (`id_ts_kiosk_device`),
  UNIQUE KEY `uq_ts_kiosk_device_key` (`device_key`),
  KEY `idx_ts_kiosk_device_point` (`id_ts_sales_point`),
  KEY `idx_ts_kiosk_device_status` (`device_status`, `active`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ── schema 36 — POS-CASH-1: the drawer, and what went into it ──
   The counter already asserted through `validateOrder()` that money had been
   received on every sale, and the module verified none of it. These two
   tables are that claim being owned rather than merely made.

   `open_point_key` is NULL on a closed session and carries the sales point id
   while open, under a UNIQUE index: a second open drawer at one counter is
   refused by MySQL rather than by a check somebody can forget to call. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_till_session` (
  `id_ts_till_session` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_sales_point` INT UNSIGNED NOT NULL,
  `session_status` VARCHAR(16) NOT NULL DEFAULT 'open',
  `opening_float` DECIMAL(20,6) NOT NULL DEFAULT 0.000000,
  `opened_by_employee` INT UNSIGNED NOT NULL,
  `opened_at` DATETIME NOT NULL,
  `counted_amount` DECIMAL(20,6) NULL DEFAULT NULL,
  `expected_amount` DECIMAL(20,6) NULL DEFAULT NULL,
  `difference` DECIMAL(20,6) NULL DEFAULT NULL,
  `difference_reason` VARCHAR(255) NULL DEFAULT NULL,
  `closed_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `closed_at` DATETIME NULL DEFAULT NULL,
  `open_point_key` VARCHAR(32) NULL DEFAULT NULL,
  `operation_key` VARCHAR(64) NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_till_session`),
  UNIQUE KEY `uq_ts_till_open_point` (`open_point_key`),
  UNIQUE KEY `uq_ts_till_operation` (`operation_key`),
  KEY `idx_ts_till_point` (`id_ts_sales_point`),
  KEY `idx_ts_till_status` (`session_status`),
  KEY `idx_ts_till_opened` (`opened_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* `tender_amount` and `change_amount` are NULLABLE: a sale rung before the
   screen asked for a tender has neither, and writing 0.000000 would claim a
   customer handed over nothing and got nothing back. Absent and zero stay
   distinct, as they do on a production capacity. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_till_movement` (
  `id_ts_till_movement` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_till_session` INT UNSIGNED NOT NULL,
  `movement_type` VARCHAR(16) NOT NULL,
  `amount` DECIMAL(20,6) NOT NULL,
  `tender_amount` DECIMAL(20,6) NULL DEFAULT NULL,
  `change_amount` DECIMAL(20,6) NULL DEFAULT NULL,
  `cash_amount` DECIMAL(20,6) NULL DEFAULT NULL,
  -- NULL when the sale had SEVERAL tenders: no single method describes it,
  -- and `ts_till_tender` is where the answer is. Absent is not 'cash'.
  `payment_method` VARCHAR(32) NULL DEFAULT NULL,
  `id_order` INT UNSIGNED NULL DEFAULT NULL,
  `recorded_by_employee` INT UNSIGNED NOT NULL,
  `occurred_at` DATETIME NOT NULL,
  `note` VARCHAR(255) NULL DEFAULT NULL,
  `operation_key` VARCHAR(64) NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_till_movement`),
  UNIQUE KEY `uq_ts_till_movement_operation` (`operation_key`),
  KEY `idx_ts_till_movement_session` (`id_ts_till_session`),
  KEY `idx_ts_till_movement_order` (`id_order`),
  KEY `idx_ts_till_movement_type` (`movement_type`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

-- POS-CASH-5 (schema 37): the parts one sale was paid with.
-- ONE ROW PER TENDER. « Mixed » is not a payment method — it is a count
-- of these. The movement above stays one row carrying the sale's amount,
-- these say how it was paid, and only the cash ones reach the drawer.
CREATE TABLE IF NOT EXISTS `PREFIX_ts_till_tender` (
  `id_ts_till_tender` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_till_movement` INT UNSIGNED NOT NULL,
  `payment_method` VARCHAR(32) NOT NULL,
  `amount` DECIMAL(20,6) NOT NULL,
  -- Typed by hand off the terminal's slip, and UNVERIFIABLE by this
  -- module: nothing here talks to a gateway. It is evidence for a person
  -- matching a sale against an end-of-day list, never proof money arrived.
  `reference` VARCHAR(64) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_till_tender`),
  KEY `idx_ts_till_tender_movement` (`id_ts_till_movement`),
  KEY `idx_ts_till_tender_method` (`payment_method`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

-- POS-CASH-6 (schema 38): a discount is a decision somebody took.
-- The PrestaShop cart rule makes the ORDER charge less, this says who
-- decided and why. Never read by settlement, which takes its figures
-- from the batch snapshot and not from any sale price.
CREATE TABLE IF NOT EXISTS `PREFIX_ts_pos_discount` (
  `id_ts_pos_discount` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_sales_point` INT UNSIGNED NOT NULL,
  `id_order` INT UNSIGNED NULL DEFAULT NULL,
  `id_cart_rule` INT UNSIGNED NULL DEFAULT NULL,
  `amount` DECIMAL(20,6) NOT NULL,
  `sale_before` DECIMAL(20,6) NOT NULL,
  `reason` VARCHAR(255) NOT NULL,
  `authorized_by_employee` INT UNSIGNED NOT NULL,
  `recorded_by_employee` INT UNSIGNED NOT NULL,
  `occurred_at` DATETIME NOT NULL,
  `operation_key` VARCHAR(64) NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_pos_discount`),
  UNIQUE KEY `uq_ts_pos_discount_operation` (`operation_key`),
  KEY `idx_ts_pos_discount_point` (`id_ts_sales_point`),
  KEY `idx_ts_pos_discount_order` (`id_order`),
  KEY `idx_ts_pos_discount_authorizer` (`authorized_by_employee`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ── v39 — badges ─────────────────────────────────────────────────────────

   A BADGE IS A SENTENCE TWIZA PRINTS ABOUT SOMETHING IT SELLS, AND THAT IS
   WHY IT NEEDS ITS OWN TABLES.

   PrestaShop already has two mechanisms that look like this and neither can
   carry it. `ps_tag` holds 0 rows and attaches only to products. `ps_feature`
   holds 3 definitions used on 0 products and also attaches only to products —
   no cooperative, no category, and nothing anywhere that distinguishes « this
   is handmade », which is a description, from « this is certified organic »,
   which is a claim somebody must stand behind.

   THE DISTINCTION IS THE WHOLE POINT. A descriptive badge is published the
   moment it is assigned. A CLAIM is invisible to every customer-facing path
   until an employee has recorded what they saw and approved it, and it
   disappears again the moment that approval is withdrawn. The catalogue
   decides which kind a badge is; its NAME never does.
*/

CREATE TABLE IF NOT EXISTS `PREFIX_ts_badge` (
  `id_ts_badge` INT UNSIGNED NOT NULL AUTO_INCREMENT,

  /* The stable technical identity. Referenced by code in fixtures, in tests
     and in any later filter, so it is unique and it never changes — the
     display name is what changes. */
  `code` VARCHAR(48) NOT NULL,

  /* ── What it may be put on ──
     A bit set rather than a row per type: a badge that is valid for a product
     AND a category is ONE badge, and two rows would be two badges that drift.
     Read through BadgeScope, which owns the bits. */
  `entity_scope` INT UNSIGNED NOT NULL DEFAULT 0,

  /* ── What kind of sentence it is ──
     `descriptive` publishes on assignment. `claim` does not publish at all
     until an attestation approves it. There is no third kind, and adding one
     is a decision rather than a value. */
  `semantics` VARCHAR(16) NOT NULL DEFAULT 'descriptive',

  /* ── Does this badge say WHO MADE the object? ──

     `semantics` already says whether a badge is a description or a claim.
     This says something narrower and independent: that the assertion is about
     AUTHORSHIP. « Fait main » is one; « Certifié BIO » is a claim too, and is
     not — a certificate says how something was produced, not by whom.

     It is a column rather than a list of codes in PHP because the meaning of
     a badge lives in this catalogue, beside its tone and its icon, and a rule
     keyed on a hardcoded code would silently miss the second handmade badge
     somebody creates. */
  `asserts_maker` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,

  /* ── How it looks ──
     A palette KEY, not a colour: a hex in the database is a hex nobody can
     re-theme, and a contrast nobody can audit. The theme maps the key. */
  `display_tone` VARCHAR(24) NOT NULL DEFAULT 'neutral',
  /* An icon NAME from the theme's own set, or empty. Never a path, never
     markup — a badge must never be able to inject either. */
  `display_icon` VARCHAR(32) NOT NULL DEFAULT '',

  `position` INT UNSIGNED NOT NULL DEFAULT 0,
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,

  `created_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `updated_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,

  PRIMARY KEY (`id_ts_badge`),
  UNIQUE KEY `uq_ts_badge_code` (`code`),
  KEY `idx_ts_badge_active` (`active`, `position`),
  KEY `idx_ts_badge_semantics` (`semantics`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* The words a customer reads. Arabic and French, and a missing translation is
   an ABSENT ROW rather than an empty string — so the read path can fall back
   deliberately instead of printing nothing and calling it a name. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_badge_lang` (
  `id_ts_badge` INT UNSIGNED NOT NULL,
  `id_lang` INT UNSIGNED NOT NULL,
  `name` VARCHAR(64) NOT NULL,
  `short_description` VARCHAR(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id_ts_badge`, `id_lang`),
  KEY `idx_ts_badge_lang_name` (`id_lang`, `name`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ── One badge on one thing ──

   `entity_type` is a word from BadgeEntityType and `entity_id` is an id in
   PrestaShop's table for products and categories, or in `ts_cooperative` for
   cooperatives. NOT a foreign key, deliberately: this module declares none
   anywhere (topic 19), and an assignment must survive a product being
   archived so the history of what was claimed remains readable.

   The unique key is the rule « no duplicates » made impossible rather than
   checked. Whether the TYPE is allowed at all is `entity_scope`'s job, and
   the service asks before it writes — an index cannot read a bit set. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_badge_assignment` (
  `id_ts_badge_assignment` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_badge` INT UNSIGNED NOT NULL,
  `entity_type` VARCHAR(16) NOT NULL,
  `entity_id` INT UNSIGNED NOT NULL,

  /* Why this thing carries this badge. Read by an employee reviewing the
     assignment, never by a customer. */
  `note_internal` VARCHAR(255) NOT NULL DEFAULT '',

  `assigned_by_employee` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,

  PRIMARY KEY (`id_ts_badge_assignment`),
  UNIQUE KEY `uq_ts_badge_assignment` (`id_ts_badge`, `entity_type`, `entity_id`),
  KEY `idx_ts_badge_assignment_entity` (`entity_type`, `entity_id`),
  KEY `idx_ts_badge_assignment_badge` (`id_ts_badge`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ── What somebody actually saw ──

   An attestation is the reason a CLAIM may be shown. It names the employee
   who approved it, when, and what they looked at — and `evidence_reference`
   is a POINTER (a file reference, a certificate number, a register entry),
   never a document and never anything a customer-facing path reads. SSP-2's
   rule holds: the trail is auditable without the evidence being publishable.

   Withdrawal does not delete it. `withdrawn_at` makes the claim stop being
   published while the record of it having once been approved survives, which
   is the only version of this that can be audited afterwards.

   ONE LIVE ATTESTATION PER ASSIGNMENT, by the same generated-column trick
   ADR-211 proved for membership: the column carries the assignment id while
   the attestation is live and NULL once it is withdrawn, so any number of
   withdrawn ones coexist under a unique index. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_badge_attestation` (
  `id_ts_badge_attestation` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_badge_assignment` INT UNSIGNED NOT NULL,

  `basis` VARCHAR(255) NOT NULL,
  `evidence_reference` VARCHAR(128) NOT NULL DEFAULT '',

  `approved_by_employee` INT UNSIGNED NOT NULL,
  `approved_at` DATETIME NOT NULL,
  `expires_at` DATETIME NULL DEFAULT NULL,

  `withdrawn_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `withdrawn_at` DATETIME NULL DEFAULT NULL,
  `withdrawn_reason` VARCHAR(255) NOT NULL DEFAULT '',

  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,

  `live_assignment_key` INT UNSIGNED
      GENERATED ALWAYS AS (IF(`withdrawn_at` IS NULL, `id_ts_badge_assignment`, NULL)) STORED,

  PRIMARY KEY (`id_ts_badge_attestation`),
  UNIQUE KEY `uq_ts_badge_attestation_live` (`live_assignment_key`),
  KEY `idx_ts_badge_attestation_assignment` (`id_ts_badge_assignment`),
  KEY `idx_ts_badge_attestation_expiry` (`expires_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ── The truth rules, and how hard each one bites ──

   Two rules ship here, both `block`, both about the same sentence: the shop
   must not present a middleman as the maker. They live in a table and not in
   a constant for one reason — the NEXT rule will land on data that already
   fails it, and easing it in through `warn` has to be a decision somebody
   takes in a screen rather than a release somebody ships.

   `partner_kind = ''` means « whatever the partner is, or when there is none ».
   The producer-disclosure rule is per kind; the maker-claim rule is global,
   because a product with no supplier at all has no kind to key on and is
   exactly the case that must be refused.

   A MISSING ROW IS NOT PERMISSION. `PartnerKindRuleRepository` answers `block`
   when it finds nothing, so a seed that failed refuses the first approval
   instead of quietly publishing an unbacked claim. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_partner_kind_rule` (
  `id_ts_partner_kind_rule` INT UNSIGNED NOT NULL AUTO_INCREMENT,

  /* A value from `PartnerKind::all()`, or '' for « any ». */
  `partner_kind` VARCHAR(24) NOT NULL DEFAULT '',

  /* A value from `ProducerDisclosure::rules()`. */
  `rule_code` VARCHAR(48) NOT NULL,

  /* block · warn · record — `ProducerDisclosure::enforcements()`. */
  `enforcement` VARCHAR(16) NOT NULL DEFAULT 'block',

  `policy_version` VARCHAR(32) NOT NULL DEFAULT '',
  `note_internal` VARCHAR(255) NOT NULL DEFAULT '',
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,

  PRIMARY KEY (`id_ts_partner_kind_rule`),
  UNIQUE KEY `uq_ts_partner_kind_rule` (`rule_code`, `partner_kind`),
  KEY `idx_ts_partner_kind_rule_lookup` (`rule_code`, `active`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ── CPS §16-2 — the one tag flag that has teeth ──

   Four flags are asked for. Three are answered without a column:
   `visible_front` is structurally moot (no template renders a product tag),
   `searchable` is true by construction (the word is in the index or it is not),
   and `language` is already `ps_tag.id_lang`. Only `inheritable` is a decision
   somebody takes, so only `inheritable` is stored.

   ABSENCE MEANS INHERITABLE. 487 words are managed; a row each would be 487
   rows saying « nothing decided ». This table's size is the number of decisions
   taken, which is also the answer to « what has anyone actually changed ».

   The key is the word NORMALISED the way `inherit.php` normalises it —
   `Tools::replaceAccentedChars(mb_strtolower(trim($w)))`. A decision keyed any
   other way is a decision the engine never finds. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_taxonomy_word` (
  `id_ts_taxonomy_word` INT UNSIGNED NOT NULL AUTO_INCREMENT,

  /* Normalised. The display form is whatever `ps_tag` holds. */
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

/* ── CPS R8 — « Possibilité d'exclure un tag hérité au niveau produit » ──

   The mechanism has existed in `bin/taxonomy/inherit.php` since phase 6 and
   read `$V['inherit_exclude']`, a hardcoded array that has always been empty.
   So the rule was implemented and unusable: only somebody editing a PHP file
   could exercise it, which is not « au niveau produit » by anybody's reading.

   One row is one refusal: this product does not take this word, whatever its
   category, its feature values or its name would otherwise give it. It records
   who refused and when, because an exclusion changes what a customer can find
   and « why is this not searchable » must have an answer. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_taxonomy_exclusion` (
  `id_ts_taxonomy_exclusion` INT UNSIGNED NOT NULL AUTO_INCREMENT,

  `id_product` INT UNSIGNED NOT NULL,

  /* Normalised, exactly as in `ts_taxonomy_word`. */
  `word` VARCHAR(128) NOT NULL,

  `reason` VARCHAR(255) NOT NULL DEFAULT '',
  `policy_version` VARCHAR(32) NOT NULL DEFAULT '',

  `excluded_by_employee` INT UNSIGNED NOT NULL,
  `excluded_at` DATETIME NOT NULL,

  /* ── Allowing the word again does not erase that it was refused ──

     An exclusion changed what a customer could find, so « why was this not
     searchable in March » must have an answer in April. Revocation makes the
     exclusion stop applying while the record survives — the same shape
     `ts_badge_attestation` uses for a withdrawn verification, and the reason
     guard 9 forbids a DELETE here. */
  `revoked_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `revoked_at` DATETIME NULL DEFAULT NULL,
  `revoke_reason` VARCHAR(255) NOT NULL DEFAULT '',

  `created_at` DATETIME NOT NULL,

  /* ONE LIVE EXCLUSION PER (PRODUCT, WORD), by ADR-211's generated-column
     trick: MySQL has no partial unique index, so the column carries the
     product id while the exclusion is live and NULL once it is revoked. Any
     number of revoked ones then coexist, and a word refused, allowed and
     refused again keeps all three records. */
  `live_product_key` INT UNSIGNED
      GENERATED ALWAYS AS (IF(`revoked_at` IS NULL, `id_product`, NULL)) STORED,

  PRIMARY KEY (`id_ts_taxonomy_exclusion`),
  UNIQUE KEY `uq_ts_taxonomy_exclusion` (`live_product_key`, `word`),
  KEY `idx_ts_taxonomy_exclusion_word` (`word`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ── Schema 43 — WHERE a main tag (وسم) is offered as a door ──

   A main tag is a PrestaShop category under « Familles commerciales » (CPS §5
   Super Tags): membership is `category_product`, and a category already gives
   it a URL, SEO and filters. What a category cannot say is WHERE the tag is
   shown as a door — the home page (id_context 0), a rayon, a commercial family
   or a univers — and in what order. The KIND of place is not stored: it is
   read from the context category's parent (TagContext::kindOf), so it cannot
   disagree with the tree.

   One row per (tag, place). A door is switched off (`active` = 0), never
   deleted: which door stood where is merchandising history. */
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

/* ── Schema 45 — COMMISSION, RECORDED AND NEVER PAID BY CODE (ADR-292) ──

   The owner unfroze SSP_BOUNDARIES §3 on 2026-09-27 for a commission model
   that RECORDS only: an agreement frozen at signature (terms_fingerprint, one signed
   agreement per partner × rule × scope through active_scope_key), and an
   APPEND-ONLY entitlement — no updated_at, a reversal is a new negative row,
   operation_key makes every event count once. No balance column, no
   withdrawal, no payout: a statement carries the commission as its own
   category and an employee pays by hand, exactly as purchase lines. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_commission_agreement` (
  `id_ts_commission_agreement` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `partner_role` VARCHAR(24) NOT NULL,
  `rule` VARCHAR(32) NOT NULL,
  `rate_percent` DECIMAL(9,6) NULL DEFAULT NULL,
  `fixed_amount` DECIMAL(20,6) NULL DEFAULT NULL,
  `currency_iso` CHAR(3) NOT NULL DEFAULT 'MAD',
  `scope_type` VARCHAR(24) NOT NULL DEFAULT 'global',
  `scope_id_ts_sales_point` INT UNSIGNED NULL DEFAULT NULL,
  `scope_sales_channel` VARCHAR(24) NULL DEFAULT NULL,
  `valid_from` DATETIME NOT NULL,
  `valid_to` DATETIME NULL DEFAULT NULL,
  `agreement_status` VARCHAR(16) NOT NULL DEFAULT 'draft',
  `signed_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `signed_at` DATETIME NULL DEFAULT NULL,
  `supersedes_id` INT UNSIGNED NULL DEFAULT NULL,
  `superseded_by_id` INT UNSIGNED NULL DEFAULT NULL,
  `terms_fingerprint` CHAR(64) NULL DEFAULT NULL,
  `active_scope_key` VARCHAR(64) NULL DEFAULT NULL,
  `end_reason` VARCHAR(255) NOT NULL DEFAULT '',
  `policy_version` VARCHAR(32) NOT NULL,
  `notes_internal` TEXT NULL,
  `created_by_employee` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_commission_agreement`),
  UNIQUE KEY `uq_ts_commission_agreement_code` (`code`),
  UNIQUE KEY `uq_ts_commission_agreement_active` (`active_scope_key`),
  KEY `idx_ts_commission_agreement_partner` (`id_ts_cooperative`, `agreement_status`),
  KEY `idx_ts_commission_agreement_point` (`scope_id_ts_sales_point`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_commission_accrual` (
  `id_ts_commission_accrual` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `id_ts_commission_agreement` INT UNSIGNED NOT NULL,
  `id_ts_cooperative_snapshot` INT UNSIGNED NOT NULL,
  `accrual_type` VARCHAR(16) NOT NULL,
  `trigger_event` VARCHAR(40) NOT NULL,
  `id_ts_receiving_line` INT UNSIGNED NULL DEFAULT NULL,
  `id_ts_till_movement` INT UNSIGNED NULL DEFAULT NULL,
  `id_order` INT UNSIGNED NULL DEFAULT NULL,
  `id_ts_cooperative_activated` INT UNSIGNED NULL DEFAULT NULL,
  `reverses_accrual_id` INT UNSIGNED NULL DEFAULT NULL,
  `basis_quantity` INT UNSIGNED NULL DEFAULT NULL,
  `basis_unit_amount` DECIMAL(20,6) NULL DEFAULT NULL,
  `basis_amount` DECIMAL(20,6) NOT NULL,
  `rate_percent_snapshot` DECIMAL(9,6) NULL DEFAULT NULL,
  `fixed_amount_snapshot` DECIMAL(20,6) NULL DEFAULT NULL,
  `amount` DECIMAL(20,6) NOT NULL,
  `currency_iso` CHAR(3) NOT NULL,
  `sales_channel_snapshot` VARCHAR(24) NULL DEFAULT NULL,
  `terms_fingerprint_snapshot` CHAR(64) NOT NULL,
  `policy_version` VARCHAR(32) NOT NULL,
  `id_ts_settlement_statement` INT UNSIGNED NULL DEFAULT NULL,
  `operation_key` VARCHAR(64) NOT NULL,
  `occurred_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_commission_accrual`),
  UNIQUE KEY `uq_ts_commission_accrual_code` (`code`),
  UNIQUE KEY `uq_ts_commission_accrual_operation` (`operation_key`),
  KEY `idx_ts_commission_accrual_agreement` (`id_ts_commission_agreement`),
  KEY `idx_ts_commission_accrual_partner` (`id_ts_cooperative_snapshot`, `id_ts_settlement_statement`),
  KEY `idx_ts_commission_accrual_reverses` (`reverses_accrual_id`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ─────────────────────────────────────────────────────────────────────────
   v46 — WHAT THE SEVEN ROLES SHARE: a conversation with TWIZA, a way to
   report a problem, and the news of what TWIZA did (ADR-300).

   One thread table carries both a MESSAGE and a REPORT: a report is a
   conversation that starts with a category (stockout, loss, delay…), and
   TWIZA answers it the same way. It changes nothing operational — a report
   of a stockout does not withdraw an offer; TWIZA reads it and decides.

   NOTHING HERE IS SENT ANYWHERE. No mail, no SMS, no WhatsApp: the partner
   reads in its space, TWIZA reads on its screen.
   ───────────────────────────────────────────────────────────────────────── */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_partner_thread` (
  `id_ts_partner_thread` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `thread_kind` VARCHAR(16) NOT NULL,
  `report_type` VARCHAR(32) NULL DEFAULT NULL,
  `subject` VARCHAR(160) NOT NULL,
  `status` VARCHAR(24) NOT NULL,
  /* What the thread is about, when it is about one thing the partner owns:
     an offer, or the sales point it runs. Checked against the partner at
     creation; never a tenant identifier. */
  `related_type` VARCHAR(24) NULL DEFAULT NULL,
  `related_id` INT UNSIGNED NULL DEFAULT NULL,
  `opened_by_side` VARCHAR(8) NOT NULL,
  `opened_by_customer` INT UNSIGNED NULL DEFAULT NULL,
  `opened_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `last_author_side` VARCHAR(8) NOT NULL,
  `last_message_at` DATETIME NOT NULL,
  `closed_at` DATETIME NULL DEFAULT NULL,
  `closed_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_partner_thread`),
  UNIQUE KEY `uq_ts_partner_thread_code` (`code`),
  KEY `idx_ts_partner_thread_partner` (`id_ts_cooperative`, `thread_kind`, `status`),
  KEY `idx_ts_partner_thread_queue` (`status`, `last_message_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* APPEND-ONLY: a message said is a message said. No updated_at, no delete. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_partner_thread_message` (
  `id_ts_partner_thread_message` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_partner_thread` INT UNSIGNED NOT NULL,
  `author_side` VARCHAR(8) NOT NULL,
  `id_customer` INT UNSIGNED NULL DEFAULT NULL,
  `id_employee` INT UNSIGNED NULL DEFAULT NULL,
  `body` TEXT NOT NULL,
  /* Minted once when the form rendered: a double click or a refresh posts
     the same key, and the database refuses the second copy. */
  `client_key` CHAR(40) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_partner_thread_message`),
  UNIQUE KEY `uq_ts_partner_thread_message_client` (`client_key`),
  KEY `idx_ts_partner_thread_message_thread` (`id_ts_partner_thread`, `created_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* Until when each PERSON has read the news. Its own table rather than a
   column on ts_cooperative_user: a membership is never writable from the
   partner space, and a « seen » marker is not a reason to open it. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_partner_notice_seen` (
  `id_customer` INT UNSIGNED NOT NULL,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `seen_until` DATETIME NOT NULL,
  PRIMARY KEY (`id_customer`, `id_ts_cooperative`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* ─────────────────────────────────────────────────────────────────────────
   v47 — the rest of what every role shares (ADR-301): its own profile, the
   documents TWIZA gives it, and the record of what was done in its space.
   ───────────────────────────────────────────────────────────────────────── */

/* A declaration a partner makes about itself — first, the conflict of
   interest Profils Twiza.xlsx asks every référenceur to declare. APPEND-ONLY:
   a new declaration supersedes the previous one by being newer, and the
   history of what was declared, when and by whom, survives. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_partner_declaration` (
  `id_ts_partner_declaration` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `declaration_type` VARCHAR(32) NOT NULL,
  `has_conflict` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `statement` TEXT NULL,
  `declared_by_customer` INT UNSIGNED NOT NULL,
  `declared_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_partner_declaration`),
  KEY `idx_ts_partner_declaration_partner` (`id_ts_cooperative`, `declaration_type`, `declared_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* A document TWIZA gives its partners: a charter, the referral criteria, a
   procedure, a training sheet — to everyone, to one role, or to ONE partner
   (its signed contract). The file lives under var/, which the web server
   refuses, and is only ever handed out by the partner-space controller after
   it has checked who is asking. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_partner_document` (
  `id_ts_partner_document` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `title` VARCHAR(160) NOT NULL,
  `description` VARCHAR(500) NULL DEFAULT NULL,
  `category` VARCHAR(24) NOT NULL,
  `audience` VARCHAR(16) NOT NULL,
  `audience_kind` VARCHAR(32) NULL DEFAULT NULL,
  `id_ts_cooperative` INT UNSIGNED NULL DEFAULT NULL,
  `stored_name` VARCHAR(80) NOT NULL,
  `original_name` VARCHAR(160) NOT NULL,
  `mime_type` VARCHAR(100) NOT NULL,
  `size_bytes` INT UNSIGNED NOT NULL,
  `content_sha256` CHAR(64) NOT NULL,
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `published_by_employee` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_partner_document`),
  UNIQUE KEY `uq_ts_partner_document_code` (`code`),
  UNIQUE KEY `uq_ts_partner_document_stored` (`stored_name`),
  KEY `idx_ts_partner_document_audience` (`active`, `audience`, `audience_kind`, `id_ts_cooperative`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* Schema 49 — ADR-305. A producer's file sent by a référenceur (Profils
   Twiza.xlsx: « transmettre un dossier exploitable », « éviter les doublons »).
   It creates NO partner and records NO referral: an employee reads it,
   creates or finds the partner, and only then links the two — which is when
   `ts_cooperative.referred_by_partner_id` is written and the fixed bonus can
   accrue. `phone_normalised` and `place_key` are what a second file for the
   same producer is recognised by; a match is FLAGGED, not refused.
   `open_phone_key` refuses the same référenceur sending the same phone twice
   while the first is still open — a double click, not a doublon. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_referral_submission` (
  `id_ts_referral_submission` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'submitted',
  /* Schema 52 (ADR-308): a référenceur's referral, or an agrégateur's network. */
  `purpose` VARCHAR(16) NOT NULL DEFAULT 'referral',
  `producer_name` VARCHAR(160) NOT NULL,
  `producer_kind` VARCHAR(32) NOT NULL,
  `craft` VARCHAR(160) NOT NULL,
  `locality` VARCHAR(120) NOT NULL,
  `phone` VARCHAR(32) NOT NULL,
  `phone_normalised` VARCHAR(16) NOT NULL,
  `place_key` CHAR(64) NOT NULL,
  `contact_name` VARCHAR(120) NULL DEFAULT NULL,
  `note` TEXT NULL,
  `consent_confirmed_at` DATETIME NOT NULL,
  `no_promise_confirmed_at` DATETIME NOT NULL,
  `duplicate_suspected` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `duplicate_hint` VARCHAR(64) NULL DEFAULT NULL,
  `submitted_by_customer` INT UNSIGNED NOT NULL,
  `submitted_at` DATETIME NOT NULL,
  `withdrawn_at` DATETIME NULL DEFAULT NULL,
  `reviewed_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `reviewed_at` DATETIME NULL DEFAULT NULL,
  `review_reason` VARCHAR(255) NULL DEFAULT NULL,
  `resulting_id_ts_cooperative` INT UNSIGNED NULL DEFAULT NULL,
  `client_key` CHAR(40) NOT NULL,
  `updated_at` DATETIME NOT NULL,
  `open_phone_key` CHAR(64) GENERATED ALWAYS AS (IF(`status` IN ('submitted','under_review'), SHA2(CONCAT(`id_ts_cooperative`,'|',`phone_normalised`),256), NULL)) STORED,
  PRIMARY KEY (`id_ts_referral_submission`),
  UNIQUE KEY `uq_ts_referral_code` (`code`),
  UNIQUE KEY `uq_ts_referral_client` (`client_key`),
  UNIQUE KEY `uq_ts_referral_open_phone` (`open_phone_key`),
  KEY `idx_ts_referral_referrer` (`id_ts_cooperative`, `status`),
  KEY `idx_ts_referral_status` (`status`, `submitted_at`),
  KEY `idx_ts_referral_phone` (`phone_normalised`),
  KEY `idx_ts_referral_place` (`place_key`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* Schema 50 — ADR-306. A supplier's answer to a supply request (Profils
   Twiza.xlsx: « accepter ou refuser rapidement les commandes »). A DOCUMENT:
   the assignment's own status is written by the employee who applies it,
   never by the partner — SSP-6 keeps the order chain closed to partners.
   Append-only: a later answer is a new row; the latest one not yet applied
   is the current one. The line is named by the assignment's fingerprint on
   the page, never by its id. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_assignment_response` (
  `id_ts_assignment_response` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_order_line_assignment` INT UNSIGNED NOT NULL,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `response` VARCHAR(16) NOT NULL,
  `ready_by` DATE NULL DEFAULT NULL,
  `reason_code` VARCHAR(24) NULL DEFAULT NULL,
  `note` VARCHAR(1000) NULL DEFAULT NULL,
  `responded_by_customer` INT UNSIGNED NOT NULL,
  `responded_at` DATETIME NOT NULL,
  `client_key` CHAR(40) NOT NULL,
  `applied_outcome` VARCHAR(16) NULL DEFAULT NULL,
  `applied_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `applied_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id_ts_assignment_response`),
  UNIQUE KEY `uq_ts_assignment_response_client` (`client_key`),
  KEY `idx_ts_assignment_response_assignment` (`id_ts_order_line_assignment`, `responded_at`),
  KEY `idx_ts_assignment_response_partner` (`id_ts_cooperative`, `responded_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* Schema 51 — ADR-307. What a showroom partner reports about the point it
   runs. A COUNT records, per product, what the partner found on the shelf
   BESIDE what the ledger held at that moment (frozen, so the difference is
   the one the partner saw); an employee checks it — the ledger is corrected,
   if at all, by an employee's own adjustment. A RESTOCK request asks for
   products; an employee takes it into an official replenishment request, or
   declines it with a reason. Neither writes stock. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_point_count` (
  `id_ts_point_count` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `id_ts_sales_point` INT UNSIGNED NOT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'submitted',
  `note` VARCHAR(1000) NULL DEFAULT NULL,
  `counted_by_customer` INT UNSIGNED NOT NULL,
  `counted_at` DATETIME NOT NULL,
  `client_key` CHAR(40) NOT NULL,
  `reviewed_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `reviewed_at` DATETIME NULL DEFAULT NULL,
  `review_note` VARCHAR(255) NULL DEFAULT NULL,
  PRIMARY KEY (`id_ts_point_count`),
  UNIQUE KEY `uq_ts_point_count_code` (`code`),
  UNIQUE KEY `uq_ts_point_count_client` (`client_key`),
  KEY `idx_ts_point_count_partner` (`id_ts_cooperative`, `counted_at`),
  KEY `idx_ts_point_count_status` (`status`, `counted_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_point_count_line` (
  `id_ts_point_count_line` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_point_count` INT UNSIGNED NOT NULL,
  `id_product` INT UNSIGNED NOT NULL,
  `id_product_attribute` INT UNSIGNED NOT NULL DEFAULT 0,
  `system_quantity` INT NOT NULL,
  `counted_quantity` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id_ts_point_count_line`),
  UNIQUE KEY `uq_ts_point_count_line` (`id_ts_point_count`, `id_product`, `id_product_attribute`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_point_restock` (
  `id_ts_point_restock` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `id_ts_sales_point` INT UNSIGNED NOT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'submitted',
  `note` VARCHAR(1000) NULL DEFAULT NULL,
  `requested_by_customer` INT UNSIGNED NOT NULL,
  `requested_at` DATETIME NOT NULL,
  `client_key` CHAR(40) NOT NULL,
  `decided_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `decided_at` DATETIME NULL DEFAULT NULL,
  `decision_reason` VARCHAR(255) NULL DEFAULT NULL,
  `replenishment_code` VARCHAR(32) NULL DEFAULT NULL,
  PRIMARY KEY (`id_ts_point_restock`),
  UNIQUE KEY `uq_ts_point_restock_code` (`code`),
  UNIQUE KEY `uq_ts_point_restock_client` (`client_key`),
  KEY `idx_ts_point_restock_partner` (`id_ts_cooperative`, `requested_at`),
  KEY `idx_ts_point_restock_status` (`status`, `requested_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_point_restock_line` (
  `id_ts_point_restock_line` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_point_restock` INT UNSIGNED NOT NULL,
  `id_product` INT UNSIGNED NOT NULL,
  `id_product_attribute` INT UNSIGNED NOT NULL DEFAULT 0,
  `quantity` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id_ts_point_restock_line`),
  UNIQUE KEY `uq_ts_point_restock_line` (`id_ts_point_restock`, `id_product`, `id_product_attribute`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* Schema 52 — ADR-308. An agrégateur's network: which producers it works
   with, each one VERIFIED by TWIZA before it is linked (Profils Twiza.xlsx:
   « maintenir un réseau réel, actif et vérifié », « référencer
   individuellement chaque producteur », « ne pas substituer un producteur
   sans validation »). A link is written and ended by an employee only; an
   ended link stays, with who ended it and why. Allocation among the network's
   producers is NOT here — the allocator is off by design. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_partner_network` (
  `id_ts_partner_network` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_aggregator` INT UNSIGNED NOT NULL,
  `id_producer` INT UNSIGNED NOT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'active',
  `id_ts_referral_submission` INT UNSIGNED NULL DEFAULT NULL,
  `linked_by_employee` INT UNSIGNED NOT NULL,
  `linked_at` DATETIME NOT NULL,
  `ended_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `ended_at` DATETIME NULL DEFAULT NULL,
  `end_reason` VARCHAR(255) NULL DEFAULT NULL,
  `active_key` VARCHAR(24) GENERATED ALWAYS AS (IF(`status` = 'active', CONCAT(`id_aggregator`, ':', `id_producer`), NULL)) STORED,
  PRIMARY KEY (`id_ts_partner_network`),
  UNIQUE KEY `uq_ts_partner_network_active` (`active_key`),
  KEY `idx_ts_partner_network_aggregator` (`id_aggregator`, `status`),
  KEY `idx_ts_partner_network_producer` (`id_producer`, `status`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* Schema 53 — ADR-309. Who makes what an intermediary supplies, declared per
   offer with the proof of its provenance (an invoice, a purchase note). The
   proof lives under var/ beside the partner documents — never served by the
   web server, opened only by an employee through the Back Office. The
   declaration is the partner's; the offer's `maker_name`, `production_type`
   and `maker_verified_at` are written by the employee who approves it. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_offer_maker_declaration` (
  `id_ts_offer_maker_declaration` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `id_ts_cooperative_product_offer` INT UNSIGNED NOT NULL,
  /* Schema 60 (ADR-321) — an agrégateur names a producer of ITS NETWORK,
     verified by TWIZA, instead of a free name; the proof is then optional. */
  `maker_partner_id` INT UNSIGNED NULL DEFAULT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'submitted',
  `maker_name` VARCHAR(160) NOT NULL,
  `maker_locality` VARCHAR(120) NULL DEFAULT NULL,
  `production_type` VARCHAR(16) NOT NULL,
  `note` VARCHAR(1000) NULL DEFAULT NULL,
  `proof_stored_name` VARCHAR(64) NULL DEFAULT NULL,
  `proof_original_name` VARCHAR(255) NULL DEFAULT NULL,
  `proof_mime_type` VARCHAR(100) NULL DEFAULT NULL,
  `proof_size_bytes` INT UNSIGNED NULL DEFAULT NULL,
  `proof_sha256` CHAR(64) NULL DEFAULT NULL,
  `declared_by_customer` INT UNSIGNED NOT NULL,
  `declared_at` DATETIME NOT NULL,
  `client_key` CHAR(40) NOT NULL,
  `reviewed_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `reviewed_at` DATETIME NULL DEFAULT NULL,
  `review_reason` VARCHAR(255) NULL DEFAULT NULL,
  PRIMARY KEY (`id_ts_offer_maker_declaration`),
  UNIQUE KEY `uq_ts_offer_maker_code` (`code`),
  UNIQUE KEY `uq_ts_offer_maker_client` (`client_key`),
  UNIQUE KEY `uq_ts_offer_maker_stored` (`proof_stored_name`),
  KEY `idx_ts_offer_maker_offer` (`id_ts_cooperative_product_offer`, `declared_at`),
  KEY `idx_ts_offer_maker_status` (`status`, `declared_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* Schema 54 — ADR-310. A catalogue product put out to producers (the owner's
   model, 2026-09-30): who was asked and why — frozen at the moment of asking —
   and each producer's answer: price to TWIZA, lead time, capacity, the
   quantity it can send and to which TWIZA facility. A producer sees its own
   answer only. An accepted answer seeds a DRAFT offer, which then takes the
   usual approval path; the fair allocator shares orders among the offers. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_supply_call` (
  `id_ts_supply_call` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `id_product` INT UNSIGNED NOT NULL,
  `title` VARCHAR(160) NOT NULL,
  `brief` TEXT NULL,
  `quantity_wanted` INT UNSIGNED NULL DEFAULT NULL,
  `closes_on` DATE NOT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'open',
  `opened_by_employee` INT UNSIGNED NOT NULL,
  `opened_at` DATETIME NOT NULL,
  `closed_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `closed_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id_ts_supply_call`),
  UNIQUE KEY `uq_ts_supply_call_code` (`code`),
  KEY `idx_ts_supply_call_status` (`status`, `closes_on`),
  KEY `idx_ts_supply_call_product` (`id_product`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_supply_call_recipient` (
  `id_ts_supply_call_recipient` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_supply_call` INT UNSIGNED NOT NULL,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `reason` VARCHAR(24) NOT NULL,
  PRIMARY KEY (`id_ts_supply_call_recipient`),
  UNIQUE KEY `uq_ts_supply_call_recipient` (`id_ts_supply_call`, `id_ts_cooperative`),
  KEY `idx_ts_supply_call_recipient_partner` (`id_ts_cooperative`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_supply_call_answer` (
  `id_ts_supply_call_answer` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_supply_call` INT UNSIGNED NOT NULL,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'submitted',
  `purchase_price` DECIMAL(20,6) NOT NULL,
  `currency_iso` CHAR(3) NOT NULL DEFAULT 'MAD',
  `preparation_days_min` INT UNSIGNED NOT NULL,
  `preparation_days_max` INT UNSIGNED NOT NULL,
  `capacity_quantity` INT UNSIGNED NULL DEFAULT NULL,
  `capacity_period` VARCHAR(8) NULL DEFAULT NULL,
  `quantity_offered` INT UNSIGNED NOT NULL,
  `id_ts_sales_point` INT UNSIGNED NOT NULL,
  `note` VARCHAR(1000) NULL DEFAULT NULL,
  `answered_by_customer` INT UNSIGNED NOT NULL,
  /* Schema 59 (ADR-320) — an answer the producer gave TWIZA by telephone,
     WhatsApp, a visit…, recorded by an employee: who, through what, when
     it was received. `answered_by_customer` is then 0. */
  `recorded_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `received_via` VARCHAR(16) NULL DEFAULT NULL,
  `received_on` DATE NULL DEFAULT NULL,
  `answered_at` DATETIME NOT NULL,
  `client_key` CHAR(40) NOT NULL,
  `decided_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `decided_at` DATETIME NULL DEFAULT NULL,
  `decision_reason` VARCHAR(255) NULL DEFAULT NULL,
  `resulting_id_offer` INT UNSIGNED NULL DEFAULT NULL,
  `live_key` VARCHAR(24) GENERATED ALWAYS AS (IF(`status` IN ('submitted','accepted'), CONCAT(`id_ts_supply_call`, ':', `id_ts_cooperative`), NULL)) STORED,
  PRIMARY KEY (`id_ts_supply_call_answer`),
  UNIQUE KEY `uq_ts_supply_call_answer_client` (`client_key`),
  UNIQUE KEY `uq_ts_supply_call_answer_live` (`live_key`),
  KEY `idx_ts_supply_call_answer_call` (`id_ts_supply_call`, `status`),
  KEY `idx_ts_supply_call_answer_partner` (`id_ts_cooperative`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * v55 — a producer asks for an advance (ADR-312).
 *
 * « Acompte possible pour une commande personnalisée ou nécessitant l'achat
 * de matières premières » (Profils Twiza.xlsx). An artisan or a production
 * unit asks against what TWIZA asked it for — an accepted answer to a
 * product put out, or a supply request — and an employee decides, records
 * that TWIZA paid by hand, then deducts it on a statement as an
 * `advance_paid` adjustment (`id_ts_settlement_adjustment`).
 *
 * THIS IS A REQUEST, NOT AN ACCOUNT. There is no column holding what is
 * owed or left: « paid and not yet deducted » is read from the status, and
 * the money itself lives on the statement (SSP_BOUNDARIES §3).
 *
 * `basis_value` is what TWIZA's order was worth when the request was made
 * (price × quantity), frozen for the employee to weigh the amount against;
 * it limits nothing — the owner chose no ceiling. One live request per basis.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_advance_request` (
  `id_ts_advance_request` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(24) NOT NULL,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'submitted',
  `basis_type` VARCHAR(16) NOT NULL,
  `basis_id` INT UNSIGNED NOT NULL,
  `basis_value` DECIMAL(20,6) NULL DEFAULT NULL,
  `purpose` VARCHAR(16) NOT NULL,
  `amount_requested` DECIMAL(20,6) NOT NULL,
  `amount_approved` DECIMAL(20,6) NULL DEFAULT NULL,
  `currency_iso` CHAR(3) NOT NULL DEFAULT 'MAD',
  `note` VARCHAR(1000) NULL DEFAULT NULL,
  `requested_by_customer` INT UNSIGNED NOT NULL,
  `requested_at` DATETIME NOT NULL,
  `client_key` CHAR(40) NOT NULL,
  `decided_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `decided_at` DATETIME NULL DEFAULT NULL,
  `decision_reason` VARCHAR(255) NULL DEFAULT NULL,
  `paid_on` DATE NULL DEFAULT NULL,
  `payment_reference` VARCHAR(64) NULL DEFAULT NULL,
  `paid_recorded_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `paid_recorded_at` DATETIME NULL DEFAULT NULL,
  `id_ts_settlement_adjustment` INT UNSIGNED NULL DEFAULT NULL,
  `deducted_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `deducted_at` DATETIME NULL DEFAULT NULL,
  `updated_at` DATETIME NOT NULL,
  `live_key` VARCHAR(32) GENERATED ALWAYS AS (IF(`status` IN ('submitted','approved','paid'), CONCAT(`basis_type`, ':', `basis_id`), NULL)) STORED,
  PRIMARY KEY (`id_ts_advance_request`),
  UNIQUE KEY `uq_ts_advance_request_code` (`code`),
  UNIQUE KEY `uq_ts_advance_request_client` (`client_key`),
  UNIQUE KEY `uq_ts_advance_request_live` (`live_key`),
  UNIQUE KEY `uq_ts_advance_request_adjustment` (`id_ts_settlement_adjustment`),
  KEY `idx_ts_advance_request_partner` (`id_ts_cooperative`, `status`),
  KEY `idx_ts_advance_request_status` (`status`, `requested_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * v56 — what a production unit declares (ADR-314).
 *
 * « Déclarer l'atelier, les équipements et les personnes mobilisées » and
 * « sans descendre sous le prix minimum accepté par l'unité » (Profils
 * Twiza.xlsx, Unité de production artisanale).
 *
 * THE WORKSHOP is a declaration TWIZA checks. The table says « workplace »:
 * « workshop » contains « shop », which no table name may (test 530). Every declaration is a row; the
 * latest VERIFIED one is the workshop TWIZA relies on. One waiting at a time.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_partner_workplace_declaration` (
  `id_ts_partner_workplace_declaration` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(24) NOT NULL,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'submitted',
  `locality` VARCHAR(120) NOT NULL,
  `premises` VARCHAR(16) NOT NULL,
  `surface_m2` INT UNSIGNED NULL DEFAULT NULL,
  `equipment` VARCHAR(1000) NOT NULL,
  `people_total` INT UNSIGNED NOT NULL,
  `people_women` INT UNSIGNED NULL DEFAULT NULL,
  `processes` VARCHAR(1000) NULL DEFAULT NULL,
  `declared_by_customer` INT UNSIGNED NOT NULL,
  `declared_at` DATETIME NOT NULL,
  `client_key` CHAR(40) NOT NULL,
  `reviewed_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `reviewed_at` DATETIME NULL DEFAULT NULL,
  `review_reason` VARCHAR(255) NULL DEFAULT NULL,
  `live_key` INT UNSIGNED GENERATED ALWAYS AS (IF(`status` = 'submitted', `id_ts_cooperative`, NULL)) STORED,
  PRIMARY KEY (`id_ts_partner_workplace_declaration`),
  UNIQUE KEY `uq_ts_workshop_code` (`code`),
  UNIQUE KEY `uq_ts_workshop_client` (`client_key`),
  UNIQUE KEY `uq_ts_workshop_live` (`live_key`),
  KEY `idx_ts_workshop_partner` (`id_ts_cooperative`, `status`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * THE FLOOR already lives on the offer (its minimum accepted price, 1.44.0) and
 * refuses any price below it. This is the unit's PROPOSAL of it: an employee
 * applies it to the offer, and `floor_before` keeps what it replaced. An empty
 * `floor_price` asks for the floor to be removed. One waiting per offer.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_offer_floor_declaration` (
  `id_ts_offer_floor_declaration` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(24) NOT NULL,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `id_ts_cooperative_product_offer` INT UNSIGNED NOT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'submitted',
  `floor_price` DECIMAL(20,6) NULL DEFAULT NULL,
  `floor_before` DECIMAL(20,6) NULL DEFAULT NULL,
  `note` VARCHAR(500) NULL DEFAULT NULL,
  `declared_by_customer` INT UNSIGNED NOT NULL,
  `declared_at` DATETIME NOT NULL,
  `client_key` CHAR(40) NOT NULL,
  `reviewed_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `reviewed_at` DATETIME NULL DEFAULT NULL,
  `review_reason` VARCHAR(255) NULL DEFAULT NULL,
  `live_key` INT UNSIGNED GENERATED ALWAYS AS (IF(`status` = 'submitted', `id_ts_cooperative_product_offer`, NULL)) STORED,
  PRIMARY KEY (`id_ts_offer_floor_declaration`),
  UNIQUE KEY `uq_ts_offer_floor_code` (`code`),
  UNIQUE KEY `uq_ts_offer_floor_client` (`client_key`),
  UNIQUE KEY `uq_ts_offer_floor_live` (`live_key`),
  KEY `idx_ts_offer_floor_partner` (`id_ts_cooperative`, `status`),
  KEY `idx_ts_offer_floor_offer` (`id_ts_cooperative_product_offer`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * v57 — a revendeur's selling link (ADR-315).
 *
 * ONE CODE PER REVENDEUR, asked for once from its space; TWIZA may disable
 * it (the reason is kept). A visit « ?tw=CODE » is remembered in the shop's
 * own cookie; the order validated within the window keeps the code in
 * `ts_order_attribution` — one row per order, never rewritten. The
 * commission is read from these rows by the accrual pass, on delivery.
 * No customer data is copied here: the order already knows its customer.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_seller_link` (
  `id_ts_seller_link` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `code` VARCHAR(16) NOT NULL,
  `created_by_customer` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL,
  `disabled_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `disabled_at` DATETIME NULL DEFAULT NULL,
  `disable_reason` VARCHAR(255) NULL DEFAULT NULL,
  PRIMARY KEY (`id_ts_seller_link`),
  UNIQUE KEY `uq_ts_seller_link_code` (`code`),
  UNIQUE KEY `uq_ts_seller_link_partner` (`id_ts_cooperative`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_order_attribution` (
  `id_order` INT UNSIGNED NOT NULL,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `id_ts_seller_link` INT UNSIGNED NOT NULL,
  `code_snapshot` VARCHAR(16) NOT NULL,
  `followed_at` DATETIME NOT NULL,
  `attributed_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_order`),
  KEY `idx_ts_order_attribution_partner` (`id_ts_cooperative`, `attributed_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * v58 — a producer's speciality, declared then checked (ADR-318).
 *
 * The producer proposes to ADD or REMOVE a catalogue category; an employee
 * approves it into `ts_cooperative_category` — the only list that counts —
 * or not, with a reason. One waiting declaration per partner and category.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_speciality_declaration` (
  `id_ts_speciality_declaration` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(24) NOT NULL,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `id_category` INT UNSIGNED NOT NULL,
  `action` VARCHAR(8) NOT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'submitted',
  `note` VARCHAR(500) NULL DEFAULT NULL,
  `declared_by_customer` INT UNSIGNED NOT NULL,
  `declared_at` DATETIME NOT NULL,
  `client_key` CHAR(40) NOT NULL,
  `reviewed_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `reviewed_at` DATETIME NULL DEFAULT NULL,
  `review_reason` VARCHAR(255) NULL DEFAULT NULL,
  `live_key` VARCHAR(24) GENERATED ALWAYS AS (IF(`status` = 'submitted', CONCAT(`id_ts_cooperative`, ':', `id_category`), NULL)) STORED,
  PRIMARY KEY (`id_ts_speciality_declaration`),
  UNIQUE KEY `uq_ts_speciality_code` (`code`),
  UNIQUE KEY `uq_ts_speciality_client` (`client_key`),
  UNIQUE KEY `uq_ts_speciality_live` (`live_key`),
  KEY `idx_ts_speciality_partner` (`id_ts_cooperative`, `status`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * v61 — the weekly opening hours a point's partner proposes (ADR-322).
 *
 * « Assurer l'ouverture, l'accueil » (Profils Twiza.xlsx, Exploitant). The
 * exposant or exploitant proposes the week; an employee applies it to
 * `ts_sales_point_hours` — the point is TWIZA's, its hours are TWIZA's
 * decision — or declines it with a reason. One waiting proposal per point.
 */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_point_hours_request` (
  `id_ts_point_hours_request` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(24) NOT NULL,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `id_ts_sales_point` INT UNSIGNED NOT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'submitted',
  `hours_json` TEXT NOT NULL,
  `note` VARCHAR(1000) NULL DEFAULT NULL,
  `requested_by_customer` INT UNSIGNED NOT NULL,
  `requested_at` DATETIME NOT NULL,
  `client_key` CHAR(40) NOT NULL,
  `decided_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `decided_at` DATETIME NULL DEFAULT NULL,
  `decision_reason` VARCHAR(255) NULL DEFAULT NULL,
  `live_key` INT UNSIGNED GENERATED ALWAYS AS (IF(`status` = 'submitted', `id_ts_sales_point`, NULL)) STORED,
  PRIMARY KEY (`id_ts_point_hours_request`),
  UNIQUE KEY `uq_ts_point_hours_code` (`code`),
  UNIQUE KEY `uq_ts_point_hours_client` (`client_key`),
  UNIQUE KEY `uq_ts_point_hours_live` (`live_key`),
  KEY `idx_ts_point_hours_partner` (`id_ts_cooperative`, `status`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/*
 * v62 — a main tag inherited from a rayon, with manual exceptions (ADR-323).
 *
 * The owner, 2026-10-01: « موافق، ابدأ ببناء الوراثة مع الاستثناءات اليدوية ».
 * Three tables, none ever deleted from: a rule or an exception is withdrawn
 * (who, when), and the ledger lets a link go by switching its row off.
 *
 *   ts_tag_rule              a tag inherits from a category and its whole
 *                            subtree (nleft/nright), so a sub-rayon added
 *                            later is covered. One row per (tag, source):
 *                            switching a rule back on reuses it.
 *   ts_tag_product_override  a person's exception for one (product, tag):
 *                            `include` — it carries the tag whatever its
 *                            rayon; `exclude` — never, even inherited, and
 *                            a written reason is required. One live row per
 *                            pair, by the database.
 *   ts_tag_inherited         the engine's ledger: the (product, tag) links
 *                            that exist BECAUSE of a rule — written by it, or
 *                            found already there and adopted. The engine
 *                            removes only these, which is what makes it safe
 *                            next to the ~980 links families-v2 wrote.
 */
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
