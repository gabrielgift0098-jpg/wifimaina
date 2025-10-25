FROM php:8.1-fpm

# Set working directory
WORKDIR /var/www

# Install system dependencies
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    zip \
    unzip \
    libfreetype6-dev \
    libjpeg62-turbo-dev \
    libmcrypt-dev \
    libgd-dev \
    libzip-dev \
    supervisor \
    cron \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) gd \
    && docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath zip

# Install Redis extension
RUN pecl install redis && docker-php-ext-enable redis

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Copy existing application directory contents
COPY . /var/www

# Copy existing application directory permissions
COPY --chown=www-data:www-data . /var/www

# Install PHP dependencies
RUN composer install --no-dev --optimize-autoloader

# Set permissions
RUN chown -R www-data:www-data /var/www \
    && chmod -R 755 /var/www/storage \
    && chmod -R 755 /var/www/bootstrap/cache

# Create supervisor config for Laravel queue
RUN echo "[program:laravel-worker]" > /etc/supervisor/conf.d/laravel-worker.conf \
    && echo "process_name=%(program_name)s_%(process_num)02d" >> /etc/supervisor/conf.d/laravel-worker.conf \
    && echo "command=php /var/www/artisan queue:work --sleep=3 --tries=3 --max-time=3600" >> /etc/supervisor/conf.d/laravel-worker.conf \
    && echo "autostart=true" >> /etc/supervisor/conf.d/laravel-worker.conf \
    && echo "autorestart=true" >> /etc/supervisor/conf.d/laravel-worker.conf \
    && echo "stopasgroup=true" >> /etc/supervisor/conf.d/laravel-worker.conf \
    && echo "killasgroup=true" >> /etc/supervisor/conf.d/laravel-worker.conf \
    && echo "user=www-data" >> /etc/supervisor/conf.d/laravel-worker.conf \
    && echo "numprocs=2" >> /etc/supervisor/conf.d/laravel-worker.conf \
    && echo "redirect_stderr=true" >> /etc/supervisor/conf.d/laravel-worker.conf \
    && echo "stdout_logfile=/var/www/storage/logs/worker.log" >> /etc/supervisor/conf.d/laravel-worker.conf

# Create cron job for Laravel scheduler
RUN echo "* * * * * cd /var/www && php artisan schedule:run >> /dev/null 2>&1" | crontab -

# Expose port 9000 and start php-fpm server
EXPOSE 9000
CMD ["php-fpm"]
