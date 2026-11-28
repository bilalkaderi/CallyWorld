# Production image: PHP 8.2 + Apache serving public/.
#
#   docker build -t callyworld .
#   docker run -p 8080:8080 --env-file .env.production callyworld
#
# See DEPLOY.md for the environment variables and hosting options.
FROM php:8.2-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libzip-dev unzip \
    && docker-php-ext-install pdo_mysql zip opcache \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Production PHP settings, with room for the 50 MB video uploads.
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && { \
        echo 'upload_max_filesize=55M'; \
        echo 'post_max_size=60M'; \
        echo 'expose_php=Off'; \
        echo 'opcache.validate_timestamps=0'; \
    } > "$PHP_INI_DIR/conf.d/callyworld.ini"

# Serve public/ and allow the .htaccess rewrite rules.
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri 's!AllowOverride None!AllowOverride All!g' /etc/apache2/apache2.conf \
    && echo 'ServerTokens Prod' >> /etc/apache2/apache2.conf \
    && echo 'ServerSignature Off' >> /etc/apache2/apache2.conf \
    && echo 'ServerName localhost' >> /etc/apache2/apache2.conf

WORKDIR /var/www/html

# Dependencies first, so code changes don't reinstall them.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
RUN composer dump-autoload --optimize --no-dev \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
       public/img public/profiles public/videos \
    # Keep a copy of the shipped images: a volume mounted on public/img starts empty.
    && cp -r public/img /opt/callyworld-img \
    && chown -R www-data:www-data storage bootstrap/cache public/img public/profiles public/videos

COPY docker/entrypoint.sh /usr/local/bin/callyworld-entrypoint
RUN chmod +x /usr/local/bin/callyworld-entrypoint

ENV PORT=8080
EXPOSE 8080
ENTRYPOINT ["callyworld-entrypoint"]
CMD ["apache2-foreground"]
