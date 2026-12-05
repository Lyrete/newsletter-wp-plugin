# PHP CLI image for running the PHPUnit suite locally (bin/test.sh).
FROM php:8.5-cli

RUN apt-get update \
	&& apt-get install -y --no-install-recommends git unzip \
	&& rm -rf /var/lib/apt/lists/* \
	&& docker-php-ext-install mysqli

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_HOME=/tmp/composer

WORKDIR /app
