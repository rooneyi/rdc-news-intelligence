# Image de production de l'API Symfony : FrankenPHP (serveur PHP + Caddy), code copié dans l'image.
# Sert aussi au worker de collecte (même image, autre commande).
FROM dunglas/frankenphp:1-php8.4-alpine
RUN install-php-extensions pdo_pgsql intl zip opcache
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV APP_ENV=prod APP_DEBUG=0 SERVER_NAME=:80 COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /app
COPY api/composer.json api/composer.lock api/symfony.lock* ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader
COPY api/ ./
# Les vraies valeurs viennent des variables d'environnement du conteneur (infra/.env.prod).
RUN printf 'APP_ENV=prod\n' > .env \
 && composer dump-autoload --no-dev --optimize --classmap-authoritative \
 && mkdir -p var && chmod -R 777 var
COPY infra/api-entrypoint.sh /usr/local/bin/api-entrypoint
RUN chmod +x /usr/local/bin/api-entrypoint
EXPOSE 80
ENTRYPOINT ["api-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
