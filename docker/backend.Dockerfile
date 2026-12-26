FROM php:8.3-cli

WORKDIR /app

RUN apt-get update \
    && apt-get install -y git unzip libsqlite3-dev libonig-dev libzip-dev \
    && docker-php-ext-install pdo_sqlite mbstring zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY backend/composer.json backend/composer.lock ./backend/
RUN cd backend && composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

COPY backend ./backend

WORKDIR /app/backend

RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views \
    && mkdir -p bootstrap/cache

EXPOSE 8000

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]