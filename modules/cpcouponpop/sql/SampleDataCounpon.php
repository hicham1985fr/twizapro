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

class SampleDataCounpon
{
	public function initData()
	{
		$return = true;
		$languages = Language::getLanguages(true);
		$id_shop = Configuration::get('PS_SHOP_DEFAULT');
		
		$return &= Db::getInstance()->Execute('INSERT IGNORE INTO `'._DB_PREFIX_.'cpcouponpop` (`id_cpcouponpop`, `cookies_time`, `active`) VALUES 
		(1, 1, 1);
		');
		
		$return &= Db::getInstance()->Execute('INSERT IGNORE INTO `'._DB_PREFIX_.'cpcouponpop_shop` (`id_cpcouponpop`, `id_shop`, `cookies_time`, `active`) VALUES 
		(1, "'.$id_shop.'", 1, 1);
		');
		
		$text = '<div class="innerbox-newsletter"><h3 class="newsletter_title">Get 50% Off</h3><div class="newsletter-text"><p>On your first purchase</p></div></div>';
		
		foreach ($languages as $language)
		{
			$return &= Db::getInstance()->Execute('INSERT IGNORE INTO `'._DB_PREFIX_.'cpcouponpop_lang` (`id_cpcouponpop`, `id_shop`, `id_lang`, `content`, `background`) VALUES 
			(1, "'.$id_shop.'", "'.$language['id_lang'].'", \''.$text.'\', "newsletter-banner.jpg");
			');
		}
		return $return;
	}
}
?>