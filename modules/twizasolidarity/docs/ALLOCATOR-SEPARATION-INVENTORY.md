# Séparer le répartiteur équitable — inventaire (étape 1)

Demande du propriétaire du 2026-10-19 : sortir le répartiteur équitable de twizasolidarity dans un module à lui, `twizaallocation`. Cette page est l'étape 1 : ce qui part, ce qui reste, et tout ce qui relie les deux. **Aucun code n'a changé à cette étape.**

## Ce qui part — 60 fichiers, 12 541 lignes

| Groupe | Fichiers |
|---|---|
| Domaine | `src/Domain/Allocation/*` (9), `src/Domain/Policy/*.php` (3), `src/Domain/Policy/V1/*` (8) |
| Application | `src/Application/Allocation/*` (5) |
| Simulation | `src/Simulation/**` (23) |
| Persistance | `AllocationOpportunityRepository`, `AllocationDecisionRepository`, `ShadowObservationRepository`, `OperationalHealthRepository`, `AllocationPolicyIntegrityRepository`, `ShadowIntegrityRepository` |
| CLI | `allocation-health`, `allocation-operational`, `allocation-shadow`, `allocation-simulation`, `shadow-v1`, `solidarity-v1-simulation` |

La liste exacte est dans `../twiza-tools/baselines/adr343-step1/` (hors du site).

### Tables — mêmes noms, le propriétaire change

| Table | Lignes au 2026-10-19 |
|---|---|
| `ts_allocation_opportunity` | 42 |
| `ts_allocation_candidate` | 47 |
| `ts_allocation_shadow` | 7 |
| `ts_allocation_decision` | 0 |

### Réglages — mêmes noms, mêmes valeurs

| Réglage | Valeur |
|---|---|
| `TS_ALLOCATION_OBSERVATION_MODE` | `observe` |
| `TS_ALLOCATION_OPERATIONAL_ENABLED` | `0` (éteint) |
| `TS_ALLOCATION_OPERATIONAL_MODES` | `twiza_stock` |
| `TS_ALLOCATION_OPERATIONAL_PILOT` | vide |
| `TS_ALLOCATION_SHADOW_POLICIES` | `0` |

### Back-office

Pas d'onglet à lui : un panneau « mode d'observation » dans `AdminTwizaSolidarityController` (le diagnostic). Il deviendra l'onglet du nouveau module.

## Ce qui reste dans twizasolidarity

- **`Assignment`** (les réponses d'approvisionnement) : l'Espace partenaire et la commande en back-office s'en servent.
- **`ts_batch_allocation` et `ts_fulfillment_allocation`** : malgré leur nom, ce sont des tables du stock et de l'exécution (10 dépôts les lisent, aucun n'est du répartiteur).
- **`ts_order_outcome_decision`** : c'est l'après-vente. Ses propriétaires sont `OutcomeDecisionRepository` et `CancellationDecisionService` ; le répartiteur ne fait que lire `OrderStateOutcomeMap` et `OutcomeFact`.
- **L'Espace partenaire** : le répartiteur n'y paraît nulle part (0 référence dans `cooperativespace.php`). Le point d'extension « sections de l'Espace partenaire » n'est donc **pas** nécessaire pour cette séparation.

## Ce que le répartiteur prend au cœur (sortant)

1. **Des classes du cœur (19)**
   - Offre : `OfferEligibility`, `OfferStatus`, `OfferSupplyEligibility`, `SupplyMode`
   - Partenaire : `CooperativeStatus`, `VerificationStatus`
   - Faits du vendeur : `SellerFactService`, `SellerFactCatalogue`, `FactWindow`, `MeasuredValue`, `MeasurementState`
   - Après-vente : `OrderStateOutcomeMap`, `OutcomeFact`
   - Exécution : `FulfilmentExecutionMode`
   - Affectation : `OrderLineAssignmentService`, `OrderLineAssignmentRepository`
   - Stock : `CooperativeInventoryRepository`
   - Outils : `Logger`, `ModuleSourceIndex`
2. **Des lectures SQL directes de tables du cœur**
   - `ts_cooperative` (42 endroits), `ts_cooperative_product_offer` (19), `ts_order_line_assignment` (6), `ts_stock_batch` et `ts_stock_movement`, `ts_cooperative_snapshot`, `ts_badge` ;
   - et `ts_geo_region`, `ts_geo_province`, `ts_geo_city`, qui sont à twizauniverse.
3. **twizauniverse** : `CustomerLocalityResolver`, `LocalityResolution` (observateur, `LocalityLadder`).
4. **Une seule écriture hors de ses tables :** le mode opérationnel crée l'affectation d'une ligne par `OrderLineAssignmentService`. Ce mode est éteint.

