# Image de développement de l'API Symfony (PHP 8.4 + pdo_pgsql + intl + Composer).
FROM php:8.4-cli-alpine
RUN apk add --no-cache icu-dev postgresql-dev libzip-dev git unzip \
 && docker-php-ext-install pdo_pgsql intl zip opcache
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
EXPOSE 8080
