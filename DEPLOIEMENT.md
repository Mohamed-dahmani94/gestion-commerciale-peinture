# Installation sur le VPS

Guide pour un VPS **Ubuntu 24.04** avec un nom de domaine (ex. `gestion.example.dz`).

> **HTTPS est obligatoire** : sans lui, la caméra (scan des QR codes), l'installation
> sur le téléphone et le mode hors-ligne ne fonctionnent pas.

## 1. Paquets

```bash
sudo apt update && sudo apt install -y nginx mysql-server unzip git \
  php8.3-fpm php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-intl php8.3-bcmath
curl -sS https://getcomposer.org/installer | php && sudo mv composer.phar /usr/local/bin/composer
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo bash - && sudo apt install -y nodejs
```

## 2. Base de données

```bash
sudo mysql -e "CREATE DATABASE gestion CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'gestion'@'localhost' IDENTIFIED BY 'UN_MOT_DE_PASSE_SOLIDE';
GRANT ALL ON gestion.* TO 'gestion'@'localhost';"
```

## 3. Application

```bash
sudo mkdir -p /var/www && cd /var/www
sudo git clone https://github.com/Mohamed-dahmani94/gestion-commerciale-peinture.git gestion
sudo chown -R $USER:www-data gestion && cd gestion
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env && php artisan key:generate
```

Dans `.env` :

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://gestion.example.dz

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=gestion
DB_USERNAME=gestion
DB_PASSWORD=UN_MOT_DE_PASSE_SOLIDE

ADMIN_PASSWORD=mot-de-passe-du-premier-admin
SOCIETE_NOM="Nom de l'entreprise"
SOCIETE_ADRESSE="..."
SOCIETE_TELEPHONE="..."
SOCIETE_NIF=
SOCIETE_NIS=
SOCIETE_RC=
SOCIETE_AI=
```

```bash
php artisan migrate --force
php artisan db:seed --force          # formats, emballages, dépôt D1, compte "admin"
php artisan config:cache && php artisan route:cache
sudo chown -R www-data:www-data storage bootstrap/cache
```

Ne lancez **pas** `DemoSeeder` en production (données de test).

## 4. Nginx + HTTPS

`/etc/nginx/sites-available/gestion` :

```nginx
server {
    server_name gestion.example.dz;
    root /var/www/gestion/public;
    index index.php;
    client_max_body_size 10M;

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location = /sw.js { add_header Cache-Control "no-cache"; try_files $uri =404; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/gestion /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo apt install -y certbot python3-certbot-nginx && sudo certbot --nginx -d gestion.example.dz
```

## 5. Sauvegarde quotidienne

`/etc/cron.d/gestion-sauvegarde` :

```cron
30 2 * * * root mysqldump gestion | gzip > /var/backups/gestion-$(date +\%F).sql.gz && find /var/backups -name 'gestion-*.sql.gz' -mtime +30 -delete
```

Copiez régulièrement `/var/backups` hors du VPS (autre serveur, Google Drive...).

## 6. Mise à jour

```bash
cd /var/www/gestion && git pull
composer install --no-dev --optimize-autoloader && npm ci && npm run build
php artisan migrate --force && php artisan config:cache && php artisan route:cache
```

## Sur les téléphones

1. Ouvrir `https://gestion.example.dz` dans **Chrome**.
2. Menu ⋮ → **Ajouter à l'écran d'accueil** / **Installer l'application**.
3. Se connecter une première fois **avec réseau** : les données sont téléchargées.
4. Avant chaque tournée : bouton **Mettre à jour les données** (badge en haut).
