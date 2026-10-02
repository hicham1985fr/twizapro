{**
 * TWIZA Clair — Breadcrumb override
 *
 * Classic's markup; the trail itself is decided in _partials/tw-crumbs.tpl,
 * which the structured data reads too, so the two can never disagree.
 *
 * WHERE IT PRINTS. On a category page below the Marketplace root the trail sits
 * ABOVE the hero, as in the owner's mockup: catalog/listing/category.tpl
 * includes this file at the top of the page with `twBcTop=true`, and the
 * layout's own include — which comes later, inside the container — prints
 * nothing there. Everywhere else the layout's include is the one that prints.
 *}
{* `isset($listing)`: a category the visitor may not see renders errors/forbidden
   instead of the listing, so nothing printed the trail at the top. *}
{assign var=twBcSkip value=($page.page_name == 'category' && isset($listing) && empty($twBcTop) && empty($category.is_root_category))}
{if !$twBcSkip}
{include file='_partials/tw-crumbs.tpl'}
<nav data-depth="{$twCrumbs|count}" class="breadcrumb">
  <ol>
    {block name='breadcrumb'}
      {foreach from=$twCrumbs item=path name=breadcrumb}
        {block name='breadcrumb_item'}
          <li>
            {if not $smarty.foreach.breadcrumb.last}
              <a href="{$path.url}"><span>{$path.title}</span></a>
            {else}
              <span>{$path.title}</span>
            {/if}
          </li>
        {/block}
      {/foreach}
    {/block}
  </ol>
</nav>
{/if}
