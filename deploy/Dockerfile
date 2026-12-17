FROM drupal:11-php8.3-apache
WORKDIR /app
RUN docker-php-ext-install bcmath
COPY composer.json composer.lock ./
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
COPY web/modules/custom/ web/modules/custom/
COPY web/themes/custom/ web/themes/custom/
COPY deploy/settings.php web/sites/default/settings.php
COPY deploy/apache.conf /etc/apache2/sites-available/000-default.conf
RUN mkdir -p web/sites/default/files /var/drupal-private \
    && chown -R www-data:www-data web/sites/default/files /var/drupal-private

