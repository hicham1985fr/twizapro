{**
 * §11.1 — L'ÉTAT INITIAL DE LA PAGE MARKETPLACE.
 *
 * Le cahier demande trois choses à l'entrée, et la page n'en avait aucune :
 *   1. les FAMILLES COMMERCIALES sous forme de cartes ;
 *   2. un accès « Nos Univers » à côté ;
 *   3. des filtres généraux — et surtout PAS tout le catalogue déversé.
 *
 * Les deux listes viennent de twizasolidarity (`ts_families`, `ts_universes`),
 * qui exclut les branches vides : TWIZA Design et TWIZA Gift existent exprès
 * sans rien dedans, et une carte qui mène à une étagère vide est pire qu'une
 * carte absente.
 *
 * AUCUN IDENTIFIANT EN DUR ICI. Le module pose `ts_is_marketplace` en
 * comparant la catégorie courante à `PS_HOME_CATEGORY` ; le thème ne sait pas
 * que cette page porte le numéro 2, et n'a pas à le savoir.
 *}
{if !empty($ts_families) || !empty($ts_universes)}
  <div class="tw-entry">

    {if !empty($ts_families)}
      <section class="tw-entry__block" aria-labelledby="tw-entry-families">
        <h2 class="tw-entry__title" id="tw-entry-families">
          {l s='Shop by family' d='Shop.Theme.Catalog'}
        </h2>

        <ul class="tw-entry__grid">
          {foreach from=$ts_families item=family}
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
          {l s='Our universes' d='Shop.Theme.Catalog'}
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
