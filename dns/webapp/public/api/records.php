<?php
require_once __DIR__ . '/../../src/lib/Auth.php';
require_once __DIR__ . '/../../src/lib/DnsConfig.php';

Auth::requireLoginApi();
header('Content-Type: application/json');

$db = Database::get();
$zone = DnsConfig::getLocalZone();
$domainId = DnsConfig::ensureZoneExists($zone);

function fail(string $msg, int $code = 400): void
{
    http_response_code($code);
    echo json_encode(['error' => $msg]);
    exit;
}

function fqdn(string $host, string $zone): string
{
    $host = rtrim($host, '.');
    if (strcasecmp($host, $zone) === 0 || str_ends_with(strtolower($host), '.' . strtolower($zone))) {
        return $host;
    }
    return $host . '.' . $zone;
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $res = mysqli_query(
        $db,
        "SELECT id, name, type, content, ttl, source, mac FROM records
         WHERE domain_id=$domainId AND type IN ('A','CNAME')
         ORDER BY name ASC"
    );
    $out = [];
    while ($row = mysqli_fetch_assoc($res)) {
        $out[] = $row;
    }
    echo json_encode(['zone' => $zone, 'records' => $out]);
    exit;
}

$body = json_decode(file_get_contents('php://input'), true) ?? [];

if ($method === 'POST' || $method === 'PUT') {
    $id = isset($body['id']) ? (int)$body['id'] : 0;
    $name = trim($body['name'] ?? '');
    $type = strtoupper(trim($body['type'] ?? ''));
    $content = trim($body['content'] ?? '');
    $ttl = (int)($body['ttl'] ?? 3600);
    if ($ttl < 30) {
        $ttl = 30;
    }

    if ($name === '' || !DnsConfig::isValidDnsName($name)) {
        fail('Ungültiger Hostname');
    }
    if (!in_array($type, ['A', 'CNAME'], true)) {
        fail('Typ muss A oder CNAME sein');
    }
    if ($type === 'A' && !DnsConfig::isValidIp($content)) {
        fail('Ungültige IP-Adresse');
    }
    if ($type === 'CNAME' && !DnsConfig::isValidDnsName($content)) {
        fail('Ungültiges Ziel für CNAME');
    }

    $full = fqdn($name, $zone);
    if (strcasecmp($full, $zone) === 0) {
        fail('Der Zonen-Apex kann nicht als Hostname verwendet werden');
    }
    $target = $type === 'CNAME' ? rtrim(fqdn($content, $zone), '.') . '.' : $content;

    $fullEsc = mysqli_real_escape_string($db, $full);
    $typeEsc = mysqli_real_escape_string($db, $type);
    $targetEsc = mysqli_real_escape_string($db, $target);

    // prevent duplicate name+type
    $dupWhere = $id ? "AND id != $id" : "";
    $dupRes = mysqli_query($db, "SELECT id FROM records WHERE domain_id=$domainId AND name='$fullEsc' AND type='$typeEsc' $dupWhere");
    if (mysqli_fetch_assoc($dupRes)) {
        fail('Ein Eintrag mit diesem Namen und Typ existiert bereits');
    }

    if ($id > 0) {
        mysqli_query(
            $db,
            "UPDATE records SET name='$fullEsc', type='$typeEsc', content='$targetEsc', ttl=$ttl, source='manual', mac=NULL
             WHERE id=$id AND domain_id=$domainId"
        );
    } else {
        mysqli_query(
            $db,
            "INSERT INTO records (domain_id, name, type, content, ttl, source, auth)
             VALUES ($domainId, '$fullEsc', '$typeEsc', '$targetEsc', $ttl, 'manual', 1)"
        );
    }

    DnsConfig::flushAuthCache($zone);
    echo json_encode(['ok' => true]);
    exit;
}

if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        fail('id fehlt');
    }
    mysqli_query($db, "DELETE FROM records WHERE id=$id AND domain_id=$domainId AND type IN ('A','CNAME')");
    DnsConfig::flushAuthCache($zone);
    echo json_encode(['ok' => true]);
    exit;
}

fail('Methode nicht erlaubt', 405);
