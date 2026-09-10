# Home DNS

Ein lokaler DNS-Server für das Heimnetzwerk mit Web-Interface, konfigurierbaren
Upstream-DNS-Servern, automatischer Geräte-Registrierung per DHCP und optionalem
DNS-Query-Logging. Läuft komplett als Docker-Compose-Stack.

## Architektur

```
                         ┌────────────────────────────────────────┐
                         │              "dns" Container            │
LAN-Geräte ── Port 53 ──▶│  PowerDNS Recursor (forwarding)          │
                         │    ├─ lokale Zone ──▶ pdns-auth:5300     │
                         │    └─ alles andere ──▶ Upstream-Server   │
                         │                                          │
Browser ── Port 8091 ───▶│  Apache + PHP (Web-UI + REST-API)        │
                         │    └─ verwaltet MariaDB direkt           │
                         │                                          │
                         │  querylog-shipper (PHP, Supervisor)      │
                         │    └─ schreibt Query-Log in MariaDB      │
                         └──────────────────┬─────────────────────┘
                                             │  Netzwerk "mariadb_default"
                         ┌───────────────────┤  (extern, bereits vorhanden)
                         │                   │
                ┌────────▼─────────┐         │
                │   pdns-auth       │         │
                │ (PowerDNS Auth)   ├─────────┘
                │  Zone: home.lan   │
                └───────────────────┘
                         │
                         ▼
                ┌───────────────────────────────────────┐
                │  "mariadb" Container (bereits vorhanden,│
                │   nicht Teil dieses Compose-Projekts)   │
                │  DB "pdns": Zonen, Records, App-Settings,│
                │  Query-Log – gemeinsam mit anderen Apps  │
                │  auf diesem Host genutzten DB-Server     │
                └───────────────────────────────────────┘

                ┌───────────────────┐
LAN-Geräte ────▶│   "dhcp" Container │  network_mode: host
  (Broadcast)   │  dnsmasq (nur DHCP)│  meldet neue Leases per HTTP
                └────────┬───────────┘  an /api/register.php
                         │
                         ▼
                  neue A-Records in MariaDB (source=dhcp)
```

**Warum zwei getrennte DNS-Bausteine (Recursor + Auth)?**
PowerDNS Authoritative kann Zonen aus einer Datenbank servieren, aber nicht
rekursiv ins Internet auflösen. PowerDNS Recursor kann rekursiv auflösen und
beliebig viele Upstream-Server nutzen, aber keine Zonen aus einer DB. Die
Kombination gibt uns beides: der Recursor leitet Anfragen für die lokale Zone
intern an den Authoritative-Server weiter (der seine Daten aus MariaDB liest)
und alles andere an die konfigurierten Upstream-Server.

Recursor und Web-UI laufen bewusst im selben Container ("dns"), damit die
Web-UI den Recursor per lokalem `rec_control`-Socket ohne Docker-Socket-Mount
live neu laden kann (z. B. nach einer Zonen-Umbenennung oder beim
Ein-/Ausschalten des Query-Loggings) – kein Neustart des Containers nötig.

**Kein eigener Datenbank-Server**: Dieses Projekt bringt bewusst keine eigene
MariaDB-Instanz mit, sondern nutzt einen bereits auf dem Host laufenden,
projektfremden `mariadb`-Container mit (eigene Datenbank `pdns` + eigener
DB-User, isoliert von den Datenbanken anderer Anwendungen auf diesem Server).
Dazu hängen sich `pdns-auth` und `dns` zusätzlich in dessen externes
Docker-Netzwerk (`mariadb_default`) ein.

## Container

| Service     | Image / Build      | Zweck                                                             |
|-------------|---------------------|--------------------------------------------------------------------|
| `pdns-auth` | `powerdns/pdns-auth-49` | PowerDNS Authoritative Server, liest/schreibt die lokale Zone aus MariaDB (gmysql-Backend) |
| `dns`       | `./dns/Dockerfile`  | PowerDNS Recursor (Port 53) + Apache/PHP Web-UI (Port 8091) + Query-Log-Shipper |
| `dhcp`      | `./dhcp/Dockerfile` | dnsmasq, ausschließlich für DHCP (kein DNS), meldet neue Geräte automatisch an die Web-App |

