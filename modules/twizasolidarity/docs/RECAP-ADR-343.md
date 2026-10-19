# Récap — Le répartiteur équitable devient un module à lui, twizaallocation (ADR-343)

Le 2026-10-19, le propriétaire a demandé de sortir le répartiteur équitable de twizasolidarity : « نعم، ابدأ بخطة فصل الموزّع العادل ». Le travail s'est fait en cinq étapes, chacune approuvée.

**Mises à jour, toutes du 2026-10-19 :**
1. **Après l'étape 5 :**
   - le chemin exact de l'écran dans le menu ;
   - les décisions prises, étape par étape ;
   - ce qu'a montré l'aller-retour de désinstallation et de réinstallation ;
   - les commits.
2. **Avec l'écran des critères :** voir le point 6. Le propriétaire avait demandé une page qui montre sur quoi le répartiteur décide.
3. **Première relecture :**
   - les commits de documentation manquants ;
   - les sujets de test 1115 et 1116 dans le tableau des fichiers ;
   - ce qu'apporte le guide en arabe ;
   - la cause des 11 assertions de plus du cœur, maintenant vérifiée.

  L'état de twiza.pro a été recontrôlé et n'a pas changé :
   - les quatre tables, avec les mêmes lignes et les mêmes checksums ;
   - le répartiteur en position 4, avant twizasolidarity en 5 ;
   - les 8 suites passent.
4. **Après l'enrichissement du guide en arabe :**
   - ce que le guide contient désormais (point 5) ;
   - ses deux commits.

   L'état de twiza.pro a de nouveau été recontrôlé, et les quatre tables gardent les mêmes lignes et les mêmes checksums.

**Ce qui ne change pas :**
- aucune donnée n'a bougé ;
- aucun réglage n'a changé ;
- l'observation des commandes continue (`observe`) ;
- le répartiteur opérationnel reste éteint ;
- rien n'a été copié sur twiza.ma.

## Ce qui a changé

1. **L'inventaire** (`docs/ALLOCATOR-SEPARATION-INVENTORY.md`).
   - **Ce qui part :** 60 fichiers (12 541 lignes), 4 tables et 5 réglages.
   - **Ce qui reste dans le cœur :**
     - les réponses d'approvisionnement (`Assignment`) ;
     - les tables de stock qui portent « allocation » dans leur nom ;
     - l'après-vente.
   - **Les liens dans les deux sens :**
     - le répartiteur lisait 19 classes et plusieurs tables du cœur ;
     - le cœur lisait les tables du répartiteur pour les faits du vendeur et trois contrôles.
   - **Le point de référence** a été enregistré dans `../twiza-tools/baselines/adr343-step1/`, pour comparer à la fin.
