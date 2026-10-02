{**
 * TWIZA — la bande des étagères d'une famille commerciale.
 *
 * Elle rend `$ts_shelf_strip`, posé par twizasolidarity sur une page de famille
 * ou d'étagère et NULLE PART AILLEURS. Pas de condition sur un identifiant ici :
 * le thème ne connaît aucun id de catégorie, et une bande vide ne rend rien.
 *
 * LES DEUX ÉTAGÈRES VIDES SONT MONTRÉES. « Poufs » et « Tentures murales » ont
 * été créées sans produit, par décision du propriétaire du 2026-10-02, pour que
 * la forme de la famille se voie avant d'être remplie. Elles portent donc leur
 * tuile, avec un compte à zéro qui ne ment pas, et un lien qui mène à une page
 * disant « aucun produit ». C'est le contraire d'un rayon fantôme : on voit
 * qu'il existe et on voit qu'il est vide.
 *
 * L'ICÔNE EST CHOISIE SUR LE `slug`, PAS SUR LE NOM TRADUIT : le site arabe doit
 * dessiner les mêmes images que le français. Un slug inconnu reçoit l'icône
 * neutre plutôt que rien — une tuile sans image casserait l'alignement de la
 * bande entière.
 *}
{if !empty($ts_shelf_strip)}
  {assign var=twStripRTL value=($language.iso_code == 'ar')}

  <nav class="tw-shelves{if $twStripRTL} tw-shelves--rtl{/if}"
       aria-label="{if $twStripRTL}أقسام هذه العائلة{else}Rayons de cette famille{/if}">
    <ul class="tw-shelves__list">
      {foreach from=$ts_shelf_strip item=shelf}
        <li class="tw-shelves__item{if $shelf.active} tw-shelves__item--on{/if}">
          <a class="tw-shelves__link" href="{$shelf.url|escape:'html':'UTF-8'}"
             {if $shelf.active}aria-current="page"{/if}>
            <span class="tw-shelves__icon" aria-hidden="true">
              {strip}
              {if $shelf.slug == 'tapis'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <rect x="4" y="7" width="24" height="18" rx="1.5"/>
                  <path d="M8 7v18M24 7v18M4 12h24M4 20h24"/>
                  <path d="M12 12l4 4 4-4M12 20l4-4 4 4"/>
                </svg>
              {elseif $shelf.slug == 'coussins'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M7 7h18a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2z"/>
                  <path d="M9 11c3 3 11 3 14 0M9 21c3-3 11-3 14 0"/>
                </svg>
              {elseif $shelf.slug == 'plaids'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M5 10h22v13a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2z"/>
                  <path d="M5 10c3-4 19-4 22 0"/>
                  <path d="M11 14v11M21 14v11"/>
                </svg>
              {elseif $shelf.slug == 'poufs'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <ellipse cx="16" cy="12" rx="10" ry="4"/>
                  <path d="M6 12v7c0 2.2 4.5 4 10 4s10-1.8 10-4v-7"/>
                  <path d="M12 12.5v10M20 12.5v10"/>
                </svg>
              {elseif $shelf.slug == 'tentures-murales'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M5 6h22"/>
                  <path d="M8 6v16l-2 4h20l-2-4V6"/>
                  <path d="M13 10h6M12 15h8M13 20h6"/>
                </svg>
              {elseif $shelf.slug == 'tapis-de-table'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <rect x="4" y="11" width="24" height="10" rx="1.5"/>
                  <path d="M4 14h24M4 18h24"/>
                  <path d="M9 21v4M23 21v4"/>
                </svg>
              {elseif $shelf.slug == 'tissus'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M6 7c4 3 16 3 20 0v18c-4 3-16 3-20 0z"/>
                  <path d="M6 13c4 3 16 3 20 0M6 19c4 3 16 3 20 0"/>
                </svg>
              {else}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <rect x="5" y="8" width="22" height="16" rx="2"/>
                  <path d="M5 14h22"/>
                </svg>
              {/if}
              {/strip}
            </span>
            <span class="tw-shelves__name">{$shelf.name|escape:'html':'UTF-8'}</span>
            {* Le compte est dit, y compris quand il vaut zéro : une étagère
               vide qui se présente comme pleine est le seul mensonge que cette
               bande pourrait raconter. *}
            <span class="tw-shelves__count{if !$shelf.count} tw-shelves__count--none{/if}">
              {$shelf.count|intval}
            </span>
          </a>
        </li>
      {/foreach}
    </ul>
  </nav>
{/if}
