<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';
require_admin();

$tmpPath = tempnam(sys_get_temp_dir(), 'sena_q_tpl_');
if ($tmpPath === false) {
    http_response_code(500);
    exit('ไม่สามารถสร้างไฟล์ชั่วคราวสำหรับเทมเพลตได้');
}

try {
    create_question_template_xlsx($tmpPath);
    $size = filesize($tmpPath);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="sena-question-import-template.xlsx"');
    header('Cache-Control: no-store, private');
    if (is_int($size) && $size > 0) {
        header('Content-Length: ' . $size);
    }
    readfile($tmpPath);
} finally {
    if (is_file($tmpPath)) {
        @unlink($tmpPath);
    }
}
exit;
