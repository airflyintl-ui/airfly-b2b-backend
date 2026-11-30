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

# Run pending migrations and start Laravel server
CMD ["sh", "-c", "php artisan migrate --path=database/migrations/2026_11_24_000001_create_group_fare_offers_table.php --force && php artisan migrate --path=database/migrations/2026_11_24_000002_create_group_fare_requests_table.php --force && php artisan migrate --path=database/migrations/2026_11_25_000003_create_homepage_posters_table.php --force && php artisan migrate --path=database/migrations/2026_11_25_000004_create_visa_informations_table.php --force && php artisan migrate --path=database/migrations/2026_11_25_000005_create_visa_requests_table.php --force && php artisan migrate --path=database/migrations/2026_11_29_000001_update_bookings_for_admin_approval.php --force && php artisan migrate --path=database/migrations/2026_11_29_000002_add_wallet_to_agents_table.php --force && php artisan migrate --path=database/migrations/2026_11_30_000001_add_passengers_to_bookings_table.php --force && php artisan migrate:status && exec php -S 0.0.0.0:${PORT:-10000} -t public public/index.php"]
