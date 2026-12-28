FROM php:8.3-apache
RUN docker-php-ext-install pdo_mysql && a2enmod rewrite headers
RUN sed -ri -e 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/*.conf /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf
COPY . /var/www/html/
WORKDIR /var/www/html
RUN chown -R www-data:www-data /var/www/html && chmod 755 /var/www/html/public
EXPOSE 8080
CMD ["bash", "-lc", "sed -i -E \"s/Listen 80/Listen ${PORT:-8080}/\" /etc/apache2/ports.conf; sed -i -E \"s/:80>/:${PORT:-8080}>/\" /etc/apache2/sites-available/000-default.conf; exec apache2-foreground"]
