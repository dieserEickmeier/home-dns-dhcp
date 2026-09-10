#!/bin/bash
set -e

echo "[entrypoint] waiting for mariadb..."
until php -r "
\$m = @mysqli_connect(getenv('MYSQL_HOST'), getenv('MYSQL_USER'), getenv('MYSQL_PASSWORD'), getenv('MYSQL_DATABASE'));
exit(\$m ? 0 : 1);
"; do
    sleep 2
done
echo "[entrypoint] mariadb is up"

cp /etc/powerdns/recursor.conf.template /etc/powerdns/recursor.conf

# make sure a forward-zones file exists even before the app ever ran
if [ ! -f /etc/powerdns/forward-zones.conf ]; then
    cp /etc/powerdns/forward-zones.conf.template /etc/powerdns/forward-zones.conf
fi
chown www-data:www-data /etc/powerdns/forward-zones.conf

# shared volume with the "dhcp" container (DHCP reservations)
mkdir -p /var/lib/dnsmasq-shared
chown www-data:www-data /var/lib/dnsmasq-shared

# write app config (db credentials, api key, secrets) for php to read
cat > /var/www/html/src/config.php <<PHP
<?php
return [
    'db_host' => getenv('MYSQL_HOST'),
    'db_name' => getenv('MYSQL_DATABASE'),
    'db_user' => getenv('MYSQL_USER'),
    'db_pass' => getenv('MYSQL_PASSWORD'),
    'pdns_auth_host' => getenv('PDNS_AUTH_HOST'),
    'pdns_auth_api_port' => getenv('PDNS_AUTH_API_PORT'),
    'pdns_auth_dns_port' => getenv('PDNS_AUTH_DNS_PORT'),
    'pdns_api_key' => getenv('PDNS_API_KEY'),
    'admin_user' => getenv('ADMIN_USER'),
    'admin_password' => getenv('ADMIN_PASSWORD'),
    'dhcp_register_secret' => getenv('DHCP_REGISTER_SECRET'),
];
PHP
chown www-data:www-data /var/www/html/src/config.php
chmod 640 /var/www/html/src/config.php

# make sure the local zone exists in powerdns and forward-zones.conf reflects current db state
php /var/www/html/src/cli/sync.php || echo "[entrypoint] initial sync failed, will retry from web UI"
chown -R www-data:www-data /var/lib/dnsmasq-shared

exec /usr/bin/supervisord -c /etc/supervisor/conf.d/supervisord.conf
