{**
 * TWIZA Clair — Breadcrumb override
 *
 * Identical to classic, except the FIRST crumb ("Accueil" / the shop home
 * category) links to the Marketplace catalog root (category 2 = "Accueil")
 * instead of the site homepage — so "Accueil / Art du Textile" sends the user
 * back into the shop, not to the Twiza landing page. getCategoryLink(2)
 * auto-localises the URL (/fr/2-accueil, /ar/…).
 *
 * The last crumb also carries aria-current="page". The styling says "you are
 * here" with ink and a little weight, which a screen reader cannot see. No
 * aria-label on the <nav>: that would be a new translatable string for a
 * styling change, and an untranslated one would read English on /ar.
 *}
<nav data-depth="{$breadcrumb.count}" class="breadcrumb">
  <ol>
    {block name='breadcrumb'}
      {foreach from=$breadcrumb.links item=path name=breadcrumb}
        {block name='breadcrumb_item'}
          <li>
            {if not $smarty.foreach.breadcrumb.last}
              {if $smarty.foreach.breadcrumb.first}
                <a href="{$link->getCategoryLink(2)}"><span>{$path.title}</span></a>
              {else}
                <a href="{$path.url}"><span>{$path.title}</span></a>
              {/if}
            {else}
              <span aria-current="page">{$path.title}</span>
            {/if}
          </li>
        {/block}
      {/foreach}
    {/block}
  </ol>
</nav>
