<?php
require_once __DIR__ . '/../../src/lib/Auth.php';
require_once __DIR__ . '/../../src/lib/DnsConfig.php';

Auth::requireLoginApi();
header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    echo json_encode(['upstreams' => DnsConfig::getUpstreams()]);
    exit;
}

if ($method === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $address = trim($body['address'] ?? '');
    if ($address === '' || !DnsConfig::isValidIp($address)) {
        http_response_code(400);
        echo json_encode(['error' => 'Ungültige IP-Adresse']);
        exit;
    }
    $current = DnsConfig::getUpstreams();
    if (in_array($address, $current, true)) {
        http_response_code(400);
        echo json_encode(['error' => 'Server bereits vorhanden']);
        exit;
    }
    $current[] = $address;
    DnsConfig::setUpstreams($current);
    DnsConfig::writeForwardZonesFile();
    DnsConfig::reloadRecursor();
    echo json_encode(['ok' => true, 'upstreams' => $current]);
    exit;
}

if ($method === 'DELETE') {
    $address = trim($_GET['address'] ?? '');
    $current = array_values(array_filter(DnsConfig::getUpstreams(), fn($a) => $a !== $address));
    DnsConfig::setUpstreams($current);
    DnsConfig::writeForwardZonesFile();
    DnsConfig::reloadRecursor();
    echo json_encode(['ok' => true, 'upstreams' => $current]);
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Methode nicht erlaubt']);
