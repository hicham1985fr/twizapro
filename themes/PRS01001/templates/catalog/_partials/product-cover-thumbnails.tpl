{**
 * 2007-2017 PrestaShop
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License 3.0 (AFL-3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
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
 * @author    PrestaShop SA <contact@prestashop.com>
 * @copyright 2007-2017 PrestaShop SA
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 * International Registered Trademark & Property of PrestaShop SA
 *}
{assign var='imgCount' value=count($product.images)}

<div class="images-container js-images-container">
  {block name='product_cover'}
    <div class="product-cover product-cover-slider">
      {if $product.default_image}
        <img
          class="js-qv-product-cover img-fluid zoom-product lazyload"
          data-zoom-image="{$product.default_image.bySize.large_default.url|escape:'htmlall':'UTF-8'}"
          data-src="{$product.default_image.bySize.large_default.url|escape:'htmlall':'UTF-8'}"
          src="{$urls.img_url|escape:'htmlall':'UTF-8'}megnor/home_default_loading.gif"
          height="{$product.default_image.bySize.large_default.height|escape:'htmlall':'UTF-8'}"
          width="{$product.default_image.bySize.large_default.width|escape:'htmlall':'UTF-8'}"
          {if !empty($product.default_image.legend)}
            alt="{$product.default_image.legend|escape:'htmlall':'UTF-8'}"
            title="{$product.default_image.legend|escape:'htmlall':'UTF-8'}"
          {else}
            alt="{$product.name|escape:'htmlall':'UTF-8'}"
          {/if}
          loading="lazy"
        >
        <div class="layer hidden-sm-down" data-toggle="modal" data-target="#product-modal">
          <i class="material-icons zoom-in">&#xE8FF;</i>
        </div>
      {else}
        <img
          class="img-fluid lazyload"
          data-src="{$urls.no_picture_image.bySize.large_default.url|escape:'htmlall':'UTF-8'}"
          src="{$urls.img_url|escape:'htmlall':'UTF-8'}megnor/home_default_loading.gif"
          height="{$urls.no_picture_image.bySize.large_default.height|escape:'htmlall':'UTF-8'}"
          width="{$urls.no_picture_image.bySize.large_default.width|escape:'htmlall':'UTF-8'}"
          loading="lazy"
        >
      {/if}

      {if $imgCount > 1}
        <button class="pcover-arrow pcover-prev" type="button" aria-label="Previous image">&#10094;</button>
        <button class="pcover-arrow pcover-next" type="button" aria-label="Next image">&#10095;</button>
        <div class="pcover-dots">
          {foreach from=$product.images item=image key=k}
            <span class="pcover-dot{if $image.id_image == $product.default_image.id_image} active{/if}" data-index="{$k}"></span>
          {/foreach}
        </div>
      {/if}
    </div>
  {/block}

  {block name='product_images'}
    {* Thumbnails hidden from view but kept in DOM so existing JS click handlers work *}
    <div class="js-qv-mask mask pcover-thumbs-hidden" aria-hidden="true">
      <ul id="additional-carousel" class="product_list grid row gridcount additional-image-slider">
        {foreach from=$product.images item=image}
          <li class="thumb-container product_item col-xs-12 col-sm-6 col-md-4 col-lg-3">
            <a href="javascript:void(0)" class="elevatezoom-gallery {if $image.id_image == $product.default_image.id_image}active{/if}"
               data-image="{$image.bySize.large_default.url|escape:'htmlall':'UTF-8'}"
               data-zoom-image="{$image.bySize.large_default.url|escape:'htmlall':'UTF-8'}">
              <img
                class="thumb js-thumb lazyload {if $image.id_image == $product.default_image.id_image} selected js-thumb-selected {/if}"
                data-image-medium-src="{$image.bySize.large_default.url|escape:'htmlall':'UTF-8'}"
                data-image-large-src="{$image.bySize.large_default.url|escape:'htmlall':'UTF-8'}"
                data-src="{$image.bySize.home_default.url|escape:'htmlall':'UTF-8'}"
                src="{$urls.img_url|escape:'htmlall':'UTF-8'}megnor/home_default_loading.gif"
                alt="{$image.legend|escape:'htmlall':'UTF-8'}"
                title="{$image.legend|escape:'htmlall':'UTF-8'}"
                width="{$product.default_image.bySize.cart_default.width|escape:'htmlall':'UTF-8'}"
                height="{$product.default_image.bySize.cart_default.height|escape:'htmlall':'UTF-8'}"
                itemprop="image"
              >
            </a>
          </li>
        {/foreach}
      </ul>
    </div>
  {/block}
</div>
{hook h='displayAfterProductThumbs'}

<script>
(function () {
  'use strict';

  var autoInterval = null;
  var currentIndex = 0;

  function initProductSlider() {
    var thumbs = document.querySelectorAll('.pcover-thumbs-hidden .js-thumb');
    var dots   = document.querySelectorAll('.pcover-dots .pcover-dot');

    if (!thumbs || thumbs.length <= 1) return;

    /* find starting index (the pre-selected image) */
    for (var i = 0; i < thumbs.length; i++) {
      if (thumbs[i].classList.contains('selected')) {
        currentIndex = i;
        break;
      }
    }

    function goTo(index) {
      currentIndex = ((index % thumbs.length) + thumbs.length) % thumbs.length;

      /* Directly swap the cover image src from the thumb data attributes.
         We do NOT call thumbs[currentIndex].click() because the hidden thumb
         container (display:none) is never lazy-loaded — its src stays as the
         tiny loading placeholder gif.  The click chain would therefore pass
         that placeholder to elevatezoom, which resizes/wraps the cover image
         to match the placeholder's tiny intrinsic dimensions.
         Reading data-image-medium-src directly bypasses that chain entirely. */
      var newSrc  = thumbs[currentIndex].getAttribute('data-image-medium-src') ||
                    thumbs[currentIndex].getAttribute('data-image-large-src');
      var zoomSrc = thumbs[currentIndex].getAttribute('data-image-large-src') || newSrc;

      var coverImg = document.querySelector('.product-cover .js-qv-product-cover');
      if (coverImg && newSrc) {
        coverImg.src = newSrc;
        /* Keep data-zoom-image in sync so elevatezoom loads the right source */
        if (zoomSrc) { coverImg.setAttribute('data-zoom-image', zoomSrc); }
        /* Remove lazysizes class so it never overwrites our src later */
        coverImg.classList.remove('lazyload');
        coverImg.classList.add('lazyloaded');

        /* Tell ezPlus about the new image so the hover zoom shows the correct
           image instead of always zooming the original product cover.
           swaptheimage(small, large) preloads the large image for zoom and
           updates the zoom window background — it does NOT override coverImg.src
           (that line is commented out in ezPlus), so there is no conflict. */
        if (window.jQuery) {
          var $zoom = jQuery('.zoom-product');
          if ($zoom.length && $zoom.data('ezPlus')) {
            $zoom.data('ezPlus').swaptheimage(newSrc, zoomSrc);
          }
        }

        /* elevatezoom's swapAction() re-writes inline position/width/height on
           the img and its .zoomWrapper parent immediately after this runs.
           We schedule a reset to fire after elevatezoom finishes. */
        function resetCoverSize() {
          var parent = coverImg.parentElement;
          if (parent && /zoomWrapper|zoomPad/i.test(parent.className || '')) {
            parent.style.setProperty('width',   '100%',  'important');
            parent.style.setProperty('height',  'auto',  'important');
            parent.style.setProperty('float',   'none',  'important');
            parent.style.setProperty('display', 'block', 'important');
          }
          coverImg.style.removeProperty('position');
          coverImg.style.setProperty('width',   '100%',  'important');
          coverImg.style.setProperty('height',  'auto',  'important');
          coverImg.style.setProperty('display', 'block', 'important');
        }
        setTimeout(resetCoverSize, 0);
        setTimeout(resetCoverSize, 50);
      }

      /* Keep .selected / .js-thumb-selected in sync for PS listeners */
      for (var i = 0; i < thumbs.length; i++) {
        thumbs[i].classList.toggle('selected',          i === currentIndex);
        thumbs[i].classList.toggle('js-thumb-selected', i === currentIndex);
      }

      /* sync dots */
      for (var d = 0; d < dots.length; d++) {
        dots[d].classList.toggle('active', d === currentIndex);
      }
    }

    function restartAuto() {
      clearInterval(autoInterval);
      autoInterval = setInterval(function () {
        goTo(currentIndex + 1);
      }, 4000);
    }

    /* prev / next arrows */
    var prevBtn = document.querySelector('.pcover-prev');
    var nextBtn = document.querySelector('.pcover-next');
    if (prevBtn) {
      prevBtn.addEventListener('click', function (e) {
        e.stopPropagation();
        goTo(currentIndex - 1);
        restartAuto();
      });
    }
    if (nextBtn) {
      nextBtn.addEventListener('click', function (e) {
        e.stopPropagation();
        goTo(currentIndex + 1);
        restartAuto();
      });
    }

    /* dot clicks */
    for (var d = 0; d < dots.length; d++) {
      (function (di) {
        dots[di].addEventListener('click', function (e) {
          e.stopPropagation();
          goTo(di);
          restartAuto();
        });
      })(d);
    }

    /* Pause autoplay while the user hovers over the cover image area,
       so the zoom interaction is not interrupted by an auto-advance. */
    var coverContainer = document.querySelector('.product-cover-slider');
    if (coverContainer) {
      coverContainer.addEventListener('mouseenter', function () {
        clearInterval(autoInterval);
        autoInterval = null;
      });
      coverContainer.addEventListener('mouseleave', function () {
        restartAuto();
      });
    }

    /* re-init on PrestaShop product variant change */
    if (window.prestashop) {
      prestashop.on('updatedProduct', function () {
        clearInterval(autoInterval);
        setTimeout(function () {
          thumbs   = document.querySelectorAll('.pcover-thumbs-hidden .js-thumb');
          dots     = document.querySelectorAll('.pcover-dots .pcover-dot');
          currentIndex = 0;
          for (var i = 0; i < thumbs.length; i++) {
            if (thumbs[i].classList.contains('selected')) { currentIndex = i; break; }
          }
          restartAuto();
        }, 300);
      });
    }

    restartAuto();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initProductSlider);
  } else {
    initProductSlider();
  }
})();
</script>
