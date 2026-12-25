<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/certificate_page.php';
require_once __DIR__ . '/includes/certificate_navigation.php';

if (!database_ready()) {
    render_empty_setup();
    exit;
}

$certificateCode = trim((string) ($_GET['code'] ?? ''));
$attempt = certificate_attempt_by_code($certificateCode);

if (!$attempt) {
    http_response_code(404);
    render_header('ไม่พบเกียรติบัตร', 'learn', '', ['noindex' => true]);
    ?>
    <section class="mx-auto max-w-3xl px-4 py-16 sm:px-6">
        <div class="rounded-lg border border-slate-200 bg-white p-8 text-center shadow-soft">
            <p class="text-sm font-bold text-sea">ตรวจสอบเกียรติบัตร</p>
            <h1 class="mt-3 text-3xl font-bold">ไม่พบเกียรติบัตรนี้</h1>
            <p class="mt-3 text-slate-600">กรุณาตรวจสอบรหัสเกียรติบัตรอีกครั้ง หรือติดต่อผู้ดูแลระบบ</p>
            <div class="mt-6 flex flex-wrap justify-center gap-3">
                <a href="<?= e(app_base_url()) ?>/index.php" class="inline-flex min-h-[44px] items-center justify-center rounded-lg bg-sea px-5 py-2.5 text-sm font-bold text-white hover:bg-teal-700">กลับหน้าเรียน</a>
                <a href="<?= e(help_url()) ?>" class="inline-flex min-h-[44px] items-center justify-center rounded-lg border border-slate-400 px-5 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-50">ศูนย์ช่วยเหลือ</a>
            </div>
        </div>
    </section>
    <?php
    render_footer();
    exit;
}

$isPublicQuizCertificate = ($attempt['certificate_source'] ?? '') === 'public_quiz';
$certificateTemplateMode = $isPublicQuizCertificate
    ? normalize_public_quiz_certificate_mode((string) ($attempt['certificate_template_mode'] ?? $attempt['certificate_mode'] ?? 'course'))
    : 'course';
$settings = $isPublicQuizCertificate && $certificateTemplateMode === 'custom'
    ? get_public_quiz_certificate_settings((int) $attempt['share_id'])
    : get_certificate_settings((int) $attempt['course_id']);
if ($isPublicQuizCertificate) {
    if ((string) $settings['title_text'] === 'เกียรติบัตรการผ่านหลักสูตร') {
        $settings['title_text'] = 'เกียรติบัตรการผ่านแบบทดสอบ';
    }
    if ((string) $settings['body_text'] === 'เพื่อแสดงว่าได้ผ่านการเรียนรู้ในหลักสูตร {{course}} โดยผ่านแบบทดสอบหลังเรียนตามเกณฑ์ที่กำหนด') {
        $settings['body_text'] = 'เพื่อแสดงว่าได้ทำแบบทดสอบ {{course}} และผ่านเกณฑ์คะแนนที่กำหนด';
    }
}
$certificateTypeLabel = $isPublicQuizCertificate ? 'เกียรติบัตรผ่านแบบทดสอบ' : 'เกียรติบัตรผ่านหลักสูตร';

[$backUrl, $backLabel] = certificate_public_back_link($attempt);

render_header('เกียรติบัตร ' . (string) $attempt['learner_name'], 'learn', 'certificate-view-page', [
    'head_html' => certificate_fonts_head_html(),
    'noindex' => true,
]);
render_certificate_page($settings, $attempt, $backUrl, $backLabel, $certificateTypeLabel, ($_GET['download'] ?? null) === '1');
render_footer();
