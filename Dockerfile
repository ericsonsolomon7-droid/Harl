FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends mariadb-client libcurl4-openssl-dev \
    && docker-php-ext-install pdo_mysql curl \
    && for module in mpm_event mpm_worker; do \
        module_file="/etc/apache2/mods-enabled/$module.load"; \
        if [ -e "$module_file" ] || [ -L "$module_file" ]; then a2dismod "$module"; fi; \
    done \
    && a2enmod mpm_prefork rewrite headers \
    && apache2ctl -t \
    && rm -rf /var/lib/apt/lists/*

COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY . /var/www/html
COPY docker/start.sh /usr/local/bin/start-harl
RUN chmod +x /usr/local/bin/start-harl

WORKDIR /var/www/html
EXPOSE 8080

CMD ["/usr/local/bin/start-harl"]
