FROM php:8.2-apache

# Install dependencies for PostgreSQL PDO & timezone
RUN apt-get update && apt-get install -y --no-install-recommends \
    libpq-dev \
    tzdata \
    && docker-php-ext-install -j$(nproc) pdo_pgsql opcache \
    && rm -rf /var/lib/apt/lists/*

# Enable Apache modules
RUN a2enmod rewrite headers

# Set timezone
ENV TZ=Asia/Jakarta
RUN ln -snf /usr/share/zoneinfo/$TZ /etc/localtime && echo $TZ > /etc/timezone

# Configure PHP for SnapRent production
RUN { \
    echo 'variables_order = "EGPCS"'; \
    echo 'date.timezone = Asia/Jakarta'; \
    echo 'upload_max_filesize = 10M'; \
    echo 'post_max_size = 12M'; \
    echo 'memory_limit = 256M'; \
    echo 'expose_php = Off'; \
    echo 'session.cookie_httponly = 1'; \
    echo 'session.use_strict_mode = 1'; \
    echo 'opcache.enable = 1'; \
    echo 'opcache.memory_consumption = 128'; \
    echo 'opcache.max_accelerated_files = 4000'; \
    echo 'opcache.validate_timestamps = 0'; \
} > /usr/local/etc/php/conf.d/snaprent.ini

# Harden Apache: disable directory listing & block access to sensitive files/dirs
RUN { \
    echo 'ServerTokens Prod'; \
    echo 'ServerSignature Off'; \
    echo '<Directory /var/www/html>'; \
    echo '    Options -Indexes +FollowSymLinks'; \
    echo '    AllowOverride All'; \
    echo '    Require all granted'; \
    echo '</Directory>'; \
    echo '<DirectoryMatch "^/var/www/html/(includes|config|sql)">'; \
    echo '    Require all denied'; \
    echo '</DirectoryMatch>'; \
    echo '<FilesMatch "^\.env">'; \
    echo '    Require all denied'; \
    echo '</FilesMatch>'; \
} > /etc/apache2/conf-available/snaprent-security.conf \
    && a2enconf snaprent-security

WORKDIR /var/www/html

# Copy application source
COPY . /var/www/html

# Ensure writable directories for uploads and store config
RUN mkdir -p /var/www/html/uploads/barang /var/www/html/uploads/pembayaran /var/www/html/config \
    && chown -R www-data:www-data /var/www/html/uploads /var/www/html/config \
    && chmod -R 775 /var/www/html/uploads /var/www/html/config

EXPOSE 80

# Fix permissions on mounted volumes at startup, then start Apache
CMD ["sh", "-c", "chown -R www-data:www-data /var/www/html/uploads /var/www/html/config && exec apache2-foreground"]
