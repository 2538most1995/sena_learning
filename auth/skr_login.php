<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

function student_login_failure(string $message, int $status): never
{
    if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if ($status === 503 || $status === 429) { header('Retry-After: ' . ($status === 429 ? '60' : '2')); }
        echo json_encode(['message' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }
    flash($message, 'error');
    redirect('login.php?tab=student');
}

ensure_users_table();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('login.php?tab=student');
}

try {
    require_valid_csrf_token();
} catch (RuntimeException $e) {
    student_login_failure($e->getMessage(), 403);
}

$citizenId = normalize_skr_citizen_id((string) post('citizen_id'));

if (!is_valid_skr_citizen_id($citizenId)) {
    student_login_failure('กรุณากรอกเลขบัตรประชาชน 13 หลัก หรือรหัส G ตามด้วยตัวเลข 12 หลักให้ถูกต้อง', 422);
}

// เรียก API
try {
    $apiStudent = lookup_skr_student_by_citizen_id($citizenId);
} catch (RuntimeException $e) {
    error_log('Student login API error: ' . $e->getMessage());
    $status = in_array($e->getCode(), [429, 503], true) ? $e->getCode() : 502;
    student_login_failure($status === 429 || $status === 503
        ? 'มีผู้เข้าสู่ระบบจำนวนมาก กำลังรอช่องว่าง กรุณารอสักครู่'
        : 'ไม่สามารถเชื่อมต่อระบบนักศึกษาได้ กรุณาลองใหม่ภายหลัง', $status);
}

if (!$apiStudent) {
    student_login_failure('ไม่พบข้อมูลนักศึกษาที่ตรงกับเลขบัตรประชาชนนี้ กรุณาตรวจสอบอีกครั้งหรือติดต่อครูผู้สอน', 404);
}

// The source API verifies the submitted citizen ID and does not return it.
$apiStudent['citizen_id'] = $citizenId;

try {
    $user = upsert_skr_user($apiStudent);
    login_user($user);
    flash('เข้าสู่ระบบสำเร็จ ยินดีต้อนรับ ' . $user['display_name']);
    $destination = post_login_redirect_path();
    if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['redirect' => $destination]);
        exit;
    }
    redirect($destination);
} catch (Throwable $e) {
    student_login_failure('เกิดข้อผิดพลาดในการเข้าสู่ระบบ กรุณาลองใหม่อีกครั้ง', 500);
}
