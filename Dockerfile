FROM php:8.2-apache-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        postgresql-client \
        tesseract-ocr \
        tesseract-ocr-eng \
        libpq-dev \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libicu-dev \
        libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" opcache pdo_pgsql pdo_mysql gd intl zip \
    && a2enmod rewrite headers expires deflate \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
COPY --chown=www-data:www-data . /var/www/html/
COPY docker/entrypoint.sh /usr/local/bin/pita-entrypoint
COPY docker/php-opcache.ini /usr/local/etc/php/conf.d/99-opcache.ini
COPY docker/php-upload.ini /usr/local/etc/php/conf.d/98-upload.ini
RUN chmod 0755 /usr/local/bin/pita-entrypoint \
    && mkdir -p assets/vendor \
    && ln -s ../img assets/img \
    && ln -s ../css assets/css \
    && ln -s ../js assets/js \
    && ln -s ../../bootstrap assets/vendor/bootstrap \
    && ln -s ../../bootstrap-icons assets/vendor/bootstrap-icons \
    && ln -s ../../boxicons assets/vendor/boxicons \
    && ln -s ../../quill assets/vendor/quill

EXPOSE 10000
ENTRYPOINT ["/usr/local/bin/pita-entrypoint"]
