FROM php:8.2-apache

RUN docker-php-ext-install pdo_mysql \
    && sed -i 's/Listen 80/Listen 8080/' /etc/apache2/ports.conf \
    && sed -i 's/*:80>/*:8080>/' /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html
COPY --chown=www-data:www-data . .

RUN mkdir -p /var/www/html/logs /var/www/html/uploads/assessments /var/www/html/uploads/submissions \
    && chown -R www-data:www-data /var/www/html/logs /var/www/html/uploads

EXPOSE 8080

CMD ["sh", "-c", "set -e; chown -R www-data:www-data /var/www/html/uploads /var/www/html/logs; port=${PORT:-8080}; sed -i \"s/8080/${port}/g\" /etc/apache2/ports.conf /etc/apache2/sites-available/000-default.conf; exec apache2-foreground"]
