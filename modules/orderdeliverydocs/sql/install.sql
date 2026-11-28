CREATE TABLE IF NOT EXISTS `PREFIX_order_delivery_docs` (
    `id_order_delivery_doc` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
    `id_order` INT(11) UNSIGNED NOT NULL,
    `filename` VARCHAR(255) NOT NULL,
    `original_filename` VARCHAR(255) NOT NULL,
    `carrier_name` VARCHAR(255) DEFAULT '',
    `doc_reference` VARCHAR(255) DEFAULT '',
    `file_size` INT(11) UNSIGNED NOT NULL DEFAULT 0,
    `id_employee` INT(11) UNSIGNED NOT NULL,
    `date_add` DATETIME NOT NULL,
    PRIMARY KEY (`id_order_delivery_doc`),
    KEY `idx_order` (`id_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
