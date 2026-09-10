<?php
/**
 * One-time import of the hostname -> IP mappings that used to live in
 * AdGuardHome's "user_rules" (DNS rewrites) and in the isc-dhcp-server
 * static host reservations. Safe to re-run: existing A records with the
 * same name are left untouched (won't overwrite manual edits made since).
 *
 * Usage: docker compose exec dns php /var/www/html/src/cli/import_legacy.php
 */

require_once __DIR__ . '/../lib/DnsConfig.php';

// former AdGuardHome user_rules (IP hostname), corrected per user:
// lx-strom's stale DHCP-reservation IP (.20) was replaced with .245.
$fromAdguard = [
    'lx-host'        => '192.168.169.99',
    'lx-strom'       => '192.168.169.245',
    'lx-web'         => '192.168.168.6',
    'paperless'      => '192.168.169.99',
    'unifi'          => '192.168.169.99',
    'dockhand-lan'   => '192.168.169.99',
    'dockhand-strom' => '192.168.169.99',
    'dockhand-dmz'   => '192.168.168.6',
    'adminer'        => '192.168.169.99',
    'nas'            => '192.168.169.99', // reverse-proxy alias, NOT the NAS device itself (see wechselrichter/lx-octopi etc below)
    'nginx'          => '192.168.169.99',
    'homarr'         => '192.168.169.99',
    'nginx-dmz'      => '192.168.168.6',
    'adguard'        => '192.168.169.99',
    'heimdall'       => '192.168.169.99',
    'json'           => '192.168.169.99',
    'pump'           => '192.168.169.99',
    'proxmox'        => '192.168.169.99',
    'checkmk'        => '192.168.169.99',
    'ca'             => '192.168.169.99',
    'immich'         => '192.168.169.99',
    'switch'         => '192.168.169.99',
    'ha'             => '192.168.169.99',
    'borg'           => '192.168.169.99',
    'pgpt'           => '192.168.169.99',
];

// former isc-dhcp-server static reservations that also deserve a DNS name.
// ("nas" is intentionally excluded: that name is already taken by the proxy
// alias above, the NAS device itself keeps only its fixed IP without a name.)
$fromDhcpStatic = [
    'lx-zigbee'      => '192.168.169.23',
    'lx-zigbee2'     => '192.168.169.209',
    'ap1'            => '192.168.169.19',
    'ap2'            => '192.168.169.14',
    'ap3'            => '192.168.169.21',
    'ap4'            => '192.168.169.8',
    'lx-octopi'      => '192.168.169.95',
    'wechselrichter' => '192.168.169.141',
];

$all = $fromAdguard + $fromDhcpStatic;

$db = Database::get();
$zone = DnsConfig::getLocalZone();
$domainId = DnsConfig::ensureZoneExists($zone);

$created = 0;
$skipped = 0;

foreach ($all as $host => $ip) {
    $full = $host . '.' . $zone;
    $fullEsc = mysqli_real_escape_string($db, $full);
    $res = mysqli_query($db, "SELECT id FROM records WHERE domain_id=$domainId AND name='$fullEsc' AND type='A'");
    if (mysqli_fetch_assoc($res)) {
        echo "skip   $full (already exists)\n";
        $skipped++;
        continue;
    }
    $ipEsc = mysqli_real_escape_string($db, $ip);
    mysqli_query(
        $db,
        "INSERT INTO records (domain_id, name, type, content, ttl, source, auth)
         VALUES ($domainId, '$fullEsc', 'A', '$ipEsc', 3600, 'manual', 1)"
    );
    echo "import $full -> $ip\n";
    $created++;
}

DnsConfig::flushAuthCache($zone);
echo "done: $created imported, $skipped already present\n";
