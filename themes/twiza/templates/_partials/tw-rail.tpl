{**
 * TWIZA Clair — one product rail (heading + grid + CTA), shared by every
 * commerce section on the homepage.
 *
 * The products come in as ALREADY-RENDERED html, captured from a widget:
 *
 *   {capture name='railNew'}{widget name='ps_newproducts'}{/capture}
 *   {include file='_partials/tw-rail.tpl'
 *            rail_html=$smarty.capture.railNew
 *            rail_title=$T.new_h2 ...}
 *
 * That indirection is what lets a rail AUTO-HIDE: « Meilleures ventes » and
 * « Nouveautés » have no data yet (no orders on active products, nothing
 * inside the 20-day new-product window), and a heading above an empty grid
 * reads as a broken shop. Rendering nothing at all is the honest state, and
 * each rail lights up by itself the day its data exists — no template edit.
 *
 * Params: rail_html (required) · rail_title · rail_eyebrow · rail_link_url +
 *         rail_link_label · rail_cta_url + rail_cta_label · rail_bg · rail_id
 *}
{if isset($rail_html) && trim($rail_html) != ''}
  <section class="section {if !empty($rail_bg)}{$rail_bg}{else}bg-white{/if}"{if !empty($rail_id)} id="{$rail_id}"{/if}>
    <div class="wrap">
      <div class="sel__head">
        <div class="section-head">
          {if !empty($rail_eyebrow)}<span class="eyebrow">{$rail_eyebrow}</span>{/if}
          {if !empty($rail_title)}<h2>{$rail_title}</h2>{/if}
        </div>
        {if !empty($rail_link_url) && !empty($rail_link_label)}
          <a class="tlink" href="{$rail_link_url}">{$rail_link_label}
            <svg class="arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"></path></svg>
          </a>
        {/if}
      </div>

      {$rail_html nofilter}

      {if !empty($rail_cta_url) && !empty($rail_cta_label)}
        <div class="sel__cta"><a class="btn btn--ghost" href="{$rail_cta_url}">{$rail_cta_label}</a></div>
      {/if}
    </div>
  </section>
{/if}
