FROM php:8.4-fpm-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends libzip-dev libpng-dev libjpeg-dev libwebp-dev libonig-dev libicu-dev libxml2-dev unzip git && docker-php-ext-configure gd --with-jpeg --with-webp && docker-php-ext-install -j2 gd pdo_mysql mbstring bcmath pcntl intl zip opcache && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY . .
RUN composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader && chown -R www-data:www-data storage bootstrap/cache
COPY fpm-pool.conf /usr/local/etc/php-fpm.d/zz-secureauth.conf
