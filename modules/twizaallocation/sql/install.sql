/**
 * TWIZA Allocation — the fair allocator's four tables.
 *
 * Moved from twizasolidarity's sql/install.sql with the allocator (ADR-343):
 * the same names, the same columns, the same keys. `IF NOT EXISTS` adopts the
 * tables an older installation already holds, with every row in them.
 *
 * PREFIX_ is replaced at runtime with _DB_PREFIX_; ENGINE_TYPE with
 * _MYSQL_ENGINE_ (InnoDB on this store).
 *
 * @license Proprietary
 */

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

/* ═══════════════════════════════════════════════════════════════════════════
   ADR-344 — POLICIES BUILT IN THE BACK OFFICE (twizaallocation 1.1.0)

   The owner, 2026-10-19: TWIZA crafts an allocation policy each time it sees
   fit, with as much freedom as it needs; SOLIDARITY_V1 stays the default.
   Freedom in what a policy says; none in how it comes to apply:

     · a VERSION is immutable once published — a change is a new version,
       and its identity is the sha256 of its canonical definition;
     · every activation is a row that is never updated except to close it,
       and activating is the owner's alone (step 6);
     · quotas are part of a definition, so they are versioned with it.

   These tables hold policies; none of them decides anything yet. The
   operational allocator keeps running the frozen V1 until step 6.
   ═══════════════════════════════════════════════════════════════════════════ */

CREATE TABLE IF NOT EXISTS `PREFIX_ts_allocation_policy` (
  `id_ts_allocation_policy` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(64) NOT NULL,
  `is_default` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `created_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `date_add` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_allocation_policy`),
  UNIQUE KEY `uq_ts_allocation_policy_code` (`code`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_allocation_policy_lang` (
  `id_ts_allocation_policy` INT UNSIGNED NOT NULL,
  `id_lang` INT UNSIGNED NOT NULL,
  `name` VARCHAR(128) NOT NULL,
  `description` TEXT NULL,
  PRIMARY KEY (`id_ts_allocation_policy`, `id_lang`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* A draft may change; a published version never does. `identity` is set at
   publication and is what every decision made under it carries. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_allocation_policy_version` (
  `id_ts_allocation_policy_version` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_allocation_policy` INT UNSIGNED NOT NULL,
  `version_number` INT UNSIGNED NOT NULL,
  `status` VARCHAR(16) NOT NULL,
  `definition_schema` INT UNSIGNED NOT NULL,
  `definition` MEDIUMTEXT NOT NULL,
  `identity` CHAR(64) NULL DEFAULT NULL,
  `legacy_identity` VARCHAR(64) NULL DEFAULT NULL,
  `note` TEXT NULL,
  `created_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `date_add` DATETIME NOT NULL,
  `published_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `published_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id_ts_allocation_policy_version`),
  UNIQUE KEY `uq_ts_policy_version_number` (`id_ts_allocation_policy`, `version_number`),
  KEY `idx_ts_policy_version_identity` (`identity`),
  KEY `idx_ts_policy_version_status` (`status`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* Where a policy applies: everything, a category or a product, within an
   optional period, with an explicit priority between overlapping scopes. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_allocation_policy_scope` (
  `id_ts_allocation_policy_scope` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_allocation_policy` INT UNSIGNED NOT NULL,
  `scope_type` VARCHAR(16) NOT NULL,
  `id_target` INT UNSIGNED NULL DEFAULT NULL,
  `date_from` DATETIME NULL DEFAULT NULL,
  `date_to` DATETIME NULL DEFAULT NULL,
  `priority` INT NOT NULL DEFAULT 0,
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `created_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `date_add` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_allocation_policy_scope`),
  KEY `idx_ts_policy_scope_policy` (`id_ts_allocation_policy`),
  KEY `idx_ts_policy_scope_target` (`scope_type`, `id_target`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* Append-only: an activation is closed, never rewritten. The open row of a
   policy names the version that applies. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_allocation_policy_activation` (
  `id_ts_allocation_policy_activation` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_allocation_policy` INT UNSIGNED NOT NULL,
  `id_ts_allocation_policy_version` INT UNSIGNED NOT NULL,
  `activated_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `activated_at` DATETIME NOT NULL,
  `reason` TEXT NULL,
  `deactivated_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `deactivated_at` DATETIME NULL DEFAULT NULL,
  `deactivation_reason` TEXT NULL,
  PRIMARY KEY (`id_ts_allocation_policy_activation`),
  KEY `idx_ts_policy_activation_policy` (`id_ts_allocation_policy`, `deactivated_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* TWIZA's own factors — what the system cannot know (owner): a priority, a
   season's special support, « women's cooperative »… named by TWIZA. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_allocation_factor` (
  `id_ts_allocation_factor` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(64) NOT NULL,
  `value_type` VARCHAR(16) NOT NULL,
  `choices` TEXT NULL,
  `default_value` VARCHAR(64) NULL DEFAULT NULL,
  `min_value` DECIMAL(20,6) NULL DEFAULT NULL,
  `max_value` DECIMAL(20,6) NULL DEFAULT NULL,
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `created_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `date_add` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_allocation_factor`),
  UNIQUE KEY `uq_ts_allocation_factor_code` (`code`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_allocation_factor_lang` (
  `id_ts_allocation_factor` INT UNSIGNED NOT NULL,
  `id_lang` INT UNSIGNED NOT NULL,
  `name` VARCHAR(128) NOT NULL,
  `description` TEXT NULL,
  PRIMARY KEY (`id_ts_allocation_factor`, `id_lang`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* One value per factor and partner. The value a decision used is copied
   into that decision's evidence, so changing it later restates nothing. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_allocation_factor_value` (
  `id_ts_allocation_factor_value` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_allocation_factor` INT UNSIGNED NOT NULL,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `value` VARCHAR(64) NOT NULL,
  `updated_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `date_upd` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_allocation_factor_value`),
  UNIQUE KEY `uq_ts_factor_value` (`id_ts_allocation_factor`, `id_ts_cooperative`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

/* 1.2.0 (ADR-344 step 3) — every change to a factor value, appended and never
   rewritten: who set which partner's value, from what, to what, and when. A
   value can move what an active policy decides, so its history is kept. */
CREATE TABLE IF NOT EXISTS `PREFIX_ts_allocation_factor_value_log` (
  `id_ts_allocation_factor_value_log` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_allocation_factor` INT UNSIGNED NOT NULL,
  `id_ts_cooperative` INT UNSIGNED NOT NULL,
  `old_value` VARCHAR(64) NULL DEFAULT NULL,
  `new_value` VARCHAR(64) NULL DEFAULT NULL,
  `id_employee` INT UNSIGNED NULL DEFAULT NULL,
  `date_add` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_allocation_factor_value_log`),
  KEY `idx_ts_factor_log_factor` (`id_ts_allocation_factor`, `id_ts_cooperative`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;
