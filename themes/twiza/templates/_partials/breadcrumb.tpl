{**
 * TWIZA Clair — Breadcrumb override
 *
 * Identical to classic, except the FIRST crumb ("Accueil" / the shop home
 * category) links to the Marketplace catalog root (the map’s « marketplace » category; here 2 = « Marketplace »)
 * instead of the site homepage — so "Accueil / Art du Textile" sends the user
 * back into the shop, not to the Twiza landing page. getCategoryLink
 * auto-localises the URL (/fr/2-accueil, /ar/…).
 *}
<nav data-depth="{$breadcrumb.count}" class="breadcrumb">
  <ol>
    {block name='breadcrumb'}
      {foreach from=$breadcrumb.links item=path name=breadcrumb}
        {block name='breadcrumb_item'}
          <li>
            {if not $smarty.foreach.breadcrumb.last}
              {if $smarty.foreach.breadcrumb.first}
                <a href="{$link->getCategoryLink($twiza_map.marketplace|default:2)}"><span>{$path.title}</span></a>
              {else}
                <a href="{$path.url}"><span>{$path.title}</span></a>
              {/if}
            {else}
              <span>{$path.title}</span>
            {/if}
          </li>
        {/block}
      {/foreach}
    {/block}
  </ol>
</nav>
