#!/bin/bash
set -e

envsubst < /etc/dnsmasq.conf.template > /etc/dnsmasq.conf

echo "[dhcp] starting dnsmasq on interface ${DHCP_INTERFACE}"
exec dnsmasq -k -C /etc/dnsmasq.conf
