# Runs the public site on Render (https://render.com) with Apache and PHP, as XAMPP does on a PC.
FROM php:8.5-apache

# On Render every visitor seems to come from this machine, so Apache's status page (local visitors only) is switched off.
RUN docker-php-ext-install pdo_mysql \
    && a2enmod headers rewrite \
    && a2dismod -f status \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

# Render handles HTTPS in front of Apache and says in PORT where Apache has to listen.
ENV PORT=80
RUN sed -i 's/80/${PORT}/; s|#ServerName .*|ServerName https://localhost:443\n\tSetEnv HTTPS on|' \
    /etc/apache2/ports.conf /etc/apache2/sites-available/000-default.conf

COPY . /var/www/html/
