{**
 * TWIZA Clair — head
 *
 * Classic's head, plus ONE inline script. It exists for a single reason: the
 * full-bleed sections break out of their container with
 * `calc(50% - 50vw + var(--sbw)/2)`, and --sbw has to hold the width of the
 * vertical scrollbar BEFORE the first paint. custom.4.js loads at the bottom of
 * <body> and sets the same value, but by then the page has already been painted
 * half a scrollbar too wide — the horizontal scrollbar would appear and then be
 * taken away again on every page load.
 *
 * `scrollbar-gutter:stable` in twiza.4.css is what makes this measurable this
 * early: the gutter is reserved from the start, so the number is right even
 * though <body> is still empty when this runs.
 *
 * Keep the logic identical to sbw() in custom.4.js.
 *}
{extends file='parent:_partials/head.tpl'}

{block name='hook_extra' append}
  <script>
    (function () {
      var d = document.documentElement;
      var w = window.innerWidth - d.clientWidth;
      d.style.setProperty('--sbw', (w > 0 && w < 40 ? w : 0) + 'px');
    })();
  </script>
{/block}
