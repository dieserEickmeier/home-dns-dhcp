<?php
require_once __DIR__ . '/../../src/lib/Auth.php';
require_once __DIR__ . '/../../src/lib/DnsConfig.php';

Auth::requireLoginApi();
header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    echo json_encode(['zone' => DnsConfig::getLocalZone()]);
    exit;
}

if ($method === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $newZone = strtolower(trim($body['zone'] ?? '', " .\t\n"));

    if ($newZone === '' || !DnsConfig::isValidDnsName($newZone) || !str_contains($newZone, '.')) {
        http_response_code(400);
        echo json_encode(['error' => 'Ungültiger Zonenname (z.B. home.lan)']);
        exit;
    }

    $oldZone = DnsConfig::getLocalZone();
    DnsConfig::renameZone($oldZone, $newZone);
    DnsConfig::fullSync();

    echo json_encode(['ok' => true, 'zone' => $newZone]);
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Methode nicht erlaubt']);
