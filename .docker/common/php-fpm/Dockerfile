# Shared base for the development, workspace and production images.
# Compose builds it as "common-php". To build it by hand:
#   docker build -t common-php -f .docker/common/php-fpm/Dockerfile .
#
# composer.lock needs PHP 8.4, so keep this in step with Dockerfile.ci
# and .github/workflows/tests.yml.
FROM php:8.4-fpm

# ffmpeg and WebP are used by modules/Media/Services/MediaService.php
RUN apt-get update && apt-get install -y --no-install-recommends \
        git curl unzip zip ffmpeg \
        libpng-dev libjpeg62-turbo-dev libfreetype6-dev libwebp-dev \
        libonig-dev libxml2-dev libzip-dev libicu-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        gd pdo_mysql mbstring exif pcntl bcmath intl zip opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && rm -rf /tmp/pear /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY .docker/common/php-fpm/app.ini /usr/local/etc/php/conf.d/zz-app.ini

WORKDIR /var/www
