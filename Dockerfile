FROM php:8.4-apache

# PHP
RUN apt-get update -y && apt-get upgrade -y
# GD must be explicitly configured with JPEG and WebP support, otherwise it can
# neither read the JPEG photos nor write WebP files (needed by app:images:optimize).
# exif is used to read the photos orientation.
RUN apt-get install -y zlib1g-dev libwebp-dev libpng-dev libjpeg62-turbo-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install gd exif
RUN apt-get install libzip-dev -y && docker-php-ext-install zip
RUN apt-get install libpq-dev -y
RUN docker-php-ext-install pdo pdo_pgsql
# OPcache: keep compiled PHP in memory instead of re-parsing every file on each request.
RUN docker-php-ext-install opcache || true
COPY docker/php/performance.ini /usr/local/etc/php/conf.d/zz-performance.ini

# Composer
#COPY --from=composer:latest /usr/bin/composer /usr/local/bin/composer
RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

RUN curl -fsSL https://deb.nodesource.com/setup_22.x -o nodesource_setup.sh
RUN bash nodesource_setup.sh
RUN apt-get install -y nodejs

# Apache: rewrite (front controller), headers + expires (long browser cache for
# static files), deflate (gzip compression of HTML/CSS/JS)
RUN a2enmod rewrite headers expires deflate
RUN service apache2 restart

EXPOSE 80
