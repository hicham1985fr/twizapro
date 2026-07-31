CREATE TABLE IF NOT EXISTS `PREFIX_cooperative` (
  `id_cooperative` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_territoire` INT UNSIGNED NOT NULL DEFAULT 0,
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `position` INT UNSIGNED NOT NULL DEFAULT 0,
  `date_add` DATETIME NOT NULL,
  `date_upd` DATETIME NOT NULL,
  PRIMARY KEY (`id_cooperative`),
  KEY `idx_active_position` (`active`, `position`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_cooperative_lang` (
  `id_cooperative` INT UNSIGNED NOT NULL,
  `id_lang` INT UNSIGNED NOT NULL,
  `name` VARCHAR(128) NOT NULL,
  `description` TEXT NULL,
  `link_rewrite` VARCHAR(128) NOT NULL,
  PRIMARY KEY (`id_cooperative`, `id_lang`),
  KEY `idx_link_rewrite` (`id_lang`, `link_rewrite`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_cooperative_product` (
  `id_cooperative` INT UNSIGNED NOT NULL,
  `id_product` INT UNSIGNED NOT NULL,
  `position` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id_cooperative`, `id_product`),
  KEY `idx_product` (`id_product`),
  KEY `idx_cooperative_position` (`id_cooperative`, `position`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;
