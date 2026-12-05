<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/help_center.php';

$user = current_user();
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$preview = ($user['role'] ?? '') === 'admin' && ($_GET['preview'] ?? '') === '1';
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");

$asset = $id ? help_asset($id, $user, $preview) : null;
if (!$asset) {
    http_response_code(404);
    exit;
}

$allowedImages = ['image/png', 'image/jpeg', 'image/webp'];
$isImage = $asset['kind'] === 'image' && in_array($asset['mime'], $allowedImages, true);
if (!$isImage && ($asset['kind'] !== 'attachment' || $asset['mime'] !== 'application/pdf')) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $asset['mime']);
header('Content-Length: ' . strlen($asset['data']));
header('Content-Disposition: ' . ($isImage ? 'inline' : 'attachment')
    . "; filename*=UTF-8''" . rawurlencode((string) $asset['file_name']));
echo $asset['data'];
