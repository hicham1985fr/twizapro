# Récap — Les badges d'une institution, en médaille sur la photo (ADR-339)

Demande du propriétaire du 2026-10-12 : un badge délivré par une institution (ONSSA, Bio…) doit apparaître sur la photo du produit « comme une médaille suspendue ». Livré en cinq étapes, chacune approuvée. Mis à jour le 2026-10-14 : les copies de démonstration ont été supprimées (voir plus bas).

## Les choix du propriétaire

- Un badge est « institutionnel » par **un champ dédié**, jamais d'après son nom.
- La médaille est **dessinée par TWIZA** : un ruban, le symbole du badge, le nom court de l'institution. Aucun logo d'institution, donc aucune question de droits.
- Elle apparaît **sur la photo de la fiche produit et sur les cartes**.
- **Deux médailles au plus.**

## Ce qui a changé, étape par étape

1. **Le champ** (twizabadges 1.7.0)
   - Dans le formulaire du badge : « Émis par une institution » et le nom court de l'institution par langue (24 caractères au plus), qui s'écrit sur la médaille.
   - L'enregistrement est refusé, avec la raison, si le badge n'est pas une **affirmation**, s'il ne peut pas aller sur un produit, ou si une langue n'a pas le nom de l'institution.
   - Deux contrôles d'intégrité sur l'écran de diagnostic.
   - CERT-ONSSA porte « ONSSA » / « أونسا », CERT-BIO « BIO » / « عضوي ». Le badge Bio ne nomme aucun organisme certificateur, aucun n'a été inventé ; le propriétaire peut le changer.
2. **Les données** (twizabadges 1.8.0)
   - Chaque produit présenté reçoit ses médailles : au plus 2 badges institutionnels, **vérifiés par TWIZA**, ni retirés ni expirés, nommés dans la langue de la page.
   - Aucune requête de plus : une page de liste reste lue en une seule requête.
   - La pastille unique de la carte n'est jamais une de ses médailles : le badge suivant prend sa place.
3. **La médaille sur la fiche produit**
   - Un ruban terracotta–crème–terracotta tombe du haut de la photo, puis un disque doré avec le symbole du badge et le nom de l'institution. Le disque fait 66 px, et 54 px sous 576 px.
   - Elle se place dans le coin opposé aux étiquettes de PrestaShop (« Nouveau », « Rupture de stock ») ; elle est en miroir en arabe.
   - Elle se balance une fois au survol, et pas du tout si l'utilisateur réduit les animations.
   - Chaque médaille se lit par sa phrase, au survol, au focus et au toucher : « Agréé ONSSA — vérifié par TWIZA » / « معتمد من أونسا — تحقّقت منها تويزا ».
4. **La médaille sur les cartes**
   - La même médaille, en plus petit (46 px, 42 px sous 576 px), avec le nom de l'institution seul.
   - Elle est dans le coin opposé au cœur des favoris.
   - Elle passe par l'unique modèle de carte du site, donc partout : listes, recherche, accueil, carrousels.
5. **La revue**
   - Cas limites vérifiés sur une vraie fiche :
     - 3 badges → 2 médailles ;
     - vérification retirée → médaille partie ;
     - certificat expiré la veille → partie ;
     - badge désactivé → aucune médaille.
   - Vitesse : les badges de 48 produits restent une requête (15 ms) ; le choix des médailles ajoute 0,035 ms par page ; CSS +2 Ko compressés.
   - axe-core : aucune violation, en FR et en AR, à toutes les largeurs mesurées.
   - Un guide en arabe pour qui vérifie les badges.

## Fichiers

| Fichier | Rôle |
|---|---|
| `modules/twizabadges/` 1.7.0 → 1.8.0 | le champ « institutionnel » et le nom de l'institution ; `ts_medals` sur chaque produit présenté (`BadgeDisplayService::MEDAL_MAX` = 2) |
| `modules/twizabadges/views/templates/hook/medals.tpl` | **nouveau** — la médaille, pour la fiche et les cartes ; il ne décide rien |
| `themes/twiza/templates/catalog/product.tpl` | la médaille sur la photo de la fiche |
| `themes/twiza/templates/_partials/tw-product-card.tpl` | la médaille sur la carte, après le cœur |
| `themes/twiza/assets/css/twiza.4.css` | bloc « MEDALS » |
| `modules/twizabadges/docs/guide-medals-ar.md` | **nouveau** — guide en arabe |
| `modules/twizabadges/tests` | tests 1094 à 1098 |

## Comment une médaille apparaît

Il faut **toutes** ces conditions :

1. le badge est actif ;
2. c'est une affirmation, marquée « Émis par une institution », avec le nom de l'institution ;
3. il est attribué au produit ;
4. TWIZA l'a **vérifié** sur ce produit (bouton « Vérifier »), et la vérification n'est ni retirée ni expirée.

Attribuer le badge seul ne montre rien. Une vérification qui finit à une date reste visible jusqu'à la fin de ce jour-là.

## Points à tester à la main

Quand un premier produit réel aura un badge ONSSA ou Bio vérifié :

1. **La fiche produit**, en FR et en AR, sur ordinateur et téléphone :
   - la médaille pend en haut de la photo, à l'opposé des étiquettes ;
   - au survol et au toucher, la phrase « … — vérifié par TWIZA » apparaît.
2. **Les cartes** de ce produit (Marketplace, sa catégorie, la recherche) :
   - la petite médaille est dans le coin opposé au cœur ;
   - le nom tient sur une ligne.
3. **Retirer la vérification** dans le back-office : la médaille disparaît partout.

## Copies de démonstration — créées puis supprimées

- **Créées le 2026-10-12**, à la demande du propriétaire (« pour l'aperçu seulement ») : cinq copies **cachées** de vrais produits (#2227 à #2231, référence `DEMO-MD-…`) portant ONSSA et/ou Bio, vues uniquement par le lien d'aperçu du back-office. Aucune n'a été activée : cela aurait publié une fausse certification.
- **Supprimées le 2026-10-14**, à la demande du propriétaire, avec leurs attributions et leurs vérifications de démonstration.
  - Après : 0 restant.
  - Les cinq produits d'origine sont intacts.
  - Aucune commande n'était concernée.

## Limites

- **Aucun produit ne porte aujourd'hui de badge ONSSA ou Bio vérifié,** donc la boutique ne montre aucune médaille. Il faut d'abord vérifier un vrai agrément.
- **Le badge Bio** ne nomme pas d'organisme certificateur.
- **Les petites cases du formulaire des badges** (déjà là avant) restent sous la taille de cible recommandée.
- **Rien n'a été copié sur twiza.ma.**
