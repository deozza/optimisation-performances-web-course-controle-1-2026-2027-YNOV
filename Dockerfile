FROM php:8.4-apache

# PHP
RUN apt-get update -y && apt-get upgrade -y
# GD avec support JPEG + WebP (nécessaire à la commande app:images:optimize), EXIF pour l'orientation des photos
RUN apt-get install -y zlib1g-dev libwebp-dev libpng-dev libjpeg62-turbo-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install gd exif
# OPcache : garde le code PHP compilé en mémoire au lieu de le recompiler à chaque requête
# (en production pure, mettre opcache.validate_timestamps=0 pour ne même plus vérifier les fichiers)
RUN docker-php-ext-install opcache \
    && { echo 'opcache.enable=1'; echo 'opcache.memory_consumption=128'; echo 'opcache.max_accelerated_files=20000'; echo 'opcache.validate_timestamps=1'; echo 'opcache.revalidate_freq=2'; echo 'realpath_cache_size=4096K'; echo 'realpath_cache_ttl=600'; } > /usr/local/etc/php/conf.d/zz-performance.ini
RUN apt-get install libzip-dev -y && docker-php-ext-install zip
RUN apt-get install libpq-dev -y
RUN docker-php-ext-install pdo pdo_pgsql

# Composer
#COPY --from=composer:latest /usr/bin/composer /usr/local/bin/composer
RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

RUN curl -fsSL https://deb.nodesource.com/setup_22.x -o nodesource_setup.sh
RUN bash nodesource_setup.sh
RUN apt-get install -y nodejs

# Apache
RUN a2enmod rewrite
RUN service apache2 restart

EXPOSE 80
