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
mot de passe `demo1234`) : `php artisan db:seed --class=DemoSeeder`.

Compte créé par le seeder : `admin` / valeur de `ADMIN_PASSWORD` dans `.env`
(par défaut `changez-moi`, à changer immédiatement).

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
