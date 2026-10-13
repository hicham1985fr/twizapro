# Récap final — Header, menu Catégories et filtres « comme Etsy » (ADR-340)

Brief du propriétaire du 2026-10-13, « Refonte UX du Header + Filtres de la page Marketplace Twiza (référence : Etsy) ». Livré en cinq étapes, chacune approuvée avant d'être lancée. C'est le motif d'Etsy appliqué à l'identité TWIZA : le logo, les couleurs et les mots restent ceux de TWIZA.

## Ce qui a changé, étape par étape

1. **Header** (sur toutes les pages)
   - **Ligne 1 :**
     - le logo et « ☰ Catégories » ;
     - la recherche en pilule de 48 px, bordure 2 px #222, avec un « × » pour effacer et un bouton rond couleur TWIZA ;
     - « Se connecter », « Vendre sur Twiza » (vers /devenir-partenaire) ;
     - un bouton rond qui mène à l'autre langue ;
     - les favoris et le panier.
   - **Ligne 2 :** le menu principal, centré, tous ses éléments gardés.
   - **Sous 1 024 px :** le logo et les icônes, puis le burger à côté d'une recherche pleine largeur.
2. **Menu Catégories** (les 12 métiers seulement, au choix du propriétaire)
   - **Ordinateur :** un méga-menu, avec les métiers en colonne et les sous-catégories du métier actif à côté.
   - **Mobile :** un tiroir de 320 px qui pousse niveau par niveau, avec le menu principal en pied.
   - **Super Tags :** ils étaient une ligne sous le header ; ils deviennent l'entrée « Sélections », et apparaissent aussi sous chaque métier qui en a.
3. **Barre au-dessus de la grille**
   - « ⚙ Tous les filtres », avec le nombre de filtres actifs.
   - Des chips qui sont de **vrais filtres** appliqués tout de suite : moins de 200 DH, « En promotion », et les valeurs les plus fréquentes du listing.
   - Le nombre de créations, avec un « i » qui précise que la livraison est gratuite.
   - Le tri en mots : « Le plus pertinent ▾ ».
4. **Tiroir « Tous les filtres »**
   - 480 px depuis le côté de début (la droite en arabe), « × » blanc sur le voile.
   - Toutes les sections sont ouvertes :
     - Catégories en arbre de liens ;
     - Prix avec deux poignées, min/max et « Appliquer » ;
     - Options ;
     - attributs d'artisanat avec « Voir plus ».
   - **Les changements sont en attente :** le nombre se met à jour en direct, et seul « Afficher les résultats (N créations) » les applique. Fermer sans appliquer remet tout comme avant.
5. **Revue**
   - 5 pages × 4 largeurs × 2 langues : aucun défilement horizontal, aucun chevauchement, aucune violation axe-core.
   - Parcours entier au clavier.
   - Deux défauts trouvés et corrigés, voir plus bas.

## Fichiers modifiés

