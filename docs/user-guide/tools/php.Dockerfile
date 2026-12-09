# PHP 8.3 CLI for the user-guide environment: the extensions the app needs, Composer, and libfaketime
# (the app's clock is frozen from outside; no application code changes, plan Revision 20).
FROM php:8.3-cli
RUN apt-get update && apt-get install -y --no-install-recommends libicu-dev libzip-dev libpng-dev libjpeg-dev libfreetype6-dev unzip git faketime default-mysql-client \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql intl gd zip bcmath \
 && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN echo "memory_limit=-1" > /usr/local/etc/php/conf.d/mem.ini
