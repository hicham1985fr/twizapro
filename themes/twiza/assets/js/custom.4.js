/* ============================================================
   TWIZA — Clair · theme interactions
   Loaded on every page; all behaviour is guarded to the homepage
   so it is a no-op elsewhere.
   ============================================================ */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else {
      fn();
    }
  }

  /* ---------- Impact section count-up (scroll-triggered) ---------- */
  function counters() {
    var nums = [].slice.call(document.querySelectorAll('.twiza-home [data-count]'));
    if (!nums.length) return;

    function inView(el, margin) {
      var r = el.getBoundingClientRect();
      var vh = window.innerHeight || 800;
      return r.top < vh - (margin || 0) && r.bottom > 0;
    }
    function run(el) {
      var target = parseInt(el.getAttribute('data-count'), 10) || 0;
      /* the « + » leads the figure in Arabic and trails it in French, so the
         count-up has to rebuild the label from both ends — writing the suffix
         alone put the sign on the wrong side of every animated figure. */
      var prefix = el.getAttribute('data-prefix') || '';
      var suffix = el.getAttribute('data-suffix') || '';
      var start = null;
      function step(ts) {
        if (start === null) start = ts;
        var p = Math.min(1, (ts - start) / 1500);
        el.textContent = prefix + Math.round(target * (1 - Math.pow(1 - p, 3))) + suffix;
        if (p < 1) requestAnimationFrame(step);
      }
      requestAnimationFrame(step);
    }
    function check() {
      nums = nums.filter(function (el) {
        if (inView(el, 60)) { run(el); return false; }
        return true;
      });
    }
    check();
    window.addEventListener('scroll', check, { passive: true });
  }

  /* ---------- Favourites: the heart, and the drawer behind it ----------
     Replaces the cosmetic placeholder that used to toggle a class and forget.
     The store is blockwishlist; the door is twizacontent's `favorites`
     controller (see that file for why we do not talk to blockwishlist's own).

     Three behaviours, one state:
       · a heart anywhere on the page adds or removes, without a reload;
       · the header heart opens the drawer instead of navigating;
       · a guest is not refused — the drawer invites them to sign in.

     Everything repaints from the count and the id list the endpoint returns,
     so two hearts for the same product on one page can never disagree. */
  function favorites() {
    var root = document.getElementById('tw-fav');
    if (!root) return;

    var endpoint = root.getAttribute('data-fav-url');
    var token = root.getAttribute('data-fav-token');
    if (!endpoint) return;

    var panel = root.querySelector('.tw-fav__panel');
    var body = root.querySelector('[data-fav-body]');
    var countEl = root.querySelector('[data-fav-count]');
    var badge = document.querySelector('[data-fav-badge]');
    var lastFocus = null;
    var busy = false;

    function call(action, params) {
      var url = endpoint + (endpoint.indexOf('?') === -1 ? '?' : '&') + 'fav_action=' + action;
      var opts = { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } };

      if (params) {
        var fd = new FormData();
        fd.append('fav_token', token);
        Object.keys(params).forEach(function (k) { fd.append(k, params[k]); });
        opts.method = 'POST';
        opts.body = fd;
      }

      return fetch(url, opts).then(function (r) { return r.json(); });
    }

    /* One place decides what a heart looks like. */
    function paint(ids) {
      var set = {};
      (ids || []).forEach(function (id) { set[String(id)] = true; });

      [].slice.call(document.querySelectorAll('[data-wish]')).forEach(function (btn) {
        var id = productIdOf(btn);
        btn.classList.toggle('active', !!(id && set[String(id)]));
        btn.setAttribute('aria-pressed', btn.classList.contains('active') ? 'true' : 'false');
      });
    }

    function setCount(n) {
      [countEl, badge].forEach(function (el) {
        if (!el) return;
        el.textContent = n;
        if (n > 0) { el.removeAttribute('hidden'); } else { el.setAttribute('hidden', ''); }
      });
    }

    function productIdOf(btn) {
      var own = btn.getAttribute('data-wish');
      if (own) return parseInt(own, 10);
      var host = btn.closest('[data-id-product]');
      return host ? parseInt(host.getAttribute('data-id-product'), 10) : 0;
    }

    /* ---- the drawer ---- */

    function refill() {
      return call('drawer').then(function (r) {
        if (!r || !r.ok) return r;
        body.innerHTML = r.html;
        setCount(r.count);
        return r;
      });
    }

    function open() {
      lastFocus = document.activeElement;
      root.removeAttribute('hidden');
      // The class lands on the next frame so the panel has a state to slide from.
      requestAnimationFrame(function () { root.classList.add('is-open'); });
      document.documentElement.classList.add('tw-menu-lock');

      refill().then(function () {
        var first = panel.querySelector('.tw-fav__close');
        if (first) first.focus();
      });
    }

    function close() {
      root.classList.remove('is-open');
      document.documentElement.classList.remove('tw-menu-lock');
      // Wait out the transition before hiding, or it disappears instead of leaving.
      setTimeout(function () { if (!root.classList.contains('is-open')) root.setAttribute('hidden', ''); }, 260);
      if (lastFocus && lastFocus.focus) lastFocus.focus();
    }

    /* The header heart was the only opener until the account dashboard grew a
       « Mes favoris » tile. Delegating from the document means an opener can
       appear on any page — or be re-rendered — without the drawer knowing
       where it sits. */
    document.addEventListener('click', function (e) {
      var trigger = e.target.closest && e.target.closest('#tw-fav-open, [data-fav-open]');
      if (!trigger) return;
      e.preventDefault();
      open();
    });

    root.addEventListener('click', function (e) {
      if (e.target.closest('[data-fav-close]')) { e.preventDefault(); close(); }
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && root.classList.contains('is-open')) close();
    });

    /* ---- the hearts, and the drawer's own remove buttons ---- */

    document.addEventListener('click', function (e) {
      var target = e.target.closest && e.target.closest('[data-wish], [data-fav-remove]');
      if (!target) return;

      e.preventDefault();
      if (busy) return;

      var isRemove = target.hasAttribute('data-fav-remove');
      var id = isRemove ? parseInt(target.getAttribute('data-fav-remove'), 10) : productIdOf(target);
      if (!id) return;

      busy = true;
      target.classList.add('is-busy');

      call('toggle', { id_product: id })
        .then(function (r) {
          if (!r) return;

          /* Not signed in: the drawer says so rather than a dead click. */
          if (r.logged === false) {
            if (!root.classList.contains('is-open')) { open(); } else { refill(); }
            return;
          }

          if (!r.ok) return;

          paint(r.ids);
          setCount(r.count);
          if (root.classList.contains('is-open')) refill();
        })
        .catch(function () { /* offline or a 500: the heart simply does not move */ })
        .then(function () {
          busy = false;
          target.classList.remove('is-busy');
        });
    });

    function sync() {
      return call('state').then(function (r) {
        if (!r || !r.ok) return;
        paint(r.ids);
        setCount(r.count);
      }).catch(function () {});
    }

    /* ---- first paint ----
       Only worth a request when this page has hearts or a badge to fill. */
    if (document.querySelector('[data-wish]') || badge) sync();

    /* ---- and again whenever the grid is rebuilt ----
       Ticking a facet makes ps_facetedsearch replace the whole of
       `#js-product-list` with fresh HTML from the server, and that HTML is
       rendered by Smarty, which knows nothing about this customer's favourites:
       every heart comes back empty. Without this the shopper watches their
       saved pieces un-save themselves when they filter. `updateProductList` is
       the event the facet module emits once the new markup is in the DOM. */
    if (window.prestashop && window.prestashop.on) {
      window.prestashop.on('updateProductList', sync);
    }
  }

  /* ---------- Sticky header (.scrolled when scrollY > 24) ---------- */
  function stickyHeader() {
    var h = document.getElementById('tw-header');
    if (!h) return;
    function onScroll() { h.classList.toggle('scrolled', window.scrollY > 24); }
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
  }

  /* ---------- Mobile menu toggle ---------- */
  function mobileMenu() {
    var header = document.getElementById('tw-header');
    var burger = document.getElementById('tw-burger');
    if (!header || !burger) return;

    /* The drawer scrolls internally (max-height + overflow:auto), but the page
       behind it scrolled too — so a swipe over the open menu moved the site
       under it. `tw-menu-lock` on <html> is what stops that; it is set here
       rather than in CSS because the open state is a class on the header and
       `overflow` has to be applied to the scrolling element itself.
       Every path that changes menu-open goes through sync(), so the lock can
       never be left on with the drawer shut. */
    function sync() {
      var open = header.classList.contains('menu-open');
      burger.setAttribute('aria-expanded', open ? 'true' : 'false');
      document.documentElement.classList.toggle('tw-menu-lock', open);
    }

    burger.addEventListener('click', function (e) {
      e.preventDefault();
      header.classList.toggle('menu-open');
      sync();
    });
    // Close the menu when a link inside it is tapped.
    var nav = header.querySelector('.tw-nav');
    if (nav) {
      nav.addEventListener('click', function (e) {
        if (e.target.closest('a')) { header.classList.remove('menu-open'); sync(); }
      });
    }
    /* Widening past the breakpoint hides the burger and shows the nav inline,
       so a lock left over from a narrow window would freeze a desktop page. */
    window.addEventListener('resize', function () {
      if (window.innerWidth > 1080 && header.classList.contains('menu-open')) {
        header.classList.remove('menu-open');
        sync();
      }
    });
  }

  /* ---------- Hero slider (3 crossfading photos, auto + dots) ---------- */
  function heroSlider() {
    var slider = document.getElementById('tw-hero-slider');
    if (!slider) return;
    var slides = [].slice.call(slider.querySelectorAll('.hero__slide'));
    var dotsWrap = document.getElementById('tw-hero-dots');
    var dots = dotsWrap ? [].slice.call(dotsWrap.querySelectorAll('.hero__dot')) : [];
    if (slides.length < 2) return;

    var i = 0, timer = null;
    var DELAY = 5000;
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function show(n) {
      i = (n + slides.length) % slides.length;
      slides.forEach(function (s, k) { s.classList.toggle('is-active', k === i); });
      dots.forEach(function (d, k) { d.classList.toggle('is-active', k === i); });
    }
    function next() { show(i + 1); }
    function start() { if (!reduce) { stop(); timer = setInterval(next, DELAY); } }
    function stop() { if (timer) { clearInterval(timer); timer = null; } }

    dots.forEach(function (d, k) {
      d.addEventListener('click', function () { show(k); start(); });
    });
    // Pause while hovering the media.
    var media = slider.closest('.hero__media') || slider;
    media.addEventListener('mouseenter', stop);
    media.addEventListener('mouseleave', start);

    show(0);
    start();
  }

  /* ---------- Smooth in-page anchor scrolling (sticky-header aware) ----------
     Enhances our own nav / footer / custom-page links whose target lives on
     the current page (e.g. the footer « Univers » link when already on the
     home page, or the hero CTAs). Cross-page links fall through to a normal
     navigation; on arrival the hash is re-aligned under the header. */
  function smoothAnchors() {
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function headerOffset() {
      var h = document.getElementById('tw-header');
      return (h ? h.getBoundingClientRect().height : 0) + 14;
    }
    function scrollToTarget(target, smooth) {
      var top = target.getBoundingClientRect().top + window.pageYOffset - headerOffset();
      if (top < 0) top = 0;
      window.scrollTo({ top: top, behavior: (smooth && !reduce) ? 'smooth' : 'auto' });
    }

    document.addEventListener('click', function (e) {
      var a = e.target.closest && e.target.closest('a[href]');
      if (!a) return;
      // Only enhance our own chrome / custom pages — never generic shop widgets.
      if (!a.closest('.twiza-home, .tw-footer, #tw-header')) return;
      var raw = a.getAttribute('href');
      if (!raw || (raw.charAt(0) === '#' && raw.length < 2)) return; // bare "#"
      var url;
      try { url = new URL(a.href, window.location.href); } catch (err) { return; }
      if (url.hash.length < 2) return;
      var target = document.getElementById(decodeURIComponent(url.hash.slice(1)));
      if (!target) return; // anchor lives on another page → let the browser navigate
      // Hijack only same-page anchors and the site-root footer anchors
      // (base_url#x resolves to "/"); links to a *specific* other document
      // fall through to a normal navigation.
      var linkPath = url.pathname;
      var samePage = (linkPath === window.location.pathname && url.search === window.location.search);
      var rootAnchor = (linkPath === '/' || linkPath === '');
      if (!samePage && !rootAnchor) return;
      e.preventDefault();
      scrollToTarget(target, true);
      if (history.pushState) history.pushState(null, '', url.hash);
      // Keyboard focus without a second jump.
      if (target.getAttribute('tabindex') === null) target.setAttribute('tabindex', '-1');
      target.focus({ preventScroll: true });
    }, false);

    // Deep-linked with a hash already in the URL → re-align under the header.
    if (window.location.hash.length > 1) {
      var t = document.getElementById(decodeURIComponent(window.location.hash.slice(1)));
      if (t) setTimeout(function () { scrollToTarget(t, false); }, 60);
    }
  }

  /* ---------- Scroll-reveal (fade + rise on first view) ----------
     Reveal classes are added HERE (never in the markup) so content is always
     visible if JS is disabled. No-op under reduced-motion or without IO. */
  function scrollReveal() {
    var scope = document.querySelector('.twiza-home');
    if (!scope) return;
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduce || !('IntersectionObserver' in window)) return;

    var BLOCKS = '.hero__text,.hero__media,.section-head,' +
      '.tm-terr__text,.tm-terr__media,.tm-vs__text,.tm-vs__info,.vision,' +
      '.cl-hero__text,.cl-hero__media,.cl-whyban,.cl-repfoot,.cl-band,' +
      '.tp-hero__inner,.tp-feature,.tp-shopcta,.tp-figure,.tp-history__grid,.tp-fil2banner';
    var CARDS = '.uni,.tm-step,.stat,.tstep,.plogo,.profile,' +
      '.cl-stat,.cl-prob,.cl-pillar,.cl-mini,.cooperativemaker-card,' +
      '.tp-gcard,.tp-fil2c,.tp-step';

    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (en.isIntersecting) { en.target.classList.add('is-in'); io.unobserve(en.target); }
      });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });

    var vh = window.innerHeight || 800;
    function tag(selector, isCard) {
      [].slice.call(scope.querySelectorAll(selector)).forEach(function (el) {
        if (el.classList.contains('tw-reveal')) return;
        // Already on screen at load → leave visible (no flash-of-hidden-content);
        // only below-the-fold blocks get the reveal-on-scroll treatment.
        var r = el.getBoundingClientRect();
        if (r.top < vh * 0.9 && r.bottom > 0) return;
        el.classList.add('tw-reveal');
        if (isCard) {
          el.classList.add('tw-reveal--card');
          // Stagger within the element's own parent (grid cascade). Earlier
          // siblings are already tagged, so their count gives this item's index.
          var idx = [].slice.call(el.parentNode.children).filter(function (c) {
            return c.classList && c.classList.contains('tw-reveal--card');
          }).indexOf(el);
          if (idx > 0) el.style.transitionDelay = Math.min(idx, 6) * 70 + 'ms';
        }
        io.observe(el);
      });
    }
    tag(BLOCKS, false);
    tag(CARDS, true);
  }

  /* ---------- Product cover: fill the frame (object-fit:cover) ----------
     Classic core JS swaps the cover <img> at runtime and injects an inline
     `height:auto !important` — which CSS (even !important) can't beat. So we
     enforce cover styling inline via JS, and re-apply through a MutationObserver
     because classic re-renders .product-cover on every thumbnail change. */
  function coverFrames() {
    var covers = document.querySelectorAll('#product .product-cover');
    if (!covers.length) return;

    function fill(root) {
      var imgs = root.querySelectorAll('img');
      for (var i = 0; i < imgs.length; i++) {
        var img = imgs[i];
        if (img.classList.contains('js-thumb')) continue; // thumbnails keep their own frame
        img.style.setProperty('width', '100%', 'important');
        img.style.setProperty('height', '100%', 'important');
        img.style.setProperty('object-fit', 'cover', 'important');
        img.style.setProperty('object-position', 'center', 'important');
        img.style.setProperty('display', 'block', 'important');
      }
    }

    [].slice.call(covers).forEach(function (cover) {
      fill(cover);
      if (!('MutationObserver' in window)) return;
      var obs = new MutationObserver(function () {
        obs.disconnect();          // ignore our own writes → no feedback loop
        fill(cover);
        obs.observe(cover, opts);
      });
      var opts = { childList: true, subtree: true, attributes: true, attributeFilter: ['src', 'style', 'class'] };
      obs.observe(cover, opts);
    });
  }

  /* ---------- « Sélection d'exception » product rails ----------
     The rails hide their scrollbar, so they need visible controls. Each button
     advances by whole cards rather than a fixed pixel step, so a click always
     lands on a card edge and agrees with the rail's scroll-snap.

     RTL: scrollLeft counts DOWN from 0 into negative numbers when direction is
     rtl (Chrome, Firefox, Safari all agree on this now), so the arithmetic uses
     the distance from the start rather than the raw value, and the step is
     signed by the direction.                                                  */
  function selRails() {
    var rails = [].slice.call(document.querySelectorAll('.twiza-home .usel__rail'));
    if (!rails.length) return;

    rails.forEach(function (rail) {
      var track = rail.querySelector('.usel__track');
      var navs = [].slice.call(rail.querySelectorAll('.usel__nav'));
      if (!track || !navs.length) return;

      var sign = getComputedStyle(track).direction === 'rtl' ? -1 : 1;

      function step() {
        var card = track.querySelector('.uprod');
        if (!card) return track.clientWidth;
        var gap = parseFloat(getComputedStyle(track).columnGap || getComputedStyle(track).gap) || 0;
        var one = card.getBoundingClientRect().width + gap;
        // as many whole cards as the rail can show, at least one
        return Math.max(1, Math.floor(track.clientWidth / one)) * one;
      }

      function sync() {
        var max = track.scrollWidth - track.clientWidth;
        // scrollable at all? if not, the rail needs no controls
        if (max <= 1) {
          navs.forEach(function (b) { b.disabled = true; });
          rail.classList.remove('is-ready');
          return;
        }
        rail.classList.add('is-ready');
        var pos = Math.abs(track.scrollLeft);
        navs.forEach(function (b) {
          var dir = parseInt(b.getAttribute('data-usel-dir'), 10);
          b.disabled = dir < 0 ? pos <= 1 : pos >= max - 1;
        });
      }

      navs.forEach(function (b) {
        b.addEventListener('click', function () {
          var dir = parseInt(b.getAttribute('data-usel-dir'), 10);
          track.scrollBy({ left: dir * sign * step(), behavior: 'smooth' });
        });
      });

      var tick;
      track.addEventListener('scroll', function () {
        // scroll fires in bursts; settle before reading the ends
        clearTimeout(tick);
        tick = setTimeout(sync, 80);
      }, { passive: true });

      window.addEventListener('resize', function () { clearTimeout(tick); tick = setTimeout(sync, 120); });
      // the cards carry lazy images, so the rail's width grows as they land
      [].slice.call(track.querySelectorAll('img')).forEach(function (img) {
        if (!img.complete) img.addEventListener('load', sync, { once: true });
      });
      sync();
    });
  }

  /* ---------- --sbw: how much width the vertical scrollbar takes ----------
     The full-bleed sections break out of their container with
     `calc(50% - 50vw + var(--sbw)/2)`; without the last term they overhang by
     half a scrollbar and the whole page scrolls sideways. See the note on the
     `.twiza-home .section` rule in twiza.4.css.

     `scrollbar-gutter:stable` (also in that file) keeps the gutter reserved
     whether or not the page is long enough to need it, so this measurement is
     a constant per zoom level rather than something that flips mid-page.
     The same function runs from an inline <head> script (_partials/head.tpl)
     so the value is right at FIRST PAINT — running it only from here, at the
     bottom of <body>, would show the scrollbar and then take it away. */
  function sbw() {
    var d = document.documentElement;
    var w = window.innerWidth - d.clientWidth;
    // Guard against nonsense while the layout is mid-flight, and against the
    // page having its own scroll container: a scrollbar is never 40px.
    d.style.setProperty('--sbw', (w > 0 && w < 40 ? w : 0) + 'px');
  }

  sbw();
  // zooming changes the CSS-px width of the scrollbar, and resize is how that
  // reaches us
  window.addEventListener('resize', sbw, { passive: true });

  /* ---------- « Ajouté au panier » — a toast, not a full-screen modal ----------
     The 13 August Marketplace brief asks for « une confirmation courte » that
     leaves the shopper on the listing. What ships instead is classic's
     blockcart modal: a dialog over the whole page with an image, a subtotal and
     two buttons, which on a card grid means the shopper adds one piece and then
     has to dismiss a page-sized interruption to add the next. It also lands on
     top of the favourites drawer, so adding from the drawer traps them.

     `prestashop.blockcart.showModal` is a plain property on the prestashop
     global — core assigns it and ps_shoppingcart calls it with the rendered
     modal HTML. Replacing the function is therefore the whole intervention: no
     template override, no core edit, and the moment this theme stops replacing
     it the stock modal is back. The response HTML is still the source of truth
     for what to say — the name and the thumbnail are read out of it. */
  function cartToast() {
    if (!window.prestashop) return;

    var rtl = document.documentElement.getAttribute('dir') === 'rtl';
    var host = null;
    var timer = null;

    function box() {
      if (host) return host;
      host = document.createElement('div');
      host.className = 'tw-toast';
      host.setAttribute('role', 'status');
      host.setAttribute('aria-live', 'polite');
      document.body.appendChild(host);
      return host;
    }

    function hide() {
      if (!host) return;
      host.classList.remove('is-open');
    }

    function show(html) {
      /* Parsed inertly: an HTML document built this way does not run scripts,
         load the <img> or fire any handler, so nothing in the response can act
         on us — we only read two fields out of it. */
      var doc = new DOMParser().parseFromString(String(html || ''), 'text/html');
      var nameEl = doc.querySelector('.product-name');
      var imgEl = doc.querySelector('img.product-image');
      var name = nameEl ? nameEl.textContent.trim() : '';
      var src = imgEl ? imgEl.getAttribute('src') : '';

      var cartLink = document.querySelector('.tw-cart-link');
      var cartUrl = cartLink ? cartLink.getAttribute('href') : '';

      var el = box();
      el.innerHTML = ''
        + (src ? '<img class="tw-toast__img" src="' + src.replace(/"/g, '&quot;') + '" alt="">' : '')
        + '<div class="tw-toast__txt">'
        + '<strong class="tw-toast__title">' + (rtl ? 'أُضيف إلى السلة' : 'Ajouté au panier') + '</strong>'
        + (name ? '<span class="tw-toast__name" dir="auto"></span>' : '')
        + '</div>'
        + (cartUrl ? '<a class="tw-toast__cta" href="' + cartUrl.replace(/"/g, '&quot;') + '">'
            + (rtl ? 'عرض السلة' : 'Voir le panier') + '</a>' : '')
        + '<button class="tw-toast__close" type="button" aria-label="'
        + (rtl ? 'إغلاق' : 'Fermer') + '">&times;</button>';

      /* The name goes in as text, never as markup: it is shop data, but it is
         the one field here an editor can put anything into. */
      if (name) el.querySelector('.tw-toast__name').textContent = name;

      el.querySelector('.tw-toast__close').addEventListener('click', hide);

      requestAnimationFrame(function () { el.classList.add('is-open'); });

      clearTimeout(timer);
      timer = setTimeout(hide, 4500);
    }

    window.prestashop.blockcart = window.prestashop.blockcart || {};
    window.prestashop.blockcart.showModal = show;
  }

  /* ---------------------------------------------------------------
     Filter toggle — brief « Améliorations design de la Marketplace » pt.5.
     « Afficher les filtres » renders at every breakpoint (see
     catalog/_partials/products-top.tpl). The boundary is 768px, not 992:
     classic binds the same button to its own drawer by toggling
     hidden-sm-down, which only bites below 768px. Below that we stay out of
     the way; from 768px up there is no drawer — the sidebar is simply always
     there — so we collapse it and let the gallery run the full width. Guard
     at 992 instead and the button is dead between 768 and 991, where our
     handler declines and classic's class toggle is inert.
     The label follows the state AND the viewport, so it never lies: below
     768px the drawer is closed at rest, so the button offers to open it.
     --------------------------------------------------------------- */
  function filterToggle() {
    if (!document.querySelector('#search_filter_toggler.tw-ctrlbar__filters')) return;

    var DESKTOP = '(min-width: 768px)';

    function isDesktop() {
      return window.matchMedia && window.matchMedia(DESKTOP).matches;
    }

    /* The button is looked up on every call, never kept: ps_facetedsearch
       replaces the whole of #js-product-list-top — this button included — at
       every filter click. A listener on the element itself died with it, and
       the replacement came back reading « Afficher les filtres » over an open
       column, with nothing behind it. Hence the delegated click below, and the
       repaint on `updateProductList`. */
    function paint() {
      var btn = document.getElementById('search_filter_toggler');
      if (!btn) return;
      var label = btn.querySelector('.tw-ctrlbar__filters-label');
      // below 768px the sidebar is classic's drawer, closed at rest, so the
      // button always offers to open it; from 768px up it tracks our own state
      var open = isDesktop() && !document.body.classList.contains('tw-filters-off');
      if (label) label.textContent = (open ? btn.getAttribute('data-label-hide') : btn.getAttribute('data-label-show')) || '';
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    document.addEventListener('click', function (e) {
      if (!e.target.closest || !e.target.closest('#search_filter_toggler.tw-ctrlbar__filters')) return;
      if (!isDesktop()) return;            // leave the mobile drawer to classic
      document.body.classList.toggle('tw-filters-off');
      paint();
    });

    if (window.prestashop && window.prestashop.on) {
      window.prestashop.on('updateProductList', function () { setTimeout(paint, 0); });
    }

    // a resize across the breakpoint must not strand the page with a hidden
    // sidebar and a mobile drawer that never knew about it
    window.addEventListener('resize', function () {
      if (!isDesktop()) {
        document.body.classList.remove('tw-filters-off');
      }
      paint();
    });

    paint();
  }

  /* ---------------------------------------------------------------
     Facet accordions — mockup ex_twiza.jpeg (2026-10-02).
     The template (themes/twiza/modules/ps_facetedsearch/…/facets.tpl) renders
     each facet title as a <button aria-expanded aria-controls> and the list
     with `hidden` when closed: open at rest are the first three facets and any
     facet holding a ticked value. This only does the clicking — and the
     REMEMBERING: every filter click makes ps_facetedsearch swap #search_filters
     for freshly rendered HTML, which knows nothing of what the visitor opened
     or closed. The choices are kept per facet name, for this page view, and put
     back after each swap — except that a facet with an active value is never
     closed by a memory, so a ticked box cannot hide.
     Delegated, for the same reason as filterToggle: the buttons are replaced.
     --------------------------------------------------------------- */
  function facetAccordion() {
    if (!document.querySelector('#search_filters .tw-facet__toggle')) return;
    var chosen = {};   // facet name → true (open) / false (closed)

    /* A shelf's « Catégorie » block (its siblings) is drawn from a module
       variable that the faceted search's re-render does not have, so it comes
       back missing after the first filter click. Kept from the first render
       and put back at the top of the panel. See facets.tpl. */
    var shelves = document.querySelector('#search_filters .tw-facet--shelves');
    var shelvesHtml = shelves ? shelves.outerHTML : '';

    function keepShelves() {
      if (!shelvesHtml || document.querySelector('#search_filters .tw-facet--shelves')) return;
      var head = document.querySelector('#search_filters .tw-facets__head');
      if (head) head.insertAdjacentHTML('afterend', shelvesHtml);
    }

    function set(section, open) {
      var btn = section.querySelector('.tw-facet__toggle');
      var list = btn && document.getElementById(btn.getAttribute('aria-controls'));
      if (!btn || !list) return;
      section.classList.toggle('is-open', open);
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (open) list.removeAttribute('hidden'); else list.setAttribute('hidden', '');
    }

    function restore() {
      keepShelves();
      document.querySelectorAll('#search_filters .tw-facet').forEach(function (section) {
        var name = section.getAttribute('data-name');
        if (!Object.prototype.hasOwnProperty.call(chosen, name)) return;
        set(section, chosen[name] || section.classList.contains('has-active'));
      });
    }

    document.addEventListener('click', function (e) {
      var btn = e.target.closest && e.target.closest('#search_filters .tw-facet__toggle');
      if (!btn) return;
      var section = btn.closest('.tw-facet');
      var open = btn.getAttribute('aria-expanded') !== 'true';
      chosen[section.getAttribute('data-name')] = open;
      set(section, open);
    });

    if (window.prestashop && window.prestashop.on) {
      window.prestashop.on('updateProductList', function () { setTimeout(restore, 0); });
    }
  }
  // A CARD SHOWS UP TO TWO PILLS — BUT NEVER A CLIPPED ONE.
  // The module sends two (BadgeDisplayService::CARD_MAX = 2) and the CSS lets
  // two through. Two short ones (« Hanbel » « Tissé ») fit every width; two
  // long ones (« Produit du terroir » « Style traditionnel ») do not fit on a
  // phone, and a pill cut mid-word is why the card went down to one before.
  // So a pill that would not fit WHOLE is hidden, measured per card, per width.
  // The first pill is never hidden: one clipped word beats an empty row.
  function badgeFit() {
    function fit() {
      document.querySelectorAll('.product .tw-badges__list').forEach(function (list) {
        var pills = list.children;
        for (var i = 0; i < pills.length; i++) pills[i].classList.remove('tw-badge--nofit');
        var box = list.getBoundingClientRect();
        for (var j = 1; j < pills.length; j++) {
          var r = pills[j].getBoundingClientRect();
          if (r.width && (r.right > box.right + 0.5 || r.left < box.left - 0.5)) {
            pills[j].classList.add('tw-badge--nofit');
          }
        }
      });
    }
    var tick;
    fit();
    window.addEventListener('resize', function () { clearTimeout(tick); tick = setTimeout(fit, 120); }, { passive: true });
    if (window.prestashop && window.prestashop.on) window.prestashop.on('updateProductList', function () { setTimeout(fit, 0); });
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(fit);
  }

  ready(function () {
    sbw();
    counters();
    favorites();
    cartToast();
    stickyHeader();
    mobileMenu();
    heroSlider();
    smoothAnchors();
    scrollReveal();
    coverFrames();
    selRails();
    filterToggle();
    facetAccordion();
    badgeFit();
  });
})();