2. **Deux ports** (twizasolidarity 1.77.0).
   - **Le répartiteur ne lit plus les tables des partenaires.** Il demande au cœur par `actionTwizaAllocationInputs`. Il obtient ainsi :
     - les offres, partenaires de démonstration exclus ;
     - le stock ;
     - la barrière et la préférence des badges ;
     - la géographie et les faits du vendeur ;
     - l'affectation, et sa seule écriture : l'affectation automatique.
   - **Le cœur ne lit plus les tables du répartiteur.** Il lui demande par `actionTwizaAllocationEvidence`, pour les faits du vendeur et les contrôles du diagnostic.
   - **Si personne ne répond**, rien n'est enregistré, la répartition est refusée et rien n'est rapporté. Ce n'est jamais « aucun partenaire ne peut servir ».
   - **Les requêtes ont été déplacées sans changement.**
   - **De 60 à 64 fichiers :** trois fichiers ont été créés du côté du répartiteur (l'interface `AllocationInputs`, son registre `Inputs` et la réponse `AllocationEvidenceRepository`). Un contrôle existant, `SimulationPolicyIntegrityRepository`, a été ajouté à la liste de ce qui part. Le module emporte donc 64 fichiers.
3. **Le module twizaallocation 1.0.0**, installé par twizasolidarity 1.78.0.
   - **Les fichiers :** 64 fichiers déplacés avec leur historique, aux mêmes chemins relatifs, sous l'espace de noms `Twiza\Allocation`.
   - **Les données :**
     - les quatre tables sont reprises telles quelles, avec leurs lignes (`IF NOT EXISTS`) ;
     - les cinq réglages gardent leurs valeurs ;
     - une désinstallation ne supprime aucune table.
   - **L'observation :** il observe chaque commande **avant** twizasolidarity (position 4 contre 5 sur `actionValidateOrder`). L'observateur mesure le stock, et twizasolidarity le réserve juste après.
   - **Dépendances :** il dépend de twizasolidarity et de twizauniverse. Du cœur, il n'utilise que des règles pures : la règle d'éligibilité, les listes d'états, le catalogue des faits, le journal.
   - **Un écran à lui :** « Répartiteur équitable » / « الموزّع العادل ».
     - On y trouve le panneau des opportunités observées, qui était sur l'écran de diagnostic TWIZA. Il a été déplacé sans changement.
     - L'écran est traduit en français et en arabe.
     - Ses droits d'accès sont ceux de l'écran TWIZA.
   - **twizasolidarity n'observe plus rien lui-même.** Il quitte `actionOrderStatusPostUpdate` et `actionTwizaAllocationEvidence`.
   - **Les contrôles du code** du diagnostic lisent les deux modules (`ModuleSourceIndex`). Les gardes écrites contre le code du répartiteur le lisent donc toujours.
   - **Les scripts** se lancent par `php modules/twizaallocation/cli/<script>.php`.
4. **Sa propre suite de tests** (`modules/twizaallocation/tests/run-tests.php`).
   - **77 sujets déplacés avec leurs numéros :** 638–650, 658, 659, 727 et 824–892 (P17-B, P17-C, P17-E0…E5, GEO-2F), et 1029.
   - **Un sujet nouveau, 1114 :** personne ne répond, et le répartiteur n'enregistre rien et refuse.
   - **twizasolidarity garde** les sujets qui testent comment il se sert du répartiteur. Le sujet 1113 surveille les deux sens.
   - **Les harnais vivants** (`tests/harness/`) sont partis avec le répartiteur. Ils n'ont pas été lancés.
   - **Le simulateur d'installation à neuf :**
     - aucune erreur et aucune différence pour les six modules ;
     - 92 tables pour twizasolidarity, 4 pour twizaallocation.
   - **Un aller-retour désinstallation et réinstallation**, voir « Vérifié ».
5. **La documentation**
   - ADR-343 dans `docs/DECISIONS.md`.
   - Ce récapitulatif.
   - **Un guide en arabe pour qui administre la boutique :** `modules/twizaallocation/docs/guide-allocation-ar.md`. Il contient :
     - ce qui se passe quand une commande arrive ;
     - les deux sections de l'écran : les critères, puis les opportunités colonne par colonne, avec les couleurs des badges ;
     - **une vraie ligne lue pas à pas,** l'opportunité 314 :
       - trois partenaires offrent le produit, et l'un est exclu (offre inactive) ;
       - un autre est éligible, mais la quantité est sous le minimum de son offre ;
       - un seul pouvait servir, donc il n'y avait aucune concurrence à trancher ;
     - le sens de chaque code affiché (motifs d'exclusion, étape, localité) ;
     - des questions fréquentes, dont « puis-je changer un critère ici ? » et le badge rouge ;
     - pour le responsable technique :
       - les commandes qui lisent, séparées de celles qui écrivent dans les réglages ;
       - la comparaison de la préférence de badge dans l'ombre (`--compare-badge-band`) ;
       - les trois mesures à faire avant toute décision sur un critère (`--formulas`, `--thresholds`, `--ordering`, sur données synthétiques), essayées et sans effet sur les tables ;
       - l'ordre des crochets et le piège de l'installation sans le noyau Symfony.
     - **Toutes ses citations de l'écran ont été vérifiées** contre la traduction arabe : 12 sur 12. Un changement de réglage est journalisé avec l'ancienne valeur, la nouvelle et le numéro de l'employé, vérifié dans le code.
   - Les huit documents de conception du répartiteur (P17B, P17C, P17E0–E5) déplacés dans `modules/twizaallocation/docs/`, avec leurs renvois.

6. **L'écran des critères** (demande du propriétaire du 2026-10-19 : « أريد شاشة في الإدارة تعرض المعايير وحالتها »). Trois étapes, chacune approuvée.
   - **Où :** en haut de « Répartiteur équitable », la section « Critères de répartition » / « معايير التوزيع ».
   - **Ce qu'elle montre :**
     - si la politique en vigueur est la politique approuvée (badge vert), ou si elle en diffère (badge rouge et alerte : le répartiteur opérationnel refuse alors de répartir) ;
     - les neuf étapes dans l'ordre, chacune avec son nom, ce qu'elle fait et son état du jour. Par exemple : seuil de démarrage à 1, équité « Retard sur la part attendue », préférence de badge désactivée, proximité après l'équité ;
     - les sept critères refusés ;
     - les cinq réglages en mots ;
     - là où les critères font une différence : 8 opportunités sur 42 ont plusieurs partenaires éligibles.
   - **Montrés, jamais réglés :** aucun formulaire, aucun bouton, aucun champ. Changer un critère reste une nouvelle version de la politique : simulée, comparée dans l'ombre, puis décidée par le propriétaire.
   - **Lus, jamais écrits :** chaque état vient de la politique que le répartiteur exécute (`PolicyDescription`). Un paramètre que la description ne connaît pas fait échouer le test 1115.
   - **Un réglage réservé, dit tel quel :** `TS_ALLOCATION_SHADOW_POLICIES` n'est lu par aucun code, et l'ombre ne tourne qu'à la main. L'écran le dit, et le test 1115 échouera le jour où quelque chose le lira.
   - **Lisible :** axe-core ne trouve aucune violation, en FR et en AR. Les couleurs pâles de PrestaShop sont foncées sur cet écran seulement.
   - **Traduction :** 72 unités en français et en arabe.
   - **Documentation :** le guide en arabe a une partie « معايير التوزيع », et l'ADR-343 a un addendum.

## Fichiers

| Fichier | Rôle |
|---|---|
| `modules/twizaallocation/` | **nouveau** : le module (observation, politique SOLIDARITY_V1, simulation, ombre, répartiteur opérationnel, scripts, écran, tests, documents) |
| `modules/twizaallocation/sql/install.sql` | les quatre tables, à l'identique (`IF NOT EXISTS`) |
| `modules/twizaallocation/twizaallocation.php` | installation, ordre des crochets (`orderHooks()`), observation, réponse aux preuves |
| `modules/twizaallocation/controllers/admin/AdminTwizaAllocationController.php`, `views/templates/admin/allocation.tpl` | l'écran « Répartiteur équitable », FR et AR |
| `modules/twizaallocation/tests/` | sa suite (77 sujets déplacés, plus 1114, 1115 et 1116) et les harnais vivants |
| `modules/twizaallocation/docs/` | le guide en arabe et les documents de conception P17B, P17C, P17E0–E5 |
| `modules/twizaallocation/src/Application/Allocation/PolicyDescription.php` | **nouveau** : les critères et leur état, lus dans la politique en vigueur |
| `modules/twizaallocation/views/css/admin.css` | **nouveau** : les contrastes de cet écran (`.ts-alloc`) |
| `modules/twizasolidarity/src/Infrastructure/Allocation/CoreAllocationInputs.php` | la réponse du cœur au répartiteur |
| `modules/twizasolidarity/src/Extension/` | ce que le cœur demande au répartiteur |
| `modules/twizasolidarity/src/Infrastructure/Source/ModuleSourceIndex.php` | les contrôles du code lisent les deux modules |
| `modules/twizasolidarity/upgrade/upgrade-1.77.0.php`, `upgrade-1.78.0.php` | les ports, puis l'installation du module |
| `modules/twizasolidarity/docs/ALLOCATOR-SEPARATION-INVENTORY.md` | l'inventaire et le compte rendu de chaque étape |

## Vérifié

- **Sur twiza.pro, à chaque étape,** tout est identique au point de référence :
  - les quatre tables (lignes et checksum) et les cinq réglages ;
  - les sorties des quatre scripts : `allocation-simulation`, `solidarity-v1-simulation --suite`, `shadow-v1 --all-observed` et `allocation-health`.
- **Comparé à l'ancien code,** dans deux processus séparés : les faits du vendeur des 206 partenaires et les 858 contrôles du diagnostic sont identiques, dans le même ordre.
- **L'aller-retour,** fait sur twiza.pro :
  1. **Désinstallation :** les tables et les réglages restent intacts.
  2. **twizasolidarity seul :**
     - les faits du vendeur se lisent « sans observation » ;
     - le diagnostic donne 829 contrôles au lieu de 858, car les 29 du répartiteur ne sont pas listés ;
     - les 4 erreurs qu'il montre existaient déjà avant la séparation (prix initial, catalogue, règlement, lot).
  3. **Réinstallation :** tout est identique, y compris l'ordre des crochets et l'écran.
- **Tests :** les 8 suites passent.
  - **À la séparation :** 28 049 assertions, 23 206 pour twizasolidarity et 4 843 pour twizaallocation, soit autant qu'avant.
  - **Avec l'écran des critères :** 23 217 et 4 901.
    - Les sujets 1115 et 1116 sont nouveaux.
    - Les 11 assertions de plus du cœur viennent de ses contrôles du code, qui lisent aussi le nouveau fichier du répartiteur : sans `PolicyDescription.php`, le cœur revient à 23 206 (vérifié).
- **L'écran des critères,** rendu sur twiza.pro avec les vraies données, en FR et en AR : aucune violation axe-core, aucun contrôle de formulaire.
- **Les écrans** se rendent en français et en arabe, avec les vraies lignes.

## Points à tester à la main

1. **Back-office ▸ TWIZA Solidarité ▸ Paramètres ▸ « Répartiteur équitable »** (en arabe : تويزا للتضامن ← الإعداد ← الموزّع العادل) :
   - le panneau « Opportunités d'allocation observées » avec ses dernières lignes ;
   - l'état « Enregistrement en cours », en FR et en AR.
2. **L'écran de diagnostic TWIZA** ne montre plus ce panneau. Les contrôles du répartiteur y figurent toujours.
3. **La section « Critères de répartition »**, en FR et en AR :
   - le badge vert « Politique approuvée en vigueur » ;
   - les neuf étapes et leur état ;
   - la ligne « Rejeu dans l'ombre », qui dit « Jamais automatique » ;
   - aucun bouton.
4. **Après la prochaine vraie commande :** une nouvelle ligne apparaît dans le panneau. Elle ne s'accompagne d'aucune affectation automatique.

## Commits

| Étape | Commits |
|---|---|
| 1 — inventaire | `a19abd4d` |
| 2 — ports | `8b8d7699` → `14fc215c` (5) |
| 3 — module | `c0352748`, `720c92cf`, `3bab6898` |
| 4 — suite, harnais, installation à neuf | `22f7db5a`, `7b89d79a`, `312ee215` |
| 5 — documentation | `e282ca74` → `54f10fa3` (6) |
| Documentation, mises à jour (récapitulatif, chemin du menu, guide enrichi) | `30767089`, `f66633d3`, `dd2138fa` |
| Écran des critères — 1, la description | `1768ccf5`, `dea0309f` |
| Écran des critères — 2, l'écran | `b7de1cbd`, `6ee89a2a`, `71755165` |
| Écran des critères — 3, la documentation | `da482e73`, `c025946c`, `60298404` |
| Première relecture du récapitulatif | `c1a80b41` |
| Guide en arabe enrichi (ligne lue pas à pas, commandes, mesures) | `3244ad9a`, `5dfae3be` |
| Ce récapitulatif, mis à jour | le commit qui porte ce texte |

## Limites

- **Les harnais vivants n'ont pas été lancés** (`tests/harness/e4-*`, `e5-suite.php`). Ils créent des commandes de test dans la base et ouvrent la barrière opérationnelle le temps de leur exécution. C'est au propriétaire de décider.
  - Ce sont eux qui prouvent, contre la vraie base, le verrou, la course entre deux processus, l'annulation et la survente.
  - Depuis la séparation, ces preuves ne sont donc tenues que par la structure et par l'équivalence des sorties.
- **Un incident de quelques minutes.**
  - Pendant l'essai de réinstallation, un premier essai lancé sans le noyau Symfony s'est arrêté en silence. Le module est resté sans crochets ni écran, et les commandes n'étaient donc pas observées.
  - L'état a été rétabli aussitôt, puis l'aller-retour refait avec succès par le bon chemin (`cli/upgrade.php` ou le back-office démarrent ce noyau).
- **Le répartiteur opérationnel reste éteint.** L'ouvrir reste une décision du propriétaire.
- **Rien n'a été copié sur twiza.ma.**
