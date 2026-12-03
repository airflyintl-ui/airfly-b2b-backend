FROM php:8.2-fpm

# Install system dependencies
RUN apt-get update && apt-get install -y \
    git \
    curl \
    unzip \
    zip \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    libzip-dev \
    && docker-php-ext-install \
    pdo_mysql \
    mbstring \
    exif \
    pcntl \
    bcmath \
    gd \
    zip \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Increase PHP upload limits
RUN printf "upload_max_filesize=10M\npost_max_size=12M\nmax_file_uploads=20\n" \
    > /usr/local/etc/php/conf.d/uploads.ini

# Install Composer 2
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www

# Copy project files
COPY . .

# Install Laravel dependencies
RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader \
    --no-scripts \
    --no-progress

# Create required Laravel directories
RUN mkdir -p \
    bootstrap/cache \
    storage/framework/cache \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs

# Set permissions
RUN chown -R www-data:www-data storage bootstrap/cache

# Run Laravel package discovery and clear config cache
RUN php artisan package:discover --ansi \
    && php artisan config:clear

# Check Laravel bootstrap
RUN php -d display_errors=1 -r "require 'vendor/autoload.php'; require 'bootstrap/app.php'; echo 'Laravel Bootstrap OK';"

# Render port
EXPOSE 10000

# Run remaining migrations and start Laravel server
# Start Laravel server
CMD ["sh", "-c", "php artisan migrate --force --path=database/migrations/2026_12_02_000001_create_group_fare_request_passengers_table.php && exec php -S 0.0.0.0:${PORT:-10000} -t public public/index.php"]
