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
  `currency_iso` CHAR(3) NOT NULL DEFAULT 'MAD',
  `minimum_quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `maximum_quantity` INT UNSIGNED NULL DEFAULT NULL,
  `preparation_days_min` INT UNSIGNED NOT NULL DEFAULT 0,
  `preparation_days_max` INT UNSIGNED NOT NULL DEFAULT 0,
  `production_capacity_quantity` INT UNSIGNED NULL DEFAULT NULL,
  `production_capacity_period` VARCHAR(8) NULL DEFAULT NULL,
  `default_supply_mode` VARCHAR(16) NOT NULL DEFAULT 'consignment',
  `status` VARCHAR(16) NOT NULL DEFAULT 'draft',
  `eligibility_status` VARCHAR(16) NOT NULL DEFAULT 'unchecked',
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `notes_internal` TEXT NULL DEFAULT NULL,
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
  `reason` VARCHAR(255) NULL DEFAULT NULL,
  `changed_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_offer_price_history`),
  KEY `idx_ts_price_history_offer` (`id_ts_cooperative_product_offer`),
  KEY `idx_ts_price_history_changed` (`changed_at`)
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
  `decision_status` VARCHAR(32) NOT NULL DEFAULT 'pending',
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
