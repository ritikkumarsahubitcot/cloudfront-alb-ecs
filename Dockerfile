FROM php:8.3-apache-bookworm

# Install system dependencies
RUN apt-get update && apt-get install -y \
    git curl libpng-dev libonig-dev libxml2-dev libzip-dev zip unzip \
    nodejs npm libfreetype6-dev libjpeg62-turbo-dev libpq-dev netcat-traditional \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Install PHP extensions
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_mysql pdo_pgsql gd zip exif pcntl bcmath mbstring opcache

# Enable Apache modules
RUN a2enmod rewrite headers expires remoteip deflate mime

# Copy Apache configuration
COPY docker/apache/site.conf /etc/apache2/sites-available/000-default.conf

# Copy PHP configuration
COPY docker/apache/uploads.ini $PHP_INI_DIR/conf.d/uploads.ini

# Set Apache to use www-data for file operations
RUN sed -i 's/user www-data/user www-data/g' /etc/apache2/apache2.conf && \
    sed -i 's/group www-data/group www-data/g' /etc/apache2/apache2.conf

# Install Composer
COPY --from=composer:2.7 /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www/html

# Copy application files
COPY --chown=www-data:www-data . .

# Install PHP dependencies
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

# Install Node dependencies
RUN npm ci

# Build frontend assets
RUN npm run build

# Create required directories with proper permissions
RUN mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache \
    && chown -R www-data:www-data /var/www/html

# Copy and make start script executable
COPY docker/start.sh /usr/local/bin/start.sh
RUN chmod +x /usr/local/bin/start.sh

# Health check for ALB
HEALTHCHECK --interval=30s --timeout=10s --start-period=40s --retries=3 \
    CMD curl -f http://localhost/health || exit 1

EXPOSE 80

# Run as root to allow start.sh to set permissions properly
# Apache will handle user switching internally
ENTRYPOINT ["/usr/local/bin/start.sh"]
