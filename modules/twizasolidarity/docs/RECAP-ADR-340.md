# Récap final — Header, menu Catégories et filtres « comme Etsy » (ADR-340)

Brief du propriétaire du 2026-10-13, « Refonte UX du Header + Filtres de la page Marketplace Twiza (référence : Etsy) ». Livré en cinq étapes, chacune approuvée avant d'être lancée. C'est le motif d'Etsy appliqué à l'identité TWIZA : le logo, les couleurs et les mots restent ceux de TWIZA.

**Mis à jour le 2026-10-13, après la revue.** À la demande du propriétaire, les filtres ne sont plus un tiroir par-dessus la page. Ils font partie de la page, restent masqués jusqu'à « Tous les filtres », et s'ouvrent sous la barre, comme sur la page de recherche d'Etsy. La section 4 et les tests ci-dessous décrivent ce comportement final.

**Ajouté le 2026-10-13 :** à la demande du propriétaire, les mêmes filtres sur la **page de résultats de recherche** (section 6).

**Mis à jour le 2026-10-14 :**
- **La source de « Sélections » :** le module Super Tags (twizasupertags) est désactivé, et le propriétaire le garde ainsi. L'entrée « Sélections » du menu Catégories montre donc les collections de twizatags (section 2 et limites).
- **La bande de collections :** sous le header, une bande de collections choisie en back-office s'ajoute sur le Marketplace, les catégories et la recherche. Elle a son propre récap, `RECAP-ADR-341.md`.

## Ce qui a changé, étape par étape

1. **Header** (sur toutes les pages)
   - **Ligne 1 :**
     - le logo et « ☰ Catégories » ;
     - la recherche en pilule de 48 px, bordure 2 px #222, avec un « × » pour effacer et un bouton rond couleur TWIZA ;
     - « Se connecter », « Vendre sur Twiza » (vers /devenir-partenaire) ;
     - un bouton rond qui mène à l'autre langue ;
     - les favoris et le panier.
   - **Ligne 2 :** le menu principal, centré, tous ses éléments gardés.
   - **Dessous,** sur le Marketplace, les catégories et la recherche seulement : la bande de collections d'ADR-341, hors du header fixe.
   - **Sous 1 024 px :** le logo et les icônes, puis le burger à côté d'une recherche pleine largeur.
2. **Menu Catégories** (les 12 métiers seulement, au choix du propriétaire)
   - **Ordinateur :** un méga-menu, avec les métiers en colonne et les sous-catégories du métier actif à côté.
   - **Mobile :** un tiroir de 320 px qui pousse niveau par niveau, avec le menu principal en pied.
   - **« Sélections » / « مختارات » :**
     - l'ancienne ligne de tags sous le header devient cette entrée du menu ;
     - elle liste aujourd'hui les **collections de twizatags** actives qui ont au moins un produit visible, soit 12 le 2026-10-14 ;
     - sous chaque métier, les tags de ce métier n'apparaissent que si twizasupertags est actif. Il est désactivé, donc il n'y en a aucun.
3. **Barre au-dessus de la grille**
   - « ⚙ Tous les filtres », avec le nombre de filtres actifs ; il devient « Masquer les filtres » quand ils sont ouverts.
   - Des chips qui sont de **vrais filtres** appliqués tout de suite : moins de 200 DH, « En promotion », et les valeurs les plus fréquentes du listing.
   - Le nombre de créations, avec un « i » qui précise que la livraison est gratuite.
   - Le tri en mots : « Le plus pertinent ▾ ».
