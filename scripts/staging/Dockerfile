# The shop's code as the server of the plan runs it (docs/gcc/STAGING_PLAN.md): Apache with PHP 8.3 and the .htaccess of the repository.
# It holds no setting and no secret: start.sh gives the container its .env. Build it from the root of the repository.
FROM ubuntu:24.04

ENV DEBIAN_FRONTEND=noninteractive COMPOSER_ALLOW_SUPERUSER=1
RUN apt-get update -q \
    && apt-get install -y -q --no-install-recommends apache2 libapache2-mod-php8.3 php8.3-cli php8.3-bcmath php8.3-curl php8.3-gd php8.3-intl php8.3-mbstring \
        php8.3-mysql php8.3-sqlite3 php8.3-xml php8.3-zip ca-certificates curl unzip \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod -q rewrite headers

COPY --from=composer:2.8 /usr/bin/composer /usr/local/bin/composer
COPY scripts/staging/apache.conf /etc/apache2/sites-available/000-default.conf
COPY --chown=www-data:www-data . /app
WORKDIR /app
RUN [ -f vendor/autoload.php ] || composer install --no-interaction --no-progress --no-dev --prefer-dist --no-scripts
# What a browser would be handed of the production project, and what the audit asks a staging host to be without.
RUN rm -f public/assets/back-end/*.p8 \
    && for worker in firebase-messaging-sw.js public/firebase-messaging-sw.js; do echo '// Empty on a staging shop: it has no push project.' > "$worker"; done
RUN mkdir -p bootstrap/cache storage/logs storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views \
    && chown -R www-data:www-data bootstrap/cache storage resources/lang

EXPOSE 80
CMD ["apache2ctl", "-D", "FOREGROUND"]
