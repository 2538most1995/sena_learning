<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/certificate_renderer.php';
require_admin();

$courses = db()->query('SELECT id, title FROM courses ORDER BY title')->fetchAll();
$shareId = get_int('share_id');
$isPublicQuizDesigner = $shareId > 0;
$quizShare = null;
if ($isPublicQuizDesigner) {
    ensure_public_quiz_sharing_tables();
    $quizShare = public_quiz_share_by_id($shareId);
    if (!$quizShare) {
        flash('ไม่พบแบบทดสอบสาธารณะที่ต้องการออกแบบเกียรติบัตร', 'error');
        redirect('index.php');
    }
}
$courseId = $isPublicQuizDesigner
    ? (int) $quizShare['course_id']
    : get_int('course_id', (int) ($courses[0]['id'] ?? 0));

$stmt = db()->prepare('SELECT * FROM courses WHERE id = ?');
$stmt->execute([$courseId]);
$course = $stmt->fetch();
if (!$course && $courses && !$isPublicQuizDesigner) {
    redirect('certificate_settings.php?course_id=' . (int) $courses[0]['id']);
}

$designerQuery = $isPublicQuizDesigner ? 'share_id=' . $shareId : 'course_id=' . $courseId;
$certificateSubjectTitle = $isPublicQuizDesigner
    ? (string) $quizShare['public_title']
    : (string) ($course['title'] ?? 'เกียรติบัตร');
$backUrl = $isPublicQuizDesigner
    ? 'questions.php?course_id=' . (int) $quizShare['course_id'] . '&set_id=' . (int) $quizShare['quiz_set_id']
    : 'index.php';

$oldCertForm = pull_old_input('admin_certificate');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $course) {
    try {
        if (request_exceeded_post_max_size()) {
            throw new RuntimeException('ขนาดไฟล์ภาพหรือข้อมูลที่ส่งเกินขีดจำกัดของเซิร์ฟเวอร์ กรุณาลดขนาดไฟล์แล้วลองใหม่อีกครั้ง');
        }
        require_valid_csrf_token();
        if ((string) ($_POST['certificate_action'] ?? '') === 'copy_layout') {
            $sourceCourseId = (int) ($_POST['layout_source_course_id'] ?? 0);
            if ($isPublicQuizDesigner) {
                copy_course_certificate_to_public_quiz($sourceCourseId, $shareId);
                log_admin_action('certificate.copy_to_public_quiz', 'public_quiz_share', $shareId, 'คัดลอกแม่แบบเกียรติบัตรจากหลักสูตร #' . $sourceCourseId . ' ไปยังแบบทดสอบสาธารณะ #' . $shareId);
                flash('คัดลอกรูปแบบ ภาพ และตำแหน่งจากหลักสูตรแล้ว โดยคงข้อความรับรองของแบบทดสอบนี้ไว้');
            } else {
                copy_certificate_layout_positions($sourceCourseId, (int) $course['id']);
                log_admin_action('certificate.copy_layout', 'course', (int) $course['id'], 'คัดลอกตำแหน่งเกียรติบัตรจากหลักสูตร #' . $sourceCourseId . ' ไปยังหลักสูตร #' . (int) $course['id']);
                flash('นำตำแหน่งจากหลักสูตรต้นแบบมาใช้เรียบร้อยแล้ว สามารถปรับเพิ่มเติมได้ทันที');
            }
        } else {
            if ($isPublicQuizDesigner) {
                save_public_quiz_certificate_settings($shareId, $_POST);
                log_admin_action('certificate.save_public_quiz', 'public_quiz_share', $shareId, 'บันทึกแม่แบบเกียรติบัตรแบบทดสอบสาธารณะ #' . $shareId);
                flash('บันทึกแม่แบบเกียรติบัตรเฉพาะแบบทดสอบเรียบร้อยแล้ว');
            } else {
                save_certificate_settings((int) $course['id'], $_POST);
                log_admin_action('certificate.save', 'course', (int) $course['id'], 'บันทึกแม่แบบเกียรติบัตรหลักสูตร: ' . (string) $course['title']);
                flash('บันทึกการตั้งค่าเกียรติบัตรเรียบร้อยแล้ว');
            }
        }
        redirect('certificate_settings.php?' . $designerQuery);
    } catch (RuntimeException $exception) {
        flash_old_input('admin_certificate', [
            'title_text' => (string) post('title_text', ''),
            'body_text' => (string) post('body_text', ''),
            'signature_name' => (string) post('signature_name', ''),
            'issuer_name' => (string) post('issuer_name', ''),
        ]);
        flash($exception->getMessage(), 'error');
        redirect('certificate_settings.php?' . $designerQuery);
    } catch (Throwable $exception) {
        app_log('admin_certificate_settings', 'Certificate save failed', ['error' => $exception->getMessage()]);
        flash('ไม่สามารถบันทึกแม่แบบเกียรติบัตรได้ในขณะนี้ กรุณาลองใหม่อีกครั้ง', 'error');
        redirect('certificate_settings.php?' . $designerQuery);
    }
}

