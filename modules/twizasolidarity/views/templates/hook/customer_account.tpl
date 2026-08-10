{*
 * TWIZA Solidarity — the cooperative entry on the customer account page.
 *
 * Rendered ONLY for a customer whose cooperative context resolves. An ordinary
 * buyer never reaches this file: the hook returns an empty string before it is
 * loaded, so there is no disabled link and no hint that such an area exists.
 *
 * The markup follows the theme's own account-link convention so it sits with
 * the other tiles rather than beside them.
 *}
<a id="ts-cooperative-space-link"
   class="col-lg-4 col-md-6 col-sm-6 col-xs-12 link-item ts-account-link"
   href="{$ts_space_url|escape:'html':'UTF-8'}">
  <i class="material-icons">store</i>
  {l s='Cooperative area' d='Modules.Twizasolidarity.Shop'}
  <span class="ts-account-link__hint">
    {l s='Your offers and your stock at TWIZA' d='Modules.Twizasolidarity.Shop'}
  </span>
</a>