## Ce que le cœur prend au répartiteur (entrant)

| Où | Quoi |
|---|---|
| `twizasolidarity.php` | `hookActionValidateOrder` → `AllocationOpportunityObserver::observeOrder`; `hookActionOrderStatusPostUpdate` → `AllocationOutcomeObserver::observeStateChange` |
| `controllers/admin/AdminTwizaSolidarityController.php` | le panneau du mode d'observation |
| `src/Service/DiagnosticsService.php` | les contrôles `AllocationPolicyIntegrityRepository` et `ShadowIntegrityRepository` |
| `SellerFactRepository`, `FactEvidenceSource` | les faits du vendeur lisent `ts_allocation_opportunity` et `ts_allocation_candidate` comme preuve (« opportunity_log ») |
| `OfferIntegrityRepository`, `GeographyIntegrityRepository` | des contrôles d'intégrité sur les trois tables d'observation |
| `SchemaInstaller` | crée les quatre tables |
| `upgrade/upgrade-1.12.0.php`, `-1.14.0`, `-1.22.0` | anciennes mises à jour ; elles ne tournent que pour une version plus ancienne |

**La dépendance va dans les deux sens.** Le point dur de l'étape 2 est le cœur qui lit les tables du répartiteur pour les faits du vendeur et l'intégrité.

## Les deux questions posées par le plan

1. **L'observation doit-elle passer avant la réservation ?** **Oui.**
   - L'observateur mesure le stock vendable d'une offre en additionnant `ts_stock_movement` sur les lots ouverts.
   - Juste après lui, le même crochet confirme les réservations et planifie l'exécution, et `FulfillmentRepository` écrit dans `ts_stock_movement`.
   - Aujourd'hui l'ordre est garanti à l'intérieur d'une seule méthode. Demain, il faudra que twizaallocation soit **avant** twizasolidarity sur `actionValidateOrder`. Aujourd'hui twizasolidarity y est en position 4, après `ps_googleanalytics`, `ps_emailalerts` et `whatsappalarm`.
   - Sur `actionOrderStatusPostUpdate` (position 7), l'observateur ne fait que lire l'état : l'ordre y est indifférent.
2. **À qui est `ts_order_outcome_decision` ?** À l'après-vente, qui reste dans le cœur (voir plus haut).

## Le point de référence

Enregistré le 2026-10-19 dans `../twiza-tools/baselines/adr343-step1/` (hors du site public) :

- **`db-snapshot.txt`** :
  - lignes et `CHECKSUM TABLE` des quatre tables ;
  - les cinq réglages ;
  - les positions des deux crochets.
- **`alloc-snapshot.php`** : le script qui refait cet instantané, pour comparer à la fin.
- **Sorties de référence**, identiques d'une exécution à l'autre :
  - `allocation-simulation.txt` (`--seed=42`) ;
  - `v1-suite.txt` (`--suite`) ;
  - `shadow-v1-all-observed.txt` (`--all-observed`, sans `--write`) ;
  - `allocation-health.txt`.
- **`tests.txt`** : les 7 suites passent.

  | Suite | Assertions |
  |---|---|
  | twizasolidarity | 28 585 |
  | twizauniverse | 904 |
  | twizatags | 377 |
  | twizabadges | 286 |
  | twizakeywords | 158 |
  | twizasupertags | 154 |
  | twizatemplates | 656 |

### Tests concernés

- **89 des 1 008 tests de `tests/run-tests.php`** touchent le répartiteur : 361, 638–650, 658, 659, 701, 727, 783, 790, 792, 797, 811, 820, 824–842, 844–847, 852, 853, 859–892, 951, 953, 1005, 1028, 1029, 1037.
  - Certains mêlent répartiteur et cœur, par exemple l'intégrité et les faits du vendeur ; ils seront partagés à l'étape 4.
- **Le harnais `tests/harness/e4-*` et `e5-suite.php`** est entièrement du répartiteur.

## Ce que cela change au plan

- **Étape 2 :**
  - pas de crochet « sections de l'Espace partenaire » ;
  - à la place, deux points d'extension :
    - « entrées du répartiteur » : le cœur répond par les partenaires, les offres, le stock et l'affectation ;
    - « preuves du répartiteur » : le module répond aux faits du vendeur et aux contrôles d'intégrité, et l'absence de réponse donne NULL.
- **Étape 3 :**
  - twizaallocation dépend de twizasolidarity et de twizauniverse ;
  - il se place avant twizasolidarity sur `actionValidateOrder`.
- **Rien n'a été copié sur twiza.ma.**
