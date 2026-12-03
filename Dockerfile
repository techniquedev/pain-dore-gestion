# Image de production : PHP 8.4 FPM + Nginx (serversideup), assets construits dans une étape Node.
# Utilisée par Render (render.yaml). Rien n'est compilé au démarrage du conteneur.

# --- 1. Assets front (Vite, PWA) ---
FROM node:22-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
RUN npm run build

# --- 2. Application ---
FROM serversideup/php:8.4-fpm-nginx

USER root
# pdo_pgsql, zip et opcache sont fournis par l'image ; on ajoute intl et bcmath.
RUN install-php-extensions intl bcmath pdo_pgsql zip opcache

ENV PHP_OPCACHE_ENABLE=1 \
    AUTORUN_ENABLED=false \
    LOG_CHANNEL=stderr

WORKDIR /var/www/html

COPY --chown=www-data:www-data composer.json composer.lock ./
USER www-data
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader --prefer-dist

COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=assets /app/public ./public
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && composer dump-autoload --no-dev --optimize

# Démarrage : migrations, données de démo si la base est vide, caches (exécuté par l'entrypoint de l'image).
COPY --chmod=755 docker/60-pain-dore-start.sh /etc/entrypoint.d/60-pain-dore-start.sh
