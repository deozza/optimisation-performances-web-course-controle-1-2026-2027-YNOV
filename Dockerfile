FROM php:8.4-apache

# PHP
RUN apt-get update -y && apt-get upgrade -y
# GD doit etre configure explicitement pour lire le JPEG et ecrire le WebP
# (utilise par bin/console app:images:optimize)
RUN apt-get install -y zlib1g-dev libwebp-dev libpng-dev libjpeg62-turbo-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install gd exif
RUN apt-get install libzip-dev -y && docker-php-ext-install zip
RUN apt-get install libpq-dev -y
RUN docker-php-ext-install pdo pdo_pgsql

# OPcache : evite de recompiler les fichiers PHP a chaque requete
RUN docker-php-ext-install opcache
COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/opcache.ini

# Composer
#COPY --from=composer:latest /usr/bin/composer /usr/local/bin/composer
RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

RUN curl -fsSL https://deb.nodesource.com/setup_22.x -o nodesource_setup.sh
RUN bash nodesource_setup.sh
RUN apt-get install -y nodejs

# Apache
RUN a2enmod rewrite expires headers deflate
RUN service apache2 restart

EXPOSE 80