Nicht Teil dieses Compose-Projekts, aber Voraussetzung: ein bereits laufender
`mariadb`-Container (Netzwerk `mariadb_default`), in dem die Datenbank `pdns`
sowie ein `pdns`-DB-User mit Zugriff nur auf diese Datenbank existieren.

## Voraussetzungen

- Docker + Docker Compose Plugin
- Ein bereits laufender MariaDB-Container auf diesem Host mit einem Docker-Netzwerk
  namens `mariadb_default` (z. B. per eigenem `docker-compose.yml` mit Service-Name
  `mariadb` gestartet) – siehe [Datenbank einrichten](#datenbank-einrichten)
- Eine freie IP im LAN für den Host, auf dem dieser Stack läuft
- Der Host darf nicht bereits einen anderen Dienst auf Port 53 (DNS) oder
  einen anderen DHCP-Server im selben Subnetz betreiben

## Datenbank einrichten

Einmalig in dem bereits vorhandenen `mariadb`-Container die Datenbank und den
DB-User für dieses Projekt anlegen (Passwort durch einen eigenen Wert ersetzen
und identisch in `.env` als `MYSQL_PASSWORD` eintragen):

```bash
docker exec -i <mariadb-container-name> mariadb -uroot -p'<root-passwort>' <<'SQL'
CREATE DATABASE IF NOT EXISTS pdns CHARACTER SET utf8mb4;
CREATE USER IF NOT EXISTS 'pdns'@'%' IDENTIFIED BY '<eigenes-passwort>';
ALTER USER 'pdns'@'%' IDENTIFIED BY '<eigenes-passwort>';
GRANT ALL PRIVILEGES ON pdns.* TO 'pdns'@'%';
FLUSH PRIVILEGES;
SQL
```

`ALTER USER` steht bewusst zusätzlich zu `CREATE USER IF NOT EXISTS` da, falls
der User bereits (mit einem anderen Passwort) existiert – sonst bleibt das
alte Passwort unbemerkt bestehen.

Anschließend das vollständige Schema einspielen (alle Dateien unter `db/init/`
in numerischer Reihenfolge):

```bash
for f in db/init/*.sql; do
  docker exec -i <mariadb-container-name> mariadb -uroot -p'<root-passwort>' pdns < "$f"
done
```

## Einrichtung

1. `.env` anpassen (siehe Tabelle unten). Insbesondere:
   - `MYSQL_HOST`: Name/Alias des bereits vorhandenen MariaDB-Containers im
     Netzwerk `mariadb_default` (Standard: `mariadb`)
   - `MYSQL_PASSWORD`: das beim [Datenbank einrichten](#datenbank-einrichten)
     vergebene Passwort des `pdns`-DB-Users
   - `DHCP_INTERFACE`: das LAN-Interface des Docker-Hosts (z. B. `ens18`, `eth0`)
   - `DHCP_RANGE_START` / `DHCP_RANGE_END` / `DHCP_NETMASK` / `DHCP_ROUTER`: euer Subnetz
   - `DHCP_DNS_SERVER`: die LAN-IP dieses Docker-Hosts (wird an Clients als DNS-Server verteilt)
   - `ADMIN_USER` / `ADMIN_PASSWORD`: Login fürs Web-UI (Standard: `admin` / `admin`)
   - Alle `*_PASSWORD` / `*_KEY` / `*_SECRET`-Werte sollten für den Produktivbetrieb durch
     zufällige Werte ersetzt werden (z. B. `openssl rand -hex 16`)

2. Stack starten:

   ```bash
   docker compose up -d
   ```

   Baut die Images `dns` und `dhcp` beim ersten Start automatisch.

3. Web-UI öffnen: `http://<host-ip>:8091` (Port konfigurierbar über `DNS_WEB_PORT`
   in `.env`), Login mit `ADMIN_USER` / `ADMIN_PASSWORD`.

4. Geräte im Netzwerk auf diesen Server als DNS-Server zeigen lassen (per DHCP
   automatisch, falls der `dhcp`-Container genutzt wird) oder manuell auf die
   Host-IP eintragen.

### Bestehende Konfiguration migrieren (AdGuardHome / isc-dhcp-server o. ä.)

Das Skript `dns/webapp/src/cli/import_legacy.php` zeigt exemplarisch, wie sich
Hostname→IP-Zuordnungen aus einer bisherigen Lösung per PHP-CLI in die neue
Zone importieren lassen (idempotent, überschreibt keine bereits vorhandenen
Records). Es ist bewusst als Vorlage mit den Daten aus der ursprünglichen
Migration dieses Setups gehalten – für eine neue Migration die Arrays im
Skript anpassen und dann ausführen:

```bash
docker compose exec dns php /var/www/html/src/cli/import_legacy.php
```

## Web-UI

### DNS-Einträge
A- und CNAME-Records in der lokalen Zone anlegen, bearbeiten, löschen.
Jeder Eintrag zeigt seine Quelle: **Manuell**, **Auto (DHCP)** oder **System**
(SOA/NS, nicht editierbar über die UI).

### Geräte
Übersicht aller per DHCP automatisch registrierten Geräte (Name, IP, MAC).

### DHCP-Reservierungen
Feste IP-Zuordnungen (MAC → IP, optional mit Hostname) für den DHCP-Server
verwalten – anlegen, bearbeiten, löschen. Geräte mit einer Reservierung
bekommen vom `dhcp`-Container immer dieselbe IP-Adresse zugewiesen. Änderungen
wirken ohne Neustart: die Web-App schreibt eine `dhcp-hostsfile` in ein
Docker-Volume, das sich `dns`- und `dhcp`-Container teilen; `dnsmasq`
überwacht diese Datei per inotify und liest sie automatisch neu ein.

### Query-Log
Optionaler Schalter zum Protokollieren aller eingehenden DNS-Anfragen
(Zeitstempel, Client-IP, angefragter Name, Typ). Deaktiviert standardmäßig.
Bei Aktivierung schreibt der PowerDNS Recursor über ein Lua-Script
(`dns/querylog.lua`) jede Anfrage in `/var/log/pdns/querylog.log`; ein
Hintergrundprozess (`querylog_shipper.php`) importiert neue Zeilen laufend in
die Tabelle `query_log`. Einträge älter als 7 Tage werden automatisch
gelöscht. Die Liste im UI aktualisiert sich alle 5 Sekunden und lässt sich
nach Hostname/Client-IP filtern.

### Einstellungen
- **Lokale Zone**: z. B. `home.lan`. Beim Ändern werden alle bestehenden
  Records automatisch auf den neuen Zonennamen umgehängt (SOA/NS inklusive).
- **Upstream-DNS-Server**: beliebig viele IP-Adressen, die für alle Anfragen
  außerhalb der lokalen Zone verwendet werden. Änderungen wirken sofort ohne
  Neustart (Recursor lädt `forward-zones.conf` live neu).

## Automatische Geräte-Registrierung

Der `dhcp`-Container läuft mit `network_mode: host` und `dnsmasq`
ausschließlich als DHCP-Server (kein DNS, `port=0`). Bei jeder
Lease-Vergabe/-Erneuerung/-Freigabe ruft `dhcp-script.sh` die interne API
`/api/register.php` auf (authentifiziert per `DHCP_REGISTER_SECRET`-Header,
nicht über den Admin-Login) und legt automatisch einen A-Record
`<hostname>.<zone>` an oder aktualisiert ihn. Kollidiert der vom Gerät
gemeldete Hostname mit einem bereits vergebenen Namen, wird automatisch ein
MAC-Suffix angehängt, um Namenskonflikte zu vermeiden. Beim Ablaufen einer
Lease wird der zugehörige Auto-Record wieder entfernt.

Statische IP-Reservierungen (feste MAC→IP-Zuordnungen) werden über den Tab
**DHCP-Reservierungen** im Web-UI verwaltet, siehe oben.

## Konfigurationsdateien im Überblick

| Datei                                   | Zweck                                                              |
|------------------------------------------|---------------------------------------------------------------------|
| `.env`                                    | Alle Umgebungsvariablen (Zugangsdaten, Netzwerk, Ports)              |
| `docker-compose.yml`                      | Container-Definitionen, eigenes Netzwerk `dnsnet` (`10.66.0.0/24`, statische IP für `pdns-auth`) sowie Einbindung des externen Netzwerks `mariadb_default` |
| `db/init/*.sql`                           | DB-Schema, siehe [Datenbank einrichten](#datenbank-einrichten) – muss manuell eingespielt werden, es gibt keinen automatischen Init-Mechanismus mehr |
| `dns/recursor.conf.template`              | PowerDNS-Recursor-Konfiguration                                      |
| `dns/forward-zones.conf.template`         | Fallback, wird von der Web-App zur Laufzeit überschrieben            |
| `dns/querylog.lua`                        | Lua-Hook für optionales Query-Logging                                |
| `pdns-auth/pdns.conf` + `gmysql.conf.j2`  | PowerDNS-Authoritative-Konfiguration (Jinja2-Template für DB-Zugang) |
| `dhcp/dnsmasq.conf.template`              | dnsmasq-Basiskonfiguration (aus `.env` befüllt), referenziert `dhcp-hostsfile` |
| Volume `dhcp-reservations`                | Geteiltes Volume (`dns` ↔ `dhcp`) für die per Web-UI verwaltete `reservations.conf` (dhcp-hostsfile) |
| `dns/webapp/`                             | PHP-Quellcode der Web-App (`public/` = Webroot, `src/` = Bibliothek/CLI) |

### Datenbank-Migrationen nachträglich einspielen

Da der MariaDB-Server nicht von diesem Compose-Projekt verwaltet wird, gibt es
keinen automatischen Init-Mechanismus (kein `docker-entrypoint-initdb.d`).
Jede neue `.sql`-Datei unter `db/init/` muss manuell eingespielt werden:

```bash
source .env
docker exec -i <mariadb-container-name> mariadb -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE" < db/init/<neue-datei>.sql
```

## Bekannte Einschränkungen

- **Keine Werbeblockierung**: bewusst nicht implementiert.
- **Kein DoH/DoT zu Upstream-Servern**: Upstream-Server werden ausschließlich
  über klassisches Plain-DNS (Port 53) angesprochen, da PowerDNS Recursors
  `forward-zones-file`-Mechanismus keine DNS-over-HTTPS-URLs unterstützt.
- **DNSSEC-Validierung ist deaktiviert** (`dnssec=off`), da die lokale Zone
  unsigniert ist und eine gemischte Validierung (lokale Zone unsigniert,
  manche Upstream-Server signiert) sonst zu SERVFAIL führt.
- **Einfache Authentifizierung**: Der Web-UI-Login ist absichtlich simpel
  (ein fest konfiguriertes Benutzerkonto, Session-Cookie) – gedacht für den
  Einsatz im vertrauenswürdigen Heimnetz, nicht für Internet-Exposition.

## Fehlersuche

```bash
# Status aller Container
docker compose ps

# Logs
docker compose logs -f dns
docker compose logs -f dhcp

# Prozesse im dns-Container prüfen (Apache, Recursor, Query-Log-Shipper)
docker exec home-dns-dns-1 supervisorctl -c /etc/supervisor/conf.d/supervisord.conf status

# DNS-Auflösung testen
dig @<host-ip> home.lan SOA
dig @<host-ip> example.com

# Recursor-Zonen/Forwarder manuell neu laden
docker exec home-dns-dns-1 rec_control --socket-dir=/run/pdns-recursor reload-zones
```
