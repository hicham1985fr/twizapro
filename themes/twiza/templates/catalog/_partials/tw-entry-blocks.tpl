{**
 * §11.1 — L'ÉTAT INITIAL DE LA PAGE MARKETPLACE.
 *
 * Le cahier demande trois choses à l'entrée, et la page n'en avait aucune :
 *   1. les FAMILLES COMMERCIALES sous forme de cartes ;
 *   2. un accès « Nos Univers » à côté ;
 *   3. des filtres généraux — et surtout PAS tout le catalogue déversé.
 *
 * Les deux listes viennent des modules — `ts_families` de twizatags,
 * `ts_universes` de twizasolidarity (ADR-328) — qui excluent les branches
 * vides : une carte qui mène à une étagère vide est pire qu'une carte absente.
 *
 * AUCUN IDENTIFIANT EN DUR ICI. Le module pose `ts_is_marketplace` en
 * comparant la catégorie courante à `PS_HOME_CATEGORY` ; le thème ne sait pas
 * que cette page porte le numéro 2, et n'a pas à le savoir.
 *}
{* ADR-333 phase 5 — with twizatags off, the row of families is the Super
   Tags of a type placed « on the Marketplace » (twizasupertags): the CPS §5
   Super Tags ARE the commercial families. Never both: twizatags wins if it is
   ever switched back on, as for the bar under the header. *}
{if !empty($ts_families)}
  {assign var=twEnFamilyList value=$ts_families}
{else}
  {assign var=twEnFamilyList value=$st_marketplace|default:[]}
{/if}
{if !empty($twEnFamilyList) || !empty($ts_universes)}
  {* The two headings used to be {l s='Shop by family'} and {l s='Our universes'}
     in Shop.Theme.Catalog — strings the core catalogue has never held, so they
     printed in English on the French and the Arabic page alike. Written here in
     both languages, as the rest of the theme's own copy is. « مجال » is the
     owner's word for a commercial family, « عوالمنا » is what the site already
     calls « Nos univers » (twizacontent). *}
  {if $language.iso_code == 'ar'}
    {assign var=twEnFamilies value='تصفّح حسب المجال'}
    {assign var=twEnUniverses value='عوالمنا'}
  {else}
    {assign var=twEnFamilies value='Parcourir par famille'}
    {assign var=twEnUniverses value='Nos univers'}
  {/if}
  <div class="tw-entry">

    {if !empty($twEnFamilyList)}
      <section class="tw-entry__block" aria-labelledby="tw-entry-families">
        <h2 class="tw-entry__title" id="tw-entry-families">
          {$twEnFamilies}
        </h2>

        <ul class="tw-entry__grid">
          {foreach from=$twEnFamilyList item=family}
            <li class="tw-entry__card">
              <a href="{$family.url|escape:'html':'UTF-8'}">
                <span class="tw-entry__name">{$family.name|escape:'html':'UTF-8'}</span>
                <span class="tw-entry__count">{$family.count|intval}</span>
              </a>
            </li>
          {/foreach}
        </ul>
      </section>
    {/if}

    {if !empty($ts_universes)}
      <section class="tw-entry__block tw-entry__block--universes" aria-labelledby="tw-entry-universes">
        <h2 class="tw-entry__title" id="tw-entry-universes">
          {$twEnUniverses}
        </h2>

        <ul class="tw-entry__grid tw-entry__grid--universes">
          {foreach from=$ts_universes item=universe}
            <li class="tw-entry__card tw-entry__card--universe">
              <a href="{$universe.url|escape:'html':'UTF-8'}">
                <span class="tw-entry__name">{$universe.name|escape:'html':'UTF-8'}</span>
                <span class="tw-entry__count">{$universe.count|intval}</span>
              </a>
            </li>
          {/foreach}
        </ul>
      </section>
    {/if}

  </div>
{/if}
