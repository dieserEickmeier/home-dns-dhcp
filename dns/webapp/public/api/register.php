<?php
// Called by the DHCP lease script (dnsmasq --dhcp-script) to auto-register devices.
// Authenticated via a shared secret header, not the admin session.

require_once __DIR__ . '/../../src/lib/DnsConfig.php';

header('Content-Type: application/json');

$cfg = require __DIR__ . '/../../src/config.php';
$secret = $_SERVER['HTTP_X_REGISTER_SECRET'] ?? '';
if (!hash_equals($cfg['dhcp_register_secret'], $secret)) {
    http_response_code(403);
    echo json_encode(['error' => 'forbidden']);
    exit;
}

$body = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $body['action'] ?? '';
$mac = strtolower(trim($body['mac'] ?? ''));
$ip = trim($body['ip'] ?? '');
$hostname = trim($body['hostname'] ?? '');

if (!preg_match('/^([0-9a-f]{2}:){5}[0-9a-f]{2}$/', $mac)) {
    http_response_code(400);
    echo json_encode(['error' => 'invalid mac']);
    exit;
}

$db = Database::get();
$zone = DnsConfig::getLocalZone();
$domainId = DnsConfig::ensureZoneExists($zone);
$macEsc = mysqli_real_escape_string($db, $mac);

if ($action === 'del') {
    mysqli_query($db, "DELETE FROM records WHERE domain_id=$domainId AND source='dhcp' AND mac='$macEsc'");
    DnsConfig::flushAuthCache($zone);
    echo json_encode(['ok' => true, 'removed' => true]);
    exit;
}

if (!DnsConfig::isValidIp($ip)) {
    http_response_code(400);
    echo json_encode(['error' => 'invalid ip']);
    exit;
}

// build a safe DNS label from the hostname dnsmasq reports, falling back to the MAC
$label = strtolower($hostname);
$label = preg_replace('/[^a-z0-9-]+/', '-', $label);
$label = trim($label, '-');
if ($label === '') {
    $label = 'device-' . str_replace(':', '', substr($mac, -8));
}
$label = substr($label, 0, 63);

// does this device already have a dhcp record? -> just update ip/name
$res = mysqli_query($db, "SELECT id, name FROM records WHERE domain_id=$domainId AND source='dhcp' AND mac='$macEsc' LIMIT 1");
$existing = mysqli_fetch_assoc($res);

$full = $label . '.' . $zone;
$fullEsc = mysqli_real_escape_string($db, $full);

// avoid clobbering a different, unrelated record (manual, or a different device) with the same name
$conflict = mysqli_query(
    $db,
    "SELECT id FROM records WHERE domain_id=$domainId AND name='$fullEsc' AND type='A'
     AND (mac IS NULL OR mac != '$macEsc')"
);
if (mysqli_fetch_assoc($conflict)) {
    $label .= '-' . str_replace(':', '', substr($mac, -5));
    $full = $label . '.' . $zone;
    $fullEsc = mysqli_real_escape_string($db, $full);
}

$ipEsc = mysqli_real_escape_string($db, $ip);

if ($existing) {
    mysqli_query(
        $db,
        "UPDATE records SET name='$fullEsc', content='$ipEsc', ttl=120 WHERE id={$existing['id']}"
    );
} else {
    mysqli_query(
        $db,
        "INSERT INTO records (domain_id, name, type, content, ttl, source, mac, auth)
         VALUES ($domainId, '$fullEsc', 'A', '$ipEsc', 120, 'dhcp', '$macEsc', 1)"
    );
}

DnsConfig::flushAuthCache($zone);
echo json_encode(['ok' => true, 'name' => $full]);
