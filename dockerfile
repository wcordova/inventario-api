# Etapa 1: Build de assets (Vite)
FROM node:20 AS frontend

WORKDIR /app

COPY package.json package-lock.json* ./
RUN npm install

COPY resources/ resources/
COPY vite.config.js postcss.config.js tailwind.config.js ./
RUN npm run build

# Etapa 2: Dependencias de Composer y PHP 8.2
FROM php:8.2-cli AS vendor

RUN apt-get update && apt-get install -y \
    libzip-dev zip unzip git libpng-dev libonig-dev libxml2-dev \
    && docker-php-ext-install pdo pdo_mysql zip gd

# Instala Composer
COPY --from=composer:2.7 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-scripts --no-autoloader --prefer-dist --no-interaction

# Etapa 3: Imagen final con Apache
FROM php:8.2-apache

RUN apt-get update && apt-get install -y \
    libzip-dev zip unzip git libpng-dev libonig-dev libxml2-dev libpq-dev \
    && docker-php-ext-install pdo pdo_mysql zip gd pdo_pgsql pgsql

COPY --from=composer:2.7 /usr/bin/composer /usr/bin/composer

# Habilita mod_rewrite de Apache
RUN a2enmod rewrite

WORKDIR /var/www/html

# Copia dependencias y las instala
COPY composer.json composer.lock ./
RUN composer install --no-scripts --no-autoloader --prefer-dist --no-interaction

# Copia el código fuente y los vendors ya instalados
COPY --from=vendor /app /var/www/html
COPY --from=frontend /app/public/build /var/www/html/public/build
COPY . .

# Instala dependencias de Composer (autoloader y scripts)
RUN composer install --optimize-autoloader --no-dev

# Permisos para Laravel
RUN chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

RUN sed -i "s|DocumentRoot /var/www/html|DocumentRoot /var/www/html/public|g" /etc/apache2/sites-available/000-default.conf
EXPOSE 80

CMD ["apache2-foreground"]