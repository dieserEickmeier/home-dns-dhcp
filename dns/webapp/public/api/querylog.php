<?php
require_once __DIR__ . '/../../src/lib/Auth.php';
require_once __DIR__ . '/../../src/lib/DnsConfig.php';

Auth::requireLoginApi();
header('Content-Type: application/json');

$db = Database::get();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $pageSize = min(200, max(10, (int) ($_GET['page_size'] ?? 50)));
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $offset = ($page - 1) * $pageSize;
    $search = trim($_GET['q'] ?? '');

    $where = '';
    if ($search !== '') {
        $searchEsc = mysqli_real_escape_string($db, $search);
        $where = "WHERE qname LIKE '%$searchEsc%' OR client LIKE '%$searchEsc%'";
    }

    $countRes = mysqli_query($db, "SELECT COUNT(*) AS c FROM query_log $where");
    $total = (int) mysqli_fetch_assoc($countRes)['c'];

    $res = mysqli_query($db, "SELECT ts, client, qname, qtype FROM query_log $where ORDER BY id DESC LIMIT $pageSize OFFSET $offset");
    $entries = [];
    while ($row = mysqli_fetch_assoc($res)) {
        $entries[] = $row;
    }

    echo json_encode([
        'enabled' => DnsConfig::isQueryLoggingEnabled(),
        'entries' => $entries,
        'total' => $total,
        'page' => $page,
        'page_size' => $pageSize,
        'total_pages' => max(1, (int) ceil($total / $pageSize)),
    ]);
    exit;
}

if ($method === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    if (!array_key_exists('enabled', $body)) {
        http_response_code(400);
        echo json_encode(['error' => 'enabled fehlt']);
        exit;
    }
    DnsConfig::setQueryLoggingEnabled((bool) $body['enabled']);
    echo json_encode(['ok' => true, 'enabled' => DnsConfig::isQueryLoggingEnabled()]);
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Methode nicht erlaubt']);
