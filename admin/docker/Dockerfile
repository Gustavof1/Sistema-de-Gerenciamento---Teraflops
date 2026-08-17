# =====================================================================
#  TeraFlops — imagem de desenvolvimento
#
#  Serve para rodar PHP 8.3 sem instalar nada na distribuição do WSL.
#  A imagem oficial php:8.3-cli já traz mbstring, curl, xml, tokenizer,
#  fileinfo e pdo_sqlite habilitados; aqui só acrescentamos o que o
#  Laravel e o Filament pedem além disso.
# =====================================================================
FROM php:8.3-cli

RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
        libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
        unzip git sqlite3 rsync; \
    docker-php-ext-configure gd --with-jpeg --with-freetype; \
    docker-php-ext-install -j"$(nproc)" intl zip gd bcmath exif; \
    rm -rf /var/lib/apt/lists/*

# OPcache: sem ele o Filament recompila milhares de arquivos por request
RUN docker-php-ext-install opcache
RUN { \
      echo 'opcache.enable=1'; \
      echo 'opcache.enable_cli=0'; \
      echo 'opcache.memory_consumption=128'; \
      echo 'opcache.max_accelerated_files=15000'; \
      echo 'opcache.validate_timestamps=1'; \
      echo 'opcache.revalidate_freq=0'; \
      echo 'memory_limit=512M'; \
    } > /usr/local/etc/php/conf.d/teraflops.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_MEMORY_LIMIT=-1

WORKDIR /app
EXPOSE 8000
CMD ["bash"]
