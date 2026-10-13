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

  /* ---------------------------------------------------------------
     The categories menu as on Etsy (owner, 2026-10-13, header step 2).
     _partials/tw-categories.tpl, opened by « ☰ Catégories » (from 1 024px)
     or the burger (below):
       · from 1 024px, a panel under row 1: the trades in a column; the one
         under the pointer or the focus shows its sub-categories beside it.
         ↑/↓ move through the trades, → (← in Arabic) or Tab enters the
         shown panel;
       · below, a drawer that pushes level by level: a trade slides its
         panel in, « ‹ » slides it back, the focus following each move.
     A dialog by the book either way: aria-modal, Escape / the scrim / « × »
     close it, Tab stays inside, the focus goes back to the opener. The
     main menu of row 2 is copied, as plain links, to the drawer's foot —
     a second ps_mainmenu would repeat its ids.
     --------------------------------------------------------------- */
  function catMenu() {
    var root = document.getElementById('tw-cats');
    var header = document.getElementById('tw-header');
    if (!root || !header) return;
    var dialog = root.querySelector('.tw-cats__dialog');
    var home = root.querySelector('.tw-cats__root');
    var catbtn = document.getElementById('tw-catbtn');
    var burger = document.getElementById('tw-burger');
    var wide = window.matchMedia('(min-width: 1024px)');
    var rtl = document.body.classList.contains('lang-rtl');
    var opener = null;
    var stack = [];          // the drawer's open panels, deepest last
    var timer = null;

    /* the main menu, as plain links, at the drawer's foot */
    var menuList = root.querySelector('[data-cats-menu]');
    if (menuList) {
      header.querySelectorAll('.tw-nav .top-menu > li > a').forEach(function (a) {
        var li = document.createElement('li');
        var copy = document.createElement('a');
        copy.className = 'tw-cats__item';
        copy.href = a.href;
        copy.textContent = a.textContent.trim();
        li.appendChild(copy);
        menuList.appendChild(li);
      });
      if (!menuList.children.length) {
        var foot = menuList.closest('.tw-cats__foot');
        if (foot) foot.querySelector('.tw-cats__h').hidden = true;
      }
    }

    function triggers() { return [].slice.call(home.querySelectorAll('.tw-cats__list > li > .tw-cats__item')); }
    function panel(btn) { return document.getElementById(btn.getAttribute('aria-controls')); }
    function visible(el) { return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length); }
    function focusables() {
      return [].slice.call(dialog.querySelectorAll('a[href], button:not([disabled])')).filter(visible);
    }

    /* desktop: show one trade's panel */
    function activate(btn) {
      triggers().forEach(function (b) {
        if (!b.hasAttribute('aria-controls')) return;
        var on = b === btn;
        b.setAttribute('aria-expanded', on ? 'true' : 'false');
        var p = panel(b);
        if (p) p.hidden = !on;
      });
    }

    /* the drawer: push a level in, pop it back out */
    function push(btn) {
      var p = panel(btn);
      if (!p) return;
      var from = stack.length ? stack[stack.length - 1].panel : home;
      p.hidden = false;
      btn.setAttribute('aria-expanded', 'true');
      stack.push({ panel: p, btn: btn });
      requestAnimationFrame(function () {
        p.classList.add('is-in');
        from.classList.add('is-out');
      });
      var back = p.querySelector('[data-cats-back]');
      setTimeout(function () { (back || p).focus({ preventScroll: true }); }, 260);
    }
    function pop() {
      var top = stack.pop();
      if (!top) return;
      var to = stack.length ? stack[stack.length - 1].panel : home;
      top.panel.classList.remove('is-in');
      to.classList.remove('is-out');
      top.btn.setAttribute('aria-expanded', 'false');
      setTimeout(function () { if (!top.panel.classList.contains('is-in')) top.panel.hidden = true; }, 260);
      top.btn.focus({ preventScroll: true });
    }
    function reset() {
      stack = [];
      root.querySelectorAll('.tw-cats__panel').forEach(function (p) { p.hidden = true; p.classList.remove('is-in', 'is-out'); });
      home.classList.remove('is-out');
      root.querySelectorAll('[aria-controls^="tw-cats-p-"]').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); });
    }

    function open(from) {
      clearTimeout(timer);
      opener = from;
      reset();
      root.hidden = false;
      void root.offsetWidth;
      root.classList.add('is-open');
      [catbtn, burger].forEach(function (b) { if (b) b.setAttribute('aria-expanded', b === from ? 'true' : 'false'); });
      if (!wide.matches) document.documentElement.classList.add('tw-menu-lock');
      var first = triggers()[0];
      if (wide.matches) {
        var firstPanel = triggers().filter(function (b) { return b.hasAttribute('aria-controls'); })[0];
        if (firstPanel) activate(firstPanel);
      }
      if (first) setTimeout(function () { first.focus({ preventScroll: true }); }, 30);
    }
    function close(restore) {
      if (root.hidden) return;
      root.classList.remove('is-open');
      document.documentElement.classList.remove('tw-menu-lock');
      [catbtn, burger].forEach(function (b) { if (b) b.setAttribute('aria-expanded', 'false'); });
      timer = setTimeout(function () { root.hidden = true; reset(); }, 260);
      if (restore !== false && opener) opener.focus({ preventScroll: true });
    }
    function isOpen() { return !root.hidden && root.classList.contains('is-open'); }

    [catbtn, burger].forEach(function (b) {
      if (!b) return;
      b.addEventListener('click', function (e) {
        e.preventDefault();
        if (isOpen() && opener === b) close(); else open(b);
      });
    });
    root.addEventListener('click', function (e) {
      if (e.target.closest('[data-cats-close]')) { close(); return; }
      if (e.target.closest('[data-cats-back]')) { pop(); return; }
      var btn = e.target.closest('[aria-controls^="tw-cats-p-"]');
      if (btn) {
        e.preventDefault();
        if (wide.matches) activate(btn); else push(btn);
      }
    });
    /* desktop: the pointer or the focus chooses the trade */
    home.addEventListener('mouseover', function (e) {
      var btn = e.target.closest('.tw-cats__item[aria-controls]');
      if (btn && wide.matches) activate(btn);
    });
    home.addEventListener('focusin', function (e) {
      var btn = e.target.closest('.tw-cats__item[aria-controls]');
      if (btn && wide.matches) activate(btn);
    });

    document.addEventListener('keydown', function (e) {
      if (!isOpen()) return;
      if (e.key === 'Escape') {
        e.preventDefault();
        if (!wide.matches && stack.length) pop(); else close();
        return;
      }
      if (e.key === 'Tab') {
        var f = focusables();
        if (!f.length) return;
        var i = f.indexOf(document.activeElement);
        /* desktop: Tab from a trade enters the panel it shows */
        if (wide.matches && !e.shiftKey && document.activeElement && document.activeElement.matches('.tw-cats__item[aria-expanded="true"]')) {
          var p = panel(document.activeElement);
          var inP = p ? [].slice.call(p.querySelectorAll('a[href]')).filter(visible) : [];
          if (inP.length) { e.preventDefault(); inP[0].focus(); return; }
        }
        if (e.shiftKey && (i <= 0)) { e.preventDefault(); f[f.length - 1].focus(); }
        else if (!e.shiftKey && i === f.length - 1) { e.preventDefault(); f[0].focus(); }
        return;
      }
      var list = triggers();
      var at = list.indexOf(document.activeElement);
      if (at > -1 && (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === 'Home' || e.key === 'End')) {
        e.preventDefault();
        var n = e.key === 'Home' ? 0 : e.key === 'End' ? list.length - 1
          : (at + (e.key === 'ArrowDown' ? 1 : -1) + list.length) % list.length;
        list[n].focus();
        return;
      }
      if (at > -1 && wide.matches && e.key === (rtl ? 'ArrowLeft' : 'ArrowRight')) {
        var pp = list[at].hasAttribute('aria-controls') ? panel(list[at]) : null;
        var first = pp ? [].slice.call(pp.querySelectorAll('a[href]')).filter(visible)[0] : null;
        if (first) { e.preventDefault(); first.focus(); }
      }
    });
    /* desktop: a click anywhere outside the panel closes it */
    document.addEventListener('click', function (e) {
      if (isOpen() && wide.matches && !dialog.contains(e.target) && !(catbtn && catbtn.contains(e.target))) close(false);
    });
    /* crossing the breakpoint changes what the menu is: close it */
    var onChange = function () { if (isOpen()) close(false); };
    if (wide.addEventListener) wide.addEventListener('change', onChange); else if (wide.addListener) wide.addListener(onChange);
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
     « Tous les filtres » as on Etsy (owner, 2026-10-13, ADR-340 step 4).
     #left-column — the column ps_facetedsearch fills — becomes a dialog
     sliding in from the start side (the right in Arabic), over a scrim,
     the page locked behind it. Every section is open; « Catégories » is
     a tree of links (the way up, this category, its children), read from
     the JSON products-top.tpl prints.

     A CHANGE HERE IS PENDING. A ticked value, a link, a price, « Réinitialiser »
     do not touch the grid: the drawer asks the module for that state the way
     its own ajax does (the same address + `from-xhr`), swaps in the facets it
     answers — so the next choice composes with this one — and shows how many
     creations it would give on « Afficher les résultats (N) ». Only that
     button applies it, through the module's `updateFacets`, so the grid,
     the URL and the history are the module's. Closing otherwise puts the
     facets back as they were. The module's own handlers never see a change
     made in here: capture-phase listeners stop it first.

     A dialog by the book: role="dialog" + aria-modal, labelled by its
     title, Escape / the scrim / « × » close it, Tab stays inside, the focus
     goes back to the button that opened it.
     --------------------------------------------------------------- */
  function filterDrawer() {
    var col = document.getElementById('left-column');
    if (!col || !col.querySelector('#search_filters .tw-facet')) return;
    var body = document.body;
    var rtl = body.classList.contains('lang-rtl');
    var opener = null;
    var candidate = null;     // the address of the pending state, or null
    var snapshot = '';        // #search_filters as it was on opening
    var total = 0;
    var ctrl = null;          // the request in flight
    var timer = null;
    var more = {};            // facet name → « Voir plus » open

    function w(k, fallback) {
      var b = document.getElementById('tw_filters_open');
      return (b && b.getAttribute('data-' + k)) || fallback || '';
    }

    /* the drawer's own head and foot: in #left-column, outside what the
       module swaps, so they survive every re-render */
    var head = document.createElement('div');
    head.className = 'tw-fd__head';
    head.innerHTML = '<h2 class="tw-fd__title" id="tw-fd-title"></h2>'
      + '<button type="button" class="tw-fd__reset"></button>'
      + '<button type="button" class="tw-fd__close tw-fd__close--in" data-fd-close><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6 6 18"/></svg></button>';
    var foot = document.createElement('div');
    foot.className = 'tw-fd__foot';
    foot.innerHTML = '<button type="button" class="tw-fd__done"></button>';
    var scrim = document.createElement('div');
    scrim.className = 'tw-fd__scrim';
    scrim.setAttribute('data-fd-close', '');
    var outClose = document.createElement('button');
    outClose.type = 'button';
    outClose.className = 'tw-fd__close tw-fd__close--out';
    outClose.setAttribute('data-fd-close', '');
    outClose.innerHTML = head.querySelector('.tw-fd__close').innerHTML;
    var cats = document.createElement('section');
    cats.className = 'tw-dcat';
    cats.setAttribute('aria-labelledby', 'tw-dcat-h');
    var wrap = col.querySelector('#search_filters_wrapper') || col;
    col.insertBefore(head, col.firstChild);
    col.appendChild(foot);
    wrap.insertBefore(cats, wrap.firstChild);
    body.appendChild(scrim);
    body.appendChild(outClose);
    col.setAttribute('role', 'dialog');
    col.setAttribute('aria-modal', 'true');
    col.setAttribute('aria-labelledby', 'tw-fd-title');
    col.setAttribute('tabindex', '-1');
    body.classList.add('tw-drawer-ready');

    function facets() { return col.querySelector('#search_filters'); }
    function isOpen() { return body.classList.contains('tw-drawer-open'); }
    function setExpanded(v) { var b = document.getElementById('tw_filters_open'); if (b) b.setAttribute('aria-expanded', v ? 'true' : 'false'); }

    function words() {
      head.querySelector('.tw-fd__title').textContent = w('title', 'Filtres');
      head.querySelector('.tw-fd__reset').textContent = w('reset', 'Réinitialiser');
      head.querySelector('.tw-fd__close').setAttribute('aria-label', w('close', 'Fermer'));
      outClose.setAttribute('aria-label', w('close', 'Fermer'));
    }
    function paintFoot() {
      foot.querySelector('.tw-fd__done').textContent = w('done', '%n%').replace('%n%', String(total));
    }

    /* « Catégories »: the way up, this category in bold, its children */
    function buildCats() {
      var island = document.getElementById('tw-catnav');
      var nav = null;
      try { nav = island ? JSON.parse(island.textContent) : null; } catch (e) { nav = null; }
      cats.innerHTML = '';
      col.classList.toggle('has-dcat', !!nav);
      if (!nav) return;
      var h = document.createElement('h3');
      h.className = 'tw-facet__title';
      h.id = 'tw-dcat-h';
      h.innerHTML = '<span class="facet-title"></span>';
      h.firstChild.textContent = w('cats', 'Catégories');
      var ul = document.createElement('ul');
      ul.className = 'tw-dcat__list';
      var rows = [];
      /* « Toutes les catégories » is the Marketplace root; the breadcrumb's
         own copy of it, if any, is not repeated */
      var up = (nav.up || []).filter(function (u) { return u.url !== nav.all; });
      if (nav.root) {
        rows.push({ name: w('allcats', 'Toutes les catégories'), d: 0, current: true });
      } else {
        rows.push({ name: w('allcats', 'Toutes les catégories'), url: nav.all, d: 0 });
        up.forEach(function (u, i) { rows.push({ name: u.name, url: u.url, d: i + 1 }); });
        rows.push({ name: nav.current, d: up.length + 1, current: true });
      }
      var depth = rows[rows.length - 1].d + 1;
      (nav.down || []).forEach(function (c) { rows.push({ name: c.name, url: c.url, d: depth }); });
      rows.forEach(function (r) {
        var li = document.createElement('li');
        li.style.setProperty('--d', r.d);
        var el = document.createElement(r.current ? 'span' : 'a');
        el.className = 'tw-dcat__link' + (r.current ? ' is-current' : '');
        if (r.current) el.setAttribute('aria-current', 'page'); else el.href = r.url;
        el.textContent = r.name;
        li.appendChild(el);
        ul.appendChild(li);
      });
      cats.appendChild(h);
      cats.appendChild(ul);
    }

    /* « Voir plus », the find box: kept per facet across every swap */
    function setMore(btn, open) {
      var list = document.getElementById(btn.getAttribute('aria-controls'));
      if (!list) return;
      list.classList.toggle('is-more', open);
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      btn.textContent = btn.getAttribute(open ? 'data-less' : 'data-more');
    }
    function restoreMore() {
      col.querySelectorAll('#search_filters .tw-facet__more').forEach(function (btn) {
        var s = btn.closest('.tw-facet');
        if (s && more[s.getAttribute('data-name')]) setMore(btn, true);
      });
    }
    function fold(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').trim(); }

    /* the price: the encoded URL of the facet as it stands + label-unit-min-max */
    function priceUrl(slider, min, max) {
      var parts = String(slider.getAttribute('data-slider-encoded-url') || '').split('?');
      var params = new URLSearchParams(parts[1] || '');
      var q = params.get('q') || '';
      if (min !== '' && max !== '') {
        q += (q ? '/' : '') + [slider.getAttribute('data-slider-label'), slider.getAttribute('data-slider-unit'), min, max].join('-');
      }
      if (q) params.set('q', q); else params.delete('q');
      var qs = params.toString();
      return parts[0] + (qs ? '?' + qs : '');
    }
    function priceOf(slider) {
      var lo = parseInt(slider.querySelector('.tw-price__min').value, 10);
      var hi = parseInt(slider.querySelector('.tw-price__max').value, 10);
      var min = parseInt(slider.getAttribute('data-slider-min'), 10) || 0;
      var max = Math.ceil(parseFloat(slider.getAttribute('data-slider-max'))) || 0;
      if (isNaN(lo) || lo < min) lo = min;
      if (isNaN(hi) || hi > max) hi = max;
      if (hi < lo) { var t = hi; hi = lo; lo = t; }
      return (lo <= min && hi >= max) ? priceUrl(slider, '', '') : priceUrl(slider, String(lo), String(hi));
    }
    function syncPrice(slider, from) {
      var rlo = slider.querySelector('.tw-range__lo'), rhi = slider.querySelector('.tw-range__hi');
      var nlo = slider.querySelector('.tw-price__min'), nhi = slider.querySelector('.tw-price__max');
      if (from === rlo || from === rhi) {
        if (+rlo.value > +rhi.value) { if (from === rlo) rlo.value = rhi.value; else rhi.value = rlo.value; }
        nlo.value = rlo.value; nhi.value = rhi.value;
      } else {
        if (nlo.value !== '') rlo.value = nlo.value;
        if (nhi.value !== '') rhi.value = nhi.value;
      }
      var span = (+rlo.max - +rlo.min) || 1;
      slider.querySelector('.tw-range').style.setProperty('--lo', ((+rlo.value - +rlo.min) / span * 100) + '%');
      slider.querySelector('.tw-range').style.setProperty('--hi', ((+rhi.value - +rlo.min) / span * 100) + '%');
    }
    function paintPrices() { col.querySelectorAll('#search_filters .faceted-slider').forEach(function (s) { if (s.querySelector('.tw-range')) syncPrice(s, null); }); }

    /* PENDING: ask the module for that state, show it, count it */
    function go(url) {
      if (!url) return;
      candidate = url;
      clearTimeout(timer);
      if (ctrl) ctrl.abort();
      ctrl = window.AbortController ? new AbortController() : null;
      col.setAttribute('aria-busy', 'true');
      var f = facets();
      if (f) f.classList.add('is-busy');
      fetch(url + (url.indexOf('?') === -1 ? '?' : '&') + 'from-xhr', {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin', signal: ctrl ? ctrl.signal : undefined
      }).then(function (r) { return r.json(); }).then(function (data) {
        var tmp = document.createElement('div');
        tmp.innerHTML = data.rendered_facets || '';
        var fresh = tmp.querySelector('#search_filters');
        var cur = facets();
        if (fresh && cur) cur.replaceWith(fresh);
        total = (data.pagination && data.pagination.total_items) || 0;
        paintFoot();
        restoreMore();
        paintPrices();
      }).catch(function () { /* aborted, or offline: the count simply stays */ })
        .then(function () {
          col.removeAttribute('aria-busy');
          var f2 = facets();
          if (f2) f2.classList.remove('is-busy');
        });
    }
    function later(url) { clearTimeout(timer); timer = setTimeout(function () { go(url); }, 300); }

    function open(from) {
      opener = from || document.getElementById('tw_filters_open');
      var f = facets();
      snapshot = f ? f.outerHTML : '';
      candidate = null;
      total = parseInt((document.getElementById('js-product-list-top') || { getAttribute: function () { return '0'; } }).getAttribute('data-total'), 10) || 0;
      words(); buildCats(); paintFoot(); restoreMore(); paintPrices();
      body.classList.add('tw-drawer-open');
      document.documentElement.classList.add('tw-menu-lock');
      setExpanded(true);
      setTimeout(function () {
        var c = window.matchMedia('(min-width: 640px)').matches ? outClose : head.querySelector('.tw-fd__close');
        (c || col).focus({ preventScroll: true });
      }, 40);
    }
    function close(applied) {
      if (!isOpen()) return;
      clearTimeout(timer);
      if (ctrl) ctrl.abort();
      if (!applied && candidate && snapshot) {
        var tmp = document.createElement('div');
        tmp.innerHTML = snapshot;
        var cur = facets();
        if (cur && tmp.firstChild) cur.replaceWith(tmp.firstChild);
      }
      candidate = null;
      body.classList.remove('tw-drawer-open');
      document.documentElement.classList.remove('tw-menu-lock');
      setExpanded(false);
      var back = opener && document.body.contains(opener) ? opener : document.getElementById('tw_filters_open');
      if (back) back.focus({ preventScroll: true });
    }
    function apply() {
      var url = candidate;
      close(true);
      if (url && window.prestashop && window.prestashop.emit) {
        window.prestashop.emit('updateFacets', url);
        var top = document.getElementById('js-product-list-top');
        if (top) top.scrollIntoView({ block: 'start' });
      }
    }

    /* the module's own handlers never see a change made in the drawer */
    document.addEventListener('change', function (e) {
      var input = e.target;
      if (!input.closest || !input.closest('#left-column #search_filters')) return;
      if (input.matches('input[data-search-url]')) {
        e.stopPropagation();
        go(input.getAttribute('data-search-url'));
      } else if (input.matches('.tw-price__min, .tw-price__max, .tw-range__lo, .tw-range__hi')) {
        e.stopPropagation();
      }
    }, true);
    document.addEventListener('click', function (e) {
      var t = e.target;
      if (!t.closest) return;
      var link = t.closest('#left-column #search_filters .js-search-link, #left-column #search_filters .js-search-filters-clear-all');
      if (link) {
        e.preventDefault();
        e.stopPropagation();
        go(link.getAttribute('href') || link.getAttribute('data-search-url'));
      }
    }, true);

    document.addEventListener('click', function (e) {
      var t = e.target;
      if (!t.closest) return;
      if (t.closest('#tw_filters_open')) { open(t.closest('#tw_filters_open')); return; }
      if (!isOpen()) return;
      if (t.closest('[data-fd-close]')) { close(false); return; }
      if (t.closest('.tw-fd__done')) { apply(); return; }
      if (t.closest('.tw-fd__reset')) { var f = facets(); go(f && f.getAttribute('data-clear-all')); return; }
      var btn = t.closest('#search_filters .tw-facet__more');
      if (btn) {
        var opened = btn.getAttribute('aria-expanded') !== 'true';
        var s = btn.closest('.tw-facet');
        if (s) more[s.getAttribute('data-name')] = opened;
        setMore(btn, opened);
        return;
      }
      var goBtn = t.closest('#search_filters .tw-price__go');
      if (goBtn) { go(priceOf(goBtn.closest('.faceted-slider'))); }
    });
    document.addEventListener('input', function (e) {
      var t = e.target;
      if (!t.closest || !t.closest('#left-column #search_filters')) return;
      if (t.matches('.tw-range__lo, .tw-range__hi, .tw-price__min, .tw-price__max')) {
        var slider = t.closest('.faceted-slider');
        syncPrice(slider, t);
        if (t.matches('.tw-range__lo, .tw-range__hi')) later(priceOf(slider));
        return;
      }
      if (t.classList.contains('tw-facet__findinput')) {
        var find = t.closest('.tw-facet__find');
        var list = find && document.getElementById(find.getAttribute('data-for'));
        if (!list) return;
        var q = fold(t.value);
        list.classList.toggle('is-finding', q !== '');
        list.querySelectorAll(':scope > li').forEach(function (li) { li.classList.toggle('tw-nomatch', q !== '' && fold(li.textContent).indexOf(q) === -1); });
      }
    });
    document.addEventListener('keydown', function (e) {
      if (!isOpen()) return;
      if (e.key === 'Escape') { e.preventDefault(); close(false); return; }
      if (e.key === 'Enter' && e.target.matches && e.target.matches('.tw-price__min, .tw-price__max')) {
        e.preventDefault();
        go(priceOf(e.target.closest('.faceted-slider')));
        return;
      }
      if (e.key !== 'Tab') return;
      /* the white « × » lives at the end of <body>, outside the column: it is
         put FIRST, so the loop is « × » → the drawer → « × » in that order */
      var f = [outClose].concat([].slice.call(col.querySelectorAll('a[href], button:not([disabled]), input:not([disabled])')))
        .filter(function (el) { return el.offsetParent !== null || (el.getClientRects().length && getComputedStyle(el).visibility !== 'hidden'); });
      if (!f.length) return;
      /* every Tab is moved here, not left to the browser: the white « × » is
         the last thing in the page, and after it the browser would hand the
         focus to the page under the drawer */
      e.preventDefault();
      var i = f.indexOf(document.activeElement);
      var next = i === -1 ? 0 : (i + (e.shiftKey ? -1 : 1) + f.length) % f.length;
      f[next].focus();
    });

    if (window.prestashop && window.prestashop.on) {
      window.prestashop.on('updateProductList', function () {
        setTimeout(function () { setExpanded(isOpen()); restoreMore(); paintPrices(); }, 0);
      });
    }
    words();
    paintPrices();
  }

  /* ---------------------------------------------------------------
     Quick chips, as on Etsy (owner, 2026-10-13, ADR-340 step 3).
     REAL filters, applied at once: under 200 DH, « En promotion » when
     something is discounted, then the most frequent values of the
     listing's own facets (two per facet). Every filter already on comes
     first, dark, with « × » to take it off. Built from #search_filters —
     the only place the facets exist on the page — and sent through the
     module's own `updateFacets` with the value's own address, so the
     grid, the URL and the history are ps_facetedsearch's. Rebuilt after
     every update (the module replaces the bar); clicks are delegated.
     The row scrolls sideways; a fade and an arrow show there is more.
     --------------------------------------------------------------- */
  function quickChips() {
    var UNDER = 200;
    var PER_FACET = 2;
    var MAX_OFF = 10;
    var MIN_N = 3;           // a value held by fewer products is not a quick filter
    var SKIP = { category: 1, price: 1, 'tw-shelves': 1, extras: 1 };
    var rtl = document.body.classList.contains('lang-rtl');

    function priceUrl(slider, min, max) {
      var parts = String(slider.getAttribute('data-slider-encoded-url') || '').split('?');
      var params = new URLSearchParams(parts[1] || '');
      var q = params.get('q') || '';
      if (min !== '' && max !== '') {
        q += (q ? '/' : '') + [slider.getAttribute('data-slider-label'), slider.getAttribute('data-slider-unit'), min, max].join('-');
      }
      if (q) params.set('q', q); else params.delete('q');
      var qs = params.toString();
      return parts[0] + (qs ? '?' + qs : '');
    }

    function values(section) {
      return [].slice.call(section.querySelectorAll('input[data-search-url]')).map(function (input) {
        var label = input.closest('label') || section.querySelector('label[for="' + input.id + '"]');
        var text = label ? label.textContent.replace(/[\u200B-\u200F\u2066-\u2069\uE000-\uF8FF]/g, '').replace(/\(\s*\d+\s*\)/, '').replace(/\s+/g, ' ').trim() : '';
        var mag = label ? label.querySelector('.magnitude') : null;
        var n = mag ? parseInt(mag.textContent.replace(/\D/g, ''), 10) || 0 : 0;
        return { text: text, n: n, url: input.getAttribute('data-search-url'), on: input.checked };
      }).filter(function (v) { return v.text && v.url; });
    }

    function build() {
      var box = document.querySelector('#js-product-list-top .tw-tb__chips');
      var track = box && box.querySelector('.tw-tb__track');
      var facets = document.getElementById('search_filters');
      if (!track) return;
      var total = parseInt((document.getElementById('js-product-list-top') || {}).getAttribute ? document.getElementById('js-product-list-top').getAttribute('data-total') : '0', 10) || 0;
      var on = [], off = [];

      if (facets) {
        facets.querySelectorAll('section.tw-facet').forEach(function (s) {
          var type = s.getAttribute('data-type') || '';
          if (type === 'price') {
            var slider = s.querySelector('[data-slider-encoded-url]');
            if (!slider) return;
            var cur = null;
            try { cur = JSON.parse(slider.getAttribute('data-slider-values') || 'null'); } catch (e) { cur = null; }
            var lo = parseFloat(slider.getAttribute('data-slider-min')) || 0;
            if (cur && cur.length === 2) {
              on.push({ text: box.getAttribute('data-t-under') && cur[1] <= UNDER ? box.getAttribute('data-t-under') : Math.round(cur[0]) + '–' + Math.round(cur[1]) + ' ' + (slider.getAttribute('data-slider-unit') || ''), url: priceUrl(slider, '', '') });
            } else if (lo < UNDER) {
              off.unshift({ text: box.getAttribute('data-t-under'), url: priceUrl(slider, String(Math.floor(lo)), String(UNDER)) });
            }
            return;
          }
          var vals = values(s);
          vals.filter(function (v) { return v.on; }).forEach(function (v) { on.push(v); });
          if (type === 'extras') {
            var sale = vals.filter(function (v) { return !v.on && v.n > 0; })[0];
            if (sale && !vals.some(function (v) { return v.on; })) off.splice(1, 0, { text: box.getAttribute('data-t-sale'), url: sale.url });
            return;
          }
          if (SKIP[type]) return;
          vals.filter(function (v) { return !v.on && v.n >= MIN_N && (!total || v.n < total); })
            .sort(function (a, b) { return b.n - a.n; })
            .slice(0, PER_FACET)
            .forEach(function (v) { v.facet = true; off.push(v); });
        });
      }

      /* price and promotion first, then the facets' values, the most held first */
      var fixed = off.filter(function (v) { return !v.facet; });
      var ranked = off.filter(function (v) { return v.facet; }).sort(function (a, b) { return b.n - a.n; });
      off = fixed.concat(ranked);
      track.innerHTML = '';
      on.concat(off.slice(0, MAX_OFF)).forEach(function (c, i) {
        var active = i < on.length;
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'tw-chip' + (active ? ' is-on' : '');
        b.setAttribute('data-url', c.url);
        b.setAttribute('aria-pressed', active ? 'true' : 'false');
        var t = document.createElement('span');
        t.textContent = c.text;
        b.appendChild(t);
        if (active) {
          b.setAttribute('aria-label', (box.getAttribute('data-t-remove') || '%s').replace('%s', c.text));
          b.insertAdjacentHTML('beforeend', '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M7 7l10 10M17 7 7 17"/></svg>');
        }
        track.appendChild(b);
      });
      box.hidden = !track.children.length;

      var n = document.querySelector('#tw_filters_open .tw-tb__n');
      if (n) { n.textContent = on.length ? String(on.length) : ''; n.hidden = !on.length; }
      edges();
    }

    /* the fade and the arrows: which ends still hide chips */
    function edges() {
      var box = document.querySelector('#js-product-list-top .tw-tb__chips');
      var track = box && box.querySelector('.tw-tb__track');
      if (!track) return;
      var max = track.scrollWidth - track.clientWidth;
      var pos = Math.abs(track.scrollLeft);          // negative in an RTL box
      var atStart = pos <= 2, atEnd = pos >= max - 2;
      box.classList.toggle('has-start', max > 2 && !atStart);
      box.classList.toggle('has-end', max > 2 && !atEnd);
      box.querySelector('.tw-tb__arrow--start').hidden = max <= 2 || atStart;
      box.querySelector('.tw-tb__arrow--end').hidden = max <= 2 || atEnd;
    }

    document.addEventListener('click', function (e) {
      if (!e.target.closest) return;
      var chip = e.target.closest('#js-product-list-top .tw-chip');
      if (chip) {
        if (window.prestashop && window.prestashop.emit) window.prestashop.emit('updateFacets', chip.getAttribute('data-url'));
        return;
      }
      var arrow = e.target.closest('#js-product-list-top .tw-tb__arrow');
      if (arrow) {
        var track = arrow.parentNode.querySelector('.tw-tb__track');
        var step = track.clientWidth * 0.8 * (arrow.classList.contains('tw-tb__arrow--end') ? 1 : -1) * (rtl ? -1 : 1);
        track.scrollBy({ left: step, behavior: 'smooth' });
      }
    });
    document.addEventListener('scroll', function (e) {
      if (e.target && e.target.classList && e.target.classList.contains('tw-tb__track')) edges();
    }, true);
    window.addEventListener('resize', edges);

    if (window.prestashop && window.prestashop.on) {
      window.prestashop.on('updateProductList', function () { setTimeout(build, 0); });
    }
    build();
  }

  /* ---------------------------------------------------------------
     Search as on Etsy (owner, 2026-10-12, Marketplace step 4).

     Suggestions while typing, from twizakeywords' `suggest` endpoint: the
     shop's search words, its categories, its first products, and « Voir les
     N résultats ». An ARIA 1.2 combobox: the input owns the listbox,
     ↑/↓ move through the options (aria-activedescendant), Enter opens the
     active one or searches, Escape closes, a click outside closes. Every
     string is built with textContent — nothing the server sends is parsed
     as HTML. A request still in flight is cancelled by the next keystroke.

     Since 2026-10-13 the box is in the header at every width (row 2 on a
     phone), so there is no « open the search » button any more.
     --------------------------------------------------------------- */
  function searchSuggest() {
    var widget = document.getElementById('search_widget');
    if (!widget || !widget.getAttribute('data-suggest-url')) return;
    var form = widget.querySelector('form');
    var input = widget.querySelector('input[name="s"]');
    if (!form || !input) return;

    var t = function (k) { return widget.getAttribute('data-t-' + k) || ''; };
    var box = document.createElement('div');
    box.className = 'tw-sugg';
    box.id = 'tw-sugg';
    box.setAttribute('role', 'listbox');
    box.setAttribute('aria-label', input.getAttribute('aria-label') || '');
    box.hidden = true;
    // Beside the form, not inside it: the pill clips what overflows it, and
    // an option scrolled into view used to scroll the pill instead.
    widget.appendChild(box);

    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', 'tw-sugg');
    input.setAttribute('aria-expanded', 'false');

    var timer = null, ctrl = null, active = -1, seq = 0;

    function options() { return [].slice.call(box.querySelectorAll('[role="option"]')); }

    function close() {
      box.hidden = true;
      input.setAttribute('aria-expanded', 'false');
      input.removeAttribute('aria-activedescendant');
      active = -1;
    }

    function setActive(i) {
      var opts = options();
      opts.forEach(function (o) { o.classList.remove('is-active'); o.setAttribute('aria-selected', 'false'); });
      if (!opts.length) { active = -1; return; }
      active = (i + opts.length) % opts.length;
      var o = opts[active];
      o.classList.add('is-active');
      o.setAttribute('aria-selected', 'true');
      input.setAttribute('aria-activedescendant', o.id);
      // scroll the list only — scrollIntoView would move every ancestor too
      if (o.offsetTop < box.scrollTop) box.scrollTop = o.offsetTop;
      else if (o.offsetTop + o.offsetHeight > box.scrollTop + box.clientHeight) box.scrollTop = o.offsetTop + o.offsetHeight - box.clientHeight;
    }

    function el(tag, cls, text) {
      var e = document.createElement(tag);
      if (cls) e.className = cls;
      if (text != null) e.textContent = text;
      // a French name in the Arabic page keeps its own direction, so its
      // ellipsis falls at its end, not at its start
      if (cls === 'tw-sugg__txt') e.dir = 'auto';
      return e;
    }

    var n = 0;
    function option(url, cls) {
      var a = el('a', 'tw-sugg__opt ' + (cls || ''));
      a.href = url;
      a.id = 'tw-sugg-o' + (n++);
      a.setAttribute('role', 'option');
      a.setAttribute('aria-selected', 'false');
      a.tabIndex = -1;
      return a;
    }

    function group(title, items) {
      if (!items.length) return;
      var g = el('div', 'tw-sugg__group');
      g.setAttribute('role', 'group');
      var h = el('div', 'tw-sugg__h', title);
      h.id = 'tw-sugg-h' + (n++);
      g.setAttribute('aria-labelledby', h.id);
      g.appendChild(h);
      items.forEach(function (i) { g.appendChild(i); });
      box.appendChild(g);
    }

    function render(d, q) {
      box.textContent = '';
      n = 0;
      group(t('words'), (d.words || []).map(function (w) {
        var a = option(w.url, 'tw-sugg__opt--word');
        a.appendChild(el('span', 'tw-sugg__ico', ''));
        a.appendChild(el('span', 'tw-sugg__txt', w.label));
        return a;
      }));
      group(t('categories'), (d.categories || []).map(function (c) {
        var a = option(c.url, 'tw-sugg__opt--cat');
        a.appendChild(el('span', 'tw-sugg__txt', c.name));
        a.appendChild(el('span', 'tw-sugg__n', String(c.count)));
        return a;
      }));
      group(t('products'), (d.products || []).map(function (p) {
        var a = option(p.url, 'tw-sugg__opt--prod');
        var im = el('span', 'tw-sugg__img');
        if (p.image) { var i = document.createElement('img'); i.src = p.image; i.alt = ''; i.loading = 'lazy'; im.appendChild(i); }
        a.appendChild(im);
        var tx = el('span', 'tw-sugg__ptxt');
        tx.appendChild(el('span', 'tw-sugg__txt', p.name));
        tx.appendChild(el('span', 'tw-sugg__price', p.price));
        a.appendChild(tx);
        return a;
      }));
      if (d.total > 0) {
        var url = form.getAttribute('action') + (form.getAttribute('action').indexOf('?') === -1 ? '?' : '&') + 's=' + encodeURIComponent(q);
        var all = option(url, 'tw-sugg__opt--all');
        all.textContent = t('all').replace('%n%', String(d.total)).replace('%q%', q);
        box.appendChild(all);
      } else if (!box.children.length) {
        box.appendChild(el('p', 'tw-sugg__none', t('none').replace('%q%', q)));
      }
      box.hidden = false;
      input.setAttribute('aria-expanded', 'true');
      active = -1;
      input.removeAttribute('aria-activedescendant');
    }

    function ask() {
      var q = input.value.trim();
      if (q.length < 2) { close(); return; }
      if (ctrl && ctrl.abort) ctrl.abort();
      ctrl = window.AbortController ? new AbortController() : null;
      var mine = ++seq;
      var url = widget.getAttribute('data-suggest-url');
      url += (url.indexOf('?') === -1 ? '?' : '&') + 'q=' + encodeURIComponent(q);
      fetch(url, { credentials: 'same-origin', signal: ctrl ? ctrl.signal : undefined, headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (d) { if (d && mine === seq && input.value.trim() === q) render(d, q); })
        .catch(function () {});
    }

    input.addEventListener('input', function () {
      clearTimeout(timer);
      timer = setTimeout(ask, 180);
    });
    input.addEventListener('focus', function () {
      if (input.value.trim().length >= 2 && box.children.length) { box.hidden = false; input.setAttribute('aria-expanded', 'true'); }
    });
    input.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        if (box.hidden) { if (box.children.length) { box.hidden = false; input.setAttribute('aria-expanded', 'true'); } else return; }
        e.preventDefault();
        setActive(active + (e.key === 'ArrowDown' ? 1 : -1));
      } else if (e.key === 'Enter' && active > -1 && !box.hidden) {
        var o = options()[active];
        if (o) { e.preventDefault(); window.location.href = o.href; }
      } else if (e.key === 'Escape') {
        if (!box.hidden) { e.preventDefault(); close(); }
      }
    });
    document.addEventListener('click', function (e) {
      if (!widget.contains(e.target)) close();
    });
  }

  /* ---------------------------------------------------------------
     The search box's « × » (owner, 2026-10-13, header step 1): shown only
     while the box holds text; it empties the box, says so to the
     suggestions (an `input` event, so their list closes), and gives the
     focus back to the box. Independent of the suggestions: it works on a
     page where they are absent.
     --------------------------------------------------------------- */
  function searchClear() {
    document.querySelectorAll('.tw-searchbar').forEach(function (w) {
      var input = w.querySelector('input[name="s"]');
      var clear = w.querySelector('.tw-search-clear');
      if (!input || !clear) return;
      function sync() { clear.hidden = input.value === ''; }
      input.addEventListener('input', sync);
      clear.addEventListener('click', function () {
        input.value = '';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.focus();
      });
      sync();
    });
  }

  /* ---------------------------------------------------------------
     « Vus récemment » (owner, 2026-10-12, Marketplace step 5).
     A product page leaves its id, name, address and photo in a
     <script type="application/json" id="tw-seen-me"> (catalog/product.tpl);
     this keeps the last 12 in THIS browser's localStorage and draws them on
     the Marketplace. Nothing leaves the browser; « Effacer » forgets them.
     Storage can be refused (private mode, a full quota): then there is
     simply no row.
     --------------------------------------------------------------- */
  function recentlyViewed() {
    var KEY = 'tw-seen', MAX = 12;

    function load() {
      try {
        var v = JSON.parse(window.localStorage.getItem(KEY) || '[]');
        return Array.isArray(v) ? v : [];
      } catch (e) { return []; }
    }
    function save(list) {
      try { window.localStorage.setItem(KEY, JSON.stringify(list)); } catch (e) {}
    }

    var me = document.getElementById('tw-seen-me');
    if (me) {
      try {
        var p = JSON.parse(me.textContent || '{}');
        if (p && p.id && p.url) {
          var list = load().filter(function (x) { return x && x.id !== p.id; });
          list.unshift({ id: p.id, name: String(p.name || ''), url: String(p.url), img: String(p.img || '') });
          save(list.slice(0, MAX));
        }
      } catch (e) {}
    }

    var sec = document.getElementById('tw-mk-seen');
    if (!sec) return;
    var row = sec.querySelector('.tw-mk-row');
    var items = load().filter(function (x) { return x && x.url && /^https?:\/\//.test(x.url); });
    if (!row || !items.length) return;

    items.forEach(function (x) {
      var li = document.createElement('li');
      var a = document.createElement('a');
      a.className = 'tw-mk-card';
      a.href = x.url;
      var ph = document.createElement('span');
      ph.className = 'tw-mk-card__photo';
      if (/^https?:\/\//.test(x.img)) {
        var im = document.createElement('img');
        im.src = x.img; im.alt = ''; im.loading = 'lazy';
        ph.appendChild(im);
      }
      var nm = document.createElement('span');
      nm.className = 'tw-mk-card__name';
      nm.dir = 'auto';
      nm.textContent = x.name;
      a.appendChild(ph);
      a.appendChild(nm);
      li.appendChild(a);
      row.appendChild(li);
    });
    sec.hidden = false;

    var clear = sec.querySelector('.tw-mk-seen__clear');
    if (clear) clear.addEventListener('click', function () {
      try { window.localStorage.removeItem(KEY); } catch (e) {}
      sec.hidden = true;
      row.textContent = '';
    });
  }

  // A CARD SHOWS ITS PILLS — BUT NEVER A CLIPPED ONE. Since 2026-10-12 the
  // module sends one (BadgeDisplayService::CARD_MAX = 1, as on Etsy), so this
  // has nothing left to hide; it stays for the day the number goes back up.
  // When it was two, the CSS let Two short ones (« Hanbel » « Tissé ») fit every width; two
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
    catMenu();
    heroSlider();
    smoothAnchors();
    scrollReveal();
    coverFrames();
    selRails();
    filterDrawer();
    quickChips();
    searchSuggest();
    searchClear();
    recentlyViewed();
    badgeFit();
  });
})();