$settings = $course
    ? ($isPublicQuizDesigner ? get_public_quiz_certificate_settings($shareId) : get_certificate_settings((int) $course['id']))
    : [];
if ($settings && $oldCertForm) {
    foreach (['title_text', 'body_text', 'signature_name', 'issuer_name'] as $fieldKey) {
        if (isset($oldCertForm[$fieldKey]) && $oldCertForm[$fieldKey] !== '') {
            $settings[$fieldKey] = (string) $oldCertForm[$fieldKey];
        }
    }
}
$layoutCourses = [];
if ($course) {
    $sql =
        'SELECT c.id, c.title
         FROM courses c
         INNER JOIN certificate_settings cs ON cs.course_id = c.id
         WHERE cs.positions IS NOT NULL';
    $params = [];
    if (!$isPublicQuizDesigner) {
        $sql .= ' AND c.id <> ?';
        $params[] = (int) $course['id'];
    }
    $stmt = db()->prepare($sql . ' ORDER BY c.title');
    $stmt->execute($params);
    $layoutCourses = $stmt->fetchAll();
}

$assetFields = [
    'background_image' => ['title' => 'ภาพพื้นหลัง', 'hint' => 'แนะนำสัดส่วน A4 แนวนอน 297 × 210 มม.'],
    'logo_image' => ['title' => 'ตราสัญลักษณ์', 'hint' => 'แนะนำ PNG พื้นโปร่งใส คงสัดส่วนของตราเดิม'],
    'signature_image' => ['title' => 'ลายเซ็นผู้ลงนาม', 'hint' => 'แนะนำ PNG พื้นโปร่งใส ตัดพื้นที่ว่างรอบลายเซ็น'],
];
$existingImages = array_fill_keys(array_keys($assetFields), []);
$uploadDir = __DIR__ . '/../storage/uploads/certificates';
if (is_dir($uploadDir)) {
    foreach (scandir($uploadDir, SCANDIR_SORT_DESCENDING) ?: [] as $file) {
        $path = 'storage/uploads/certificates/' . $file;
        $field = certificate_library_image_type($path);
        if ($field !== null) {
            $existingImages[$field][$path] = $file;
        }
    }
}

$positions = $settings['positions'] ?? default_certificate_positions();
if (!isset($positions['background'])) {
    $positions['background'] = ['x' => 50, 'y' => 50, 'w' => 1024, 'h' => 724];
}
$sampleAttempt = [
    'learner_name' => 'นายสมชาย เรียนรู้ดี',
    'course_title' => $certificateSubjectTitle,
    'certificate_code' => ($isPublicQuizDesigner ? 'SENA-Q-' : 'SENA-') . date('Ymd') . '-DEMO',
];

