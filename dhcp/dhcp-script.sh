#!/bin/bash
# Called by dnsmasq as: dhcp-script.sh <add|old|del> <mac> <ip> [hostname]
ACTION="$1"
MAC="$2"
IP="$3"
HOSTNAME="$4"

case "$ACTION" in
    add|old) ;;
    del) ;;
    *) exit 0 ;;
esac

PAYLOAD=$(printf '{"action":"%s","mac":"%s","ip":"%s","hostname":"%s"}' "$ACTION" "$MAC" "$IP" "$HOSTNAME")

curl -s -o /dev/null -m 5 \
    -X POST \
    -H "Content-Type: application/json" \
    -H "X-Register-Secret: ${DHCP_REGISTER_SECRET}" \
    -d "$PAYLOAD" \
    "http://127.0.0.1:${DNS_WEB_PORT}/api/register.php" || true

exit 0
