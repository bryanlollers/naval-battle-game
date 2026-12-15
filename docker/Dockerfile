FROM composer:2

RUN apk add --no-cache --virtual .php-build-deps $PHPIZE_DEPS linux-headers \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql \
    && yes '' | pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .php-build-deps

ARG WWWGROUP=1000
ARG WWWUSER=1000
RUN addgroup -g "$WWWGROUP" sail && adduser -D -u "$WWWUSER" -G sail sail

WORKDIR /var/www/html
USER sail
EXPOSE 8000
CMD ["php", "-S", "0.0.0.0:8000", "-t", "public"]
