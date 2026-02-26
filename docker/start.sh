#!/bin/bash

echo "Starting Laravel application..."

# Set proper permissions FIRST before any operations
echo "Setting up permissions..."
if [ "$(id -u)" = "0" ]; then
    # Running as root in container
    chmod -R 775 /var/www/html/storage
    chmod -R 775 /var/www/html/bootstrap/cache
    chown -R www-data:www-data /var/www/html/storage
    chown -R www-data:www-data /var/www/html/bootstrap/cache
else
    # Running as www-data, do our best
    chmod -R 755 /var/www/html/storage 2>/dev/null || true
    chmod -R 755 /var/www/html/bootstrap/cache 2>/dev/null || true
fi

# Wait for database to be ready
if [ -n "$DB_HOST" ]; then
    echo "Waiting for database at $DB_HOST:${DB_PORT:-3306}..."
    max_attempts=30
    while [ $max_attempts -gt 0 ]; do
        if nc -z "$DB_HOST" "${DB_PORT:-3306}" 2>/dev/null; then
            echo "Database is up"
            break
        fi
        echo "Database is unavailable - retrying ($max_attempts attempts left)"
        sleep 2
        max_attempts=$((max_attempts - 1))
    done
    
    if [ $max_attempts -eq 0 ]; then
        echo "Failed to connect to database"
        sleep 5
    fi
fi

# Run Laravel migrations (skip if connection fails)
echo "Running database migrations..."
php artisan migrate --force 2>/dev/null || echo "Warning: Database migrations failed (database may not be ready yet)"

# Cache configuration
echo "Caching configuration..."
php artisan config:cache

# Cache routes
echo "Caching routes..."
php artisan route:cache

# Optimize autoloader
echo "Optimizing autoloader..."
php artisan optimize

# Clear cache views
php artisan view:clear

echo "Application is ready!"
echo "Starting Apache..."

# Start Apache in foreground
exec apache2-foreground
