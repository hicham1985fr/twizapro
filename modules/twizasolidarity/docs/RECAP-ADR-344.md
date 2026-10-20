# Récap — Les politiques de répartition se composent dans l'administration (ADR-344)

Le 2026-10-19, le propriétaire a demandé une politique de répartition qui change selon ce que TWIZA juge bon :

> « نريد سياسة توزيع متغيرة حسب ما نراه مناسب… يمكن أن تكون هناك صيغة افتراضية للتوزيع العادل، لكن ينبغي أن يكون للإدارة القدرة على صياغة صيغة جديدة كل مرة تتناسب ورؤية Twiza… بأقصى حد من المرونة ».

Le travail s'est fait en sept étapes, chacune approuvée avant de commencer. Les étapes 1 à 7 sont faites, du 2026-10-19 au 2026-10-20 (twizaallocation 1.1.0 → 1.4.0).

**Mises à jour, toutes du 2026-10-20 :**
1. **Première version** (`b5d5dfbc`), écrite pendant l'étape 7.
2. **Après la clôture de l'étape 7 :**
   - les commits de l'étape 7, du premier au dernier ;
   - l'incident d'un commit fait avec un test en échec, et sa correction (voir l'étape 7) ;
   - la section de l'étape 7 dans `DECISIONS.md` ;
   - l'état de twiza.pro, recontrôlé et inchangé :
     - 1 politique, 1 version, 1 activation, 1 champ ;
     - 0 facteur, 0 valeur, 0 ligne de journal des facteurs, 0 décision ;
     - le module en 1.4.0 ;
     - l'observation à `observe`, le répartiteur opérationnel à `0` ;
     - le répartiteur en position 4 sur `actionValidateOrder`, avant twizasolidarity en 5 ;
     - les 8 suites passent.

**Ce qui ne change pas :**
- le répartiteur opérationnel reste **éteint** ;
- SOLIDARITY_V1 reste la version en vigueur de la politique par défaut, et tourne toujours comme le code figé qu'elle a toujours été ;
- l'observation des commandes continue (`observe`) ;
- rien n'a été publié ni activé sur twiza.pro : il y a toujours 1 politique, 1 version, 1 activation et 1 champ ;
- aucun facteur n'existe encore, puisque TWIZA nomme les siens ;
- les harnais `tests/harness/e4-*` et `e5-suite.php` n'ont pas été lancés ;
- rien n'a été copié sur twiza.ma.

## Les décisions du propriétaire

Posées en arabe, et répondues :

| Question | Réponse |
|---|---|
| Les sept critères de performance refusés en P17-E0 | **Permis, avec un avertissement visible** partout où une politique en utilise un. |
| Qui active une politique | **Le propriétaire seul.** Tout employé autorisé peut rédiger et essayer. |
| Une ou plusieurs politiques | **Plusieurs, par champ :** une par défaut, plus des politiques pour une catégorie, un produit ou une période, avec une priorité explicite. |
| Les deux propositions de l'étape 1 | **Acceptées :** toute politique commence par l'éligibilité, et une valeur inconnue est neutre par défaut. |
| Qui est « le propriétaire » | **Tout compte actif au rôle SuperAdmin** (2026-10-20). Aujourd'hui : 4 comptes. |
| Une valeur de facteur lue par une politique en vigueur | **Le propriétaire seul** peut la changer (2026-10-20). |

## Ce qui a changé, étape par étape

1. **Le modèle** (1.1.0, `bc81024c`…`5330b984`).
   - Huit tables : politiques et leurs textes, versions, champs, activations (en ajout seul), facteurs, leurs textes et leurs valeurs.
   - Une définition est une liste ordonnée d'étapes : condition, « un partenaire compte une fois », classement, score (pondérations ou formule), départage.
   - Son identité est le sha256 de sa forme canonique.
   - SOLIDARITY_V1, traduite depuis ses propres paramètres, est la version 1 de la politique par défaut, avec l'identité approuvée à côté (`legacy_identity`).
2. **Le moteur et la formule** (`af999b45`…`88546b8a`).
   - Un moteur pur qui exécute n'importe quelle définition.
   - Un langage de formule analysé, jamais `eval` : nombres, critères, + − × ÷ ^, parenthèses, six fonctions. Une division par zéro donne « inconnu », jamais zéro.
   - **La parité est prouvée :** V1 à travers le moteur décide comme V1, avec 0 différence sur 51 870 décisions de scénarios et 42 opportunités observées. Une mutation donne 349 différences, donc le contrôle voit les fautes.
3. **Les facteurs et les quotas** (1.2.0, `5f4d83fe`…`68e06a1d`).
   - L'écran « Facteurs de répartition » : un nombre (avec des bornes) ou oui/non, une valeur par partenaire (partenaires de démonstration exclus), chaque changement journalisé.
   - Le code et le type ne changent jamais.
   - Les quotas vivent dans la définition : des parts entre 0 et 1, au plus 100 % au total.
4. **L'éditeur** (1.3.0, `6ed6e112`…`f7eaf033`).
   - L'écran « Politiques de répartition ».
   - Seul un brouillon est jamais écrit : `status = 'draft'` est dans le WHERE de chaque UPDATE et DELETE.
   - L'éditeur montre les étapes en lignes, avec ↑ ↓ ✕, le JSON pour qui le préfère, les fautes en mots, et l'avertissement de performance.
5. **L'essai** (`3cd8178c`…`dae35556`).
   - « L'essayer sur les demandes observées » : la version choisie à côté de celle en vigueur, sur les demandes réelles.
   - En lecture seule, par le chemin même du répartiteur (`PolicyReplay`). Le simulateur synthétique reste en ligne de commande (ADR-278).
   - Les candidats sont ceux d'aujourd'hui. `ScopeMatch` dit ce qu'un champ couvre.
6. **Publier, activer, revenir en arrière** (1.4.0, `f9793b08`…`f66aebdd`).
   - Les actes du propriétaire (`OwnerRule`, `PolicyLifecycleRepository`) : publier un brouillon valide, activer une version publiée avec une raison, revenir à une version antérieure, retirer toute politique sauf celle par défaut.
   - Activer ferme l'ancienne version et ouvre la nouvelle dans une seule transaction.
   - `PolicyResolver` choisit la version qui s'applique à une demande. **Le répartiteur opérationnel exécute ce qui est en vigueur**, tenu à son identité ; sinon il refuse.
   - Le champ d'une politique active, et un facteur lu par une politique en vigueur, sont au propriétaire.
7. **La documentation et la dernière vérification** (`f538b7ec`…`10af39c6`).
   - L'écran des critères dit quand d'autres politiques sont en vigueur, en les nommant, ou quand la politique par défaut n'applique plus V1. Il le dit en mots, sans lien : la section ne porte aucun contrôle (test 1116).
   - **Un incident, corrigé.** La première version de cet avertissement portait un lien vers « Politiques de répartition ». Elle a été commitée avec le test 1116 en échec (`f538b7ec`), parce que les commits suivaient le test sans dépendre de son résultat. Elle a été corrigée dans `7c3dba48` : l'écran nomme la page en mots, et la traduction du lien retiré a été supprimée (`7d8d37bb`). Depuis, chaque commit n'est fait que si la suite passe.
   - La règle qui souligne un lien dans une alerte (`001c431c`) est restée. Plus aucune alerte de ces écrans ne porte de lien, mais la règle protège celles qui en porteront.
   - Le guide en arabe est complété (`b86cea93`, ci-dessous), ainsi que ce récap (`b5d5dfbc`).
   - La section de l'étape 7 est dans `DECISIONS.md` (`10af39c6`). Elle clôt ADR-344.

## Comment on s'en sert

1. **Nommer des facteurs**, si une politique en a besoin, dans « Facteurs de répartition », et donner à chaque partenaire sa valeur.
2. **Créer une politique** dans « Politiques de répartition », à partir du départ simple ou d'une copie d'une version publiée (V1 comprise).
3. **Composer le brouillon**, étape par étape, et dire où elle s'applique : tout, une catégorie ou un produit, une période, une priorité.
4. **L'essayer** sur les demandes observées, et regarder qui recevrait quoi et où elle diffère.
5. **Le propriétaire la publie**, puis **l'active** avec une raison. Il revient en arrière en activant une version antérieure, ou la retire.

Quelle politique s'applique à une demande : celle, en vigueur, dont un champ couvre la demande, à la plus haute priorité, puis à l'activation la plus récente. Sinon, la politique par défaut.

## Ce qui a été vérifié

- **Les suites :** les 8 passent, recontrôlées après la clôture :

  | Module | Assertions |
  |---|---|
  | twizasolidarity | 23 274 |
  | twizaallocation | 5 219 (sujets 1117 à 1122 pour ADR-344) |
  | twizauniverse | 904 |
  | twizatags | 377 |
  | twizabadges | 286 |
  | twizakeywords | 158 |
  | twizasupertags | 154 |
  | twizatemplates | 656 |
- **Les mutations :** 4 au sujet 1121 et 5 au sujet 1122, chacune prise.
- **La base :**
  - le simulateur d'installation neuve : 13 tables, 0 différence ;
  - les 858 contrôles du diagnostic sont inchangés.
- **Le répartiteur opérationnel :** avec V1 en vigueur, 42 essais à blanc donnent 0 différence avec la V1 figée, le même `policy_id`, et rien d'écrit (sommes de contrôle de toutes les tables `ts_`).
- **Dans des transactions annulées :**
  - une politique sur le produit #1253 ne s'applique qu'à lui ;
  - une définition altérée est refusée ;
  - sans politique en vigueur, le répartiteur refuse.
- **Les POST réels :** 18 sur l'éditeur, 15 sur les actes du propriétaire, et le verrou des facteurs. Tous sont annulés, et la base est revenue à l'identique.
- **L'accessibilité :** axe-core trouve 0 violation sur les 22 vues des politiques, les 6 des facteurs et les 6 de l'écran des critères, en français et en arabe.

## Les fichiers

| Où | Quoi |
|---|---|
| `twizaallocation/src/Domain/Policy/Builder/` | `PolicyDefinition`, `CriterionCatalogue`, `V1Definition`, `Formula`, `PolicyEngine`, `DefinedPolicy`, `PolicyContext`, `FactorRules`, `ScopeMatch`, `PolicyResolver` |
| `twizaallocation/src/Application/Allocation/` | `PolicyForm`, `PolicyReplay`, `OwnerRule`, `ActivePolicySource`, `FactorAwarePolicy` ; `OperationalAllocationService` exécute ce qui est en vigueur |
| `twizaallocation/src/Infrastructure/Persistence/` | `PolicyRepository`, `PolicyEditRepository`, `PolicyLifecycleRepository`, `FactorRepository` |
| `twizaallocation/controllers/admin/` | `AdminTwizaAllocationPoliciesController`, `AdminTwizaAllocationFactorsController` ; l'écran des critères avertit |
| `twizaallocation/views/templates/admin/` | `policies.tpl`, `factors.tpl`, `_performance_name.tpl` |
| `twizaallocation/upgrade/` | `upgrade-1.1.0.php` à `upgrade-1.4.0.php` |
| `twizaallocation/tests/run-tests.php` | sujets 1117 à 1122 |
| `twizaallocation/docs/guide-allocation-ar.md` | le guide en arabe, avec les deux nouveaux écrans |
| `twizasolidarity/docs/DECISIONS.md` | ADR-344 et ses sections d'étape, de la 2 à la 7 |

## Le guide en arabe

`twizaallocation/docs/guide-allocation-ar.md` explique maintenant :
- les trois écrans et ce que fait chacun ;
- **les facteurs :** les créer, les valeurs par partenaire, le journal, et le verrou quand une politique en vigueur les lit ;
- **les politiques :**
  - versions, brouillon, publié, actif, et l'identité ;
  - les cinq types d'étape, les critères, les quotas, la valeur inconnue ;
  - la formule, avec un exemple ;
  - l'essai ;
  - le champ et la priorité, et quelle politique s'applique ;
  - publier, activer, revenir en arrière et retirer, au propriétaire seul ;
  - ce qui arrive si une version publiée a changé en cachette ;
- de nouvelles questions fréquentes, et les nouveautés pour le responsable technique.

## Ce qui reste au propriétaire

- **Ouvrir un jour le répartiteur opérationnel :** sa décision seule (`allocation-health.php --enable`, voir `P17E5_ROLLOUT_GOVERNANCE.md`).
- **Composer, publier et activer une première politique** autre que V1, s'il le souhaite. Rien n'a été activé à sa place.
- **Lancer les harnais `e4-*` et `e5-suite.php` :** ils créent des commandes de test et ouvrent la barrière, donc jamais sans sa décision.