| Fichier | Rôle |
|---|---|
| `themes/twiza/templates/_partials/header.tpl` | le header à deux lignes |
| `themes/twiza/templates/_partials/tw-categories.tpl` | **nouveau** — le menu Catégories (méga-menu et tiroir) |
| `themes/twiza/modules/ps_searchbar/ps_searchbar.tpl` | le « × » de la recherche |
| `themes/twiza/templates/catalog/_partials/products-top.tpl` | la barre au-dessus de la grille, le JSON `#tw-catnav` |
| `themes/twiza/templates/catalog/_partials/sort-orders.tpl` | les mots du tri |
| `themes/twiza/modules/ps_facetedsearch/…/facets.tpl` | sections toujours ouvertes, prix à deux poignées, « Options » |
| `themes/twiza/assets/css/twiza.4.css` | blocs « HEADER / CATEGORIES MENU / BAR / TOUS LES FILTRES AS ON ETSY », jetons `--tw-x-*` |
| `themes/twiza/assets/js/custom.4.js` | `catMenu`, `searchClear`, `quickChips`, `filterDrawer` (remplacent `mobileMenu`, `facetAccordion`, `facetLogic` et l'ancien `filterDrawer`) |
| `modules/twizacontent/` 1.6.0 | `classes/TwizaCatMenu.php` (l'arbre, en cache, vidé par les hooks de catégorie), clés `univers_cat` / `families_cat` |
| `modules/twizasupertags/` 1.6.0 | `TagPages::menuByTop` + `TagProductsQuery::headerByTop` (les tags par métier, 10 min de cache) |
| `modules/twizatags/tests`, `modules/twizasupertags/tests` | assertions mises à jour |

## Points à tester à la main

1. **Header** sur la page d'accueil, le Marketplace, une catégorie, une fiche produit et la recherche, en FR et en AR, sur un vrai téléphone et une tablette :
   - rien ne se chevauche ;
   - « × » vide la recherche ;
   - le bouton de langue mène à l'autre langue.
2. **« ☰ Catégories » sur ordinateur :**
   - le survol d'un métier montre ses sous-catégories ;
   - Échap et un clic à l'extérieur ferment le menu ;
   - au clavier, Tab, ↓↑, puis → (← en arabe) entrent dans le panneau.
3. **Le burger sur téléphone :**
   - un métier glisse, « ‹ » revient ;
   - le menu principal, « Vendre sur Twiza » et la langue sont en bas ;
   - la page derrière ne défile pas.
4. **Une chip** (« Moins de 200 DH », une matière) :
   - la grille et l'adresse changent sans recharger ;
   - la chip devient noire avec « × », et « × » l'enlève.
5. **« Tous les filtres » :**
   - cocher deux valeurs : le nombre change, la grille ne bouge pas ;
   - Échap : rien n'est appliqué ;
   - recommencer, puis « Afficher les résultats » : la grille, l'adresse et les chips suivent ;
   - le prix au curseur et en saisie, puis « Appliquer » ;
   - « Réinitialiser ».
6. **Au lecteur d'écran (VoiceOver / TalkBack) :**
   - le menu et le tiroir s'annoncent comme des dialogues ;
   - les chips actives disent « Retirer le filtre : … ».
7. **Le back-office :** vérifier que modifier, déplacer ou masquer une catégorie se reflète tout de suite dans le menu Catégories.

## Limites et choix à connaître

- **Filtres remplacés** (décision du propriétaire), parce qu'ils n'ont pas de données ou vont contre le modèle :
  - Livraison gratuite : tous les transporteurs sont gratuits ; c'est dit en texte ;
  - Personnalisable : 0 produit ;
  - Meilleures notes : pas d'avis ;
  - Coopérative / Top artisan / Ville d'expédition : le fabricant n'est jamais montré, et l'allocateur choisit le fournisseur.
- **Couleur** n'apparaît que si la facette « Couleur principale » est configurée pour la catégorie : 24 produits la portent aujourd'hui.
- **Catégories du tiroir :** des liens, pas des cases. Sur une collection (ADR-326), ses rayons s'ouvrent maintenant comme des pages au lieu d'être cochés comme filtres. C'est réversible si le propriétaire préfère l'ancien comportement.
- **Super Tags :** seuls 3 des 11 tags du header touchent un métier par leurs produits ; d'où l'entrée « Sélections » qui les montre tous. Le nom du type, « Type A », est provisoire et n'est pas affiché.
- **Troisième niveau du menu :** construit, mais vide dans les données d'aujourd'hui.
- **La page de recherche** n'a pas de facettes dans PrestaShop : on n'y voit que le nombre et le tri.
- **À exactement 1 024 px,** la recherche fait 229 px en français : la ligne 1 porte toutes les actions.
- **Performance :**
  - CSS +2,0 Ko et JS +3,4 Ko compressés ;
  - côté serveur, l'arbre et les tags coûtent moins de 0,5 ms par page (en cache) ;
  - les temps de réponse mesurés le 2026-10-13 (Marketplace ≈ 0,75 s, fiche produit ≈ 0,33 s) suivent la charge de l'hébergement mutualisé (load average ≈ 10 au moment de la mesure), pas ce travail.

## Défauts trouvés pendant la revue, corrigés

- Dans le tiroir, après le « × » blanc (le dernier élément de la page), Tab rendait le focus à la page sous le tiroir. Le tiroir gère désormais chaque Tab lui-même : 0 sortie en 160 Tab/Maj+Tab, dans 4 combinaisons.
- Sur la fiche produit à 768 px, le cœur des favoris dépassait l'écran de 9 px : la ligne quantité / « Ajouter au panier » / cœur passe maintenant à la ligne.
