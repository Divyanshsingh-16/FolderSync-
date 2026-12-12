# syntax=docker/dockerfile:1
#
# Proposed EthioDeploy Dockerfile — NOT ACTIVE.
# Build context: repository root ("." in EthioDeploy settings).
# Configure Settings -> Build & Deploy:
#   Builder: Dockerfile
#   Root directory: .
#   Dockerfile path: docs/deployment/ethiodeploy/Dockerfile
# The image listens on $PORT (EthioDeploy injects 3000). No migrations run at startup.

# ---------------------------------------------------------------------------
# Stage 1: build the React SPA from the real web/ directory.
# VITE_API_BASE_URL is baked into the bundle at build time. EthioDeploy marks
# VITE_* variables as build-time; override this ARG in the build if needed.
# ---------------------------------------------------------------------------
FROM node:22-slim AS web-assets

WORKDIR /app/web

ARG VITE_API_BASE_URL=https://foldersync.ethiodeploy.app
ENV VITE_API_BASE_URL=${VITE_API_BASE_URL}

COPY web/package.json web/package-lock.json ./
RUN npm ci --include=dev --no-audit --no-fund

COPY web/ ./
RUN npm run build

# ---------------------------------------------------------------------------
# Stage 2: PHP 8.4 + Apache, with all Laravel runtime extensions.
# ---------------------------------------------------------------------------
FROM php:8.4-apache

RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libicu-dev \
        libzip-dev \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        libzstd-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_mysql bcmath intl zip gd opcache pcntl \
    && printf '\n' | pecl install -f zstd-0.19.1 \
    && docker-php-ext-enable zstd \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html

# Copy only the Laravel backend. .dockerignore keeps .env, vendor, node_modules
# and development artefacts out of the build context.
COPY server/folder-sync-api/ ./

RUN composer install \
        --no-dev \
        --prefer-dist \
        --optimize-autoloader \
        --no-interaction

# Ship the compiled SPA inside the Laravel public/ directory. COPY merges, so
# Laravel's index.php, .htaccess and robots.txt remain intact.
COPY --from=web-assets /app/web/dist/ ./public/

# Apache: SPA shell at "/", API / Sanctum / health handled by Laravel's index.php.
RUN <<'APACHE'
cat > /etc/apache2/sites-available/000-default.conf <<'EOF'
<VirtualHost *:80>
    DocumentRoot /var/www/html/public

    <Directory /var/www/html/public>
        AllowOverride All
        Options -Indexes +FollowSymLinks
        Require all granted
        DirectoryIndex index.html index.php
    </Directory>

    ErrorLog /proc/self/fd/2
    CustomLog /proc/self/fd/1 combined
</VirtualHost>
EOF
APACHE

RUN <<'HTACCESS'
cat > /var/www/html/public/.htaccess <<'EOF'
<IfModule mod_rewrite.c>
    RewriteEngine On

    # Laravel owns health checks, the API and Sanctum's CSRF cookie route.
    RewriteRule ^(up|api|sanctum)(/.*)?$ index.php [L]

    # Existing built assets are served directly; everything else is the SPA.
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteRule ^ index.html [L]
</IfModule>
EOF
HTACCESS

RUN mkdir -p \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        storage/app/public \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache public \
    && chmod -R 775 storage bootstrap/cache

RUN printf '%s\n' \
        'upload_max_filesize=64M' \
        'post_max_size=64M' \
        'memory_limit=256M' \
        'log_errors=On' \
        'error_log=/dev/stderr' \
    > /usr/local/etc/php/conf.d/foldersync.ini

ENV LOG_CHANNEL=stderr

# EthioDeploy replaces Apache's port with the injected $PORT at container start.
RUN printf '%s\n' \
        '#!/bin/sh' \
        'set -eu' \
        'PORT="${PORT:-3000}"' \
        'sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf' \
        'sed -ri "s/:80>/:${PORT}>/" /etc/apache2/sites-available/000-default.conf' \
        'exec apache2-foreground' \
    > /usr/local/bin/foldersync-entrypoint.sh \
    && chmod +x /usr/local/bin/foldersync-entrypoint.sh

EXPOSE 3000

# Deliberately NO php artisan migrate here. Migrations are a separate,
# one-off EthioDeploy worker service (see the accompanying deployment notes).
CMD ["sh", "/usr/local/bin/foldersync-entrypoint.sh"]
