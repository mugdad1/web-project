FROM php:8.4-apache

RUN docker-php-ext-install mysqli

COPY docker/apache.conf /etc/apache2/conf-available/web-project.conf
RUN a2enconf web-project

COPY code/ /var/www/html/
COPY docker/entrypoint.sh /usr/local/bin/web-project-entrypoint
RUN chmod +x /usr/local/bin/web-project-entrypoint \
    && chown -R www-data:www-data /var/www/html/storage

ENTRYPOINT ["web-project-entrypoint"]
CMD ["apache2-foreground"]