$designerHeadHtml = <<<'HTML'
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700;800&family=Charm:wght@400;700&family=Mitr:wght@300;400;500;600&family=Chakra+Petch:wght@300;400;500;600;700&family=Sriracha&display=swap" rel="stylesheet">
HTML;
$designerHeadHtml .= "\n" . '<script src="' . e(app_base_url()) . '/assets/vendor/html2canvas-1.4.1.min.js" defer></script>'
    . "\n" . '<script src="' . e(app_base_url()) . '/assets/vendor/jspdf-2.5.1.umd.min.js" defer></script>'
    . "\n" . '<style>
    /* สไตล์คีย์หลักของ Workspace ออกแบบ */
    .designer-workspace {
        background: #0f172a;
        min-height: calc(100vh - 120px);
    }
    .canvas-container {
        position: relative;
        background: #1e293b;
        box-shadow: inset 0 0 40px rgba(0, 0, 0, 0.4);
        overflow: auto;
    }
    .canvas-scale-stage {
        margin-inline: auto;
        position: relative;
        overflow: hidden;
        width: 1024px;
        height: 724px;
    }
    .canvas-scale-wrapper {
        width: 1024px;
        height: 724px;
        transform-origin: top left;
    }
    .a4-canvas {
        background: #ffffff;
        box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.6);
        transition: transform 0.2s ease;
        position: relative;
        overflow: hidden;
        width: 1024px !important;
        height: 724px !important;
    }
    .interactive-element {
        position: absolute;
        cursor: move;
        user-select: none;
        transform-origin: center center;
        touch-action: none;
        white-space: normal;
        word-break: break-word;
        box-sizing: border-box;
    }
    .interactive-element:focus-visible,
    .interactive-element.selected-active {
        outline: 2px solid #0f766e;
        outline-offset: 4px;
    }
    .interactive-element span,
    .interactive-element .editable-content {
        display: inline-block;
        text-align: inherit;
        box-sizing: border-box;
        white-space: pre-wrap;
    }
    .interactive-element .editable-content {
        pointer-events: none;
    }
    .interactive-element.is-editing-text .editable-content {
        cursor: text;
        outline: 1px dashed #0f766e;
        outline-offset: 3px;
        pointer-events: auto;
        user-select: text;
    }
    .interactive-element.cert-body .editable-content {
        width: 100%;
    }
    .resize-handle {
        position: absolute;
        width: 10px;
        height: 10px;
        background: #ffffff;
        border: 2px solid #0f766e;
        border-radius: 50%;
        display: none;
        z-index: 10;
    }
    .interactive-element.selected-active .resize-handle {
        display: block;
    }
    .handle-tl { top: -5px; left: -5px; cursor: nwse-resize; }
    .handle-tr { top: -5px; right: -5px; cursor: nesw-resize; }
    .handle-bl { bottom: -5px; left: -5px; cursor: nesw-resize; }
    .handle-br { bottom: -5px; right: -5px; cursor: nwse-resize; }
    .axis-resize-handle {
        background: #f97316;
        border-color: #ffffff;
        border-radius: 999px;
        pointer-events: auto;
        z-index: 30;
    }
    .interactive-element.cert-background > img {
        pointer-events: none;
    }
    .handle-top,
    .handle-bottom {
        height: 10px;
        width: 34px;
    }
    .handle-left,
    .handle-right {
        height: 34px;
        width: 10px;
    }
    .handle-top { cursor: ns-resize; left: 50%; top: -5px; transform: translateX(-50%); }
    .handle-bottom { bottom: -5px; cursor: ns-resize; left: 50%; transform: translateX(-50%); }
    .handle-left { cursor: ew-resize; left: -5px; top: 50%; transform: translateY(-50%); }
    .handle-right { cursor: ew-resize; right: -5px; top: 50%; transform: translateY(-50%); }
    .rotate-handle {
        position: absolute;
        width: 12px;
        height: 12px;
        background: #ea580c;
        border: 2px solid #ffffff;
        border-radius: 50%;
        top: -25px;
        left: 50%;
        transform: translateX(-50%);
        cursor: grab;
        display: none;
        z-index: 10;
    }
    .rotate-handle::after {
        content: "";
        position: absolute;
        width: 2px;
        height: 14px;
        background: #ea580c;
        left: 50%;
        top: 10px;
        transform: translateX(-50%);
    }
    .interactive-element.selected-active .rotate-handle { display: block; }
    .delete-badge {
        position: absolute;
        top: -32px;
        right: -12px;
        background: #dc2626;
        color: #ffffff;
        border: 2px solid #ffffff;
        border-radius: 50%;
        width: 24px;
        height: 24px;
        display: none;
        align-items: center;
        justify-content: center;
        font-size: 13px;
        line-height: 1;
        cursor: pointer;
        font-weight: bold;
        box-shadow: 0 2px 5px rgba(0, 0, 0, 0.25);
        padding: 0;
    }
    .interactive-element.selected-active .delete-badge { display: flex; }
    .sidebar-tab { transition: all 0.2s; }
    .certificate-asset-picker {
        display: grid;
        gap: 0.7rem;
        min-width: 0;
        padding: 0.8rem;
        border: 1px solid #475569;
        border-radius: 0.75rem;
        background: #1e293b;
    }
    .certificate-asset-current {
        display: grid;
        grid-template-columns: 4.5rem minmax(0, 1fr);
        gap: 0.65rem;
        align-items: center;
    }
    .certificate-asset-thumb {
        display: block;
        width: 100%;
        aspect-ratio: 4 / 3;
        object-fit: contain;
        border: 1px solid #94a3b8;
        border-radius: 0.45rem;
        background: #f1f5f9;
    }
    .certificate-asset-thumb[hidden] { display: none; }
    .certificate-asset-current:has(img[hidden]) { grid-template-columns: minmax(0, 1fr); }
    .certificate-asset-file { min-height: 2.75rem; min-width: 0; width: 100%; }
    .certificate-asset-file::file-selector-button {
        margin-inline-end: 0.4rem;
        padding: 0.6rem 0.65rem;
        border: 0;
        border-radius: 0.45rem;
        background: #0f766e;
        color: #fff;
        font: inherit;
        font-weight: 700;
        cursor: pointer;
    }
    .certificate-asset-library summary {
        min-height: 2.75rem;
        padding: 0.65rem;
        border: 1px solid #64748b;
        border-radius: 0.5rem;
        color: #ccfbf1;
        cursor: pointer;
        overflow-wrap: anywhere;
    }
    .certificate-asset-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 6rem), 1fr));
        gap: 0.5rem;
        max-height: 19rem;
        overflow-y: auto;
        margin-top: 0.5rem;
        padding: 0.2rem;
    }
    .certificate-asset-choice {
        display: grid;
        gap: 0.35rem;
        min-width: 0;
        min-height: 2.75rem;
        padding: 0.45rem;
        border: 1px solid #64748b;
        border-radius: 0.5rem;
        background: #334155;
        color: #f1f5f9;
        cursor: pointer;
    }
    .certificate-asset-choice.is-empty {
        grid-column: 1 / -1;
        grid-template-columns: auto minmax(0, 1fr);
        align-items: center;
    }
    .certificate-asset-choice > input { margin: 0; accent-color: #0f766e; }
    .certificate-asset-choice:has(input:checked) { border-color: #5eead4; background: #164e47; }
    .certificate-asset-choice:focus-within,
    .designer-workspace :is(input, select, textarea, button, summary, a):focus-visible {
        outline: 2px solid #5eead4;
        outline-offset: 2px;
    }
</style>';

render_header(
    ($isPublicQuizDesigner ? 'ออกแบบเกียรติบัตรแบบทดสอบ' : 'ระบบออกแบบเกียรติบัตรอัจฉริยะ'),
    'admin',
    '',
    ['head_html' => $designerHeadHtml]
);
?>

<div class="designer-workspace text-slate-100 flex flex-col xl:flex-row">
    <!-- แถบด้านซ้าย: แผงควบคุมและฟอร์มเครื่องมือ -->
    <div class="w-full xl:w-[440px] bg-slate-800 border-r border-slate-700 flex flex-col max-h-none xl:max-h-[calc(100vh-64px)] overflow-y-auto">
        <div class="p-6 border-b border-slate-700">
            <a href="<?= e($backUrl) ?>" class="text-xs font-bold text-teal-400 hover:underline">← <?= $isPublicQuizDesigner ? 'กลับไปตั้งค่าการแชร์' : 'กลับหลังบ้าน' ?></a>
            <h1 class="text-2xl font-black mt-2 text-white flex items-center gap-2">
                🎨 <?= $isPublicQuizDesigner ? 'เกียรติบัตรเฉพาะแบบทดสอบ' : 'ออกแบบเกียรติบัตร A4' ?>
            </h1>
            <?php if ($isPublicQuizDesigner): ?>
                <p class="mt-2 rounded-lg border border-amber-400/20 bg-amber-400/10 px-3 py-2 text-sm font-bold text-amber-200"><?= e($certificateSubjectTitle) ?></p>
            <?php endif; ?>
            <p class="text-xs text-slate-300 mt-1">ลาก วาง ย่อขยาย หมุน และส่งออกเป็น PNG/PDF ขนาด A4 ได้ทันที</p>
            <p class="text-xs text-teal-300 mt-2">คลิกหรือกด Tab เลือกองค์ประกอบ ใช้ปุ่มลูกศรเลื่อนตำแหน่ง ดับเบิลคลิกเพื่อพิมพ์แก้ไขในเกียรติบัตร</p>
        </div>

        <form id="settings-form" method="post" enctype="multipart/form-data" class="p-6 space-y-6">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <!-- เก็บพิกัด JSON ขนาด และการหมุนทั้งหมด -->
            <input type="hidden" id="positions" name="positions" value="<?= e(json_encode($positions, JSON_UNESCAPED_UNICODE)) ?>">

            <!-- ส่วนหัวข้อหลักสูตร -->
            <?php if (!$isPublicQuizDesigner): ?>
            <div>
                <label class="block text-xs font-bold text-slate-200" for="course_id">หลักสูตรที่กำลังตั้งค่า</label>
                <select id="course_id" name="course_id" data-current-course="<?= $courseId ?>" class="mt-2 w-full rounded-lg border border-slate-500 bg-slate-700 text-white px-3 py-2 text-sm">
                    <?php foreach ($courses as $item): ?>
                        <option value="<?= (int) $item['id'] ?>" <?= (int) $item['id'] === $courseId ? 'selected' : '' ?>><?= e($item['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php else: ?>
            <div class="rounded-lg border border-slate-700 bg-slate-900/50 p-4">
                <p class="text-xs font-bold text-slate-300">ประเภทแม่แบบ</p>
                <strong class="mt-1 block text-sm text-white">แบบทดสอบสาธารณะ · แยกจากหลักสูตร</strong>
                <p class="mt-1 text-xs leading-5 text-slate-300">การแก้ไขหน้านี้ไม่เปลี่ยนแม่แบบเกียรติบัตรของหลักสูตร <?= e((string) $course['title']) ?></p>
            </div>
            <?php endif; ?>

            <!-- ใช้ layout ที่จัดไว้แล้วจากหลักสูตรอื่น -->
            <div class="rounded-lg border border-teal-500/30 bg-teal-950/30 p-4">
                <div class="flex items-center gap-1.5">
                    <h2 class="text-sm font-bold text-teal-300"><?= $isPublicQuizDesigner ? 'เริ่มจากแม่แบบหลักสูตร' : 'ใช้ตำแหน่งจากหลักสูตรอื่น' ?></h2>
                    <?php render_help_tooltip('การคัดลอกตำแหน่งเกียรติบัตร', 'คัดลอกตำแหน่ง ขนาด ฟอนต์ และสีจากหลักสูตรต้นแบบได้ทันที โดยไม่เขียนทับภาพพื้นหลังหรือชื่อหลักสูตรปัจจุบัน', 'admin-certificates'); ?>
                </div>
                <p class="mt-1 text-xs leading-5 text-slate-300"><?= $isPublicQuizDesigner ? 'คัดลอกรูปภาพ ผู้ลงนาม รูปแบบ และตำแหน่งมาเป็นจุดเริ่มต้น โดยยังคงหัวข้อและข้อความรับรองเฉพาะแบบทดสอบนี้ไว้' : 'คัดลอกตำแหน่ง ขนาด การหมุน ฟอนต์ และสี โดยยังคงรูปภาพและข้อความหลักของหลักสูตรนี้ไว้' ?></p>
                <?php if ($layoutCourses): ?>
                    <label class="mt-3 block text-xs font-semibold text-slate-200" for="layout_source_course_id">เลือกหลักสูตรต้นแบบ</label>
                    <select id="layout_source_course_id" name="layout_source_course_id" class="mt-1.5 w-full rounded-lg border border-slate-500 bg-slate-700 px-3 py-2 text-xs text-white">
                        <option value="">-- เลือกแบบตำแหน่งที่ต้องการ --</option>
                        <?php foreach ($layoutCourses as $layoutCourse): ?>
                            <option value="<?= (int) $layoutCourse['id'] ?>"><?= e($layoutCourse['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button
                        type="submit"
                        name="certificate_action"
                        value="copy_layout"
                        onclick="if (!document.getElementById('layout_source_course_id').value) { alert('กรุณาเลือกหลักสูตรต้นแบบก่อน'); return false; } return confirm('นำตำแหน่งจากหลักสูตรต้นแบบมาใช้แทนตำแหน่งปัจจุบันหรือไม่?')"
                        class="mt-3 w-full min-h-[44px] rounded-lg border border-teal-500/40 bg-teal-600/20 px-3 py-2 text-xs font-bold text-teal-200 transition-colors hover:bg-teal-600/30">
                        <?= $isPublicQuizDesigner ? 'คัดลอกแม่แบบหลักสูตรที่เลือก' : 'ใช้ตำแหน่งจากหลักสูตรที่เลือก' ?>
                    </button>
                <?php else: ?>
                    <p class="mt-3 rounded-md bg-slate-900/50 px-3 py-2 text-xs text-slate-300">ยังไม่มีหลักสูตรอื่นที่บันทึกตำแหน่งไว้</p>
                <?php endif; ?>
            </div>

            <!-- เครื่องมือปรับแต่งองค์ประกอบที่เลือก (Dynamic Inspector) -->
            <div id="inspector-panel" class="rounded-lg border border-slate-700 bg-slate-900/60 p-4 space-y-4">
                <h2 class="text-sm font-bold text-teal-300 flex items-center gap-2">
                    <span aria-hidden="true">⚙️</span> ตัวช่วยปรับแต่งองค์ประกอบ
                </h2>
                <div id="inspector-empty" class="text-xs text-slate-300 py-3 text-center">
                    คลิกหรือกด Tab เลือกองค์ประกอบในเกียรติบัตร เพื่อปรับตำแหน่ง ขนาด ฟอนต์ หรือสี
                </div>
                <div id="inspector-controls" class="hidden space-y-3">
                    <!-- แก้ไขข้อความในช่องกรอก -->
                    <div id="control-text-group">
                        <label for="elem-text" class="block text-xs font-semibold text-slate-200">เนื้อหาข้อความ</label>
                        <textarea id="elem-text" rows="2" class="mt-1 w-full rounded-lg border border-slate-500 bg-slate-700 text-white px-3 py-2 text-xs"></textarea>
                    </div>

                    <!-- พิกัดตำแหน่ง X / Y สำหรับปรับละเอียดด้วยคีย์บอร์ด -->
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label for="elem-x" class="block text-xs font-semibold text-slate-200">ตำแหน่งแนวนอน X (%)</label>
                            <input type="number" id="elem-x" min="0" max="100" step="0.5" class="mt-1 w-full rounded-lg border border-slate-500 bg-slate-700 text-white px-2.5 py-1.5 text-xs font-mono">
                        </div>
                        <div>
                            <label for="elem-y" class="block text-xs font-semibold text-slate-200">ตำแหน่งแนวตั้ง Y (%)</label>
                            <input type="number" id="elem-y" min="0" max="100" step="0.5" class="mt-1 w-full rounded-lg border border-slate-500 bg-slate-700 text-white px-2.5 py-1.5 text-xs font-mono">
                        </div>
                    </div>

                    <!-- ขนาดอักษร / ขนาดกว้าง-ยาวรูปภาพ -->
                    <div id="control-size-group">
                        <label id="size-label" for="elem-size" class="block text-xs font-semibold text-slate-200">ขนาด</label>
                        <div class="flex items-center gap-3">
                            <input type="range" id="elem-size" min="10" max="1500" class="w-full accent-teal-500">
                            <span id="elem-size-val" class="text-xs font-mono font-bold bg-slate-800 px-2 py-1 rounded">16px</span>
                        </div>
                    </div>

                    <!-- ความสูงพื้นหลังแบบอิสระ ไม่เปลี่ยนความกว้าง -->
                    <div id="control-background-height-group" class="hidden">
                        <label for="elem-background-height" class="block text-xs font-semibold text-slate-200">ความสูงรูปพื้นหลัง</label>
                        <div class="flex items-center gap-3">
                            <input type="range" id="elem-background-height" min="10" max="1500" class="w-full accent-teal-500">
                            <span id="elem-background-height-val" class="text-xs font-mono font-bold bg-slate-800 px-2 py-1 rounded">724px</span>
                        </div>
                        <p class="mt-1 text-[11px] text-slate-300">ปรับความกว้างและความสูงแยกกันได้ ภาพจะย่อหรือยืดจริงตามค่าที่กำหนด</p>
                    </div>

                    <!-- การหมุนแบบละเอียด -->
                    <div>
                        <label for="elem-rotate" class="block text-xs font-semibold text-slate-200">องศาการหมุน</label>
                        <div class="flex items-center gap-3">
                            <input type="range" id="elem-rotate" min="0" max="360" class="w-full accent-teal-500">
                            <span id="elem-rotate-val" class="text-xs font-mono font-bold bg-slate-800 px-2 py-1 rounded">0°</span>
                        </div>
                    </div>

                    <!-- สีตัวอักษร -->
                    <div id="control-color-group">
                        <label for="elem-color" class="block text-xs font-semibold text-slate-200">สีข้อความ</label>
                        <div class="flex items-center gap-3 mt-1">
                            <input type="color" id="elem-color" class="h-9 w-12 rounded border border-slate-500 bg-transparent cursor-pointer">
                            <input type="text" id="elem-color-hex" aria-label="รหัสสีข้อความ (Hex)" class="w-24 rounded border border-slate-500 bg-slate-700 text-white px-2 py-1.5 text-xs text-center font-mono">
                        </div>
                    </div>

                    <!-- ฟอนต์ที่เลือก -->
                    <div id="control-font-group">
                        <label for="elem-font" class="block text-xs font-semibold text-slate-200">ตระกูลฟอนต์ (Font Family)</label>
                        <select id="elem-font" class="mt-1 w-full rounded-lg border border-slate-500 bg-slate-700 text-white px-3 py-2 text-xs">
                            <option value="Sarabun">Sarabun (ทางการ)</option>
                            <option value="Charm">Charm (เขียนมือ/คลาสสิก)</option>
                            <option value="Mitr">Mitr (ร่วมสมัย/โมเดิร์น)</option>
                            <option value="Chakra Petch">Chakra Petch (กึ่งเทคโนโลยี)</option>
                            <option value="Sriracha">Sriracha (ลายมือน่ารัก)</option>
                        </select>
                    </div>

                    <!-- ความหนาอักษร -->
                    <div id="control-weight-group">
                        <label for="elem-weight" class="block text-xs font-semibold text-slate-200">ความหนาตัวอักษร</label>
                        <select id="elem-weight" class="mt-1 w-full rounded-lg border border-slate-500 bg-slate-700 text-white px-3 py-2 text-xs">
                            <option value="normal">ปกติ (400)</option>
                            <option value="500">ปานกลาง (500)</option>
                            <option value="bold">หนา (700)</option>
                            <option value="800">หนามาก (800)</option>
                        </select>
                    </div>

                    <!-- จัดตำแหน่งข้อความ -->
                    <fieldset id="control-align-group" class="border-0 p-0">
                        <legend class="block text-xs font-semibold text-slate-200">จัดตำแหน่งข้อความ</legend>
                        <div class="flex gap-1 mt-1">
                            <button type="button" data-align="left" aria-pressed="false" class="align-btn flex-1 min-h-[40px] rounded-lg border border-slate-500 bg-slate-700 text-white px-3 py-2 text-xs font-bold hover:bg-slate-600 transition-colors" onclick="setTextAlign('left')">
                                ◀ ซ้าย
                            </button>
                            <button type="button" data-align="center" aria-pressed="false" class="align-btn flex-1 min-h-[40px] rounded-lg border border-slate-500 bg-slate-700 text-white px-3 py-2 text-xs font-bold hover:bg-slate-600 transition-colors" onclick="setTextAlign('center')">
                                ◆ กลาง
                            </button>
                            <button type="button" data-align="right" aria-pressed="false" class="align-btn flex-1 min-h-[40px] rounded-lg border border-slate-500 bg-slate-700 text-white px-3 py-2 text-xs font-bold hover:bg-slate-600 transition-colors" onclick="setTextAlign('right')">
                                ▶ ขวา
                            </button>
                        </div>
                    </fieldset>
                </div>
            </div>

            <div class="rounded-lg border border-slate-700 bg-slate-900/40 p-4 space-y-4">
                <h2 class="text-sm font-bold text-white">ไฟล์รูปภาพหลัก</h2>
                <?php foreach ($assetFields as $field => $asset): ?>
                    <?php
                    $currentPath = (string) ($settings[$field] ?? '');
                    $currentUrl = certificate_renderer_asset_url($currentPath);
                    $choices = $existingImages[$field];
                    if ($currentPath !== '' && !isset($choices[$currentPath])) {
                        $choices = [$currentPath => 'ภาพที่บันทึกไว้'] + $choices;
                    }
                    $canvasId = match ($field) {
                        'background_image' => 'background',
                        'logo_image' => 'logo',
                        default => 'signature_image',
                    };
                    ?>
                    <fieldset class="certificate-asset-picker" data-asset-canvas-id="<?= e($canvasId) ?>">
                        <legend class="px-1 text-xs font-extrabold text-white"><?= e($asset['title']) ?></legend>
                        <div class="certificate-asset-current">
                            <img class="certificate-asset-thumb" alt="" data-asset-preview <?= $currentUrl === '' ? 'hidden' : 'src="' . e($currentUrl) . '"' ?>>
                            <p class="min-w-0 text-xs text-slate-200">
                                <span class="block font-bold">ตัวอย่างภาพที่เลือก</span>
                                <span class="block break-words" role="status" data-asset-status><?= e($choices[$currentPath] ?? 'ยังไม่ได้เลือกภาพ') ?></span>
                            </p>
                        </div>
                        <label class="text-xs font-bold text-slate-100" for="<?= e($field) ?>">อัปโหลด<?= e($asset['title']) ?>ใหม่</label>
                        <input id="<?= e($field) ?>" name="<?= e($field) ?>" type="file" accept="image/png,image/jpeg,image/webp" class="certificate-asset-file text-xs text-slate-200" aria-describedby="asset-hint-<?= e($field) ?>">
                        <p id="asset-hint-<?= e($field) ?>" class="text-xs leading-5 text-slate-300">PNG, JPG หรือ WEBP · <?= e($asset['hint']) ?></p>
                        <details class="certificate-asset-library">
                            <summary class="text-xs font-bold">เลือกจากคลัง<?= e($asset['title']) ?> (<?= count($choices) ?>)</summary>
                            <div class="certificate-asset-grid">
                                <label class="certificate-asset-choice is-empty text-xs">
                                    <input type="radio" name="existing_<?= e($field) ?>" value="" <?= $currentPath === '' ? 'checked' : '' ?>>
                                    <span>ไม่ใช้ภาพ</span>
                                </label>
                                <?php foreach ($choices as $path => $name): ?>
                                    <?php $choiceUrl = certificate_renderer_asset_url((string) $path); ?>
                                    <label class="certificate-asset-choice text-xs">
                                        <input type="radio" name="existing_<?= e($field) ?>" value="<?= e((string) $path) ?>" data-asset-url="<?= e($choiceUrl) ?>" data-asset-name="<?= e($name) ?>" <?= $currentPath === $path ? 'checked' : '' ?>>
                                        <img class="certificate-asset-thumb" src="<?= e($choiceUrl) ?>" alt="" loading="lazy" decoding="async">
                                        <span class="truncate" title="<?= e($name) ?>"><?= e($name) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <?php if (!$choices): ?><p class="mt-2 text-xs text-slate-300">ยังไม่มีรูปในคลังประเภทนี้</p><?php endif; ?>
                        </details>
                    </fieldset>
                <?php endforeach; ?>
            </div>

            <!-- ข้อความรับรองและฟิลด์ซิงค์ฐานข้อมูลเริ่มต้น -->
            <div class="rounded-lg border border-slate-700 bg-slate-900/40 p-4 space-y-4">
                <h2 class="text-sm font-bold text-white flex items-center gap-2">
                    <span aria-hidden="true">📝</span> ข้อความพื้นฐาน (เพื่อจัดเก็บในระบบ)
                </h2>
                <div class="space-y-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-200" for="title_text">หัวข้อเกียรติบัตร</label>
                        <textarea id="title_text" name="title_text" rows="2" class="mt-1 w-full rounded-lg border border-slate-500 bg-slate-700 text-white px-3 py-2 text-xs" oninput="syncCanvasText('title','title_text',this.value)"><?= e($settings['title_text'] ?? '') ?></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-200" for="body_text">ข้อความคำรับรอง</label>
                        <textarea id="body_text" name="body_text" rows="3" class="mt-1 w-full rounded-lg border border-slate-500 bg-slate-700 text-white px-3 py-2 text-xs" oninput="syncCanvasText('body','body_text',this.value)"><?= e($settings['body_text'] ?? '') ?></textarea>
                        <p class="text-[11px] text-slate-300 mt-1">ใช้ตัวแปรได้: {{name}} (ผู้รับ), {{course}} (<?= $isPublicQuizDesigner ? 'ชื่อแบบทดสอบ' : 'วิชา' ?>), {{code}} (รหัสเกียรติบัตร), {{date}} (วันที่)</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-200" for="signature_name">ชื่อผู้ลงนาม</label>
                        <textarea id="signature_name" name="signature_name" rows="2" class="mt-1 w-full rounded-lg border border-slate-500 bg-slate-700 text-white px-3 py-2 text-xs" oninput="syncCanvasText('signature','signature_name',this.value)"><?= e($settings['signature_name'] ?? '') ?></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-200" for="issuer_name">หน่วยงานที่ออกให้</label>
                        <textarea id="issuer_name" name="issuer_name" rows="2" class="mt-1 w-full rounded-lg border border-slate-500 bg-slate-700 text-white px-3 py-2 text-xs" oninput="syncCanvasText('issuer','issuer_name',this.value)"><?= e($settings['issuer_name'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>

            <!-- ปุ่มบันทึกข้อมูลหลักสูตร -->
            <button type="submit" class="w-full min-h-[44px] rounded-lg bg-teal-600 hover:bg-teal-700 px-4 py-3 text-sm font-bold text-white shadow-lg flex items-center justify-center gap-2 transition-colors">
                💾 <?= $isPublicQuizDesigner ? 'บันทึกแม่แบบเฉพาะแบบทดสอบ' : 'บันทึกแบบเกียรติบัตรลงระบบ' ?>
            </button>
        </form>
    </div>

    <!-- ส่วนขวา: พื้นที่ Canvas ออกแบบในกระดาษ A4 Landscape -->
    <div class="flex-1 p-4 sm:p-6 flex flex-col items-center justify-center min-w-0">
        <!-- แถบปุ่มควบคุมรวดเร็ว (Toolbar) -->
        <div class="w-full max-w-5xl mb-4 flex flex-wrap gap-2 items-center justify-between">
            <div class="flex flex-wrap gap-2">
                <button type="button" onclick="addCustomTextBox()" class="min-h-[40px] rounded-lg bg-teal-600/20 text-teal-200 border border-teal-500/40 px-3 py-2 text-xs font-bold hover:bg-teal-600/30 flex items-center gap-1.5 transition-colors">
                    ➕ เพิ่มข้อความ
                </button>
                <button type="button" onclick="triggerCustomImageUpload()" class="min-h-[40px] rounded-lg bg-teal-600/20 text-teal-200 border border-teal-500/40 px-3 py-2 text-xs font-bold hover:bg-teal-600/30 flex items-center gap-1.5 transition-colors">
                    🖼️ เพิ่มรูปภาพอิสระ
                </button>
                <input type="file" id="custom-image-input" accept="image/png,image/jpeg,image/webp" class="hidden" onchange="handleCustomImageUpload(event)">
                <button type="button" id="btn-undo-cert" onclick="undoCertificateChange()" class="min-h-[40px] rounded-lg bg-slate-700 text-slate-100 border border-slate-500 px-3 py-2 text-xs font-bold hover:bg-slate-600 flex items-center gap-1.5 transition-colors disabled:opacity-50 disabled:cursor-not-allowed" disabled title="เลิกทำ (Ctrl+Z)">
                    ↩ เลิกทำ
                </button>
                <button type="button" id="btn-delete-elem" onclick="deleteSelectedElement()" class="min-h-[40px] rounded-lg bg-red-950/50 text-red-300 border border-red-500/30 px-3 py-2 text-xs font-bold hover:bg-red-900/40 flex items-center gap-1.5 transition-colors disabled:opacity-50 disabled:cursor-not-allowed" disabled>
                    🗑️ ลบองค์ประกอบ
                </button>
            </div>

            <div class="flex flex-wrap gap-2">
                <button type="button" onclick="exportAsPNG()" class="min-h-[40px] rounded-lg bg-slate-700 hover:bg-slate-600 border border-slate-500 px-3 py-2 text-xs font-bold text-white flex items-center gap-1.5 transition-colors">
                    🖼️ ดาวน์โหลด PNG
                </button>
                <button type="button" onclick="exportAsPDF()" class="min-h-[40px] rounded-lg bg-gradient-to-r from-teal-600 to-emerald-600 hover:from-teal-700 hover:to-emerald-700 px-4 py-2 text-xs font-bold text-white flex items-center gap-1.5 transition-colors shadow-md">
                    📄 ส่งออก PDF (A4)
                </button>
            </div>
        </div>

        <!-- หน้าต่าง Canvas สำหรับลากวาง ออกแบบด้วยอัตราส่วนทองคำ A4 แนวนอน (1.414:1) -->
        <div id="canvas-container" class="canvas-container p-4 sm:p-6 rounded-2xl w-full max-w-5xl border border-slate-700">
            <div id="canvas-scale-stage" class="canvas-scale-stage">
                <div id="canvas-scale-wrapper" class="canvas-scale-wrapper">
                    <?php render_certificate_canvas($settings, $sampleAttempt, [
                        'id' => 'certificate-preview',
                        'interactive' => true,
                        'canvas_classes' => 'a4-canvas shrink-0 select-none rounded-lg',
                    ]); ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script type="application/json" id="cert-designer-config"><?= json_encode([
    'subjectTitle' => $certificateSubjectTitle,
    'sampleName' => (string) $sampleAttempt['learner_name'],
    'sampleCourse' => (string) $sampleAttempt['course_title'],
    'sampleCode' => (string) $sampleAttempt['certificate_code'],
    'sampleDate' => certificate_issue_date($sampleAttempt),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script defer src="<?= e(app_base_url()) ?>/assets/js/admin-certificate-designer.js?v=<?= is_file(__DIR__ . '/../assets/js/admin-certificate-designer.js') ? filemtime(__DIR__ . '/../assets/js/admin-certificate-designer.js') : time() ?>"></script>

<?php render_footer(); ?>
