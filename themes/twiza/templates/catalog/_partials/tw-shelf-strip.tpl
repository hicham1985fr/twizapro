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
              {* ── Mode & Accessoires (2026-10-02) ── *}
              {elseif $shelf.slug == 'djellabas-gandouras'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M12 5h8l2 4 4 3-2 3-2-1v13H10V14l-2 1-2-3 4-3z"/>
                  <path d="M13 5c0 3 6 3 6 0M16 9v18"/>
                </svg>
              {elseif $shelf.slug == 'caftans-takchitas'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M12 5h8l2 5 4 3-2 3-2-1 3 12H7l3-12-2 1-2-3 4-3z"/>
                  <path d="M10 15h12M16 5v10"/>
                </svg>
              {elseif $shelf.slug == 'robes-ensembles'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M13 4l1 6h4l1-6"/>
                  <path d="M14 10L9 27h14l-5-17"/>
                  <path d="M12 18h8"/>
                </svg>
              {elseif $shelf.slug == 'vestes-kimonos'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M11 5L5 9l2 6 3-1v13h12V14l3 1 2-6-6-4"/>
                  <path d="M11 5l5 8 5-8M16 13v14"/>
                </svg>
              {elseif $shelf.slug == 'sacs-pochettes'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M7 12h18l-2 14H9z"/>
                  <path d="M12 12V9a4 4 0 0 1 8 0v3"/>
                </svg>
              {elseif $shelf.slug == 'bijoux'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M7 6c0 8 4 12 9 12s9-4 9-12"/>
                  <path d="M16 18l-3 4 3 4 3-4z"/>
                </svg>
              {elseif $shelf.slug == 'accessoires'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M4 20c0-3 3-5 7-5h6c4 0 9 2 11 5v2H4z"/>
                  <path d="M11 15c1-3 5-3 6 0"/>
                </svg>
              {* ── Beauté & Soin ── *}
              {elseif $shelf.slug == 'huiles'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M13 4h6v4l2 3v15H11V11l2-3z"/>
                  <path d="M13 8h6M16 15c-2 3-2 5 0 5s2-2 0-5z"/>
                </svg>
              {elseif $shelf.slug == 'eaux-florales'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M11 12h10v14H11z"/>
                  <path d="M14 12V8h4v4M18 9h3"/>
                  <circle cx="16" cy="19" r="2"/>
                </svg>
              {elseif $shelf.slug == 'savons-gommages'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <rect x="5" y="15" width="18" height="10" rx="3"/>
                  <circle cx="22" cy="9" r="3"/>
                  <circle cx="27" cy="13" r="1.5"/>
                  <circle cx="15" cy="10" r="1.5"/>
                </svg>
              {elseif $shelf.slug == 'cremes-serums'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M7 14h18v10a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2z"/>
                  <rect x="8" y="9" width="16" height="5" rx="1"/>
                </svg>
              {elseif $shelf.slug == 'cheveux'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M5 12h22v4H5z"/>
                  <path d="M7 16v8M10 16v8M13 16v8M16 16v8M19 16v8M22 16v8M25 16v8"/>
                </svg>
              {elseif $shelf.slug == 'parfums'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <rect x="9" y="13" width="14" height="13" rx="2"/>
                  <path d="M13 13V9h6v4M14 9V6h4v3"/>
                </svg>
              {elseif $shelf.slug == 'poudres-plantes'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M5 17h22c0 6-5 9-11 9S5 23 5 17z"/>
                  <path d="M16 15c0-5 4-9 9-9 0 5-4 9-9 9zM16 15l5-5"/>
                </svg>
              {elseif $shelf.slug == 'maquillage'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M12 27h8V15h-8z"/>
                  <path d="M13 15v-4l6-4v8"/>
                  <path d="M12 20h8"/>
                </svg>
              {* ── Produits du terroir ── *}
              {elseif $shelf.slug == 'miel'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M9 11h14v13a3 3 0 0 1-3 3h-8a3 3 0 0 1-3-3z"/>
                  <path d="M8 8h16v3H8z"/>
                  <path d="M12 17l4-2 4 2v4l-4 2-4-2z"/>
                </svg>
              {elseif $shelf.slug == 'couscous-cereales'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M16 28V8"/>
                  <path d="M16 10c-3-1-4-4-4-6 3 1 4 3 4 6zM16 10c3-1 4-4 4-6-3 1-4 3-4 6zM16 16c-3-1-4-4-4-6 3 1 4 3 4 6zM16 16c3-1 4-4 4-6-3 1-4 3-4 6zM16 22c-3-1-4-4-4-6 3 1 4 3 4 6zM16 22c3-1 4-4 4-6-3 1-4 3-4 6z"/>
                </svg>
              {elseif $shelf.slug == 'epices'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M5 25h22"/>
                  <path d="M8 25c2-8 5-12 8-14 3 2 6 6 8 14"/>
                  <path d="M16 11V6M13 20h.01M19 18h.01M16 22h.01"/>
                </svg>
              {elseif $shelf.slug == 'thes-infusions'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M9 14h14v8a4 4 0 0 1-4 4h-6a4 4 0 0 1-4-4z"/>
                  <path d="M23 16l5-3M9 16c-3 0-4 4-1 5M12 14c0-3 8-3 8 0M16 9v2"/>
                </svg>
              {elseif $shelf.slug == 'pates-a-tartiner-confitures'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M9 12h14v12a3 3 0 0 1-3 3h-8a3 3 0 0 1-3-3z"/>
                  <path d="M7 8h18l-2 4H9zM12 18h8"/>
                </svg>
              {elseif $shelf.slug == 'huiles-vinaigres'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M8 12l2-3V5h3v4l2 3v14H8z"/>
                  <path d="M18 14l2-3V7h3v4l2 3v12h-7z"/>
                </svg>
              {elseif $shelf.slug == 'dattes-cafe'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M5 15h14v5a5 5 0 0 1-5 5h-4a5 5 0 0 1-5-5z"/>
                  <path d="M19 17h2a2 2 0 0 1 0 4h-2M9 12c0-2 2-2 2-4M13 12c0-2 2-2 2-4"/>
                  <path d="M25 4c2 0 3 2.5 3 5s-1 5-3 5-3-2.5-3-5 1-5 3-5z"/>
                </svg>
              {* « Maison & Décoration » (2026-10-05) *}
              {elseif $shelf.slug == 'vannerie'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M5 13h22l-2.5 12h-17z"/>
                  <path d="M11 13c0-6 10-6 10 0"/>
                  <path d="M7 17.5h18M8 21.5h16M12 13l2 12M20 13l-2 12"/>
                </svg>
              {elseif $shelf.slug == 'table-cuisine'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <ellipse cx="16" cy="25" rx="11" ry="2.5"/>
                  <path d="M10 22c0-5 2.7-8 6-8s6 3 6 8z"/>
                  <path d="M22 18l4-3M10 18.5l-3-1.5M14.5 14a1.5 1.5 0 0 1 3 0"/>
                </svg>
              {elseif $shelf.slug == 'tableaux'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <rect x="5" y="6" width="22" height="20" rx="1"/>
                  <rect x="8.5" y="9.5" width="15" height="13"/>
                  <path d="M9 21l4.5-5 3.5 3.5 2.5-2.5 4 4"/>
                </svg>
              {elseif $shelf.slug == 'bougies-lumiere'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <rect x="12" y="13" width="8" height="13" rx="1"/>
                  <path d="M16 4c2.2 2.6 2.2 5.2 0 6.5-2.2-1.3-2.2-3.9 0-6.5z"/>
                  <path d="M16 10.5V13M8 26h16"/>
                </svg>
              {elseif $shelf.slug == 'objets-rangement'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M6 13h20v12H6z"/>
                  <path d="M5 8h22v5H5z"/>
                  <path d="M13.5 17h5"/>
                </svg>
              {elseif $shelf.slug == 'mobilier-amenagement'}
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M9 13V9a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v4"/>
                  <path d="M5 15a2 2 0 0 1 4 0v3h14v-3a2 2 0 0 1 4 0v6H5z"/>
                  <path d="M8 21v4M24 21v4"/>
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
