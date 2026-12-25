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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $course) {
    try {
        require_valid_csrf_token();
        if ((string) ($_POST['certificate_action'] ?? '') === 'copy_layout') {
            if ($isPublicQuizDesigner) {
                copy_course_certificate_to_public_quiz((int) ($_POST['layout_source_course_id'] ?? 0), $shareId);
                flash('คัดลอกรูปแบบ ภาพ และตำแหน่งจากหลักสูตรแล้ว โดยคงข้อความรับรองของแบบทดสอบนี้ไว้');
            } else {
                copy_certificate_layout_positions((int) ($_POST['layout_source_course_id'] ?? 0), (int) $course['id']);
                flash('นำตำแหน่งจากหลักสูตรต้นแบบมาใช้เรียบร้อยแล้ว สามารถปรับเพิ่มเติมได้ทันที');
            }
        } else {
            if ($isPublicQuizDesigner) {
                save_public_quiz_certificate_settings($shareId, $_POST);
                flash('บันทึกแม่แบบเกียรติบัตรเฉพาะแบบทดสอบเรียบร้อยแล้ว');
            } else {
                save_certificate_settings((int) $course['id'], $_POST);
                flash('บันทึกการตั้งค่าเกียรติบัตรเรียบร้อยแล้ว');
            }
        }
        redirect('certificate_settings.php?' . $designerQuery);
    } catch (Throwable $exception) {
        flash($exception->getMessage(), 'error');
        redirect('certificate_settings.php?' . $designerQuery);
    }
}

$settings = $course
    ? ($isPublicQuizDesigner ? get_public_quiz_certificate_settings($shareId) : get_certificate_settings((int) $course['id']))
    : [];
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

