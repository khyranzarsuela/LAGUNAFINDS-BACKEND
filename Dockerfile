# ============================================================
# LagunaFinds Backend — Render Dockerfile (PHP 8.2 + Apache)
# ============================================================
FROM php:8.2-apache

# Install required PHP extensions (MySQL PDO, mysqli, mbstring for UTF-8)
RUN apt-get update \
    && apt-get install -y --no-install-recommends libonig-dev ca-certificates \
    && docker-php-ext-install pdo pdo_mysql mysqli mbstring \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# Configure PHP limits for image uploads (5 MB limit enforced by upload.php)
RUN printf "upload_max_filesize = 8M\npost_max_size = 10M\nmemory_limit = 128M\ndisplay_errors = Off\nlog_errors = On\n" \
    > /usr/local/etc/php/conf.d/lagunafinds.ini

# Allow .htaccess overrides inside /var/www/html (e.g. uploads/.htaccess)
RUN sed -i '/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf

WORKDIR /var/www/html

# Copy backend source and bundled uploads
COPY . /var/www/html/

# Ensure upload folders exist and are writable by Apache
RUN mkdir -p /var/www/html/uploads/products \
             /var/www/html/uploads/municipalities \
             /var/www/html/uploads/receipts \
             /var/www/html/uploads/pod \
             /var/www/html/uploads/reviews \
             /var/www/html/uploads/heritage \
    && chown -R www-data:www-data /var/www/html/uploads \
    && chmod -R 755 /var/www/html/uploads

# Render injects $PORT (default 10000); patch Apache to bind to $PORT at boot
EXPOSE 10000
CMD ["sh", "-c", "PORT=${PORT:-10000}; sed -i \"s/Listen 80/Listen ${PORT}/g\" /etc/apache2/ports.conf; sed -i \"s/:80>/:${PORT}>/g\" /etc/apache2/sites-available/000-default.conf; exec apache2-foreground"]
