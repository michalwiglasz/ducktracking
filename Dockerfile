FROM php:8.3-apache
RUN docker-php-ext-install bcmath calendar pdo_mysql && a2enmod rewrite
ENV APACHE_DOCUMENT_ROOT=/var/www/html/www
RUN sed -ri 's!/var/www/html!/var/www/html/www!g' /etc/apache2/sites-available/*.conf