<script>
// โมดูลหลักสำหรับจัดตำแหน่ง ลากขยาย หมุน และส่งออกเกียรติบัตร
(() => {
    const preview = document.getElementById('certificate-preview');
    const positionsInput = document.getElementById('positions');
    const settingsForm = document.getElementById('settings-form');
    const canvasContainer = document.getElementById('canvas-container');
    const canvasStage = document.getElementById('canvas-scale-stage');
    const canvasWrapper = document.getElementById('canvas-scale-wrapper');
    const undoBtn = document.getElementById('btn-undo-cert');
    const courseSelect = document.getElementById('course_id');
    if (!preview || !positionsInput) return;

    // โหลดตำแหน่งและพารามิเตอร์เริ่มต้นจากฐานข้อมูล
    let positions = JSON.parse(positionsInput.value || '{}');
    let canvasScale = 1;
    let isDirty = false;
    const undoStack = [];
    const MAX_UNDO = 40;

    const fitCanvasViewport = () => {
        if (!canvasContainer || !canvasStage || !canvasWrapper) return;
        const style = window.getComputedStyle(canvasContainer);
        const padX = (parseFloat(style.paddingLeft) || 0) + (parseFloat(style.paddingRight) || 0);
        const availableWidth = Math.max(260, canvasContainer.clientWidth - padX);
        canvasScale = Math.min(1, availableWidth / 1024);
        canvasWrapper.style.transform = `scale(${canvasScale})`;
        canvasStage.style.width = `${Math.round(1024 * canvasScale)}px`;
        canvasStage.style.height = `${Math.round(724 * canvasScale)}px`;
    };
    fitCanvasViewport();
    if (canvasContainer && typeof ResizeObserver !== 'undefined') {
        new ResizeObserver(fitCanvasViewport).observe(canvasContainer);
    } else {
        window.addEventListener('resize', fitCanvasViewport);
    }

    const syncUndoButton = () => {
        if (undoBtn) undoBtn.disabled = undoStack.length === 0;
    };

    const pushUndoSnapshot = () => {
        const snapshot = JSON.stringify(positions);
        if (undoStack.length && undoStack[undoStack.length - 1] === snapshot) return;
        undoStack.push(snapshot);
        if (undoStack.length > MAX_UNDO) undoStack.shift();
        syncUndoButton();
    };

    const markDirty = () => {
        isDirty = true;
    };

    settingsForm?.addEventListener('submit', () => {
        isDirty = false;
    });
    settingsForm?.addEventListener('input', (event) => {
        if (event.target && event.target.id !== 'course_id' && event.target.id !== 'layout_source_course_id') {
            markDirty();
        }
    });
    window.addEventListener('beforeunload', (event) => {
        if (!isDirty) return;
        event.preventDefault();
        event.returnValue = '';
    });

    if (courseSelect) {
        let previousCourseId = courseSelect.value;
        courseSelect.addEventListener('change', () => {
            if (isDirty && !confirm('มีการแก้ไขเกียรติบัตรที่ยังไม่บันทึก ต้องการเปลี่ยนหลักสูตรและทิ้งการแก้ไขนี้หรือไม่?')) {
                courseSelect.value = previousCourseId;
                return;
            }
            isDirty = false;
            previousCourseId = courseSelect.value;
            window.location.href = '?course_id=' + encodeURIComponent(courseSelect.value);
        });
    }

    // เก็บรายการสถานะปัจจุบัน
    let selectedElement = null;
    let isInteracting = false;
    let interactionType = null; // 'drag', 'resize', 'rotate'
    let activeHandle = null;

    // ข้อมูลพารามิเตอร์การเริ่มต้นลากขยาย
    let startPointerX = 0;
    let startPointerY = 0;
    let startElemX = 0;
    let startElemY = 0;
    let startElemW = 0;
    let startElemH = 0;
    let startFontSize = 16;
    let startRotation = 0;
    let startDistance = 0;
    let startImageAspectRatio = 1;
    const MAX_IMAGE_WIDTH = 1500;
    const MAX_IMAGE_HEIGHT = 1500;

    // ฟังก์ชันอัปเดตสัญกรณ์พิกัด JSON ใน hidden input เพื่อเตรียมส่งบันทึกฐานข้อมูล
    const saveAllPositions = (dirty = true) => {
        positionsInput.value = JSON.stringify(positions);
        if (dirty) markDirty();
    };

    const applyPositionsToDom = () => {
        Object.entries(positions).forEach(([id, st]) => {
            const elem = preview.querySelector(`[data-id="${CSS.escape(id)}"]`);
            if (!elem || !st || typeof st !== 'object') return;
            if (typeof st.x === 'number') elem.style.left = `${st.x}%`;
            if (typeof st.y === 'number') elem.style.top = `${st.y}%`;
            if (typeof st.w === 'number') elem.style.width = `${st.w}px`;
            if (typeof st.h === 'number') elem.style.height = `${st.h}px`;
            if (typeof st.fontSize === 'number') elem.style.fontSize = `${st.fontSize}px`;
            if (typeof st.rotate === 'number') elem.style.transform = `translate(-50%, -50%) rotate(${st.rotate}deg)`;
            if (typeof st.color === 'string') elem.style.color = st.color;
            if (typeof st.fontFamily === 'string') elem.style.fontFamily = st.fontFamily;
            if (typeof st.fontWeight === 'string') elem.style.fontWeight = st.fontWeight;
            if (typeof st.textAlign === 'string') elem.style.textAlign = st.textAlign;
            if (typeof st.text === 'string') {
                const span = elem.querySelector('.editable-content') || elem.querySelector('span');
                if (span) span.textContent = st.text;
            }
        });
        if (selectedElement && preview.contains(selectedElement)) {
            showInspector(selectedElement);
        } else {
            selectElement(null);
        }
    };

    window.undoCertificateChange = () => {
        if (!undoStack.length) return;
        const snapshot = undoStack.pop();
        try {
            positions = JSON.parse(snapshot);
            positionsInput.value = snapshot;
            applyPositionsToDom();
            syncUndoButton();
        } catch (err) {
            // Ignore malformed history entry.
        }
    };

    document.addEventListener('keydown', (event) => {
        if ((event.metaKey || event.ctrlKey) && !event.shiftKey && event.key.toLowerCase() === 'z') {
            const active = document.activeElement;
            if (active && (active.tagName === 'INPUT' || active.tagName === 'TEXTAREA' || active.isContentEditable)) return;
            if (undoStack.length) {
                event.preventDefault();
                window.undoCertificateChange();
            }
        }
    });

    // ค้นหาหรือระบุข้อมูลพิกัดในหน่วยร้อยละ (Percentage) ของกระดาษ A4
    const setElementPositionState = (id, x, y, w = null, h = null, fontSize = null, rotate = null, extraProps = {}) => {
        if (!positions[id]) positions[id] = { x: 50, y: 50 };
        positions[id].x = Math.round(x * 100) / 100;
        positions[id].y = Math.round(y * 100) / 100;
        if (w !== null) positions[id].w = Math.round(w);
        if (h !== null) positions[id].h = Math.round(h);
        if (fontSize !== null) positions[id].fontSize = Math.round(fontSize);
        if (rotate !== null) positions[id].rotate = Math.round(rotate);
        
        // บันทึกฟิลด์เสริมสำหรับส่วนข้อความอิสระ (Custom Elements)
        Object.assign(positions[id], extraProps);
        saveAllPositions();
    };

    const getImageAspectRatio = (elem) => {
        const img = elem.querySelector('img');
        if (img && img.naturalWidth && img.naturalHeight) {
            return img.naturalWidth / img.naturalHeight;
        }

        const width = elem.offsetWidth;
        const height = elem.offsetHeight;
        return width > 0 && height > 0 ? width / height : 1;
    };

    const resizeImageElement = (elem, width, aspectRatio = null) => {
        const safeWidth = Math.max(10, Math.min(MAX_IMAGE_WIDTH, width));
        const ratio = aspectRatio || getImageAspectRatio(elem);
        const safeHeight = Math.max(10, Math.round(safeWidth / (ratio || 1)));
        elem.style.width = `${safeWidth}px`;
        elem.style.height = `${safeHeight}px`;
        return { width: safeWidth, height: safeHeight };
    };

    const resizeBackgroundElement = (elem, width, height) => {
        const safeWidth = Math.max(10, Math.min(MAX_IMAGE_WIDTH, width));
        const safeHeight = Math.max(10, Math.min(MAX_IMAGE_HEIGHT, height));
        elem.style.width = `${safeWidth}px`;
        elem.style.height = `${safeHeight}px`;
        return { width: safeWidth, height: safeHeight };
    };

    // เลือกองค์ประกอบเพื่อแสดงแฮนเดิลและแผงควบคุม Inspector ปรับเปลี่ยน
    const selectElement = (elem) => {
        if (selectedElement) {
            selectedElement.classList.remove('selected-active');
            selectedElement.classList.remove('is-editing-text');
        }
        selectedElement = elem;
        
        if (elem) {
            elem.classList.add('selected-active');
            document.getElementById('btn-delete-elem').removeAttribute('disabled');
            showInspector(elem);
        } else {
            document.getElementById('btn-delete-elem').setAttribute('disabled', 'true');
            hideInspector();
        }
    };

    // การเปิดใช้แผงควบคุม Inspector ด้านข้างดึงข้อมูลขององค์ประกอบมาแก้ไข
    const showInspector = (elem) => {
        const id = elem.dataset.id;
        const state = positions[id] || { x: 50, y: 50, rotate: 0 };
        
        document.getElementById('inspector-empty').classList.add('hidden');
        const controls = document.getElementById('inspector-controls');
        controls.classList.remove('hidden');

        // ตรวจสอบชนิดประเภทองค์ประกอบ (ข้อความ หรือ รูปภาพ)
        const isText = elem.querySelector('[contenteditable="true"]') || elem.classList.contains('cert-title') || elem.classList.contains('cert-name') || elem.classList.contains('cert-body') || elem.classList.contains('cert-course') || elem.classList.contains('cert-signature') || elem.classList.contains('cert-issuer') || elem.classList.contains('cert-code') || elem.classList.contains('cert-custom-text');
        
        if (isText) {
            document.getElementById('control-background-height-group').classList.add('hidden');
            document.getElementById('control-text-group').classList.remove('hidden');
            document.getElementById('control-color-group').classList.remove('hidden');
            document.getElementById('control-font-group').classList.remove('hidden');
            document.getElementById('control-weight-group').classList.remove('hidden');
            document.getElementById('size-label').textContent = 'ขนาดตัวอักษร';
            
            const editableTextSpan = elem.querySelector('.editable-content') || elem.querySelector('span');
            document.getElementById('elem-text').value = editableTextSpan ? editableTextSpan.innerText.trim() : elem.innerText.trim();
            
            // ขนาดฟอนต์
            const currentFS = parseFloat(window.getComputedStyle(elem).fontSize);
            document.getElementById('elem-size').min = "8";
            document.getElementById('elem-size').max = "100";
            document.getElementById('elem-size').value = state.fontSize || currentFS;
            document.getElementById('elem-size-val').textContent = (state.fontSize || Math.round(currentFS)) + 'px';

            // สีตัวอักษร
            const rgbColor = window.getComputedStyle(elem).color;
            const hexColor = rgbToHex(rgbColor) || '#475569';
            document.getElementById('elem-color').value = state.color || hexColor;
            document.getElementById('elem-color-hex').value = state.color || hexColor;

            // ตระกูลฟอนต์
            const fontFamily = (state.fontFamily || 'Sarabun').replace(/['"]/g, '');
            document.getElementById('elem-font').value = fontFamily;
            
            // ความหนา
            document.getElementById('elem-weight').value = state.fontWeight || 'normal';

            // จัดตำแหน่งข้อความ
            document.getElementById('control-align-group').classList.remove('hidden');
            const currentAlign = state.textAlign || elem.style.textAlign || 'center';
            highlightAlignButton(currentAlign);
        } else {
            // หากเป็นกรณีรูปภาพ เช่น โลโก้, ลายเซ็น หรือรูปภาพอิสระ
            document.getElementById('control-text-group').classList.add('hidden');
            document.getElementById('control-color-group').classList.add('hidden');
            document.getElementById('control-font-group').classList.add('hidden');
            document.getElementById('control-weight-group').classList.add('hidden');
            document.getElementById('control-align-group').classList.add('hidden');
            document.getElementById('size-label').textContent = id === 'background'
                ? 'ความกว้างรูปพื้นหลัง'
                : 'ขนาดรูปภาพ (กว้าง)';
            
            const currentW = elem.offsetWidth;
            document.getElementById('elem-size').min = "10";
            document.getElementById('elem-size').max = String(MAX_IMAGE_WIDTH);
            document.getElementById('elem-size').value = state.w || currentW;
            document.getElementById('elem-size-val').textContent = (state.w || currentW) + 'px';

            const backgroundHeightGroup = document.getElementById('control-background-height-group');
            if (id === 'background') {
                const currentH = elem.offsetHeight;
                backgroundHeightGroup.classList.remove('hidden');
                document.getElementById('elem-background-height').max = String(MAX_IMAGE_HEIGHT);
                document.getElementById('elem-background-height').value = state.h || currentH;
                document.getElementById('elem-background-height-val').textContent = (state.h || currentH) + 'px';
            } else {
                backgroundHeightGroup.classList.add('hidden');
            }
        }

        // องศาการหมุน และพิกัด X / Y
        document.getElementById('elem-rotate').value = state.rotate || 0;
        document.getElementById('elem-rotate-val').textContent = (state.rotate || 0) + '°';
        const elemXInput = document.getElementById('elem-x');
        const elemYInput = document.getElementById('elem-y');
        if (elemXInput) elemXInput.value = String(typeof state.x === 'number' ? state.x : (parseFloat(elem.style.left) || 50));
        if (elemYInput) elemYInput.value = String(typeof state.y === 'number' ? state.y : (parseFloat(elem.style.top) || 50));
    };

    const hideInspector = () => {
        document.getElementById('inspector-empty').classList.remove('hidden');
        document.getElementById('inspector-controls').classList.add('hidden');
    };

    // ฟังก์ชันแปลงค่าสีจาก RGB เป็น Hex
    const rgbToHex = (rgb) => {
        const result = rgb.match(/\d+/g);
        if (!result || result.length < 3) return null;
        return "#" + ((1 << 24) + (parseInt(result[0]) << 16) + (parseInt(result[1]) << 8) + parseInt(result[2])).toString(16).slice(1);
    };

    // เชื่อมต่อ Event Listener ในแผงควบคุม Inspector เพื่อปรับองค์ประกอบแบบเรียลไทม์
    document.getElementById('elem-text').addEventListener('input', (e) => {
        if (!selectedElement) return;
        const text = e.target.value;
        const targetSpan = selectedElement.querySelector('.editable-content') || selectedElement.querySelector('span') || selectedElement;
        targetSpan.textContent = text;
        
        const id = selectedElement.dataset.id;
        if (!positions[id]) positions[id] = { x: 50, y: 50 };
        positions[id].text = text;
        saveAllPositions();

        // ซิงค์ข้อมูลกับฟอร์มหลักสูตรพื้นฐานที่อยู่ทางซ้ายมือเพื่อให้ซิงค์เข้าฟิลด์ DB หลัก
        const syncId = targetSpan.dataset.sync;
        if (syncId) {
            const formInput = document.getElementById(syncId);
            if (formInput) formInput.value = text;
        }
    });

    document.getElementById('elem-size').addEventListener('input', (e) => {
        if (!selectedElement) return;
        const val = parseInt(e.target.value);
        document.getElementById('elem-size-val').textContent = val + 'px';
        
        const id = selectedElement.dataset.id;
        const isText = selectedElement.querySelector('[contenteditable="true"]') || selectedElement.classList.contains('cert-title') || selectedElement.classList.contains('cert-name') || selectedElement.classList.contains('cert-body') || selectedElement.classList.contains('cert-course') || selectedElement.classList.contains('cert-signature') || selectedElement.classList.contains('cert-issuer') || selectedElement.classList.contains('cert-code') || selectedElement.classList.contains('cert-custom-text');
        
        if (isText) {
            selectedElement.style.fontSize = val + 'px';
            if (!positions[id]) positions[id] = { x: 50, y: 50 };
            positions[id].fontSize = val;
        } else if (id === 'background') {
            const state = positions.background || { x: 50, y: 50 };
            const size = resizeBackgroundElement(
                selectedElement,
                val,
                state.h || selectedElement.offsetHeight
            );
            positions.background = {
                ...state,
                w: size.width,
                h: size.height,
            };
        } else {
            const size = resizeImageElement(selectedElement, val);
            if (!positions[id]) positions[id] = { x: 50, y: 50 };
            positions[id].w = size.width;
            positions[id].h = size.height;
        }
        saveAllPositions();
    });

    document.getElementById('elem-background-height').addEventListener('input', (e) => {
        if (!selectedElement || selectedElement.dataset.id !== 'background') return;
        const height = Math.max(10, Math.min(MAX_IMAGE_HEIGHT, parseInt(e.target.value)));
        const state = positions.background || { x: 50, y: 50, w: selectedElement.offsetWidth };

        selectedElement.style.height = `${height}px`;
        positions.background = {
            ...state,
            h: height,
        };
        document.getElementById('elem-background-height-val').textContent = height + 'px';
        saveAllPositions();
    });

    document.getElementById('elem-rotate').addEventListener('input', (e) => {
        if (!selectedElement) return;
        const val = parseInt(e.target.value);
        document.getElementById('elem-rotate-val').textContent = val + '°';
        
        const id = selectedElement.dataset.id;
        if (!positions[id]) positions[id] = { x: 50, y: 50 };
        positions[id].rotate = val;
        
        selectedElement.style.transform = `translate(-50%, -50%) rotate(${val}deg)`;
        saveAllPositions();
    });

    document.getElementById('elem-color').addEventListener('input', (e) => {
        if (!selectedElement) return;
        const color = e.target.value;
        document.getElementById('elem-color-hex').value = color;
        selectedElement.style.color = color;
        
        const id = selectedElement.dataset.id;
        if (!positions[id]) positions[id] = { x: 50, y: 50 };
        positions[id].color = color;
        saveAllPositions();
    });

    document.getElementById('elem-color-hex').addEventListener('input', (e) => {
        if (!selectedElement) return;
        const color = e.target.value;
        if (/^#[0-9A-F]{6}$/i.test(color)) {
            document.getElementById('elem-color').value = color;
            selectedElement.style.color = color;
            
            const id = selectedElement.dataset.id;
            if (!positions[id]) positions[id] = { x: 50, y: 50 };
            positions[id].color = color;
            saveAllPositions();
        }
    });

    document.getElementById('elem-font').addEventListener('change', (e) => {
        if (!selectedElement) return;
        const font = e.target.value;
        selectedElement.style.fontFamily = font;
        
        const id = selectedElement.dataset.id;
        if (!positions[id]) positions[id] = { x: 50, y: 50 };
        positions[id].fontFamily = font;
        saveAllPositions();
    });

    document.getElementById('elem-weight').addEventListener('change', (e) => {
        if (!selectedElement) return;
        const weight = e.target.value;
        selectedElement.style.fontWeight = weight;
        
        const id = selectedElement.dataset.id;
        if (!positions[id]) positions[id] = { x: 50, y: 50 };
        positions[id].fontWeight = weight;
        saveAllPositions();
    });

    document.getElementById('elem-x')?.addEventListener('input', (e) => {
        if (!selectedElement) return;
        const val = Math.max(0, Math.min(100, parseFloat(e.target.value) || 0));
        const id = selectedElement.dataset.id;
        const state = positions[id] || { x: 50, y: 50 };
        selectedElement.style.left = `${val}%`;
        setElementPositionState(id, val, state.y ?? 50, state.w ?? null, state.h ?? null, state.fontSize ?? null, state.rotate ?? null);
    });
    document.getElementById('elem-y')?.addEventListener('input', (e) => {
        if (!selectedElement) return;
        const val = Math.max(0, Math.min(100, parseFloat(e.target.value) || 0));
        const id = selectedElement.dataset.id;
        const state = positions[id] || { x: 50, y: 50 };
        selectedElement.style.top = `${val}%`;
        setElementPositionState(id, state.x ?? 50, val, state.w ?? null, state.h ?? null, state.fontSize ?? null, state.rotate ?? null);
    });

    // จัดตำแหน่งข้อความ (ซ้าย กลาง ขวา)
    const highlightAlignButton = (align) => {
        document.querySelectorAll('.align-btn').forEach(btn => {
            const isMatch = btn.dataset.align === align;
            btn.setAttribute('aria-pressed', isMatch ? 'true' : 'false');
            if (isMatch) {
                btn.classList.remove('bg-slate-700');
                btn.classList.add('bg-teal-600', 'border-teal-500');
            } else {
                btn.classList.remove('bg-teal-600', 'border-teal-500');
                btn.classList.add('bg-slate-700');
            }
        });
    };

    window.setTextAlign = (align) => {
        if (!selectedElement) return;
        pushUndoSnapshot();
        selectedElement.style.textAlign = align;
        
        const id = selectedElement.dataset.id;
        if (!positions[id]) positions[id] = { x: 50, y: 50 };
        positions[id].textAlign = align;
        
        saveAllPositions();
        highlightAlignButton(align);
    };

    // เริ่มต้นเปิดการตรวจจับ Event Pointer และคีย์บอร์ด สำหรับทุกองค์ประกอบ (Interactive Elements)
    const initElementEvents = (elem) => {
        elem.addEventListener('keydown', (e) => {
            if (elem.classList.contains('is-editing-text') && e.target.closest('[contenteditable="true"]')) {
                return;
            }
            const id = elem.dataset.id;
            const state = positions[id] || { x: parseFloat(elem.style.left) || 50, y: parseFloat(elem.style.top) || 50, rotate: 0 };
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                if (selectedElement === elem && e.key === 'Enter') {
                    const editable = elem.querySelector('[contenteditable="true"]');
                    if (editable) {
                        elem.classList.add('is-editing-text');
                        editable.focus();
                    }
                } else {
                    selectElement(elem);
                }
                return;
            }
            if (['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(e.key)) {
                e.preventDefault();
                selectElement(elem);
                pushUndoSnapshot();
                const step = e.shiftKey ? 2 : 0.5;
                let newX = typeof state.x === 'number' ? state.x : (parseFloat(elem.style.left) || 50);
                let newY = typeof state.y === 'number' ? state.y : (parseFloat(elem.style.top) || 50);
                if (e.key === 'ArrowLeft') newX = Math.max(0, newX - step);
                if (e.key === 'ArrowRight') newX = Math.min(100, newX + step);
                if (e.key === 'ArrowUp') newY = Math.max(0, newY - step);
                if (e.key === 'ArrowDown') newY = Math.min(100, newY + step);
                elem.style.left = `${newX}%`;
                elem.style.top = `${newY}%`;
                setElementPositionState(id, newX, newY, state.w ?? null, state.h ?? null, state.fontSize ?? null, state.rotate ?? null);
                showInspector(elem);
                return;
            }
            if ((e.key === 'Delete' || e.key === 'Backspace') && id && id.startsWith('custom_')) {
                e.preventDefault();
                if (confirm('ยืนยันลบองค์ประกอบนี้หรือไม่?')) {
                    deleteElementDirectly(id);
                }
            }
        });

        elem.addEventListener('pointerdown', (e) => {
            if (e.target.closest('[data-delete-element], .delete-badge')) {
                return;
            }
            if (elem.classList.contains('is-editing-text') && e.target.closest('[contenteditable="true"]')) {
                // ข้ามการลากเฉพาะตอนที่ผู้ใช้เปิดโหมดพิมพ์ข้อความด้วยการดับเบิลคลิกแล้ว
                return;
            }
            
            e.preventDefault();
            pushUndoSnapshot();
            selectElement(elem);
            isInteracting = true;
            try { elem.setPointerCapture(e.pointerId); } catch {}

            const rect = elem.getBoundingClientRect();
            const canvasRect = preview.getBoundingClientRect();
            const id = elem.dataset.id;
            const state = positions[id] || { x: 50, y: 50, rotate: 0 };

            startPointerX = e.clientX;
            startPointerY = e.clientY;
            startElemX = parseFloat(elem.style.left) || 50;
            startElemY = parseFloat(elem.style.top) || 50;
            startElemW = elem.offsetWidth;
            startElemH = elem.offsetHeight;
            startRotation = state.rotate || 0;
            startImageAspectRatio = getImageAspectRatio(elem);

            const handle = e.target.closest('.resize-handle');
            const rotateH = e.target.closest('.rotate-handle');

            if (handle) {
                // การขยายขนาด
                interactionType = 'resize';
                activeHandle = handle.dataset.handle;
                
                const style = window.getComputedStyle(elem);
                startFontSize = parseFloat(style.fontSize) || 16;
                
                // คำนวณระยะห่างแรกจากศูนย์กลางองค์ประกอบสำหรับการขยายแบบ Radial
                const centerX = rect.left + rect.width / 2;
                const centerY = rect.top + rect.height / 2;
                startDistance = Math.hypot(e.clientX - centerX, e.clientY - centerY);
            } else if (rotateH) {
                // การหมุนองศา
                interactionType = 'rotate';
            } else {
                // ลากย้ายพิกัดตำแหน่ง
                interactionType = 'drag';
                elem.style.cursor = 'grabbing';
            }
        });

        elem.addEventListener('pointermove', (e) => {
            if (!isInteracting || selectedElement !== elem) return;
            e.preventDefault();

            const canvasRect = preview.getBoundingClientRect();
            const id = elem.dataset.id;
            const state = positions[id] || { x: 50, y: 50, rotate: 0 };

            if (interactionType === 'drag') {
                const deltaX = ((e.clientX - startPointerX) / canvasRect.width) * 100;
                const deltaY = ((e.clientY - startPointerY) / canvasRect.height) * 100;
                const newX = Math.max(0, Math.min(100, startElemX + deltaX));
                const newY = Math.max(0, Math.min(100, startElemY + deltaY));
                
                elem.style.left = `${newX}%`;
                elem.style.top = `${newY}%`;
                setElementPositionState(id, newX, newY, state.w, state.h, state.fontSize, state.rotate);
                const elemXInput = document.getElementById('elem-x');
                const elemYInput = document.getElementById('elem-y');
                if (elemXInput) elemXInput.value = String(Math.round(newX * 100) / 100);
                if (elemYInput) elemYInput.value = String(Math.round(newY * 100) / 100);
            } else if (interactionType === 'resize') {
                if (id === 'background') {
                    const rotationRadians = startRotation * Math.PI / 180;
                    const scale = canvasScale || 1;
                    const pointerDeltaX = (e.clientX - startPointerX) / scale;
                    const pointerDeltaY = (e.clientY - startPointerY) / scale;
                    const localDeltaX = pointerDeltaX * Math.cos(rotationRadians) + pointerDeltaY * Math.sin(rotationRadians);
                    const localDeltaY = -pointerDeltaX * Math.sin(rotationRadians) + pointerDeltaY * Math.cos(rotationRadians);
                    const resizeLeft = activeHandle === 'left' || activeHandle === 'tl' || activeHandle === 'bl';
                    const resizeRight = activeHandle === 'right' || activeHandle === 'tr' || activeHandle === 'br';
                    const resizeTop = activeHandle === 'top' || activeHandle === 'tl' || activeHandle === 'tr';
                    const resizeBottom = activeHandle === 'bottom' || activeHandle === 'bl' || activeHandle === 'br';
                    const widthDirection = resizeLeft ? -1 : (resizeRight ? 1 : 0);
                    const heightDirection = resizeTop ? -1 : (resizeBottom ? 1 : 0);
                    const size = resizeBackgroundElement(
                        elem,
                        startElemW + (widthDirection * localDeltaX),
                        startElemH + (heightDirection * localDeltaY)
                    );
                    const centerShiftLocalX = widthDirection * (size.width - startElemW) / 2;
                    const centerShiftLocalY = heightDirection * (size.height - startElemH) / 2;
                    const centerShiftX = centerShiftLocalX * Math.cos(rotationRadians) - centerShiftLocalY * Math.sin(rotationRadians);
                    const centerShiftY = centerShiftLocalX * Math.sin(rotationRadians) + centerShiftLocalY * Math.cos(rotationRadians);
                    const newX = Math.max(0, Math.min(100, startElemX + (centerShiftX / canvasRect.width) * 100));
                    const newY = Math.max(0, Math.min(100, startElemY + (centerShiftY / canvasRect.height) * 100));

                    elem.style.left = `${newX}%`;
                    elem.style.top = `${newY}%`;
                    setElementPositionState(id, newX, newY, size.width, size.height, null, state.rotate);
                    document.getElementById('elem-size').value = Math.round(size.width);
                    document.getElementById('elem-size-val').textContent = Math.round(size.width) + 'px';
                    document.getElementById('elem-background-height').value = Math.round(size.height);
                    document.getElementById('elem-background-height-val').textContent = Math.round(size.height) + 'px';
                    return;
                }

                const rect = elem.getBoundingClientRect();
                const centerX = rect.left + rect.width / 2;
                const centerY = rect.top + rect.height / 2;
                const currentDistance = Math.hypot(e.clientX - centerX, e.clientY - centerY);
                
                // คำนวณอัตราส่วนการขยาย
                const ratio = currentDistance / (startDistance || 1);
                const isText = elem.querySelector('[contenteditable="true"]') || elem.classList.contains('cert-title') || elem.classList.contains('cert-name') || elem.classList.contains('cert-body') || elem.classList.contains('cert-course') || elem.classList.contains('cert-signature') || elem.classList.contains('cert-issuer') || elem.classList.contains('cert-code') || elem.classList.contains('cert-custom-text');

                if (isText) {
                    const newFS = Math.max(8, Math.min(150, startFontSize * ratio));
                    elem.style.fontSize = `${newFS}px`;
                    setElementPositionState(id, state.x, state.y, null, null, newFS, state.rotate);
                    document.getElementById('elem-size').value = Math.round(newFS);
                    document.getElementById('elem-size-val').textContent = Math.round(newFS) + 'px';
                } else {
                    const newW = Math.max(10, Math.min(MAX_IMAGE_WIDTH, startElemW * ratio));
                    const size = resizeImageElement(elem, newW, startImageAspectRatio);
                    setElementPositionState(id, state.x, state.y, size.width, size.height, null, state.rotate);
                    document.getElementById('elem-size').value = Math.round(size.width);
                    document.getElementById('elem-size-val').textContent = Math.round(size.width) + 'px';
                }
            } else if (interactionType === 'rotate') {
                const rect = elem.getBoundingClientRect();
                const centerX = rect.left + rect.width / 2;
                const centerY = rect.top + rect.height / 2;
                const angle = Math.atan2(e.clientY - centerY, e.clientX - centerX);
                
                // แปลงเป็นองศา (+90 เป็นค่าชดเชยหัวลูกศรดึงด้านบน)
                let deg = angle * (180 / Math.PI) + 90;
                if (deg < 0) deg += 360;
                deg = Math.round(deg % 360);

                elem.style.transform = `translate(-50%, -50%) rotate(${deg}deg)`;
                setElementPositionState(id, state.x, state.y, state.w, state.h, state.fontSize, deg);
                document.getElementById('elem-rotate').value = deg;
                document.getElementById('elem-rotate-val').textContent = deg + '°';
            }
        });

        const stopInteraction = (e) => {
            if (!isInteracting || selectedElement !== elem) return;
            elem.releasePointerCapture(e.pointerId);
            isInteracting = false;
            elem.style.cursor = 'move';
            saveAllPositions();
        };

        elem.addEventListener('pointerup', stopInteraction);
        elem.addEventListener('pointercancel', stopInteraction);

        // ซิงค์ข้อความเมื่อพิมพ์แก้ไขแบบ Inline (contenteditable="true")
        const editableSpan = elem.querySelector('[contenteditable="true"]');
        if (editableSpan) {
            elem.addEventListener('dblclick', (e) => {
                if (e.target.closest('.resize-handle, .rotate-handle, .delete-badge')) {
                    return;
                }
                e.preventDefault();
                e.stopPropagation();
                selectElement(elem);
                elem.classList.add('is-editing-text');
                editableSpan.focus();

                const selection = window.getSelection();
                if (selection) {
                    const range = document.createRange();
                    range.selectNodeContents(editableSpan);
                    range.collapse(false);
                    selection.removeAllRanges();
                    selection.addRange(range);
                }
            });
            editableSpan.addEventListener('blur', () => {
                elem.classList.remove('is-editing-text');
            });
            editableSpan.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') {
                    editableSpan.blur();
                }
            });
            editableSpan.addEventListener('input', () => {
                const text = editableSpan.innerText;
                const id = elem.dataset.id;
                if (!positions[id]) positions[id] = { x: 50, y: 50 };
                positions[id].text = text;
                saveAllPositions();
                
                // ซิงค์กับฟิลด์ข้างซ้าย
                const syncField = editableSpan.dataset.sync;
                if (syncField) {
                    const inputElem = document.getElementById(syncField);
                    if (inputElem) inputElem.value = text;
                }
            });
        }
    };

    // ทำการผูกอีเวนต์เริ่มต้นกับทุกองค์ประกอบที่มีอยู่
    preview.querySelectorAll('.interactive-element').forEach(initElementEvents);

    // ปลดตัวเลือกออกเมื่อคลิกพื้นที่ว่างของ Canvas
    preview.addEventListener('pointerdown', (e) => {
        if (e.target === preview || e.target.id === 'certificate-border') {
            selectElement(null);
        }
    });

    // Delegated delete handler for custom elements (CSP-safe, no inline onclick)
    preview.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-delete-element]');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        const id = btn.dataset.deleteElement;
        if (id && confirm('ยืนยันลบองค์ประกอบนี้หรือไม่?')) {
            deleteElementDirectly(id);
        }
    });

    const appendHandlesToElement = (elem, id) => {
        ['tl', 'tr', 'bl', 'br'].forEach((dir) => {
            const h = document.createElement('div');
            h.className = `resize-handle handle-${dir}`;
            h.dataset.handle = dir;
            elem.appendChild(h);
        });
        const rot = document.createElement('div');
        rot.className = 'rotate-handle';
        rot.dataset.handle = 'rotate';
        elem.appendChild(rot);
        const del = document.createElement('button');
        del.type = 'button';
        del.className = 'delete-badge';
        del.dataset.deleteElement = id;
        del.setAttribute('aria-label', 'ลบองค์ประกอบนี้');
        del.textContent = '×';
        elem.appendChild(del);
    };

    // -------------------------------------------------------------
    // ฟังก์ชันสร้างและเพิ่มกล่องข้อความใหม่แบบไดนามิก (Add Text Element)
    // -------------------------------------------------------------
    window.addCustomTextBox = () => {
        pushUndoSnapshot();
        const id = 'custom_text_' + Date.now();
        const text = 'พิมพ์ข้อความของคุณตรงนี้';
        
        const elem = document.createElement('div');
        elem.className = 'certificate-element interactive-element certificate-text-item cert-custom-text';
        elem.dataset.id = id;
        elem.tabIndex = 0;
        elem.setAttribute('role', 'button');
        elem.setAttribute('aria-label', 'ข้อความเพิ่มเติม (ใช้ปุ่มลูกศรเลื่อนตำแหน่ง หรือ Enter เพื่อแก้ไข)');
        elem.style.left = '50%';
        elem.style.top = '50%';
        elem.style.color = '#475569';
        elem.style.fontFamily = 'Sarabun';
        elem.style.fontSize = '18px';
        elem.style.fontWeight = 'normal';
        elem.style.transform = 'translate(-50%, -50%) rotate(0deg)';
        elem.style.whiteSpace = 'pre-wrap';

        const span = document.createElement('span');
        span.className = 'editable-content';
        span.contentEditable = 'true';
        span.setAttribute('role', 'textbox');
        span.setAttribute('aria-label', 'แก้ไขข้อความเพิ่มเติม');
        span.textContent = text;
        elem.appendChild(span);
        appendHandlesToElement(elem, id);
        
        preview.appendChild(elem);
        initElementEvents(elem);
        
        // เซฟสถานะพิกัดข้อความใหม่ลงโครงร่าง JSON
        setElementPositionState(id, 50, 50, null, null, 18, 0, {
            text: text,
            color: '#475569',
            fontFamily: 'Sarabun',
            fontWeight: 'normal'
        });
        
        // เลือกกล่องข้อความใหม่ทันที
        selectElement(elem);
    };

    // -------------------------------------------------------------
    // ฟังก์ชันสร้างและเพิ่มรูปภาพอิสระแบบไดนามิก (Add Image Element)
    // -------------------------------------------------------------
    window.triggerCustomImageUpload = () => {
        document.getElementById('custom-image-input').click();
    };

    window.handleCustomImageUpload = (event) => {
        const file = event.target.files[0];
        if (!file) return;

        const allowedTypes = new Set(['image/png', 'image/jpeg', 'image/webp']);
        if (!allowedTypes.has(file.type)) {
            alert('รองรับเฉพาะไฟล์ภาพ PNG, JPG หรือ WebP เท่านั้น');
            event.target.value = '';
            return;
        }
        if (file.size > 4 * 1024 * 1024) {
            alert('ไฟล์ภาพต้องมีขนาดไม่เกิน 4 MB');
            event.target.value = '';
            return;
        }

        const reader = new FileReader();
        reader.onload = (e) => {
            const src = typeof e.target.result === 'string' ? e.target.result : '';
            if (!/^data:image\/(?:png|jpeg|webp);base64,/i.test(src)) {
                alert('ไม่สามารถอ่านไฟล์ภาพที่เลือกได้');
                event.target.value = '';
                return;
            }
            pushUndoSnapshot();
            const id = 'custom_image_' + Date.now();
            
            const elem = document.createElement('div');
            elem.className = 'certificate-element interactive-element cert-custom-image';
            elem.dataset.id = id;
            elem.tabIndex = 0;
            elem.setAttribute('role', 'button');
            elem.setAttribute('aria-label', 'รูปภาพเพิ่มเติม (ใช้ปุ่มลูกศรเลื่อนตำแหน่ง)');
            elem.style.left = '50%';
            elem.style.top = '50%';
            elem.style.width = '120px';
            elem.style.height = '120px';
            elem.style.transform = 'translate(-50%, -50%) rotate(0deg)';
            
            const img = document.createElement('img');
            img.src = src;
            img.alt = 'รูปภาพเพิ่มเติมบนเกียรติบัตร';
            img.className = 'w-full h-full object-contain pointer-events-none';
            elem.appendChild(img);
            appendHandlesToElement(elem, id);
            
            preview.appendChild(elem);
            initElementEvents(elem);
            
            // บันทึกภาพลง JSON
            setElementPositionState(id, 50, 50, 120, 120, null, 0, {
                src: src
            });
            
            selectElement(elem);
            event.target.value = ''; // เคลียร์ฟอร์มอัปโหลด
        };
        reader.readAsDataURL(file);
    };

    // -------------------------------------------------------------
    // ฟังก์ชันลบองค์ประกอบเกียรติบัตรอิสระ
    // -------------------------------------------------------------
    window.deleteSelectedElement = () => {
        if (!selectedElement) return;
        const id = selectedElement.dataset.id;
        
        // ห้ามลบองค์ประกอบหลักของระบบ (ให้ลบเฉพาะกล่องที่เริ่มด้วย custom_)
        if (!id.startsWith('custom_')) {
            alert('คุณสามารถลบได้เฉพาะองค์ประกอบที่เพิ่มเข้ามาใหม่เท่านั้นครับ องค์ประกอบหลักระบบสามารถย้ายหรือจัดขนาดหลบซ่อนได้ครับ');
            return;
        }

        if (confirm('ยืนยันลบองค์ประกอบนี้หรือไม่?')) {
            deleteElementDirectly(id);
        }
    };

    window.deleteElementDirectly = (id) => {
        pushUndoSnapshot();
        const elem = preview.querySelector(`[data-id="${CSS.escape(id)}"]`);
        if (elem) {
            elem.remove();
        }
        
        delete positions[id];
        saveAllPositions();
        
        if (selectedElement && selectedElement.dataset.id === id) {
            selectElement(null);
        }
    };

    document.querySelectorAll('[data-asset-canvas-id]').forEach(picker => {
        const canvasId = picker.dataset.assetCanvasId;
        const element = preview.querySelector(`[data-id="${canvasId}"]`);
        const fileInput = picker.querySelector('input[type="file"]');
        const thumbnail = picker.querySelector('[data-asset-preview]');
        const status = picker.querySelector('[data-asset-status]');
        let libraryChoice = picker.querySelector('input[type="radio"]:checked');
        let uploadUrl = null;

        const showAsset = (url, name) => {
            thumbnail.hidden = !url;
            if (url) {
                thumbnail.src = url;
            } else {
                thumbnail.removeAttribute('src');
            }
            status.textContent = name || 'ยังไม่ได้เลือกภาพ';

            element.querySelector('img')?.remove();
            element.style.display = url ? '' : 'none';
            if (!url) {
                if (selectedElement === element) selectElement(null);
                return;
            }

            const image = document.createElement('img');
            image.alt = '';
            image.draggable = false;
            image.addEventListener('load', () => {
                const position = positions[canvasId];
                if (!element.contains(image) || canvasId === 'background' || !position?.w || !image.naturalWidth) return;
                position.h = Math.round(position.w * image.naturalHeight / image.naturalWidth * 100) / 100;
                element.style.height = `${position.h}px`;
                saveAllPositions();
                if (selectedElement === element) showInspector(element);
            });
            element.prepend(image);
            image.src = url;
        };

        const releaseUpload = () => {
            if (uploadUrl) URL.revokeObjectURL(uploadUrl);
            uploadUrl = null;
        };

        const showLibraryChoice = () => {
            releaseUpload();
            libraryChoice.checked = true;
            showAsset(libraryChoice.dataset.assetUrl, libraryChoice.dataset.assetName);
        };

        thumbnail.addEventListener('error', () => {
            thumbnail.hidden = true;
            status.textContent = 'เปิดตัวอย่างภาพไม่ได้';
        });

        fileInput.addEventListener('change', () => {
            const file = fileInput.files[0];
            if (!file) {
                showLibraryChoice();
                return;
            }
            releaseUpload();
            libraryChoice.checked = false;
            uploadUrl = URL.createObjectURL(file);
            showAsset(uploadUrl, file.name);
        });

        picker.addEventListener('change', event => {
            if (event.target.type !== 'radio') return;
            libraryChoice = event.target;
            fileInput.value = '';
            showLibraryChoice();
        });
    });

    // -------------------------------------------------------------
    // ฟังก์ชันส่งออกเกียรติบัตรเป็นภาพ PNG (Export PNG)
    // -------------------------------------------------------------
    const waitForPreviewImages = () => Promise.all(
        Array.from(preview.querySelectorAll('img')).map(img => {
            if (img.complete) return Promise.resolve();
            return new Promise(resolve => {
                img.addEventListener('load', resolve, { once: true });
                img.addEventListener('error', resolve, { once: true });
            });
        })
    );

    const renderPreviewToCanvas = async () => {
        // เอาการเลือก Selection active ออกก่อนเพื่อความสะอาดของรูปภาพ
        selectElement(null);
        await waitForPreviewImages();
        if (document.fonts && document.fonts.ready) {
            await document.fonts.ready;
        }

        const imageBoxSizes = Array.from(preview.querySelectorAll('.cert-background, .cert-logo, .cert-signature-image, .cert-custom-image')).map(elem => ({
            id: elem.dataset.id,
            width: elem.offsetWidth,
            height: elem.offsetHeight
        }));

        return html2canvas(preview, {
            scale: 4, // เพิ่มความละเอียดสำหรับโลโก้และงานพิมพ์ โดยไม่เปลี่ยนตำแหน่งองค์ประกอบ
            width: 1024,
            height: 724,
            useCORS: true,
            logging: false,
            backgroundColor: '#ffffff',
            onclone: clonedDocument => {
                const clonedWrapper = clonedDocument.getElementById('canvas-scale-wrapper');
                if (clonedWrapper) clonedWrapper.style.transform = 'none';
                const clonedPreview = clonedDocument.getElementById('certificate-preview');
                if (!clonedPreview) return;
                clonedPreview.style.transform = 'none';
                imageBoxSizes.forEach(size => {
                    const elem = clonedPreview.querySelector(`[data-id="${CSS.escape(size.id)}"]`);
                    if (!elem) return;
                    elem.style.width = `${size.width}px`;
                    elem.style.height = `${size.height}px`;
                });
            }
        });
    };

    window.exportAsPNG = () => {
        renderPreviewToCanvas().then(canvas => {
            const link = document.createElement('a');
            link.download = <?= json_encode('เกียรติบัตร-' . $certificateSubjectTitle . '.png', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            link.href = canvas.toDataURL('image/png');
            link.click();
        });
    };

    const pdfMaxBytes = 1000 * 1000;
    const resizeCanvas = (sourceCanvas, width) => {
        if (sourceCanvas.width <= width) return sourceCanvas;
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = Math.round((sourceCanvas.height * width) / sourceCanvas.width);
        const context = canvas.getContext('2d');
        context.imageSmoothingEnabled = true;
        context.imageSmoothingQuality = 'high';
        context.drawImage(sourceCanvas, 0, 0, canvas.width, canvas.height);
        return canvas;
    };

    const createOptimizedPdfBlob = (sourceCanvas) => {
        const variants = [
            { width: 2560, quality: 0.82 },
            { width: 2304, quality: 0.78 },
            { width: 2048, quality: 0.76 },
            { width: 1800, quality: 0.72 },
            { width: 1600, quality: 0.68 },
            { width: 1440, quality: 0.64 },
            { width: 1280, quality: 0.60 },
        ];
        const { jsPDF } = window.jspdf;
        let smallest = null;

        for (const variant of variants) {
            const canvas = resizeCanvas(sourceCanvas, variant.width);
            const imageData = canvas.toDataURL('image/jpeg', variant.quality);
            const pdf = new jsPDF({
                orientation: 'landscape',
                unit: 'mm',
                format: 'a4',
                compress: true,
            });
            pdf.addImage(imageData, 'JPEG', 0, 0, 297, 210, undefined, 'FAST');
            const blob = pdf.output('blob');
            if (!smallest || blob.size < smallest.size) {
                smallest = blob;
            }
            if (blob.size <= pdfMaxBytes) {
                return blob;
            }
        }

        if (smallest) return smallest;
        throw new Error('สร้างไฟล์ PDF ไม่สำเร็จ กรุณาบันทึกเป็นรูป PNG แทน');
    };

    const downloadBlob = (blob, filename) => {
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.download = filename;
        link.href = url;
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    };

    // -------------------------------------------------------------
    // ฟังก์ชันส่งออกเกียรติบัตรเป็นไฟล์ PDF ขนาด A4 (Export PDF)
    // -------------------------------------------------------------
    window.exportAsPDF = () => {
        renderPreviewToCanvas()
            .then(canvas => downloadBlob(
                createOptimizedPdfBlob(canvas),
                <?= json_encode('เกียรติบัตร-' . $certificateSubjectTitle . '.pdf', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
            ))
            .catch(error => alert(error.message || 'สร้างไฟล์ PDF ไม่สำเร็จ'));
    };
})();

// -------------------------------------------------------------
// ฟังก์ชัน Sync ข้อความจากฟอร์มซ้ายไปยัง Canvas แบบ Real-time
// dataId  = data-id ขององค์ประกอบบน canvas (title, body, signature, issuer)
// fieldId = id ของ textarea (title_text, body_text, ...)
// -------------------------------------------------------------
window.syncCanvasText = (dataId, fieldId, text) => {
    const preview = document.getElementById('certificate-preview');
    const elem = preview.querySelector(`[data-id="${dataId}"]`);
    if (!elem) return;
    const span = elem.querySelector('.editable-content') || elem.querySelector('span');
    if (span) span.textContent = text;
};
</script>

<?php render_footer(); ?>
