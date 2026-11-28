# Station A – SEO Image Optimizer (module PrestaShop)

Module PrestaShop 8.x qui optimise les images produits et genere leurs
metadonnees SEO (nom de fichier, texte alternatif, titre, mots-cles) en
appelant, via HTTP, le moteur externe deja developpe en Django (compression
+ analyse Gemini).

Ce module **ne contient aucune logique d'optimisation d'image** : c'est
uniquement l'interface PrestaShop. Tout le travail (compression, SSIM,
conversion AVIF/WEBP, appel Gemini) reste dans l'application Django,
totalement independante.

```
PrestaShop (ce module)
        │
        │  POST multipart (image + langue) + header X-Api-Key
        ▼
Application Django  (compression + Gemini)
        │
        │  JSON (image optimisee en base64 + metadonnees SEO)
        ▼
PrestaShop (mise a jour du texte alternatif / ajout de l'image)
```

## Arborescence

```
stationaseooptimizer/
├── stationaseooptimizer.php          # classe principale (install/uninstall, onglet menu)
├── config.xml
├── logo.png
├── controllers/
│   └── admin/
│       └── AdminStationASeoOptimizerController.php   # config + liste produits + AJAX + historique
├── views/
│   ├── templates/admin/configure.tpl # ecran a onglets (Optimisation / Configuration / Historique)
│   ├── css/admin.css
│   └── js/admin.js
├── translations/fr.php
└── README.md
```

## Installation

1. Compressez le dossier `stationaseooptimizer/` en `stationaseooptimizer.zip`
   (le zip doit contenir le dossier `stationaseooptimizer/` a la racine, pas
   directement les fichiers).
2. Back-office PrestaShop → **Modules → Gestionnaire de modules → Installer
   un module** → importez le zip.
3. Une fois installe, ouvrez le module (bouton **Configurer**, ou menu
   **SEO Image Optimizer** dans la barre laterale).
4. Onglet **Configuration** :
   - **URL de l'API Django** : ex. `http://127.0.0.1:8000` (ou l'URL
     publique de votre serveur Django en production, en HTTPS).
   - **Cle API** : doit etre identique a `PRESTASHOP_API_KEY` dans le
     `.env` du projet Django (voir `django_api_patch/`).
   - Cliquez sur **Tester la connexion**, puis **Enregistrer**.
5. Onglet **Optimisation** : recherchez un produit, choisissez la langue
   SEO (FR/AR), cliquez sur **Optimiser avec l'IA**. Le resultat (image,
   nom de fichier SEO, alt text, titre, legende, mots-cles, taux de
   compression, SSIM) s'affiche sous le tableau.
6. Onglet **Historique** : journal des 50 dernieres optimisations
   (table `ps_stationaseo_log`, creee automatiquement a l'installation).

## Ce que fait le module concretement

- **Toujours** : met a jour le texte alternatif (`alt`) de l'image dans
  toutes les langues actives de la boutique (`image_lang.legend`).
- **Si l'option "Ajouter l'image optimisee" est activee** (par defaut) :
  ajoute l'image optimisee comme **nouvelle image du produit** (l'image
  d'origine n'est jamais supprimee) et regenere les vignettes PrestaShop
  (`ImageManager::resize` sur tous les formats declares par le theme).
- Journalise chaque appel dans `ps_stationaseo_log` (produit, image,
  fichier SEO, alt text, tags, taux de compression, SSIM, poids final).

## Limite connue (a documenter pour l'encadrant)

Le moteur Django peut renvoyer l'image dans un format AVIF ou WEBP. Le
module tente de la re-encoder en JPEG via GD (`imagecreatefromstring`)
pour garantir la compatibilite avec la generation de vignettes
PrestaShop, quel que soit le serveur d'hebergement. Si la libgd du
serveur ne sait pas decoder ce format (peu probable mais possible sur un
hebergement mutualise ancien), le fichier est conserve tel quel et les
vignettes ne sont pas regenerees automatiquement : le module l'indique
alors dans le resultat (`thumbnails_ok: false`). Piste d'amelioration
naturelle pour la soutenance : demander a Django de toujours renvoyer
un JPEG "d'affichage" en plus du format optimise stocke.

## Securite

- L'appel PrestaShop → Django est authentifie par une cle partagee
  (header `X-Api-Key`), comparee cote Django avec `hmac.compare_digest`.
- En production, l'URL de l'API Django doit etre en HTTPS.
- Aucune cle API tierce (Gemini) ne transite jamais par PrestaShop : elle
  reste uniquement dans le `.env` du projet Django.
