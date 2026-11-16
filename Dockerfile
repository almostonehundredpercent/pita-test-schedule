FROM php:8.2-apache-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        mariadb-server \
        mariadb-client \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libicu-dev \
        libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql mysqli gd intl zip \
    && a2enmod rewrite headers expires deflate \
    && rm -rf /var/lib/apt/lists/* /var/lib/mysql/* \
    && mkdir -p /var/lib/mysql /run/mysqld \
    && chown -R mysql:mysql /var/lib/mysql /run/mysqld

WORKDIR /var/www/html
COPY --chown=www-data:www-data . /var/www/html/
COPY docker/entrypoint.sh /usr/local/bin/pita-entrypoint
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
