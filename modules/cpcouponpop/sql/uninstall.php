<?php
/**
 * 2010-2019 Coderplacethemes
 *
 * NOTICE OF LICENSE
 *
 * DISCLAIMER
 *
 *  @Module Name: CP CouponPop Module
 *  @author    coderplace <support@coderplace.com>
 *  @copyright 2010-2019 coderplace
 *  @license   http://www.coderplace.com - prestashop template provider
 */

/**
* In some cases you should not drop the tables.
* Maybe the merchant will just try to reset the module
* but does not want to loose all of the data associated to the module.
*/

$sql = array();
$sql[] = 'DROP TABLE IF EXISTS `'._DB_PREFIX_.'cpcouponpop_lang`';
$sql[] = 'DROP TABLE IF EXISTS `'._DB_PREFIX_.'cpcouponpop_shop`';
$sql[] = 'DROP TABLE IF EXISTS `'._DB_PREFIX_.'cpcouponpop`';

foreach ($sql as $query)
	if (Db::getInstance()->execute($query) == false)
		return false;
