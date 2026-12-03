<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/homepage.php';
require_once __DIR__ . '/../includes/homepage_view.php';
require_admin();
header('Cache-Control: no-store');
header("Content-Security-Policy: frame-ancestors 'self'");
header('X-Frame-Options: SAMEORIGIN');

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        require_valid_csrf_token();
        $settings = homepage_settings_from_form($_POST);
    } elseif (($revisionId = get_int('revision')) > 0) {
        ensure_homepage_tables();
        $stmt = db()->prepare('SELECT settings FROM homepage_revisions WHERE id = ?');
        $stmt->execute([$revisionId]);
        $json = $stmt->fetchColumn();
        if ($json === false) {
            http_response_code(404);
            exit('ไม่พบฉบับที่ต้องการ');
        }
        $settings = homepage_decode_settings((string) $json);
    } else {
        $template = $_GET['template'] ?? '';
        $settings = is_string($template) && isset(homepage_templates()[$template])
            ? homepage_default_settings($template)
            : homepage_published_settings();
    }
} catch (PDOException $exception) {
    error_log('Homepage preview: ' . $exception->getMessage());
    http_response_code(500);
    exit('โหลดตัวอย่างไม่สำเร็จ');
} catch (RuntimeException | InvalidArgumentException $exception) {
    http_response_code(400);
    exit(e($exception->getMessage()));
}

render_learning_homepage($settings, true);
