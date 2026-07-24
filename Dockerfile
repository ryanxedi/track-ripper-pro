# syntax=docker/dockerfile:1

FROM node:22-bookworm-slim AS frontend

WORKDIR /build

COPY package.json package-lock.json ./
RUN npm ci

COPY . .
RUN npm run build


FROM php:8.4-cli-bookworm

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    TUNE_RIPPER_YT_DLP_PATH=/opt/venv/bin/yt-dlp \
    TUNE_RIPPER_FFMPEG_PATH=/usr/bin/ffmpeg \
    TUNE_RIPPER_CA_CERT_PATH=/var/www/html/tools/cacert.pem

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates \
        curl \
        ffmpeg \
        git \
        libsqlite3-dev \
        libzip-dev \
        python3 \
        python3-venv \
        unzip \
    && docker-php-ext-install pdo_sqlite mbstring \
    && python3 -m venv /opt/venv \
    && /opt/venv/bin/pip install --no-cache-dir yt-dlp \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY . .
COPY --from=frontend /build/public/build ./public/build

RUN composer install \
        --no-dev \
        --no-interaction \
        --prefer-dist \
        --optimize-autoloader \
    && mkdir -p \
        /data \
        /tmp/tune-ripper \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
    && chmod +x docker/entrypoint.sh

COPY docker/entrypoint.sh /usr/local/bin/track-ripper-entrypoint
RUN chmod +x /usr/local/bin/track-ripper-entrypoint

EXPOSE 8000

ENTRYPOINT ["/usr/local/bin/track-ripper-entrypoint"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
