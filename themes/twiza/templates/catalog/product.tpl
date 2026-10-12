{**
 * TWIZA Clair — Product page
 *
 * Only products WITHOUT a landing page reach this layout in a meaningful way:
 * the 23 products that have one are repainted by landingpagecod, which hides
 * the tabs outright. The other ~887 fell through to classic's product.tpl, and
 * classic puts the description tabs INSIDE the right-hand .col-md-6, under the
 * buy box. On this shop the right column is enormous — quick-order form,
 * cooperative card, three policy links — so the tabs ended up as a 55-character
 * ribbon of text running for two thousand pixels beside an empty left column.
 *
 * The fix is structural, not cosmetic: empty the in-column {block product_tabs}
 * and re-emit the same markup after classic closes .product-container, where it
 * spans the full container width. Nothing else about the page moves.
 *
 * Why the moved element KEEPS class="tabs": landingpagecod hides and removes the
 * tabs by selector — '.tabs', '.tab-content' in its hide_tabs DOM-removal list,
 * and the same names in the hide_chrome <style> it injects before first paint.
 * Both are position-independent, so they keep working on the moved node. The new
 * .tw-product-more wrapper is added to that hide list in twiza.4.css so a landing
 * page is not left with an empty bordered box where the tabs used to be.
 *
 * The markup below is classic's, verbatim, apart from the wrapper — keep it that
 * way, so a PrestaShop upgrade that changes the tabs is a visible diff and not a
 * silent divergence.
 *}
{extends file='parent:catalog/product.tpl'}

{block name='product_tabs'}{/block}

{* TWIZA badges, directly under the product name and above the price — the
 * two things a visitor reads before deciding to care. `page_header_container`
 * is classic's own block, so this is an append rather than a rewrite: a
 * PrestaShop upgrade that changes the heading is a visible diff.
 *
 * WHAT IS *NOT* HERE: the cooperative's badges. The right column of this page
 * already carries a cooperative card, and that is where a cooperative's
 * verification belongs — beside the cooperative it describes. Repeated here
 * it would read as a statement about the product, which is a different claim
 * and one nobody made. This product may also have two cooperatives. *}
{block name='page_header_container' append}
  {if $language.iso_code == 'ar'}{assign var=twBadgeLabel value='ما تقوله تويزا عن هذا المنتج'}
  {else}{assign var=twBadgeLabel value='Ce que TWIZA dit de ce produit'}{/if}
  {include file='module:twizabadges/views/templates/hook/badges.tpl'
           badges=$product.ts_badges|default:[] label=$twBadgeLabel}

  {* « Vus récemment » (owner, 2026-10-12, Marketplace step 5): what the
     Marketplace needs to show this product again — id, name, address,
     photo. custom.4.js ▸ recentlyViewed keeps it in THIS browser only
     (localStorage, 12 at most); nothing is sent anywhere. No price: a price
     remembered for weeks would be a price that may no longer be true.
     json_encode escapes « / », so no name can close this <script>. *}
  {if $product.cover}{assign var=twSeenImg value=$product.cover.bySize.medium_default.url|default:$product.cover.bySize.home_default.url}{else}{assign var=twSeenImg value=''}{/if}
  <script type="application/json" id="tw-seen-me">{['id' => $product.id|intval, 'name' => $product.name, 'url' => $product.url, 'img' => $twSeenImg]|json_encode nofilter}</script>
{/block}

