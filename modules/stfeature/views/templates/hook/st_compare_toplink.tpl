{* 
* @Module Name: CP Feature
* @Website: http://www.coderplace.com - prestashop template provider
* @author Coderplacethemes <support@coderplace.com>
* @copyright  2010-2019 Coderplacethemes
* @description: CP feature for prestashop 1.7: ajax cart, review, compare, wishlist at product list 
*}

<div class="head-compare">
    <a
      class="ap-btn-compare"
      href="{$compare_link}"
      title="{l s='Compare' mod='stfeature'}"
      rel="nofollow"
    >
      <i class="material-icons">&#xE863;</i>
      <span>{l s='Compare' mod='stfeature'}</span>    
    </a>    
    <span class="ap-total-compare ap-total">{$compare_count}</span>
</div>