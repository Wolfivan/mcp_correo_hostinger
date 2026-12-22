# Herramientas para pruebas locales: PHPUnit con cobertura, PHPStan y PHP_CodeSniffer. No se usa en producción.
FROM php:8.3-cli
RUN pecl install pcov && docker-php-ext-enable pcov
# Herramientas de análisis: van en la imagen para no engordar composer.lock ni vendor/.
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
RUN apt-get update && apt-get install -y --no-install-recommends unzip && rm -rf /var/lib/apt/lists/* \
    && COMPOSER_HOME=/opt/herramientas composer global require --no-interaction phpstan/phpstan:2.1.* squizlabs/php_codesniffer:3.13.* \
    && chmod -R a+rX /opt/herramientas
ENV PATH="/opt/herramientas/vendor/bin:${PATH}"
WORKDIR /app
USER www-data