4. **Les filtres, dans la page** (comme la page de recherche d'Etsy)
   - **Masqués à chaque chargement de page**, à toutes les largeurs, jusqu'à « Tous les filtres ». Ils ne clignotent pas au chargement.
   - **Ils s'ouvrent sous la barre,** qui garde toute sa largeur :
     - **à partir de 1 024 px :** une colonne de 300 px, collante, à côté de la grille (à gauche en français, à droite en arabe) ;
     - **en dessous :** un panneau au-dessus de la grille, qui la pousse vers le bas.
   - **Chaque choix s'applique tout de suite**, et la colonne reste ouverte pendant qu'on filtre.
   - En tête, « Filtres » et « Réinitialiser » (visible seulement quand un filtre est actif).
   - Toutes les sections sont ouvertes :
     - Catégories en arbre de liens (les rayons d'une collection restent des liens, décision du propriétaire) ;
     - Prix avec deux poignées et min/max, appliqué au relâchement, avec « Appliquer » ou avec Entrée ;
     - Options ;
     - attributs d'artisanat avec « Voir plus » et une recherche dans les longues listes.
5. **Revue**
   - 5 pages × 4 largeurs × 2 langues : aucun défilement horizontal, aucun chevauchement, aucune violation axe-core.
   - Parcours entier au clavier.
   - Deux défauts trouvés et corrigés, voir plus bas.

6. **Les filtres dans la recherche** (ajout du 2026-10-13)
   - Les mêmes filtres que le Marketplace (Type, Style, Matière, Technique, Origine, Catégorie, Prix, Options), masqués jusqu'à « Tous les filtres », avec les chips.
   - **« Le plus pertinent » reste l'ordre de la recherche de la boutique.** Le module de filtres trie une recherche par position dans le catalogue ; twizatags 1.5.0 remet les résultats dans l'ordre de la recherche PrestaShop.
   - Mesuré sur 22 recherches (fautes de frappe, formes arabes, aucun résultat) : mêmes nombres et même ordre qu'avant.
   - « Catégorie » y est une case à cocher qui limite les résultats à un métier, pas un arbre de liens : une recherche n'a pas de catégorie d'où partir.
   - **Deux défauts trouvés en chemin, présents aussi sur les catégories, corrigés partout :**
     - « Précédent » après un filtre ramène maintenant la liste telle qu'elle était à l'arrivée ;
     - au clavier, le focus reste sur la valeur cochée quand les filtres sont redessinés.
   - **Cinq produits** (1248, 1250, 1256, 1257, 1260) n'étaient pas dans l'index des prix du module : tout tri ou filtre par prix les faisait disparaître. Ils y sont.

## Fichiers modifiés

| Fichier | Rôle |
|---|---|
| `themes/twiza/templates/_partials/header.tpl` | le header à deux lignes |
| `themes/twiza/templates/_partials/head.tpl` | marque `<html class="tw-js">`, pour que la colonne des filtres ne clignote pas au chargement |
| `themes/twiza/templates/_partials/tw-categories.tpl` | **nouveau** — le menu Catégories (méga-menu et tiroir) |
| `themes/twiza/modules/ps_searchbar/ps_searchbar.tpl` | le « × » de la recherche |
| `themes/twiza/templates/catalog/_partials/products-top.tpl` | la barre au-dessus de la grille, le JSON `#tw-catnav` |
| `themes/twiza/templates/catalog/_partials/sort-orders.tpl` | les mots du tri |
| `themes/twiza/modules/ps_facetedsearch/…/facets.tpl` | sections toujours ouvertes, prix à deux poignées, « Options » |
| `themes/twiza/assets/css/twiza.4.css` | blocs « HEADER / CATEGORIES MENU / BAR AS ON ETSY » et « THE FILTERS, PART OF THE PAGE », jetons `--tw-x-*` |
| `themes/twiza/assets/js/custom.4.js` | `catMenu`, `searchClear`, `quickChips`, `filterDrawer` (la colonne des filtres dans la page ; ils remplacent `mobileMenu`, `facetAccordion`, `facetLogic` et l'ancien tiroir) |
| `modules/twizacontent/` 1.6.0 | `classes/TwizaCatMenu.php` (l'arbre, en cache, vidé par les hooks de catégorie), clés `univers_cat` / `families_cat` |
| `modules/twizasupertags/` 1.6.0 | `TagPages::menuByTop` + `TagProductsQuery::headerByTop` (les tags par métier, 10 min de cache) — **module désactivé** (le propriétaire le garde ainsi, 2026-10-14) : ce code ne sert pas tant qu'il l'est |
| `modules/twizatags/` 1.5.0 | `CollectionSearchProvider` (la recherche passe par les filtres, ordre de pertinence gardé), `FacetedCollectionSearchProvider` (les filtres dessinés par le thème), répond avant ps_facetedsearch |
| `themes/twiza/config/theme.yml`, `config/themes/twiza/shop1.json` | la page de recherche prend la mise en page à colonne |
| `../twiza-tools/search-facets.php` | `up` / `down` / `status` : attache ou retire les filtres de la recherche (hors dépôt) |
| `modules/twizatags/tests`, `modules/twizasupertags/tests` | assertions mises à jour |

## Points à tester à la main

1. **Header** sur la page d'accueil, le Marketplace, une catégorie, une fiche produit et la recherche, en FR et en AR, sur un vrai téléphone et une tablette :
   - rien ne se chevauche ;
   - « × » vide la recherche ;
   - le bouton de langue mène à l'autre langue.
2. **« ☰ Catégories » sur ordinateur :**
   - le survol d'un métier montre ses sous-catégories ;
   - « Sélections » montre les collections (Tapis & Textile, Beauté & Soin…), chacune ouvrant sa page ;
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
   - à l'arrivée sur une catégorie, aucun filtre n'est visible, pas même un instant ;
   - un clic : la colonne s'ouvre sous la barre, à côté de la grille sur ordinateur et au-dessus sur téléphone, sans que la barre bouge ;
   - cocher une valeur : la grille, l'adresse et les chips changent tout de suite, et la colonne reste ouverte ;
   - le prix au curseur (appliqué au relâchement) et en saisie, puis « Appliquer » ;
   - « Réinitialiser » ;
   - « Masquer les filtres » referme la colonne et la grille reprend toute la largeur ;
   - une nouvelle page repart avec les filtres masqués ;
   - « Précédent » du navigateur après un filtre : la liste redevient celle de l'arrivée ;
   - au clavier, Espace sur une case : le focus reste sur la case.
6. **La recherche** (« argan », « tapis », « زيت », un mot mal écrit, un mot sans résultat) :
   - les résultats et leur ordre sont ceux d'avant ;
   - « Tous les filtres » ouvre la colonne, une valeur filtre tout de suite et garde les mots tapés ;
   - les chips (« Moins de 200 DH »…) et « Affiner par collection » fonctionnent ensemble ;
   - sans résultat : le message habituel, sans bouton de filtres.
7. **Au lecteur d'écran (VoiceOver / TalkBack) :**
   - le menu Catégories s'annonce comme un dialogue, et la colonne des filtres comme une région nommée « Filtres » ;
   - le bouton « Tous les filtres » annonce s'il est ouvert ou fermé ;
   - les chips actives disent « Retirer le filtre : … ».
8. **Le back-office :** vérifier que modifier, déplacer ou masquer une catégorie se reflète tout de suite dans le menu Catégories.

## Limites et choix à connaître

- **Filtres remplacés** (décision du propriétaire), parce qu'ils n'ont pas de données ou vont contre le modèle :
  - Livraison gratuite : tous les transporteurs sont gratuits ; c'est dit en texte ;
  - Personnalisable : 0 produit ;
  - Meilleures notes : pas d'avis ;
  - Coopérative / Top artisan / Ville d'expédition : le fabricant n'est jamais montré, et l'allocateur choisit le fournisseur.
- **Couleur** n'apparaît que si la facette « Couleur principale » est configurée pour la catégorie : 24 produits la portent aujourd'hui.
- **Catégories dans les filtres :** des liens, pas des cases. Sur une collection (ADR-326), ses rayons s'ouvrent comme des pages au lieu d'être cochés comme filtres. Le propriétaire a confirmé ce choix le 2026-10-13.
- **« Sélections » et les Super Tags :**
  - à la livraison (2026-10-13), « Sélections » montrait les Super Tags, dont seuls 3 sur 11 touchaient un métier. Leur type avait été renommé « مختارات » / « Sélections » par le propriétaire (il s'appelait « Type A ») ;
  - **depuis, twizasupertags est désactivé.** Le propriétaire a confirmé le 2026-10-14 qu'il reste ainsi ;
  - « Sélections » montre donc les collections de twizatags. Le nom de l'entrée vient du thème (« Sélections » / « مختارات »), et ne dépend plus du module ;
  - aucun tag n'apparaît sous les métiers ;
  - aucune page ne casse : le thème lit ces données avec une valeur par défaut vide.
- **Bouton des filtres :** sur Etsy, il s'appelle « Show filters » / « Hide filters ». Ici, « Tous les filtres » / « Masquer les filtres », le nom choisi par le propriétaire.
- **Ouvert ou fermé :** l'état n'est pas retenu d'une page à l'autre ; chaque page repart masquée, comme demandé.
- **Troisième niveau du menu :** construit, mais vide dans les données d'aujourd'hui.
- **La page de recherche** a ses filtres depuis le 2026-10-13. Ils viennent du mode « expérimental » de ps_facetedsearch pour la recherche : `php ../twiza-tools/search-facets.php down` les retire et rend la recherche d'origine, sans rien d'autre à défaire. Elle répond en 0,47–0,78 s, environ 0,1 s de plus pour compter les filtres.
- **Avec une collection choisie** (« Affiner par collection »), les nombres affichés à côté des filtres comptent toutes les correspondances de la recherche, pas seulement celles de la collection.
- **À exactement 1 024 px,** la recherche fait 229 px en français : la ligne 1 porte toutes les actions.
- **Performance :**
  - CSS +2,0 Ko et JS +2,5 Ko compressés ;
  - côté serveur, l'arbre et les tags coûtent moins de 0,5 ms par page (en cache) ;
  - les temps de réponse mesurés le 2026-10-13 (Marketplace ≈ 0,75 s, fiche produit ≈ 0,33 s) suivent la charge de l'hébergement mutualisé (load average ≈ 10 au moment de la mesure), pas ce travail.

## Défauts trouvés pendant la revue, corrigés

- Dans le tiroir de la première version, Tab rendait le focus à la page sous le tiroir après le « × » blanc. C'est corrigé, puis devenu sans objet : les filtres font maintenant partie de la page, sans fenêtre ni piège à focus. Le menu Catégories, lui, reste un dialogue : 0 sortie en 110 Tab/Maj+Tab.
- Sur la fiche produit à 768 px, le cœur des favoris dépassait l'écran de 9 px : la ligne quantité / « Ajouter au panier » / cœur passe maintenant à la ligne.
