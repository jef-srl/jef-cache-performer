# Un server come quello di Plesk: nginx davanti ad Apache oppure da solo, PHP-FPM come utente del sito.
ARG PHP=8.3
FROM php:${PHP}-fpm
# Debian 11 (PHP 7.4 e 8.0) non ha più i pacchetti di sicurezza: bastano quelli di base.
RUN if grep -q bullseye /etc/os-release; then sed -i "/security/d" /etc/apt/sources.list; fi; apt-get update && apt-get install -y nginx apache2 openssl procps unzip zip >/dev/null && docker-php-ext-install mysqli >/dev/null && a2enmod -q rewrite headers proxy_fcgi setenvif remoteip auth_basic >/dev/null
RUN curl -sSLo /usr/local/bin/wp https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar && chmod +x /usr/local/bin/wp
RUN useradd -m sito && V=/var/www/vhosts && mkdir -p $V/test.local/httpdocs $V/system/test.local/logs $V/system/test.local/conf $V/test.local/logs && openssl req -x509 -newkey rsa:2048 -nodes -days 99 -subj /CN=test.local -keyout /etc/ssl/k.pem -out /etc/ssl/c.pem 2>/dev/null
RUN sed -i 's/^user = .*/user = sito/;s/^group = .*/group = sito/' /usr/local/etc/php-fpm.d/www.conf && echo 'php_admin_value[open_basedir] = /var/www/vhosts/test.local/:/tmp/' >> /usr/local/etc/php-fpm.d/www.conf && echo 'memory_limit=512M' > /usr/local/etc/php/conf.d/m.ini
COPY server/apache.conf /etc/apache2/sites-enabled/000-default.conf
COPY server/common.inc server/mode-proxy.conf server/mode-nginx.conf /etc/nginx/
COPY server/avvio.sh server/modo.sh /usr/local/bin/
RUN echo 'Listen 127.0.0.1:7080' > /etc/apache2/ports.conf && rm -f /etc/nginx/sites-enabled/default && chmod +x /usr/local/bin/*.sh
CMD ["avvio.sh"]
