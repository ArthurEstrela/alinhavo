# Imagem de produção do Alinhavo: PHP-FPM + Nginx (serversideup/php), com o front já compilado.
# Montada e usada pelo docker-compose.producao.yml. Veja docs/IMPLANTACAO.md.

# 1) Front-end (React/Vite) ---------------------------------------------------
FROM node:22-alpine AS front
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js tsconfig.json components.json ./
COPY resources ./resources
COPY public ./public
RUN npm run build

# 2) Dependências PHP ----------------------------------------------------------
FROM serversideup/php:8.3-fpm-nginx AS app

USER root
# soap: SEFAZ (sped-nfe) · intl/bcmath/gd: Laravel e etiquetas · zip: exportação dos dados da loja (pdo_pgsql e redis já vêm na imagem)
# openssl: converte certificados A1 em formato antigo (LeitorCertificado)
RUN install-php-extensions soap intl bcmath gd zip \
    && apt-get update && apt-get install -y --no-install-recommends openssl \
    && rm -rf /var/lib/apt/lists/*

ENV PHP_OPCACHE_ENABLE=1 \
    PHP_DATE_TIMEZONE=America/Sao_Paulo \
    PHP_UPLOAD_MAX_FILE_SIZE=10M \
    PHP_POST_MAX_SIZE=12M \
    PHP_MEMORY_LIMIT=512M

USER www-data
WORKDIR /var/www/html

COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=front /app/public/build ./public/build

RUN composer dump-autoload --optimize --no-dev \
    && php artisan package:discover --ansi \
    && rm -rf tests node_modules
