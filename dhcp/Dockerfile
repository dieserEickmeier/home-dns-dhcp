FROM alpine:3.20

RUN apk add --no-cache dnsmasq curl bash gettext

COPY dnsmasq.conf.template /etc/dnsmasq.conf.template
COPY dhcp-script.sh /usr/local/bin/dhcp-script.sh
COPY entrypoint.sh /entrypoint.sh
RUN chmod +x /usr/local/bin/dhcp-script.sh /entrypoint.sh \
    && mkdir -p /var/lib/dnsmasq-shared \
    && touch /var/lib/dnsmasq-shared/reservations.conf

ENTRYPOINT ["/entrypoint.sh"]
