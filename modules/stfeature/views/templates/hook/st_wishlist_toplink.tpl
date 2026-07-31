{* 
* @Module Name: CP Feature
* @Website: http://www.coderplace.com - prestashop template provider
* @author Coderplacethemes <support@coderplace.com>
* @copyright  2010-2019 Coderplacethemes
* @description: CP feature for prestashop 1.7: ajax cart, review, compare, wishlist at product list 
*}

<div class="head-wishlist">
    <a
      class="ap-btn-wishlist"
      href="{$wishlist_link}"
      title="{l s='Wishlist' mod='stfeature'}"
      rel="nofollow"
    >
    	<i class="material-icons">&#xE87E;</i>
	    <span>{l s='Wishlist' mod='stfeature'}</span>      
    </a>
    <span class="ap-total-wishlist" data-total-wishlist="{$wishlist_count}">{$wishlist_count}</span>
</div> 

