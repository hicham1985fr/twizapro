# Récap — La bande de collections sous l'en-tête, comme sur Etsy (ADR-341)

Demande du propriétaire du 2026-10-14 : afficher un choix de collections (les « tags principaux » de twizatags) entre l'en-tête et la page, comme la ligne de liens d'Etsy, et les choisir depuis le back-office. Livré en quatre étapes, chacune approuvée.

## Ce qui a changé

1. **Le choix, dans le back-office** — Paramètres ▸ Tags principaux, section « Bande sous l'en-tête » :
   - une case « Afficher » et une « Position » par collection ;
   - 1 en premier ; une collection cochée sans numéro vient après les numérotées ;
   - 12 au plus ;
   - une collection désactivée ou sans produit visible n'est jamais affichée, même cochée (le badge « non affichée » le signale) ;
   - rien de coché : pas de bande.
2. **La bande** sur le Marketplace, les pages de catégorie et les résultats de recherche (pas sur les fiches produit) :
   - des liens texte centrés sur un fond clair, sous l'en-tête fixe, qui défilent avec la page ;
   - la collection consultée, ou celle dont on lit un rayon, est soulignée et annoncée comme page courante ;
   - sur téléphone, la bande défile de côté et s'estompe du côté où il reste des liens ;
   - en arabe, elle est en miroir.
3. **Choix de départ** (le propriétaire n'en a pas nommé ; modifiable à tout moment) : Mode & Accessoires, Beauté & Soin, Produits du terroir, Cadeaux & Coffrets, Maison & Décoration, Tapis & Textile, Art de la table.

## Fichiers

| Fichier | Rôle |
|---|---|
| `modules/twizatags/src/Domain/TopRow.php` | **nouveau** — le choix nettoyé et ordonné |
| `modules/twizatags/src/Infrastructure/TopRowRepository.php` | **nouveau** — le réglage `TS_TOP_ROW`, et ce que voit un visiteur |
| `modules/twizatags/controllers/admin/AdminTwizaTagsController.php`, `views/templates/admin/tags.tpl` | la section « Bande sous l'en-tête » |
| `modules/twizatags/twizatags.php` (1.6.0) | `assignTopRow()` → `$ts_top_row` |
| `modules/twizatags/translations/*/ModulesTwizatagsAdmin.*.xlf` | FR + AR |
| `themes/twiza/templates/_partials/tw-toprow.tpl` | **nouveau** — la bande |
| `themes/twiza/templates/_partials/header.tpl` | l'inclut après l'en-tête |
| `themes/twiza/assets/css/twiza.4.css` | bloc « THE ROW UNDER THE HEADER » |
| `themes/twiza/assets/js/custom.4.js` | `topRowFade` |
| `modules/twizatags/docs/guide-top-row-ar.md` | **nouveau** — guide en arabe |

## Points à tester à la main

1. **Back-office :**
   - cocher, numéroter, enregistrer : le message dit combien de collections ;
   - la bande suit l'ordre ;
   - tout décocher : la bande disparaît.
2. **Pages :**
   - Marketplace, une collection, un de ses rayons, une recherche, une fiche produit (pas de bande), en FR et en AR ;
   - la collection courante est soulignée.
3. **Téléphone :**
   - la bande défile du doigt ;
   - le bord s'estompe du bon côté ;
   - la page ne défile pas de côté.
4. **Clavier :** Tab après l'en-tête atteint la bande, avec un contour visible ; Entrée ouvre la collection.

## Limites

- **Aucune image de collection :** les cartes avec photo ont été demandées puis retirées par le propriétaire le même jour ; la bande est en texte, comme celle d'Etsy sous son en-tête.
- **Twizasupertags (Super Tags) est désactivé,** sans trace de la date ; il n'a pas été touché.
- **Rien n'a été copié sur twiza.ma.**