{* The medals (owner, 2026-10-12, ADR-339 step 3): a badge issued by an
 * institution and verified by TWIZA hangs from the top of the photo, at the
 * corner opposite PrestaShop's own flags (« Nouveau », a discount), so the
 * two never meet. `section#content` is already the positioned box, and its
 * top is the photo's top. Appended to classic's block, not a rewrite of the
 * cover partial: a PrestaShop upgrade that changes the cover stays a
 * visible diff. *}
{block name='product_cover_thumbnails' append}
  {if $language.iso_code == 'ar'}{assign var=twMedalLabel value='شهادات تحقّقت منها تويزا'}{assign var=twMedalVerified value='تحقّقت منها تويزا'}
  {else}{assign var=twMedalLabel value='Certifications vérifiées par TWIZA'}{assign var=twMedalVerified value='vérifié par TWIZA'}{/if}
  {include file='module:twizabadges/views/templates/hook/medals.tpl'
           medals=$product.ts_medals|default:[] label=$twMedalLabel verified=$twMedalVerified size='page' uid="p`$product.id`"}
{/block}

{block name='product_accessories' prepend}
  <div class="tw-product-more">
    <div class="tabs">
      <ul class="nav nav-tabs" role="tablist">
        {if $product.description}
          <li class="nav-item">
            <a
              class="nav-link active js-product-nav-active"
              data-toggle="tab"
              href="#description"
              role="tab"
              aria-controls="description"
              aria-selected="true">{l s='Description' d='Shop.Theme.Catalog'}</a>
          </li>
        {/if}
        <li class="nav-item">
          <a
            class="nav-link{if !$product.description} active js-product-nav-active{/if}"
            data-toggle="tab"
            href="#product-details"
            role="tab"
            aria-controls="product-details"
            {if !$product.description} aria-selected="true"{/if}>{l s='Product Details' d='Shop.Theme.Catalog'}</a>
        </li>
        {if $product.attachments}
          <li class="nav-item">
            <a
              class="nav-link"
              data-toggle="tab"
              href="#attachments"
              role="tab"
              aria-controls="attachments">{l s='Attachments' d='Shop.Theme.Catalog'}</a>
          </li>
        {/if}
        {foreach from=$product.extraContent item=extra key=extraKey}
          <li class="nav-item">
            <a
              class="nav-link"
              data-toggle="tab"
              href="#extra-{$extraKey}"
              role="tab"
              aria-controls="extra-{$extraKey}">{$extra.title}</a>
          </li>
        {/foreach}
      </ul>

      <div class="tab-content" id="tab-content">
        {* No {block} wrappers below, unlike classic. The parent declares
           product_description / product_details / product_attachments INSIDE
           product_tabs, which this template empties. Re-declaring those names
           here would put two definitions of one block name in a single
           inheritance chain, and Smarty resolves that by position in the
           parent — the description would render into the emptied block, i.e.
           nowhere. Inlining the content sidesteps it. Nothing is lost: this
           theme is the last link in the chain, so there is no one downstream
           left to override them. *}
        <div class="tab-pane fade in{if $product.description} active js-product-tab-active{/if}" id="description" role="tabpanel">
          <div class="product-description">{$product.description nofilter}</div>
        </div>

        {include file='catalog/_partials/product-details.tpl'}

        {if $product.attachments}
          <div class="tab-pane fade in" id="attachments" role="tabpanel">
            <section class="product-attachments">
              <p class="h5 text-uppercase">{l s='Download' d='Shop.Theme.Actions'}</p>
              {foreach from=$product.attachments item=attachment}
                <div class="attachment">
                  <h4><a href="{url entity='attachment' params=['id_attachment' => $attachment.id_attachment]}">{$attachment.name}</a></h4>
                  <p>{$attachment.description}</p>
                  <a href="{url entity='attachment' params=['id_attachment' => $attachment.id_attachment]}">
                    {l s='Download' d='Shop.Theme.Actions'} ({$attachment.file_size_formatted})
                  </a>
                </div>
              {/foreach}
            </section>
          </div>
        {/if}

        {foreach from=$product.extraContent item=extra key=extraKey}
          <div class="tab-pane fade in {$extra.attr.class}" id="extra-{$extraKey}" role="tabpanel" {foreach $extra.attr as $key => $val} {$key}="{$val}"{/foreach}>
            {$extra.content nofilter}
          </div>
        {/foreach}
      </div>
    </div>
  </div>
{/block}
