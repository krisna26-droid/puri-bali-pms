FROM php:8.3-fpm-alpine

RUN apk add --no-cache \
    bash \
    curl \
    git \
    icu-dev \
    libzip-dev \
    oniguruma-dev \
    unzip \
    $PHPIZE_DEPS \
    && docker-php-ext-install -j$(nproc) pdo_mysql intl bcmath mbstring pcntl zip opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del $PHPIZE_DEPS

COPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer

COPY infrastructure/docker/backend/php.ini /usr/local/etc/php/conf.d/99-pms.ini
COPY infrastructure/docker/backend/entrypoint.sh /usr/local/bin/pms-entrypoint.sh
RUN chmod +x /usr/local/bin/pms-entrypoint.sh

WORKDIR /var/www/html

COPY backend/composer.json ./
RUN composer install --no-interaction --prefer-dist --no-scripts --no-autoloader || true

COPY backend/ ./
RUN composer dump-autoload --optimize || true \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

ENTRYPOINT ["/usr/local/bin/pms-entrypoint.sh"]
CMD ["php-fpm"]
