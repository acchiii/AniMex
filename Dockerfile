# syntax=docker/dockerfile:1

# ---------------------------------------------------------------------------
# Stage 1: build the Vite/Tailwind front-end assets
# ---------------------------------------------------------------------------
FROM node:20-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY . .
RUN npm run build

# ---------------------------------------------------------------------------
# Stage 2: PHP 8.2 + Apache runtime for Laravel
# ---------------------------------------------------------------------------
FROM php:8.2-apache

RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libpq-dev \
        libzip-dev \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        libicu-dev \
        libonig-dev \
        libxml2-dev \
        ffmpeg \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        pdo \
        pdo_pgsql \
        pgsql \
        mbstring \
        zip \
        gd \
        intl \
        bcmath \
        exif \
        opcache \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# PHP runtime tuning for a small (512 MB) instance
RUN { \
        echo 'memory_limit = 256M'; \
        echo 'upload_max_filesize = 64M'; \
        echo 'post_max_size = 64M'; \
        echo 'max_execution_time = 300'; \
        echo 'opcache.enable = 1'; \
        echo 'opcache.validate_timestamps = 0'; \
    } > /usr/local/etc/php/conf.d/zz-animex.ini

# Apache vhost: document root = public/, Laravel front controller fallback
COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf

RUN echo 'DocumentRoot /var/www/html/public' > /etc/apache2/conf-available/docroot.conf \
    && a2enconf docroot

WORKDIR /var/www/html

# Install PHP dependencies first for better layer caching
COPY composer.json composer.lock ./
RUN composer install \
        --no-dev \
        --no-scripts \
        --no-interaction \
        --no-progress \
        --prefer-dist \
        --optimize-autoloader

# Copy the application code, then overwrite public/build with fresh assets
COPY . .
COPY --from=assets /app/public/build ./public/build

# Writable Laravel directories
RUN mkdir -p \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

# Entrypoint handles runtime env, caches, migrations and Apache on $PORT
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

# Render injects $PORT at runtime (default 10000); this is documentation only
EXPOSE 8080

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
