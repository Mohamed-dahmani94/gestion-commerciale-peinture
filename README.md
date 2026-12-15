# Gestion commerciale et traçabilité — Peinture

Application de gestion pour un atelier de conditionnement de peinture :
réception du vrac, mise en bidons, stock par dépôt et emplacement, commandes,
bons de livraison, retours, et **traçabilité complète des lots**
(du lot fournisseur jusqu'au client, et inversement).

Interface en français et en arabe, utilisable sur PC et téléphone (PWA),
avec saisie hors-ligne pour les commerciaux et les livreurs.

## Technique

- Backend : Laravel 13 (PHP 8.3), API REST avec Sanctum
- Base de données : MySQL en production, SQLite en développement
- Frontend : Vue 3 + PWA (dossier `resources/js`), français / arabe, hors-ligne (IndexedDB)

Installation sur un serveur : voir [DEPLOIEMENT.md](DEPLOIEMENT.md).

## Installation (développement)

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
npm install && npm run build
php artisan serve
```

Données de démonstration (comptes `admin`, `commercial`, `ouvrier`, `livreur`,
mot de passe `DEMO_PASSWORD`, par défaut `demo1234`) : `php artisan db:seed --class=DemoSeeder`.
Les comptes ne sont créés qu'une fois : relancer le seeder ne remet pas les mots de passe à zéro.
La démo contient un exemple de chaque fonction : colisage (carton de 12) et formats prévus par produit,
emplacements fixes, catégories de clients et de fournisseurs, programme de fabrication, lot proche de sa DLU
(alertes) et retour client à réceptionner. Sur une base déjà en service, ces exemples s'ajoutent au prochain démarrage.

Les messages d'erreur de saisie s'affichent dans la langue de l'écran (français ou arabe, dossier `lang/`).

Compte créé par le seeder : `admin` / valeur de `ADMIN_PASSWORD` dans `.env`.
Sans `ADMIN_PASSWORD`, un mot de passe aléatoire est généré et affiché une seule fois
dans la sortie du seeder (journal du déploiement) : changez-le à la première connexion.
Les mots de passe font au moins 8 caractères ; en changer un déconnecte tous les appareils de ce compte.

## Tests

```bash
php artisan test
```

## Règles métier principales

| Domaine | Règle |
|---|---|
| Lots fournisseur | `F-AAMMJJ-NN`, créés à la réception, quantités en kg (conversion L → kg par la densité du produit) |
| Lots internes | `L-AAMMJJ-NN`, un lot par format à chaque conditionnement ; DLU = la plus proche des lots sources |
| Mélange | un conditionnement peut consommer plusieurs lots fournisseur du même article |
| BL | chaque ligne porte obligatoirement un lot ; lots bloqués refusés ; suggestion FEFO |
| Blocage | bloquer un lot fournisseur bloque en cascade tous les lots qui en sont issus |
| Retours | entrée en quarantaine, avoir sur le crédit du client puis remboursement en espèces de l'excédent ; décision : remise en stock ou rebut |
| Commerciaux | droits réglés par commercial (remise max, portefeuille, plafond de crédit, visibilité stock/crédit) |
| Hors-ligne | commandes, retours et règlements portent un `uuid` : une synchronisation répétée ne crée pas de doublon |
