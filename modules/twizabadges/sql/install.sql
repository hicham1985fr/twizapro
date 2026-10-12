-- TWIZA Badges — the four tables, kept with their names from twizasolidarity (ADR-327).
-- CREATE TABLE IF NOT EXISTS: on a shop that ran twizasolidarity they exist, with their data.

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
  -- ADR-327 §4 — a product carrying this badge is supplied only by a partner
  -- holding it, valid. Two products, two competitions: the gate is the badge's.
  `gates_suppliers` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  -- ADR-327 §4 — the holder is preferred when the allocator finds it nearly
  -- as owed as the most owed partner (a near-tie band, never a weight), for
  -- products under `preference_category` (0 = every product).
  `allocation_preference` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `preference_category` INT UNSIGNED NOT NULL DEFAULT 0,
  -- 2026-10-11 — a partner may ASK for it from its space, filling the
  -- request form below. Off by default: nothing is requestable until an
  -- employee says so, badge by badge.
  `requestable` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  -- 2026-10-12 — issued by an institution (ONSSA, a bio label…): once
  -- verified on a product, it hangs on the product's photo as a medal, the
  -- institution's short name on it (`ts_badge_lang`.`institution`). Only a
  -- CLAIM may be one: an institution's word is never shown unverified.
  `institutional` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,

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

CREATE TABLE IF NOT EXISTS `PREFIX_ts_badge_lang` (
  `id_ts_badge` INT UNSIGNED NOT NULL,
  `id_lang` INT UNSIGNED NOT NULL,
  `name` VARCHAR(64) NOT NULL,
  `short_description` VARCHAR(255) NOT NULL DEFAULT '',
  -- The institution's short name on the medal (« ONSSA »), '' for a badge
  -- that is not institutional.
  `institution` VARCHAR(24) NOT NULL DEFAULT '',
  PRIMARY KEY (`id_ts_badge`, `id_lang`),
  KEY `idx_ts_badge_lang_name` (`id_lang`, `name`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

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


-- ── 2026-10-11 — a partner asks for a badge (owner: « يختار اسم الشارة من
-- لائحة شارات محددة … كل شارة لها خانات يجب ملؤها »). ──────────────────

-- The boxes the administration defines for one badge's request form.
CREATE TABLE IF NOT EXISTS `PREFIX_ts_badge_field` (
  `id_ts_badge_field` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_badge` INT UNSIGNED NOT NULL,
  /* BadgeFieldType: text, date, number, choice, file. */
  `field_type` VARCHAR(16) NOT NULL,
  `required` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `position` INT UNSIGNED NOT NULL DEFAULT 0,
  /* A field that has answers is switched off rather than deleted: the
     answers a partner sent stay readable with their question. */
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id_ts_badge_field`),
  KEY `idx_ts_badge_field_badge` (`id_ts_badge`, `active`, `position`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_ts_badge_field_lang` (
  `id_ts_badge_field` INT UNSIGNED NOT NULL,
  `id_lang` INT UNSIGNED NOT NULL,
  `label` VARCHAR(128) NOT NULL DEFAULT '',
  `help` VARCHAR(255) NOT NULL DEFAULT '',
  /* A list's options, one per line, in the SAME ORDER in every language:
     a partner's answer is the option's number. */
  `choices` TEXT NULL,
  PRIMARY KEY (`id_ts_badge_field`, `id_lang`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

-- One request: who asks for which badge, the four boxes every request
-- carries, and what TWIZA decided.
CREATE TABLE IF NOT EXISTS `PREFIX_ts_badge_request` (
  `id_ts_badge_request` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ts_badge` INT UNSIGNED NOT NULL,
  /* The holder, as a provider names it (a partner: `cooperative`). */
  `entity_type` VARCHAR(16) NOT NULL,
  `entity_id` INT UNSIGNED NOT NULL,
  /* BadgeRequestStatus: pending, approved, refused, withdrawn. */
  `status` VARCHAR(16) NOT NULL DEFAULT 'pending',
  `evidence_reference` VARCHAR(128) NOT NULL DEFAULT '',
  `issuer` VARCHAR(128) NOT NULL DEFAULT '',
  `expires_on` DATE NULL DEFAULT NULL,
  `holder_note` TEXT NULL,
  /* The customer account that sent it, from the session — never the form. */
  `submitted_by_customer` INT UNSIGNED NOT NULL DEFAULT 0,
  `decided_by_employee` INT UNSIGNED NULL DEFAULT NULL,
  `decided_at` DATETIME NULL DEFAULT NULL,
  /* Read by the partner: why it was refused, or a word with the grant. */
  `decision_note` VARCHAR(255) NOT NULL DEFAULT '',
  `id_ts_badge_assignment` INT UNSIGNED NULL DEFAULT NULL,
  `id_ts_badge_attestation` INT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  /* ONE waiting request per badge and holder, held by the database itself. */
  `pending_key` VARCHAR(64)
      GENERATED ALWAYS AS (IF(`status` = 'pending', CONCAT(`id_ts_badge`, ':', `entity_type`, ':', `entity_id`), NULL)) STORED,
  PRIMARY KEY (`id_ts_badge_request`),
  UNIQUE KEY `uq_ts_badge_request_pending` (`pending_key`),
  KEY `idx_ts_badge_request_holder` (`entity_type`, `entity_id`),
  KEY `idx_ts_badge_request_status` (`status`, `created_at`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

-- What the partner answered in the badge's own boxes.
CREATE TABLE IF NOT EXISTS `PREFIX_ts_badge_request_value` (
  `id_ts_badge_request` INT UNSIGNED NOT NULL,
  `id_ts_badge_field` INT UNSIGNED NOT NULL,
  `value` VARCHAR(255) NOT NULL DEFAULT '',
  /* A file: kept under var/ (denied to the web) under a random name. */
  `file_stored_name` VARCHAR(80) NOT NULL DEFAULT '',
  `file_original_name` VARCHAR(160) NOT NULL DEFAULT '',
  `file_mime_type` VARCHAR(100) NOT NULL DEFAULT '',
  `file_size_bytes` INT UNSIGNED NOT NULL DEFAULT 0,
  `file_sha256` CHAR(64) NOT NULL DEFAULT '',
  PRIMARY KEY (`id_ts_badge_request`, `id_ts_badge_field`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;
