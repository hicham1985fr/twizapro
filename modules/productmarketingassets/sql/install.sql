CREATE TABLE IF NOT EXISTS `PREFIX_product_marketing_assets` (
    `id_asset` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
    `id_product` INT(11) UNSIGNED NOT NULL,
    `asset_type` ENUM('video','image','document','ad_copy','brief') NOT NULL DEFAULT 'image',
    `title` VARCHAR(255) NOT NULL,
    `description` TEXT DEFAULT NULL,
    `storage_provider` ENUM('s3','wasabi','b2','drive','dropbox') NOT NULL DEFAULT 's3',
    `external_url` TEXT NOT NULL,
    `thumbnail_url` TEXT DEFAULT NULL,
    `tags` VARCHAR(255) DEFAULT NULL,
    `created_by` INT(11) UNSIGNED NOT NULL,
    `visibility` ENUM('internal_only') NOT NULL DEFAULT 'internal_only',
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    PRIMARY KEY (`id_asset`),
    INDEX `idx_id_product` (`id_product`),
    INDEX `idx_asset_type` (`asset_type`),
    INDEX `idx_created_by` (`created_by`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
