<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['status' => 'error', 'error' => 'method_not_allowed'], JSON_UNESCAPED_SLASHES);
    exit;
}

$dbOk = false;
try {
    $pdo = db();
    $dbOk = (int) $pdo->query('SELECT 1')->fetchColumn() === 1;
} catch (Throwable $exception) {
    app_log('health_check', 'Database readiness probe failed', ['error' => $exception->getMessage()]);
}

$storageWritable = is_dir(__DIR__ . '/../storage/uploads') && is_writable(__DIR__ . '/../storage/uploads');
$healthy = $dbOk && $storageWritable;

http_response_code($healthy ? 200 : 503);
echo json_encode([
    'status' => $healthy ? 'ok' : 'degraded',
    'checks' => [
        'database' => $dbOk ? 'ok' : 'fail',
        'storage' => $storageWritable ? 'ok' : 'fail',
    ],
    'timestamp' => date(DATE_ATOM),
], JSON_UNESCAPED_SLASHES);
