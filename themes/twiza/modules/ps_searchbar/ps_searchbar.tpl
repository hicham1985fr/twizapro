{**
 * TWIZA Clair — search override: clean pill with inline SVG magnifier.
 *}
<div id="search_widget" class="search-widgets tw-searchbar" data-search-controller-url="{$search_controller_url}">
  <form method="get" action="{$search_controller_url}">
    <input type="hidden" name="controller" value="search">
    <svg class="tw-search-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg>
    <input type="text" name="s" value="{$search_string}" placeholder="{l s='Rechercher…' d='Shop.Theme.Catalog'}" aria-label="{l s='Search' d='Shop.Theme.Catalog'}">
  </form>
</div>
