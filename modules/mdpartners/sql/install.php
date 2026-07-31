<?php

$sql = [];
$sql[] = 'CREATE TABLE IF NOT EXISTS `'._DB_PREFIX_.'md_partner` (
        `id_md_partner` int(10) unsigned NOT NULL AUTO_INCREMENT,  
        `position` int(10) unsigned NOT NULL DEFAULT 0,
        `image` varchar(255) NOT NULL,
        `active` tinyint(1) unsigned NOT NULL DEFAULT 1, 
        PRIMARY KEY (`id_md_partner`)
    ) ENGINE='._MYSQL_ENGINE_.' DEFAULT CHARSET=utf8 ;';

$sql[] = 'CREATE TABLE IF NOT EXISTS `'._DB_PREFIX_.'md_partner_lang` (
        `id_md_partner` int(10) unsigned NOT NULL, 
        `id_lang` int(10) unsigned NOT NULL, 
        `id_shop` int(10) unsigned NOT NULL DEFAULT 1,
        `alt` varchar(128) NOT NULL,
        `link` varchar(255) NOT NULL,
        `title` varchar(128) NOT NULL, 
        `description` longtext,
        PRIMARY KEY (`id_md_partner`, `id_shop`, `id_lang`)
    ) ENGINE='._MYSQL_ENGINE_.' DEFAULT CHARSET=utf8 ;';

$sql[] = 'CREATE TABLE IF NOT EXISTS `'._DB_PREFIX_.'md_partner_shop` (
	`id_md_partner` int(10) unsigned NOT NULL, 
	`id_shop` int(10) unsigned NOT NULL ,
	PRIMARY KEY (`id_md_partner`, `id_shop`), 
	KEY `id_shop` (`id_shop`)
) ENGINE='._MYSQL_ENGINE_.' DEFAULT CHARSET=utf8 ;';


foreach ($sql as $query) {
    if (Db::getInstance()->execute($query) == false) {
        return false;
    }
}
