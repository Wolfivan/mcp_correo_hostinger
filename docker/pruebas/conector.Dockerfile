# Conector desechable para el escaneo con OWASP ZAP. El código va dentro de la imagen: leerlo
# en cada petición desde el disco de Windows hacía el escaneo muy lento. No se usa en producción.
FROM composer:2 AS dependencias
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-autoloader --ignore-platform-reqs
COPY src src
RUN composer dump-autoload --no-dev --optimize --ignore-platform-reqs

FROM php:8.3-cli
WORKDIR /app
COPY --from=dependencias /app/vendor vendor
COPY src src
COPY public public
COPY plantillas plantillas
COPY docker/pruebas/arrancar.sh docker/pruebas/sembrar.php /pruebas/
USER www-data
CMD ["sh", "/pruebas/arrancar.sh"]
