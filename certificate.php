<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/certificate_page.php';
require_once __DIR__ . '/includes/certificate_navigation.php';

send_private_no_referrer_headers();
$attempt = require_attempt();
if ($attempt['status'] !== 'passed') {
    flash('ต้องเรียนครบทุกลำดับและผ่านเกณฑ์คะแนนก่อนออกเกียรติบัตร', 'error');
    redirect(attempt_url('result.php', $attempt));
}
$certificateAttempt = certificate_attempt_for_attempt($attempt);
if (!$certificateAttempt || $certificateAttempt['status'] !== 'passed') {
    flash('ยังไม่พบเกียรติบัตรของหลักสูตรนี้', 'error');
    redirect(attempt_url('result.php', $attempt));
}

[$backUrl, $backLabel] = certificate_course_back_link($attempt, $_GET);
$attempt = $certificateAttempt;
$settings = get_certificate_settings((int) $attempt['course_id']);

render_header('เกียรติบัตร', 'learn', 'certificate-view-page', [
    'head_html' => certificate_fonts_head_html(),
    'noindex' => true,
]);

render_certificate_page($settings, $attempt, $backUrl, $backLabel);
render_footer();
