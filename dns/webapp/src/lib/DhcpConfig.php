<?php

require_once __DIR__ . '/Database.php';

class DhcpConfig
{
    private const RESERVATIONS_FILE = '/var/lib/dnsmasq-shared/reservations.conf';

    public static function isValidMac(string $mac): bool
    {
        return (bool) preg_match('/^([0-9a-f]{2}:){5}[0-9a-f]{2}$/i', $mac);
    }

    public static function listReservations(): array
    {
        $db = Database::get();
        $res = mysqli_query($db, "SELECT id, mac, ip, hostname FROM dhcp_reservations ORDER BY INET_ATON(ip) ASC");
        $out = [];
        while ($row = mysqli_fetch_assoc($res)) {
            $out[] = $row;
        }
        return $out;
    }

    public static function addReservation(string $mac, string $ip, ?string $hostname): int
    {
        $db = Database::get();
        $macEsc = mysqli_real_escape_string($db, strtolower($mac));
        $ipEsc = mysqli_real_escape_string($db, $ip);
        $hostnameSql = $hostname !== null && $hostname !== ''
            ? "'" . mysqli_real_escape_string($db, $hostname) . "'"
            : 'NULL';

        mysqli_query($db, "INSERT INTO dhcp_reservations (mac, ip, hostname) VALUES ('$macEsc', '$ipEsc', $hostnameSql)");
        $id = mysqli_insert_id($db);
        self::writeReservationsFile();
        return $id;
    }

    public static function updateReservation(int $id, string $mac, string $ip, ?string $hostname): void
    {
        $db = Database::get();
        $macEsc = mysqli_real_escape_string($db, strtolower($mac));
        $ipEsc = mysqli_real_escape_string($db, $ip);
        $hostnameSql = $hostname !== null && $hostname !== ''
            ? "'" . mysqli_real_escape_string($db, $hostname) . "'"
            : 'NULL';

        mysqli_query($db, "UPDATE dhcp_reservations SET mac='$macEsc', ip='$ipEsc', hostname=$hostnameSql WHERE id=$id");
        self::writeReservationsFile();
    }

    public static function deleteReservation(int $id): void
    {
        $db = Database::get();
        mysqli_query($db, "DELETE FROM dhcp_reservations WHERE id=$id");
        self::writeReservationsFile();
    }

    public static function macInUse(string $mac, ?int $excludeId = null): bool
    {
        $db = Database::get();
        $macEsc = mysqli_real_escape_string($db, strtolower($mac));
        $where = $excludeId ? "AND id != $excludeId" : '';
        $res = mysqli_query($db, "SELECT id FROM dhcp_reservations WHERE mac='$macEsc' $where");
        return (bool) mysqli_fetch_assoc($res);
    }

    public static function ipInUse(string $ip, ?int $excludeId = null): bool
    {
        $db = Database::get();
        $ipEsc = mysqli_real_escape_string($db, $ip);
        $where = $excludeId ? "AND id != $excludeId" : '';
        $res = mysqli_query($db, "SELECT id FROM dhcp_reservations WHERE ip='$ipEsc' $where");
        return (bool) mysqli_fetch_assoc($res);
    }

    /**
     * Regenerate the dhcp-hostsfile consumed by dnsmasq (shared volume with the
     * "dhcp" container). dnsmasq watches this file via inotify and reloads it
     * automatically - no signal/restart needed.
     */
    public static function writeReservationsFile(): void
    {
        $lines = [];
        foreach (self::listReservations() as $r) {
            $line = $r['mac'] . ',' . $r['ip'];
            if (!empty($r['hostname'])) {
                $line .= ',' . $r['hostname'];
            }
            $lines[] = $line;
        }
        @mkdir(dirname(self::RESERVATIONS_FILE), 0775, true);
        file_put_contents(self::RESERVATIONS_FILE, implode("\n", $lines) . "\n");
    }
}
