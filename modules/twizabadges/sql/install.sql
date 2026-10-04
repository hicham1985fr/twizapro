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

