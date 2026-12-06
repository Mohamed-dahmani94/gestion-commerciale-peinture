#!/bin/sh
# Démarrage du conteneur : clé, migrations, données de base, puis Apache.
set -e
cd /var/www/html

# Port imposé par l'hébergeur (Render : PORT)
sed -ri "s/^Listen .*/Listen ${PORT:-8080}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT:-8080}>/" /etc/apache2/sites-available/000-default.conf

# Une clé générée par l'hébergeur (texte aléatoire) est convertie au format Laravel
if [ -n "$APP_KEY" ] && [ "${APP_KEY#base64:}" = "$APP_KEY" ]; then
    export APP_KEY="base64:$(php -r 'echo base64_encode(hash("sha256", getenv("APP_KEY"), true));')"
fi
if [ -z "$APP_KEY" ]; then
    echo "ERREUR : la variable APP_KEY est obligatoire." >&2
    exit 1
fi

# Adresse publique fournie par Render
if [ -z "$APP_URL" ] && [ -n "$RENDER_EXTERNAL_URL" ]; then
    export APP_URL="$RENDER_EXTERNAL_URL"
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache

# Attendre la base de données (elle peut démarrer après l'application)
i=0
until php artisan migrate --force; do
    i=$((i + 1))
    [ "$i" -ge 10 ] && echo "Base de données injoignable." >&2 && exit 1
    sleep 3
done

# Données de base (formats, emballages, dépôt, compte admin) : sans effet si déjà présentes
php artisan db:seed --force
if [ "$DEMO" = "true" ]; then
    php artisan db:seed --class=DemoSeeder --force
fi

chown -R www-data:www-data storage bootstrap/cache
exec apache2-foreground
