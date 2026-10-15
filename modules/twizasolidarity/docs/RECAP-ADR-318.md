# Récap — Les spécialités des producteurs (ADR-318, ADR-319)

Le 2026-10-01, le propriétaire a demandé si le système sait qu'on propose du cuivre à un artisan du cuivre, et non un tapis. Ses choix :

- une spécialité est une **catégorie du catalogue** ;
- **le producteur la déclare, TWIZA l'approuve** ;
- hors spécialité, un producteur reçoit un **avertissement**, pas un refus.

Mis à jour le 2026-10-15 : la liste « Ajouter une spécialité » ne montre plus que les métiers (voir « 3 »).

## Ce qui a changé

1. **Déclarer et approuver** (ADR-318, 2026-10-01)
   - **Côté partenaire**, dans « Votre profil » ▸ « Vos spécialités », le partenaire :
     - déclare « Ajouter une spécialité » ou « Retirer une spécialité » ;
     - choisit la catégorie ;
     - ajoute, s'il veut, « Ce que vous y fabriquez ».
   - **La déclaration reste en attente** (« Envoyée à TWIZA — à vérifier ») et peut être retirée. Une seule déclaration en attente par catégorie.
   - **Côté TWIZA**, l'écran « Profils à vérifier » / « ملفات الشركاء للمراجعة » approuve ou refuse, avec une raison. L'approbation inscrit la spécialité et clôt la déclaration ensemble.
   - **Le responsable déclare ; un opérateur lit.**
   - **Quand TWIZA propose un produit aux producteurs** (« Produits proposés aux producteurs »), un producteur dont aucune spécialité approuvée ne couvre les catégories du produit est marqué « hors de ses spécialités approuvées ». L'écran dit combien de producteurs sont dans ce cas, et **rien n'est refusé** : TWIZA décide.
2. **Les suggestions** (ADR-319, 2026-10-01)
   - **Où :** sous « Suggérées d'après vos produits », le producteur voit les catégories de la liste où sont rangés les produits qu'il propose déjà, avec combien de ses produits s'y trouvent.
   - **Ce qui en est exclu :** les catégories déjà détenues et celles déjà en attente.
   - **Un clic sur « La déclarer »** crée une déclaration, que TWIZA approuve comme les autres. Rien n'est approuvé à sa place.
3. **La liste ne montre que les métiers** (2026-10-15)
   - **Avant :** la liste prenait toutes les catégories finales du catalogue, soit 84 choix. On y trouvait les sous-catégories des métiers, mais aussi :
     - les collections (« Hicham Test », « TWIZA Design », « TWIZA Gift ») ;
     - leurs rayons, qui répètent les noms des métiers (« Cheveux » et « Huiles » deux fois) ;
     - les univers (« Nos Univers › Tapis d'Azilal »).
   - **Maintenant :** 32 choix, rangés sous les 12 métiers, dans l'ordre des métiers, identiques en français et en arabe.
     - Un métier sans sous-catégorie (Vannerie, Bijoux, Décoration & objets, Artisanat & Objets) est son propre choix, nommé une seule fois.
     - Les deux branches qui ne sont pas des métiers (les univers et les familles commerciales) sont lues dans les réglages de la boutique, sans numéro dans le code.
   - **Les suggestions** suivent la même liste : pour le partenaire de démonstration C01, elles passent de 8 à 3.
   - **Une spécialité détenue peut toujours être retirée,** même si sa catégorie a quitté la liste. L'ajout reste limité à la liste.

## Fichiers

| Fichier | Rôle |
|---|---|
| `src/Infrastructure/Persistence/SpecialityRepository.php` | la liste des catégories possibles (`selectable`), les spécialités détenues, les suggestions |
| `src/Domain/Speciality/SpecialityRules.php` | ce qui est accepté ou refusé, et si une spécialité couvre un produit |
| `src/Application/Speciality/SpecialityService.php` | déclarer, retirer, approuver |
| `controllers/front/cooperativespace.php`, `views/templates/front/space/profile.tpl` | « Vos spécialités » dans l'Espace partenaire, groupées par métier |
| `controllers/admin/AdminTsPartnerProfilesController.php` | « Profils à vérifier » : approuver ou refuser |
| `views/templates/admin/supply_calls.tpl` | l'avertissement « hors de ses spécialités approuvées » |
| `tests/run-tests.php` | tests 1013, 1014 et 1074 |

## Points à tester à la main

1. **Espace partenaire ▸ « Votre profil » ▸ « Vos spécialités »**, en français et en arabe :
   - la liste « Catégorie » montre 12 groupes (les métiers) et 32 choix ;
   - aucune collection, aucun univers, aucun nom deux fois.
2. **Déclarer une spécialité :**
   - elle apparaît « Envoyée à TWIZA — à vérifier » ;
   - TWIZA l'approuve dans « Profils à vérifier » ;
   - elle passe dans les spécialités détenues.
3. **Une suggestion :** « La déclarer » crée une déclaration et la suggestion disparaît de la liste.
4. **Proposer un produit** à des producteurs : celui qui n'a pas la spécialité est marqué « hors de ses spécialités approuvées », mais peut quand même être choisi.

## Limites

- **La précision de la liste est celle du catalogue.** Des métiers larges comme « Artisanat & Objets » ou « Beauté & Soin » couvrent des savoir-faire différents. Le gobelet en cuivre martelé (1260) est rangé dans « Art du Métal », pas dans « Artisanat & Objets ».
- **Au 2026-10-15,** un seul partenaire détient une spécialité approuvée : DEMO-C03 (« Art du Métal »), après 3 déclarations approuvées (deux ajouts, un retrait). DEMO-C01 a une déclaration en attente (« Art du Textile › Tapis »). Les producteurs réels n'ont pas encore déclaré : les suggestions sont là pour les aider à le faire en un clic.
- **Un avertissement, jamais un refus :** TWIZA peut toujours proposer un produit à un producteur hors de ses spécialités.
- **Rien n'a été copié sur twiza.ma.**
