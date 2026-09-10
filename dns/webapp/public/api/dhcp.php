<?php
require_once __DIR__ . '/../../src/lib/Auth.php';
require_once __DIR__ . '/../../src/lib/DhcpConfig.php';
require_once __DIR__ . '/../../src/lib/DnsConfig.php';

Auth::requireLoginApi();
header('Content-Type: application/json');

function fail(string $msg, int $code = 400): void
{
    http_response_code($code);
    echo json_encode(['error' => $msg]);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    echo json_encode(['reservations' => DhcpConfig::listReservations()]);
    exit;
}

$body = json_decode(file_get_contents('php://input'), true) ?? [];

if ($method === 'POST' || $method === 'PUT') {
    $id = isset($body['id']) ? (int) $body['id'] : 0;
    $mac = strtolower(trim($body['mac'] ?? ''));
    $ip = trim($body['ip'] ?? '');
    $hostname = trim($body['hostname'] ?? '');

    if (!DhcpConfig::isValidMac($mac)) {
        fail('Ungültige MAC-Adresse (Format: aa:bb:cc:dd:ee:ff)');
    }
    if (!DnsConfig::isValidIp($ip)) {
        fail('Ungültige IP-Adresse');
    }
    if ($hostname !== '' && !DnsConfig::isValidDnsName($hostname)) {
        fail('Ungültiger Hostname');
    }

    if (DhcpConfig::macInUse($mac, $id ?: null)) {
        fail('Diese MAC-Adresse ist bereits reserviert');
    }
    if (DhcpConfig::ipInUse($ip, $id ?: null)) {
        fail('Diese IP-Adresse ist bereits reserviert');
    }

    if ($id > 0) {
        DhcpConfig::updateReservation($id, $mac, $ip, $hostname ?: null);
    } else {
        $id = DhcpConfig::addReservation($mac, $ip, $hostname ?: null);
    }

    echo json_encode(['ok' => true, 'id' => $id]);
    exit;
}

if ($method === 'DELETE') {
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        fail('id fehlt');
    }
    DhcpConfig::deleteReservation($id);
    echo json_encode(['ok' => true]);
    exit;
}

fail('Methode nicht erlaubt', 405);
