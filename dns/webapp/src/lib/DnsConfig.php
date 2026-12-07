<?php

require_once __DIR__ . '/Database.php';

class DnsConfig
{
    public static function getLocalZone(): string
    {
        $db = Database::get();
        $res = mysqli_query($db, "SELECT `value` FROM app_settings WHERE `key`='local_zone'");
        $row = mysqli_fetch_assoc($res);
        return $row ? rtrim($row['value'], '.') : 'home.lan';
    }

    /** Validate a DNS zone/host label collection, e.g. "home.lan" or "printer01" */
    public static function isValidDnsName(string $name): bool
    {
        return (bool) preg_match('/^(?!-)[a-z0-9-]{1,63}(?<!-)(\.(?!-)[a-z0-9-]{1,63}(?<!-))*$/i', $name);
    }

    public static function isValidIp(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP) !== false;
    }

    private static function domainId(string $zone): ?int
    {
        $db = Database::get();
        $zoneEsc = mysqli_real_escape_string($db, $zone);
        $res = mysqli_query($db, "SELECT id FROM domains WHERE name='$zoneEsc'");
        $row = mysqli_fetch_assoc($res);
        return $row ? (int)$row['id'] : null;
    }

    /** Create the zone (SOA+NS) in PowerDNS if it does not exist yet. */
    public static function ensureZoneExists(string $zone): int
    {
        $db = Database::get();
        $id = self::domainId($zone);
        if ($id !== null) {
            return $id;
        }
        $zoneEsc = mysqli_real_escape_string($db, $zone);
        mysqli_query($db, "INSERT INTO domains (name, type) VALUES ('$zoneEsc', 'NATIVE')");
        $id = mysqli_insert_id($db);

        $serial = date('Ymd') . '01';
        $soa = "ns1.$zone. hostmaster.$zone. $serial 10800 3600 604800 3600";
        $soaEsc = mysqli_real_escape_string($db, $soa);
        mysqli_query($db, "INSERT INTO records (domain_id, name, type, content, ttl, auth, source)
            VALUES ($id, '$zoneEsc', 'SOA', '$soaEsc', 3600, 1, 'system')");
        mysqli_query($db, "INSERT INTO records (domain_id, name, type, content, ttl, auth, source)
            VALUES ($id, '$zoneEsc', 'NS', 'ns1.$zoneEsc.', 3600, 1, 'system')");

        return $id;
    }

    /**
     * Rename the local zone: updates the domains row and rewrites every record's
     * name so it keeps pointing at the same host under the new suffix.
     */
    public static function renameZone(string $oldZone, string $newZone): void
    {
        $db = Database::get();
        $id = self::ensureZoneExists($oldZone === $newZone ? $newZone : $oldZone);

        if ($oldZone === $newZone) {
            return;
        }

        $oldEsc = mysqli_real_escape_string($db, $oldZone);
        $newEsc = mysqli_real_escape_string($db, $newZone);

        $res = mysqli_query($db, "SELECT id, name FROM records WHERE domain_id=$id");
        while ($row = mysqli_fetch_assoc($res)) {
            $name = $row['name'];
            if (strcasecmp($name, $oldZone) === 0) {
                $newName = $newZone;
            } elseif (str_ends_with(strtolower($name), '.' . strtolower($oldZone))) {
                $host = substr($name, 0, -strlen($oldZone) - 1);
                $newName = $host . '.' . $newZone;
            } else {
                continue;
            }
            $newNameEsc = mysqli_real_escape_string($db, $newName);
            mysqli_query($db, "UPDATE records SET name='$newNameEsc' WHERE id={$row['id']}");
        }

        // fix SOA/NS content that references the old zone name
        mysqli_query($db, "UPDATE records SET content=REPLACE(content, '$oldEsc', '$newEsc')
            WHERE domain_id=$id AND type IN ('SOA','NS')");

        mysqli_query($db, "UPDATE domains SET name='$newEsc' WHERE id=$id");
        mysqli_query($db, "UPDATE app_settings SET `value`='$newEsc' WHERE `key`='local_zone'");

        self::flushAuthCache($oldZone);
        self::flushAuthCache($newZone);
    }

    public static function getUpstreams(): array
    {
        $db = Database::get();
        $res = mysqli_query($db, "SELECT address FROM app_upstreams ORDER BY position ASC, id ASC");
        $out = [];
        while ($row = mysqli_fetch_assoc($res)) {
            $out[] = $row['address'];
        }
        return $out;
    }

    public static function setUpstreams(array $addresses): void
    {
        $db = Database::get();
        mysqli_query($db, "DELETE FROM app_upstreams");
        $pos = 0;
        foreach ($addresses as $addr) {
            $addr = trim($addr);
            if ($addr === '') {
                continue;
            }
            $addrEsc = mysqli_real_escape_string($db, $addr);
            mysqli_query($db, "INSERT INTO app_upstreams (address, position) VALUES ('$addrEsc', $pos)");
            $pos++;
        }
    }

    private static function cfg(): array
    {
        return require __DIR__ . '/../config.php';
    }

    /** Regenerate /etc/powerdns/forward-zones.conf from current DB state. */
    public static function writeForwardZonesFile(): void
    {
        $cfg = self::cfg();
        $zone = self::getLocalZone();
        $upstreams = self::getUpstreams();
        $authHost = $cfg['pdns_auth_host'] ?: 'pdns-auth';
        $authPort = $cfg['pdns_auth_dns_port'] ?: '5300';

        $lines = [];
        $lines[] = "# generated automatically, do not edit by hand";
        $lines[] = "$zone=$authHost:$authPort";
        if (!empty($upstreams)) {
            $lines[] = "+.=" . implode(';', $upstreams);
        }

        file_put_contents('/etc/powerdns/forward-zones.conf', implode("\n", $lines) . "\n");
    }

    /** Ask the recursor to reload forward-zones.conf without a restart. */
    public static function reloadRecursor(): bool
    {
        $out = [];
        $code = 0;
        exec('rec_control --socket-dir=/run/pdns-recursor reload-zones 2>&1', $out, $code);
        return $code === 0;
    }

    /** Ask pdns-auth to drop its query cache for a zone so edits are visible immediately. */
    public static function flushAuthCache(?string $zone = null): void
    {
        $cfg = self::cfg();
        $zone = $zone ?? self::getLocalZone();
        $url = sprintf(
            'http://%s:%s/api/v1/servers/localhost/cache/flush?domain=%s',
            $cfg['pdns_auth_host'],
            $cfg['pdns_auth_api_port'],
            urlencode($zone . '.')
        );
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['X-API-Key: ' . $cfg['pdns_api_key']]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 3);
        curl_exec($ch);
        curl_close($ch);

        self::wipeRecursorCache($zone);
    }

    /**
     * Drop the recursor's cached answers (incl. negative/NXDOMAIN entries and
     * packet cache) for a zone, so new or changed records are visible at once
     * instead of after the SOA negative TTL expires.
     */
    public static function wipeRecursorCache(string $zone): bool
    {
        $out = [];
        $code = 0;
        $arg = escapeshellarg(rtrim($zone, '.') . '$');
        exec("rec_control --socket-dir=/run/pdns-recursor wipe-cache $arg 2>&1", $out, $code);
        return $code === 0;
    }

    /** Full reconciliation: make sure zone exists, forward-zones file is current, recursor reloaded. */
    public static function fullSync(): void
    {
        $zone = self::getLocalZone();
        self::ensureZoneExists($zone);
        self::writeForwardZonesFile();
        self::writeQueryLogFlag();
        self::reloadRecursor();
    }

    public static function isQueryLoggingEnabled(): bool
    {
        $db = Database::get();
        $res = mysqli_query($db, "SELECT `value` FROM app_settings WHERE `key`='query_log_enabled'");
        $row = mysqli_fetch_assoc($res);
        return $row && $row['value'] === '1';
    }

    public static function setQueryLoggingEnabled(bool $enabled): void
    {
        $db = Database::get();
        $val = $enabled ? '1' : '0';
        mysqli_query($db, "UPDATE app_settings SET `value`='$val' WHERE `key`='query_log_enabled'");
        self::writeQueryLogFlag();
        exec('rec_control --socket-dir=/run/pdns-recursor reload-lua-script 2>&1');
    }

    private static function writeQueryLogFlag(): void
    {
        file_put_contents('/etc/powerdns/querylog.enabled', self::isQueryLoggingEnabled() ? '1' : '0');
    }
}
