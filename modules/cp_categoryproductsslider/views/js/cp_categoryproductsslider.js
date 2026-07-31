
/**
* 2007-2017 PrestaShop
*
* NOTICE OF LICENSE
*
* This source file is subject to the Academic Free License (AFL 3.0)
* that is bundled with this package in the file LICENSE.txt.
* It is also available through the world-wide-web at this URL:
* http://opensource.org/licenses/afl-3.0.php
* If you did not receive a copy of the license and are unable to
* obtain it through the world-wide-web, please send an email
* to license@prestashop.com so we can send you a copy immediately.
*
* DISCLAIMER
*
* Do not edit or add to this file if you wish to upgrade PrestaShop to newer
* versions in the future. If you wish to customize PrestaShop for your
* needs please refer to http://www.prestashop.com for more information.
*
*  @author    PrestaShop SA <contact@prestashop.com>
*  @copyright 2007-2017 PrestaShop SA
*  @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
*  International Registred Trademark & Property of PrestaShop SA
*/
function addfl(){
this.$owlItems.removeClass('first last');
this.$owlItems.eq(this.currentItem).addClass('first');
this.$owlItems.eq(this.currentItem + (this.owl.visibleItems.length - 1)).addClass('last');
} 


$(document).ready(function(){
	var catid_array = [];
	$('#cpcategorytabs .product_slider_grid').each(function(){
		var catid = $(this).data('catid');
		var owlcarouselid = $('#cpcategory' + catid + '-carousel');
		
		owlcarouselid.owlCarousel({
			items : 5, //10 items above 1000px browser width
			itemsDesktop : [1449,5], 
			itemsDesktopSmall : [1199,4], 
			itemsTablet: [991,3], 
			itemsMobile : [767,2],
			afterAction: addFirstLastClass,			
		});	
		$('#tab_' + catid + ' .cpcategory_next').click(function(){
			owlcarouselid.trigger('owl.next');
		})
		$('#tab_' + catid + ' .cpcategory_prev').click(function(){
			owlcarouselid.trigger('owl.prev');
		});		
	});	
});


$(document).ready(function () {

	"use strict";
	$('#cpcategorytabs .product_slider_grid').each(function(){					 
		var size_li_cate = $(this).children("article.product_item").size();
		var a= 5;

		$(this).find('article.product_item:lt('+a+')').fadeIn('slow');

	    var idd = $(this).attr("id");

	    $('#' + idd).find('article.loadmore .gridcount').click(function () {

		if(a==size_li_cate){								 			
			$('#' + idd).find('article.loadmore .gridcount').hide();
			$('#' + idd).find('article.loadmore .cp-message').show();
		}else{
			a= (a+5 <= size_li_cate) ? a+5 : size_li_cate;
	        $('#' + idd).find('article.product_item:lt('+a+')').fadeIn('slow');	
		}
	    });	
    });	
});
