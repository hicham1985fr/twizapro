# Récap — Le répartiteur équitable devient un module à lui, twizaallocation (ADR-343)

Le 2026-10-19, le propriétaire a demandé de sortir le répartiteur équitable de twizasolidarity : « نعم، ابدأ بخطة فصل الموزّع العادل ». Le travail s'est fait en cinq étapes, chacune approuvée.

**Ce qui ne change pas :**
- aucune donnée n'a bougé ;
- aucun réglage n'a changé ;
- l'observation des commandes continue ;
- le répartiteur opérationnel reste éteint ;
- rien n'a été copié sur twiza.ma.

## Ce qui a changé

1. **L'inventaire.** Les étapes ont été préparées en relevant :
   - ce qui part : 60 fichiers, 4 tables, 5 réglages ;
   - ce qui reste : les réponses d'approvisionnement, les tables de stock qui portent « allocation » dans leur nom, et l'après-vente ;
   - les liens dans les deux sens.

   Un point de référence a été enregistré pour comparer à la fin.
2. **Deux ports** (twizasolidarity 1.77.0)
   - **Le répartiteur ne lit plus les tables des partenaires.** Il demande au cœur par `actionTwizaAllocationInputs`.
   - **Le cœur ne lit plus les tables du répartiteur.** Il lui demande par `actionTwizaAllocationEvidence`, pour les faits du vendeur et les contrôles.
   - **Si personne ne répond**, rien n'est enregistré, la répartition est refusée et rien n'est rapporté. Ce n'est jamais « aucun partenaire ne peut servir ».
3. **Le module twizaallocation 1.0.0** (installé par twizasolidarity 1.78.0)
   - **Les fichiers :** 64 fichiers déplacés, avec leur historique.
   - **Les données :** les quatre tables et les cinq réglages sont repris tels quels.
   - **L'observation :** il observe chaque commande **avant** twizasolidarity, parce que l'observateur mesure le stock que twizasolidarity réserve juste après.
   - **Un écran à lui :** « Répartiteur équitable » / « الموزّع العادل », dans la Configuration TWIZA. On y trouve le panneau des opportunités observées, qui était sur l'écran de diagnostic TWIZA.
   - **Les scripts** se lancent par `php modules/twizaallocation/cli/<script>.php`.
4. **Sa propre suite de tests**
   - 77 sujets ont été déplacés avec leurs numéros, et un sujet nouveau a été ajouté : 1114.
   - Les harnais vivants et les huit documents de conception du répartiteur sont partis avec lui.
   - Le simulateur d'installation à neuf a été passé, ainsi qu'un aller-retour désinstallation et réinstallation.
5. **La documentation**
   - ADR-343, ce récapitulatif, et un guide en arabe : `modules/twizaallocation/docs/guide-allocation-ar.md`.

## Fichiers

| Fichier | Rôle |
|---|---|
| `modules/twizaallocation/` | **nouveau** : le module (observation, politique SOLIDARITY_V1, simulation, ombre, répartiteur opérationnel, scripts, écran, tests) |
| `modules/twizaallocation/sql/install.sql` | les quatre tables, à l'identique (`IF NOT EXISTS`) |
| `modules/twizaallocation/twizaallocation.php` | installation, ordre des crochets (`orderHooks()`), observation, réponse aux preuves |
| `modules/twizaallocation/controllers/admin/AdminTwizaAllocationController.php`, `views/templates/admin/allocation.tpl` | l'écran « Répartiteur équitable », FR et AR |
| `modules/twizasolidarity/src/Infrastructure/Allocation/CoreAllocationInputs.php` | la réponse du cœur au répartiteur |
| `modules/twizasolidarity/src/Extension/` | ce que le cœur demande au répartiteur |
| `modules/twizasolidarity/src/Infrastructure/Source/ModuleSourceIndex.php` | les contrôles du code lisent les deux modules |
| `modules/twizasolidarity/upgrade/upgrade-1.77.0.php`, `upgrade-1.78.0.php` | les ports, puis l'installation du module |
| `modules/twizasolidarity/docs/ALLOCATOR-SEPARATION-INVENTORY.md` | l'inventaire et le compte rendu de chaque étape |

## Vérifié

- **Sur twiza.pro, à chaque étape,** tout est identique au point de référence :
  - les quatre tables (lignes et checksum) et les cinq réglages ;
  - les sorties des quatre scripts de simulation, d'ombre et de santé.
- **Comparé à l'ancien code**, les faits du vendeur des 206 partenaires et les 858 contrôles du diagnostic sont identiques.
- **Tests :** les 8 suites passent. 28 049 assertions, réparties entre twizasolidarity (23 206) et twizaallocation (4 843), soit autant qu'avant la séparation.
- **Les écrans** se rendent en français et en arabe.

## Points à tester à la main

1. **Back-office ▸ Configuration TWIZA ▸ « Répartiteur équitable »**, en FR et en AR : le panneau des opportunités observées, avec ses dernières lignes, et l'état « Enregistrement en cours ».
2. **L'écran de diagnostic TWIZA** ne montre plus ce panneau. Les contrôles du répartiteur y figurent toujours.
3. **Après la prochaine vraie commande :** une nouvelle ligne apparaît dans le panneau. Elle ne s'accompagne d'aucune affectation automatique.

## Limites

- **Les harnais vivants n'ont pas été lancés** (`tests/harness/e4-*`, `e5-suite.php`). Ils créent des commandes de test dans la base et ouvrent la barrière opérationnelle le temps de leur exécution. C'est au propriétaire de décider.
- **Un incident de quelques minutes.** Pendant l'essai de réinstallation, un premier essai lancé sans le noyau Symfony s'est arrêté en silence : le module est resté sans crochets, et les commandes n'étaient donc pas observées. L'état a été rétabli aussitôt, puis l'aller-retour refait avec succès par le bon chemin.
- **Le répartiteur opérationnel reste éteint.** L'ouvrir reste une décision du propriétaire.
- **Rien n'a été copié sur twiza.ma.**
