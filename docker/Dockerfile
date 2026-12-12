FROM php:8.4-apache-bookworm AS source

ARG QALAM_VERSION
COPY build/dist/qalam-${QALAM_VERSION}.zip /tmp/qalam.zip
RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip \
    && unzip -q /tmp/qalam.zip -d /tmp/unpacked \
    && mv /tmp/unpacked/qalam /usr/src/qalam

FROM php:8.4-apache-bookworm

ARG QALAM_VERSION
ENV QALAM_VERSION=${QALAM_VERSION} \
    APACHE_DOCUMENT_ROOT=/var/www/qalam/public

RUN apt-get update \
    && apt-get install -y --no-install-recommends libavif-dev libfreetype6-dev libicu-dev libjpeg62-turbo-dev libpng-dev libwebp-dev libzip-dev $PHPIZE_DEPS \
    && docker-php-ext-configure gd --with-avif --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" bcmath exif gd intl opcache pdo_mysql zip \
    && pecl install apcu redis \
    && docker-php-ext-enable apcu redis \
    && apt-get purge -y --auto-remove libavif-dev libfreetype6-dev libicu-dev libjpeg62-turbo-dev libpng-dev libwebp-dev libzip-dev $PHPIZE_DEPS \
    && apt-get install -y --no-install-recommends libavif15 libfreetype6 libicu72 libjpeg62-turbo libpng16-16 libwebp7 libzip4 \
    && rm -rf /var/lib/apt/lists/* /tmp/pear \
    && a2enmod rewrite headers expires deflate \
    && sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf

COPY docker/php.ini /usr/local/etc/php/conf.d/qalam.ini
COPY docker/preload.php /usr/local/lib/qalam/preload.php
COPY docker/apache.conf /etc/apache2/conf-enabled/qalam.conf
COPY docker/entrypoint.sh /usr/local/bin/qalam-entrypoint
COPY --from=source --chown=www-data:www-data /usr/src/qalam /usr/src/qalam

RUN chmod +x /usr/local/bin/qalam-entrypoint && mkdir -p /var/www/qalam && chown www-data:www-data /var/www/qalam

WORKDIR /var/www/qalam
VOLUME /var/www/qalam
EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s CMD php -r 'exit(@file_get_contents("http://127.0.0.1/qalam-health") === false ? 1 : 0);'

LABEL org.opencontainers.image.title="Qalam" \
      org.opencontainers.image.description="Arabic-first CMS by Jumaat Alamal" \
      org.opencontainers.image.url="https://qalamcms.com" \
      org.opencontainers.image.version="${QALAM_VERSION}"

ENTRYPOINT ["qalam-entrypoint"]
CMD ["apache2-foreground"]
