FROM php:8.4-apache

# PHP
RUN apt-get update && apt-get install -y \
    zlib1g-dev \
    libwebp-dev \
    libpng-dev \
    libzip-dev \
    libpq-dev \
    libicu-dev \
    unzip \
    && docker-php-ext-install gd zip pdo pdo_pgsql intl \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Composer
COPY --from=composer:latest /usr/bin/composer /usr/local/bin/composer

# Node.js
RUN curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
    && apt-get install -y nodejs \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Apache
RUN a2enmod rewrite

EXPOSE 80