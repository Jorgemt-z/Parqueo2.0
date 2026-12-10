FROM php:8.2-apache
RUN docker-php-ext-install mysqli
ENV TZ=America/Bogota
COPY . /var/www/html/
