FROM php:8.4-apache

# System dependencies
RUN apt-get update -y && apt-get upgrade -y \
    && apt-get install -y --no-install-recommends \
        zlib1g-dev libjpeg-dev libpng-dev libwebp-dev libzip-dev libpq-dev libicu-dev unzip \
    && rm -rf /var/lib/apt/lists/*

# PHP extensions: GD is built with JPEG + WebP so the image optimizer can read
# the original JPEGs and write WebP variants.
RUN docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" gd zip pdo pdo_pgsql opcache exif intl

# Composer
RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

# Node (Tailwind)
RUN curl -fsSL https://deb.nodesource.com/setup_22.x -o nodesource_setup.sh \
    && bash nodesource_setup.sh \
    && apt-get install -y --no-install-recommends nodejs \
    && rm -rf /var/lib/apt/lists/* \
    && rm nodesource_setup.sh

# Apache: Symfony front controller, compression and long-lived static assets.
RUN a2enmod rewrite expires deflate headers

COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/99-app.ini

EXPOSE 80
