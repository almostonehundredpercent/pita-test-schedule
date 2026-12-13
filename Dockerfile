FROM php:8.3-apache

RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite \
    && printf '<Directory /var/www/html>\n    AllowOverride All\n    Require all granted\n</Directory>\n' > /etc/apache2/conf-available/project-directory.conf \
    && a2enconf project-directory

COPY . /var/www/html/

RUN mkdir -p /var/www/html/assets/vendor \
    && ln -s ../../bootstrap /var/www/html/assets/vendor/bootstrap \
    && ln -s ../../bootstrap-icons /var/www/html/assets/vendor/bootstrap-icons \
    && ln -s ../../boxicons /var/www/html/assets/vendor/boxicons \
    && ln -s ../../quill /var/www/html/assets/vendor/quill \
    && ln -s ../css /var/www/html/assets/css \
    && ln -s ../img /var/www/html/assets/img \
    && ln -s ../js /var/www/html/assets/js

ENV PORT=10000
EXPOSE 10000

CMD ["sh", "-c", "port=\"${PORT:-10000}\"; sed -i \"s/Listen 80/Listen ${port}/\" /etc/apache2/ports.conf; sed -i \"s/:80>/:${port}>/\" /etc/apache2/sites-available/000-default.conf; exec apache2-foreground"]
