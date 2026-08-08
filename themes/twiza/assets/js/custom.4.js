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
      var suffix = el.getAttribute('data-suffix') || '';
      var start = null;
      function step(ts) {
        if (start === null) start = ts;
        var p = Math.min(1, (ts - start) / 1500);
        el.textContent = Math.round(target * (1 - Math.pow(1 - p, 3))) + suffix;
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

  /* ---------- Cosmetic wishlist + add-to-cart feedback ----------
     Milestone B replaces this with real ps_wishlist / AJAX add-to-cart. */
  function cosmeticActions() {
    var home = document.querySelector('.twiza-home');
    if (!home) return;
    home.addEventListener('click', function (e) {
      var w = e.target.closest && e.target.closest('[data-wish]');
      if (w) { e.preventDefault(); w.classList.toggle('active'); return; }

      var a = e.target.closest && e.target.closest('[data-add]');
      if (a && !a.getAttribute('href')) {
        // Only intercept placeholder buttons, never real product links.
        if (a.classList.contains('added')) return;
        var original = a.innerHTML;
        a.classList.add('added');
        a.innerHTML = '✓ ' + (a.getAttribute('data-added-label') || 'Ajouté');
        setTimeout(function () {
          a.classList.remove('added');
          a.innerHTML = original;
        }, 1500);
      }
    });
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
    var rails = [].slice.call(document.querySelectorAll('.twiza-univers .usel__rail'));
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

  ready(function () {
    sbw();
    counters();
    cosmeticActions();
    stickyHeader();
    mobileMenu();
    heroSlider();
    smoothAnchors();
    scrollReveal();
    coverFrames();
    selRails();
  });
})();
