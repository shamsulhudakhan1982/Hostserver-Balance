FROM php:8.2-apache
RUN apt-get update && apt-get install -y libcurl4-openssl-dev \
    && docker-php-ext-install curl \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*
COPY . /var/www/html/
EXPOSE 10000
CMD ["bash", "-lc", "set -e; PORT=\"${PORT:-10000}\"; printf 'Listen 0.0.0.0:%s\n' \"$PORT\" > /etc/apache2/ports.conf; sed -i -E \"s#<VirtualHost \\*:[0-9]+>#<VirtualHost *:${PORT}>#\" /etc/apache2/sites-available/000-default.conf; apache2ctl -t; exec apache2-foreground"]
