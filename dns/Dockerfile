FROM debian:bookworm-slim

ENV DEBIAN_FRONTEND=noninteractive

RUN apt-get update && apt-get install -y --no-install-recommends \
        pdns-recursor \
        apache2 \
        php \
        libapache2-mod-php \
        php-mysql \
        php-curl \
        curl \
        supervisor \
        gettext-base \
        ca-certificates \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# --- Apache / PHP webapp ---
COPY dns/webapp/ /var/www/html/
COPY dns/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
RUN chown -R www-data:www-data /var/www/html

# --- PowerDNS Recursor ---
RUN mkdir -p /etc/powerdns /run/pdns-recursor /var/log/pdns \
    && chown -R www-data:www-data /run/pdns-recursor /var/log/pdns
COPY dns/recursor.conf.template /etc/powerdns/recursor.conf.template
COPY dns/forward-zones.conf.template /etc/powerdns/forward-zones.conf.template
COPY dns/querylog.lua /etc/powerdns/querylog.lua
RUN echo "0" > /etc/powerdns/querylog.enabled && chown www-data:www-data /etc/powerdns/querylog.enabled

# --- supervisor ---
COPY dns/supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY dns/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

EXPOSE 53/udp 53/tcp 80

ENTRYPOINT ["/entrypoint.sh"]
