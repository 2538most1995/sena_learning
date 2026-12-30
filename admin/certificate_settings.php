<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/certificate_renderer.php';
require_admin();

function cert_designer_icon(string $name): string
{
    $path = match ($name) {
        'back' => '<path d="M19 12H5m6-6-6 6 6 6"/>',
        'save' => '<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2Z"/><path d="M17 21v-8H7v8M7 3v5h8"/>',
        'sliders' => '<path d="M4 21v-7m0-4V3m8 18v-9m0-4V3m8 18v-5m0-4V3M2 14h4m4-6h4m4 8h4"/>',
        'text' => '<path d="M4 7V4h16v3M9 20h6M12 4v16"/>',
        'image' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9.5" r="1.5"/><path d="m21 15-5-5L5 20"/>',
        'copy' => '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'undo' => '<path d="M3 7v6h6"/><path d="M21 17a9 9 0 0 0-9-9 9 9 0 0 0-6 2.3L3 13"/>',
        'trash' => '<path d="M4 7h16M6 7l1 14h10l1-14M9 7V4h6v3m-5 4v6m4-6v6"/>',
        'lock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'unlock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 7.6-1.7"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/>',
        'pdf' => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9l-6-6Z"/><path d="M14 3v6h6M8 14h8m-8 3h5"/>',
        'align-left' => '<path d="M4 6h16M4 12h10M4 18h14"/>',
        'align-center' => '<path d="M4 6h16M7 12h10M5 18h14"/>',
        'align-right' => '<path d="M4 6h16M10 12h10M6 18h14"/>',
        'center-x' => '<path d="M12 3v18M5 8h14v3H5zm2 5h10v3H7z"/>',
        'center-y' => '<path d="M3 12h18M8 5h3v14H8zm5 2h3v10h-3z"/>',
        'maximize' => '<path d="M8 3H5a2 2 0 0 0-2 2v3m18 0V5a2 2 0 0 0-2-2h-3m0 18h3a2 2 0 0 0 2-2v-3M3 16v3a2 2 0 0 0 2 2h3"/>',
        'rotate-ccw' => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8m0-5v5h5"/>',
        'layers' => '<path d="m12 3 9 5-9 5-9-5 9-5Zm9 9-9 5-9-5m18 4-9 5-9-5"/>',
        'aspect-lock' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M9 12h6m-6 0 2-2m-2 2 2 2m4-2-2-2m2 2-2 2"/>',
        'text-wrap' => '<path d="M3 6h18M3 12h14a3 3 0 1 1 0 6h-4m0 0 2-2m-2 2 2 2M3 18h6"/>',
        'squeeze' => '<path d="M4 12h5m0 0-2-2m2 2-2 2m13-2h-5m0 0 2-2m-2 2 2 2M12 5v14"/>',
        'autofit' => '<path d="M4 8V5a1 1 0 0 1 1-1h3m8 0h3a1 1 0 0 1 1 1v3m0 8v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3M9 15l3-7 3 7m-5-2h4"/>',
        default => '',
    };
    return '<svg class="cert-studio-icon" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $path . '</svg>';
}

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

$colorSwatches = [
    '#0f172a' => 'กรมท่าเข้ม',
    '#1e3a5f' => 'น้ำเงินราชการ',
    '#0f766e' => 'เขียวเสนา',
    '#92400e' => 'ทองอำพัน',
    '#7c2d12' => 'น้ำตาลเข้ม',
    '#475569' => 'เทาเข้ม',
    '#991b1b' => 'แดงเลือดหมู',
    '#ffffff' => 'ขาว',
];

$base = app_base_url();
$designerCssVer = is_file(__DIR__ . '/../assets/css/certificate-designer.css')
    ? filemtime(__DIR__ . '/../assets/css/certificate-designer.css')
    : time();
$designerJsVer = is_file(__DIR__ . '/../assets/js/admin-certificate-designer.js')
    ? filemtime(__DIR__ . '/../assets/js/admin-certificate-designer.js')
    : time();

$designerHeadHtml = <<<'HTML'
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700;800&family=Charm:wght@400;700&family=Mitr:wght@300;400;500;600&family=Chakra+Petch:wght@300;400;500;600;700&family=Sriracha&display=swap" rel="stylesheet">
HTML;
$designerHeadHtml .= "\n" . '<link rel="stylesheet" href="' . e($base) . '/assets/css/certificate-designer.css?v=' . $designerCssVer . '">'
    . "\n" . '<script src="' . e($base) . '/assets/vendor/html2canvas-1.4.1.min.js" defer></script>'
    . "\n" . '<script src="' . e($base) . '/assets/vendor/jspdf-2.5.1.umd.min.js" defer></script>';

$saveButtonLabel = $isPublicQuizDesigner ? 'บันทึกแม่แบบแบบทดสอบ' : 'บันทึกเกียรติบัตร';

render_header(
    ($isPublicQuizDesigner ? 'ออกแบบเกียรติบัตรแบบทดสอบ' : 'ออกแบบเกียรติบัตร A4'),
    'admin',
    'cert-designer-page',
    ['head_html' => $designerHeadHtml]
);
?>

<div class="cert-studio">
    <!-- แถบเครื่องมือด้านบนแบบปักหมุด: ปุ่มบันทึกและสลับหลักสูตรเข้าถึงได้ตลอดเวลา -->
    <div class="cert-studio-topbar">
        <div class="cert-topbar-left">
            <a href="<?= e($backUrl) ?>" class="cert-back-link">
                <?= cert_designer_icon('back') ?>
                <span><?= $isPublicQuizDesigner ? 'กลับการแชร์' : 'กลับหลังบ้าน' ?></span>
            </a>

            <div class="cert-title-cluster">
                <h1 class="cert-studio-title"><?= $isPublicQuizDesigner ? 'เกียรติบัตรแบบทดสอบ' : 'ออกแบบเกียรติบัตร' ?></h1>

                <?php if (!$isPublicQuizDesigner): ?>
                    <div class="cert-course-picker">
                        <label class="sr-only" for="course_id">หลักสูตรที่กำลังตั้งค่า</label>
                        <select id="course_id" data-current-course="<?= $courseId ?>">
                            <?php foreach ($courses as $item): ?>
                                <option value="<?= (int) $item['id'] ?>" <?= (int) $item['id'] === $courseId ? 'selected' : '' ?>><?= e($item['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php else: ?>
                    <span class="cert-quiz-subject-pill" title="<?= e($certificateSubjectTitle) ?>"><?= e($certificateSubjectTitle) ?></span>
                <?php endif; ?>

                <span id="cert-dirty-badge" class="cert-save-status" role="status" aria-live="polite">บันทึกแล้ว</span>
            </div>
        </div>

        <div class="cert-topbar-actions">
            <button type="button" class="cd-btn cd-btn-sm" data-cert-action="export-png" title="ดาวน์โหลดภาพเกียรติบัตร PNG">
                <?= cert_designer_icon('download') ?>
                <span>PNG</span>
            </button>
            <button type="button" class="cd-btn cd-btn-sm" data-cert-action="export-pdf" title="ส่งออกไฟล์ PDF ขนาด A4">
                <?= cert_designer_icon('pdf') ?>
                <span>PDF (A4)</span>
            </button>
            <button type="submit" form="settings-form" class="cd-btn cd-btn-primary" data-cert-save-btn>
                <?= cert_designer_icon('save') ?>
                <span><?= e($saveButtonLabel) ?></span>
                <kbd class="cd-kbd">Ctrl+S</kbd>
            </button>
        </div>
    </div>

    <!-- พื้นที่ทำงานแบบ 2 ฝั่ง: แผงควบคุมแบบแท็บ (ซ้าย) + แคนวาส A4 (ขวา) -->
    <div class="cert-studio-body">
        <aside class="cert-sidebar" aria-label="แผงควบคุมการออกแบบเกียรติบัตร">
            <div class="cert-tablist" role="tablist" focusgroup="tablist nomemory" aria-label="หมวดเครื่องมือออกแบบ">
                <button type="button" role="tab" id="tab-inspector" class="cert-tab" data-tab-target="panel-inspector" aria-selected="true" focusgroupstart>
                    <?= cert_designer_icon('sliders') ?>
                    <span>ปรับแต่ง</span>
                </button>
                <button type="button" role="tab" id="tab-text" class="cert-tab" data-tab-target="panel-text" aria-selected="false">
                    <?= cert_designer_icon('text') ?>
                    <span>ข้อความ</span>
                </button>
                <button type="button" role="tab" id="tab-assets" class="cert-tab" data-tab-target="panel-assets" aria-selected="false">
                    <?= cert_designer_icon('image') ?>
                    <span>รูปภาพ</span>
                </button>
                <button type="button" role="tab" id="tab-templates" class="cert-tab" data-tab-target="panel-templates" aria-selected="false">
                    <?= cert_designer_icon('copy') ?>
                    <span>แม่แบบ</span>
                </button>
            </div>

            <div class="cert-sidebar-scroll">
                <!-- แท็บ 1: ปรับแต่งองค์ประกอบ (แยกอยู่นอก #settings-form เพื่อไม่ให้การตรวจสอบฟิลด์มาขวางการบันทึก) -->
                <div id="panel-inspector" role="tabpanel" aria-labelledby="tab-inspector">
                    <div class="cert-panel-inner">
                        <?php if ($isPublicQuizDesigner): ?>
                            <div class="cd-card cd-card-muted">
                                <p class="cd-field-hint">
                                    <strong>แม่แบบเฉพาะแบบทดสอบ:</strong> การบันทึกหน้านี้ไม่กระทบแม่แบบหลักสูตร <?= e((string) $course['title']) ?>
                                </p>
                            </div>
                        <?php endif; ?>

                        <!-- แถบเลือกชั้นองค์ประกอบได้ทันทีใน 1 คลิก -->
                        <section class="cd-card cd-card-muted" aria-labelledby="layers-heading">
                            <div class="cd-card-header">
                                <h2 id="layers-heading" class="cd-card-title"><?= cert_designer_icon('layers') ?> เลือกองค์ประกอบ</h2>
                                <span class="cd-field-hint">คลิกเพื่อเลือกทันที</span>
                            </div>
                            <div id="cert-layer-chips" class="cd-layer-chips" role="group" aria-label="รายการองค์ประกอบบนเกียรติบัตร"></div>
                        </section>

                        <!-- ตัวช่วยปรับแต่งองค์ประกอบที่เลือก -->
                        <section id="inspector-panel" class="cd-card" aria-labelledby="inspector-heading">
                            <div class="cd-card-header">
                                <h2 id="inspector-heading" class="cd-card-title"><?= cert_designer_icon('sliders') ?> คุณสมบัติ</h2>
                                <span id="inspector-selected-name" class="cd-badge" hidden></span>
                            </div>

                            <div id="inspector-empty" class="cd-empty-inspector">
                                <strong>ยังไม่ได้เลือกองค์ประกอบ</strong>
                                <p>คลิกเลือกองค์ประกอบจากรายการด้านบน หรือคลิกที่วัตถุบนแผ่นเกียรติบัตร เพื่อย้ายตำแหน่ง ปรับขนาด ฟอนต์ หรือสีได้อิสระ</p>
                            </div>

                            <div id="inspector-controls" class="hidden space-y-3">
                                <!-- เนื้อหาข้อความ -->
                                <div id="control-text-group" class="cd-field">
                                    <label for="elem-text" class="cd-field-label">เนื้อหาข้อความ</label>
                                    <textarea id="elem-text" rows="2" class="cd-textarea"></textarea>
                                </div>

                                <!-- พิกัด X / Y อิสระ (step="any" ไม่มีข้อจำกัดลงท้าย 0.5 หรือ 0) -->
                                <div class="cd-field">
                                    <div class="cd-grid-2">
                                        <div class="cd-field">
                                            <label for="elem-x" class="cd-field-label">แนวนอน X (%)</label>
                                            <input type="number" id="elem-x" min="0" max="100" step="any" inputmode="decimal" class="cd-input cd-input-mono">
                                        </div>
                                        <div class="cd-field">
                                            <label for="elem-y" class="cd-field-label">แนวตั้ง Y (%)</label>
                                            <input type="number" id="elem-y" min="0" max="100" step="any" inputmode="decimal" class="cd-input cd-input-mono">
                                        </div>
                                    </div>
                                    <div class="cd-quick-actions">
                                        <button type="button" class="cd-quick-btn" data-cert-action="center-x" title="จัดกึ่งกลางแนวนอน (X = 50%)">
                                            <?= cert_designer_icon('center-x') ?> กึ่งกลางแนวนอน
                                        </button>
                                        <button type="button" class="cd-quick-btn" data-cert-action="center-y" title="จัดกึ่งกลางแนวตั้ง (Y = 50%)">
                                            <?= cert_designer_icon('center-y') ?> กึ่งกลางแนวตั้ง
                                        </button>
                                        <button type="button" id="btn-fit-background" class="cd-quick-btn hidden" data-cert-action="fit-background" title="ปรับพื้นหลังให้พอดีขนาดกระดาษ A4 (1024 × 724)">
                                            <?= cert_designer_icon('maximize') ?> พอดีแผ่น A4
                                        </button>
                                    </div>
                                </div>

                                <!-- โหมดการย่อ-ขยายกล่องข้อความ -->
                                <fieldset id="control-text-mode-group" class="cd-field border-0 p-0">
                                    <legend class="cd-field-label">โหมดย่อ-ขยายกล่องข้อความ</legend>
                                    <div class="cd-mode-grid">
                                        <button type="button" class="cd-mode-btn" data-text-mode-btn="proportional" aria-pressed="false" title="ย่อ-ขยายฟอนต์และกล่องไปพร้อมกันตามสัดส่วนเดิม">
                                            <?= cert_designer_icon('aspect-lock') ?> ล็อกอัตราส่วน
                                        </button>
                                        <button type="button" class="cd-mode-btn" data-text-mode-btn="wrap" aria-pressed="true" title="ปรับความกว้างกล่องแล้วข้อความตัดคำขึ้นบรรทัดใหม่อัตโนมัติ">
                                            <?= cert_designer_icon('text-wrap') ?> ตัดคำอัตโนมัติ
                                        </button>
                                        <button type="button" class="cd-mode-btn" data-text-mode-btn="squeeze" aria-pressed="false" title="บีบอัดความกว้างตัวอักษรให้พอดีบรรทัดเดิมโดยไม่ล้นขอบ">
                                            <?= cert_designer_icon('squeeze') ?> บีบอัดตัวอักษร
                                        </button>
                                        <button type="button" class="cd-mode-btn" data-text-mode-btn="autofit" aria-pressed="false" title="คำนวณและย่อขนาดฟอนต์อัตโนมัติให้พอดีกรอบ">
                                            <?= cert_designer_icon('autofit') ?> Auto-Fit
                                        </button>
                                    </div>
                                    <p id="text-mode-hint" class="cd-field-hint">ลากปุ่มมุมเพื่อปรับขนาดฟอนต์ 1:1 หรือลากขอบซ้าย-ขวาเพื่อปรับความกว้างกล่อง</p>
                                </fieldset>

                                <!-- ความกว้างกล่องข้อความ (ปรับแยกจากขนาดฟอนต์ได้) -->
                                <div id="control-text-width-group" class="cd-field">
                                    <label for="elem-text-width" class="cd-field-label">ความกว้างกล่องข้อความ</label>
                                    <div class="cd-range-row">
                                        <input type="range" id="elem-text-width" min="60" max="1000" step="1" class="cd-range">
                                        <div class="cd-unit-input">
                                            <input type="number" id="elem-text-width-num" min="60" max="1000" step="any" inputmode="decimal" aria-label="ความกว้างกล่องข้อความเป็นพิกเซล">
                                            <span>px</span>
                                        </div>
                                    </div>
                                </div>

                                <!-- ขนาดตัวอักษร / ความกว้างรูปภาพ -->
                                <div id="control-size-group" class="cd-field">
                                    <label id="size-label" for="elem-size" class="cd-field-label">ขนาด</label>
                                    <div class="cd-range-row">
                                        <input type="range" id="elem-size" min="10" max="1500" step="1" class="cd-range">
                                        <div class="cd-unit-input">
                                            <input type="number" id="elem-size-num" min="8" max="1500" step="any" inputmode="decimal" aria-label="ค่าขนาดเป็นพิกเซล">
                                            <span>px</span>
                                        </div>
                                    </div>
                                    <span id="elem-size-val" class="sr-only">16px</span>
                                </div>

                                <!-- ความสูงพื้นหลังอิสระ -->
                                <div id="control-background-height-group" class="cd-field hidden">
                                    <label for="elem-background-height" class="cd-field-label">ความสูงรูปพื้นหลัง</label>
                                    <div class="cd-range-row">
                                        <input type="range" id="elem-background-height" min="10" max="1500" step="1" class="cd-range">
                                        <div class="cd-unit-input">
                                            <input type="number" id="elem-background-height-num" min="10" max="1500" step="any" inputmode="decimal" aria-label="ค่าความสูงรูปพื้นหลังเป็นพิกเซล">
                                            <span>px</span>
                                        </div>
                                    </div>
                                    <span id="elem-background-height-val" class="sr-only">724px</span>
                                    <p class="cd-field-hint">ลากหรือพิมพ์ตัวเลขได้อิสระ ปรับความกว้างและความสูงแยกกันได้</p>
                                </div>

                                <!-- องศาการหมุน -->
                                <div class="cd-field">
                                    <div class="cd-field-label">
                                        <label for="elem-rotate">องศาการหมุน</label>
                                        <button type="button" class="cd-quick-btn" data-cert-action="reset-rotate" title="รีเซ็ตมุมหมุนเป็น 0 องศา">
                                            <?= cert_designer_icon('rotate-ccw') ?> 0°
                                        </button>
                                    </div>
                                    <div class="cd-range-row">
                                        <input type="range" id="elem-rotate" min="0" max="360" step="1" class="cd-range">
                                        <div class="cd-unit-input">
                                            <input type="number" id="elem-rotate-num" min="-360" max="360" step="any" inputmode="decimal" aria-label="ค่าองศาการหมุน">
                                            <span>°</span>
                                        </div>
                                    </div>
                                    <span id="elem-rotate-val" class="sr-only">0°</span>
                                </div>

                                <!-- สีข้อความ -->
                                <div id="control-color-group" class="cd-field">
                                    <label for="elem-color" class="cd-field-label">สีข้อความ</label>
                                    <div class="cd-color-row">
                                        <input type="color" id="elem-color" class="cd-color-picker">
                                        <input type="text" id="elem-color-hex" aria-label="รหัสสีข้อความ (Hex)" autocorrect="off" autocapitalize="none" spellcheck="false" class="cd-input cd-input-mono" style="max-width: 108px;">
                                    </div>
                                    <div class="cd-swatches" role="group" aria-label="ชุดสีแนะนำสำหรับเกียรติบัตร">
                                        <?php foreach ($colorSwatches as $hex => $label): ?>
                                            <button type="button" class="cd-swatch" style="background-color: <?= e($hex) ?>;" data-color-swatch="<?= e($hex) ?>" title="<?= e($label) ?>" aria-label="เลือกสี<?= e($label) ?>"></button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <!-- ฟอนต์และน้ำหนัก -->
                                <div class="cd-grid-2">
                                    <div id="control-font-group" class="cd-field">
                                        <label for="elem-font" class="cd-field-label">ฟอนต์</label>
                                        <select id="elem-font" class="cd-select">
                                            <option value="Sarabun">Sarabun (ทางการ)</option>
                                            <option value="Charm">Charm (คลาสสิก)</option>
                                            <option value="Mitr">Mitr (โมเดิร์น)</option>
                                            <option value="Chakra Petch">Chakra Petch</option>
                                            <option value="Sriracha">Sriracha (ลายมือ)</option>
                                        </select>
                                    </div>
                                    <div id="control-weight-group" class="cd-field">
                                        <label for="elem-weight" class="cd-field-label">ความหนา</label>
                                        <select id="elem-weight" class="cd-select">
                                            <option value="normal">ปกติ (400)</option>
                                            <option value="500">ปานกลาง (500)</option>
                                            <option value="bold">หนา (700)</option>
                                            <option value="800">หนามาก (800)</option>
                                        </select>
                                    </div>
                                </div>

                                <!-- จัดตำแหน่งข้อความ -->
                                <fieldset id="control-align-group" class="cd-field border-0 p-0">
                                    <legend class="cd-field-label">จัดแนวข้อความ</legend>
                                    <div class="cd-segmented">
                                        <button type="button" data-align="left" aria-pressed="false" class="align-btn cd-align-btn">
                                            <?= cert_designer_icon('align-left') ?> ซ้าย
                                        </button>
                                        <button type="button" data-align="center" aria-pressed="false" class="align-btn cd-align-btn">
                                            <?= cert_designer_icon('align-center') ?> กลาง
                                        </button>
                                        <button type="button" data-align="right" aria-pressed="false" class="align-btn cd-align-btn">
                                            <?= cert_designer_icon('align-right') ?> ขวา
                                        </button>
                                    </div>
                                </fieldset>
                            </div>
                        </section>
                    </div>
                </div>

                <!-- ฟอร์มหลักสำหรับบันทึกข้อความ รูปภาพ และพิกัด JSON -->
                <form id="settings-form" method="post" action="certificate_settings.php?<?= e($designerQuery) ?>" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" id="positions" name="positions" value="<?= e(json_encode($positions, JSON_UNESCAPED_UNICODE)) ?>">

                    <!-- แท็บ 2: ข้อความพื้นฐาน -->
                    <div id="panel-text" role="tabpanel" aria-labelledby="tab-text" hidden>
                        <div class="cert-panel-inner">
                            <section class="cd-card" aria-labelledby="texts-heading">
                                <h2 id="texts-heading" class="cd-card-title"><?= cert_designer_icon('text') ?> ข้อความบนเกียรติบัตร</h2>

                                <div class="cd-field">
                                    <label class="cd-field-label" for="title_text">หัวข้อเกียรติบัตร</label>
                                    <textarea id="title_text" name="title_text" rows="2" class="cd-textarea" data-sync-canvas="title"><?= e($settings['title_text'] ?? '') ?></textarea>
                                </div>

                                <div class="cd-field">
                                    <label class="cd-field-label" for="body_text">ข้อความคำรับรอง</label>
                                    <textarea id="body_text" name="body_text" rows="4" class="cd-textarea" data-sync-canvas="body"><?= e($settings['body_text'] ?? '') ?></textarea>
                                    <p class="cd-field-hint">คลิกแทรกตัวแปรอัตโนมัติลงในข้อความคำรับรอง:</p>
                                    <div class="cd-var-chips" role="group" aria-label="ตัวแปรสำหรับข้อความคำรับรอง">
                                        <button type="button" class="cd-var-chip" data-insert-var="{{name}}">+ ชื่อผู้รับ ({{name}})</button>
                                        <button type="button" class="cd-var-chip" data-insert-var="{{course}}">+ <?= $isPublicQuizDesigner ? 'ชื่อแบบทดสอบ' : 'ชื่อหลักสูตร' ?> ({{course}})</button>
                                        <button type="button" class="cd-var-chip" data-insert-var="{{code}}">+ รหัส ({{code}})</button>
                                        <button type="button" class="cd-var-chip" data-insert-var="{{date}}">+ วันที่ ({{date}})</button>
                                    </div>
                                </div>

                                <div class="cd-field">
                                    <label class="cd-field-label" for="signature_name">ชื่อผู้ลงนาม</label>
                                    <textarea id="signature_name" name="signature_name" rows="2" class="cd-textarea" data-sync-canvas="signature"><?= e($settings['signature_name'] ?? '') ?></textarea>
                                </div>

                                <div class="cd-field">
                                    <label class="cd-field-label" for="issuer_name">ตำแหน่ง / หน่วยงานที่ออกให้</label>
                                    <textarea id="issuer_name" name="issuer_name" rows="2" class="cd-textarea" data-sync-canvas="issuer"><?= e($settings['issuer_name'] ?? '') ?></textarea>
                                </div>
                            </section>
                        </div>
                    </div>

                    <!-- แท็บ 3: รูปภาพหลัก (พื้นหลัง โลโก้ ลายเซ็น) -->
                    <div id="panel-assets" role="tabpanel" aria-labelledby="tab-assets" hidden>
                        <div class="cert-panel-inner">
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
                                    <legend><?= e($asset['title']) ?></legend>
                                    <div class="certificate-asset-current">
                                        <img class="certificate-asset-thumb" alt="" data-asset-preview <?= $currentUrl === '' ? 'hidden' : 'src="' . e($currentUrl) . '"' ?>>
                                        <p class="min-w-0 text-xs" style="color: var(--cd-muted);">
                                            <span class="block font-bold" style="color: var(--cd-ink);">ภาพที่ใช้งานอยู่</span>
                                            <span class="block break-words" role="status" data-asset-status><?= e($choices[$currentPath] ?? 'ยังไม่ได้เลือกภาพ') ?></span>
                                        </p>
                                    </div>
                                    <div class="cd-field">
                                        <label class="cd-field-label" for="<?= e($field) ?>">อัปโหลด<?= e($asset['title']) ?>ใหม่</label>
                                        <input id="<?= e($field) ?>" name="<?= e($field) ?>" type="file" accept="image/png,image/jpeg,image/webp" class="certificate-asset-file" aria-describedby="asset-hint-<?= e($field) ?>">
                                        <p id="asset-hint-<?= e($field) ?>" class="cd-field-hint">PNG, JPG หรือ WEBP · <?= e($asset['hint']) ?></p>
                                    </div>
                                    <details class="certificate-asset-library">
                                        <summary>เลือกจากคลัง<?= e($asset['title']) ?> (<?= count($choices) ?>)</summary>
                                        <div class="certificate-asset-grid">
                                            <label class="certificate-asset-choice is-empty">
                                                <input type="radio" name="existing_<?= e($field) ?>" value="" <?= $currentPath === '' ? 'checked' : '' ?>>
                                                <span>ไม่ใช้ภาพ</span>
                                            </label>
                                            <?php foreach ($choices as $path => $name): ?>
                                                <?php $choiceUrl = certificate_renderer_asset_url((string) $path); ?>
                                                <label class="certificate-asset-choice">
                                                    <input type="radio" name="existing_<?= e($field) ?>" value="<?= e((string) $path) ?>" data-asset-url="<?= e($choiceUrl) ?>" data-asset-name="<?= e($name) ?>" <?= $currentPath === $path ? 'checked' : '' ?>>
                                                    <img class="certificate-asset-thumb" src="<?= e($choiceUrl) ?>" alt="" loading="lazy" decoding="async">
                                                    <span class="truncate" title="<?= e($name) ?>"><?= e($name) ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                        <?php if (!$choices): ?><p class="cd-field-hint mt-2">ยังไม่มีรูปในคลังประเภทนี้</p><?php endif; ?>
                                    </details>
                                </fieldset>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </form>

                <!-- แท็บ 4: คัดลอกตำแหน่ง/แม่แบบจากหลักสูตรอื่น (แยกเป็นฟอร์มเฉพาะเพื่อไม่รบกวนการบันทึกหลัก) -->
                <div id="panel-templates" role="tabpanel" aria-labelledby="tab-templates" hidden>
                    <div class="cert-panel-inner">
                        <form id="copy-layout-form" method="post" action="certificate_settings.php?<?= e($designerQuery) ?>" class="cd-card">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="certificate_action" value="copy_layout">

                            <div class="cd-card-header">
                                <h2 class="cd-card-title"><?= cert_designer_icon('copy') ?> <?= $isPublicQuizDesigner ? 'เริ่มจากแม่แบบหลักสูตร' : 'คัดลอกตำแหน่งจากหลักสูตรอื่น' ?></h2>
                                <?php render_help_tooltip('การคัดลอกตำแหน่งเกียรติบัตร', 'คัดลอกตำแหน่ง ขนาด ฟอนต์ และสีจากหลักสูตรต้นแบบได้ทันที โดยไม่เขียนทับภาพพื้นหลังหรือชื่อหลักสูตรปัจจุบัน', 'admin-certificates'); ?>
                            </div>

                            <p class="cd-field-hint"><?= $isPublicQuizDesigner ? 'คัดลอกรูปภาพ ผู้ลงนาม รูปแบบ และตำแหน่งมาเป็นจุดเริ่มต้น โดยยังคงหัวข้อและข้อความรับรองเฉพาะแบบทดสอบนี้ไว้' : 'คัดลอกตำแหน่ง ขนาด การหมุน ฟอนต์ และสี โดยยังคงรูปภาพและข้อความหลักของหลักสูตรนี้ไว้' ?></p>

                            <?php if ($layoutCourses): ?>
                                <div class="cd-field">
                                    <label class="cd-field-label" for="layout_source_course_id">เลือกหลักสูตรต้นแบบ</label>
                                    <select id="layout_source_course_id" name="layout_source_course_id" class="cd-select" required>
                                        <option value="">-- เลือกแบบตำแหน่งที่ต้องการ --</option>
                                        <?php foreach ($layoutCourses as $layoutCourse): ?>
                                            <option value="<?= (int) $layoutCourse['id'] ?>"><?= e($layoutCourse['title']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <button type="submit" class="cd-btn cd-btn-subtle w-full">
                                    <?= cert_designer_icon('copy') ?>
                                    <span><?= $isPublicQuizDesigner ? 'คัดลอกแม่แบบหลักสูตรที่เลือก' : 'นำตำแหน่งจากหลักสูตรที่เลือกมาใช้' ?></span>
                                </button>
                            <?php else: ?>
                                <p class="cd-field-hint">ยังไม่มีหลักสูตรอื่นที่บันทึกตำแหน่งไว้</p>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>
            </div>

            <!-- ปุ่มบันทึกปักหมุดท้ายแผงซ้าย (กดได้ทันทีไม่ต้องเลื่อนหา) -->
            <div class="cert-sidebar-footer">
                <button type="submit" form="settings-form" class="cd-btn cd-btn-primary" data-cert-save-btn>
                    <?= cert_designer_icon('save') ?>
                    <span><?= e($isPublicQuizDesigner ? 'บันทึกแม่แบบเฉพาะแบบทดสอบ' : 'บันทึกแบบเกียรติบัตรลงระบบ') ?></span>
                </button>
                <p class="cert-footer-hint">บันทึกได้ทันทีทุกแท็บ หรือกด Ctrl+S / ⌘+S</p>
            </div>
        </aside>

        <!-- พื้นที่แคนวาสฝั่งขวา: แสดงผลกระดาษ A4 แนวนอน 1024 × 724 -->
        <section class="cert-stage" aria-label="พื้นที่ออกแบบเกียรติบัตรขนาด A4">
            <div class="cert-canvas-toolbar" role="toolbar" focusgroup="toolbar wrap" aria-label="เครื่องมือจัดการองค์ประกอบบนเกียรติบัตร" aria-controls="certificate-preview">
                <div class="cert-toolbar-group" role="group" aria-label="เพิ่มองค์ประกอบ">
                    <button type="button" class="cd-btn cd-btn-sm cd-btn-subtle" data-cert-action="add-text">
                        <?= cert_designer_icon('plus') ?>
                        <span>เพิ่มข้อความ</span>
                    </button>
                    <button type="button" class="cd-btn cd-btn-sm cd-btn-subtle" data-cert-action="add-image">
                        <?= cert_designer_icon('image') ?>
                        <span>เพิ่มรูปภาพ</span>
                    </button>
                    <input type="file" id="custom-image-input" accept="image/png,image/jpeg,image/webp" class="hidden">
                </div>

                <span class="cert-toolbar-sep" role="separator" aria-orientation="vertical"></span>

                <div class="cert-toolbar-group" role="group" aria-label="ประวัติและการลบ">
                    <button type="button" id="btn-undo-cert" class="cd-btn cd-btn-sm" data-cert-action="undo" aria-disabled="true" title="เลิกทำ (Ctrl+Z)">
                        <?= cert_designer_icon('undo') ?>
                        <span>เลิกทำ</span>
                    </button>
                    <button type="button" id="btn-delete-elem" class="cd-btn cd-btn-sm cd-btn-danger" data-cert-action="delete" aria-disabled="true" title="ลบองค์ประกอบเพิ่มเติมที่เลือก">
                        <?= cert_designer_icon('trash') ?>
                        <span>ลบที่เลือก</span>
                    </button>
                </div>

                <span class="cert-toolbar-sep" role="separator" aria-orientation="vertical"></span>

                <div class="cert-toolbar-group" role="group" aria-label="ตัวช่วยแคนวาส">
                    <button type="button" id="btn-lock-bg" class="cd-btn cd-btn-sm" data-cert-action="toggle-bg-lock" aria-pressed="false" title="ล็อกพื้นหลังไม่ให้เผลอลากขยับขณะจัดข้อความ">
                        <span data-bg-lock-icon><?= cert_designer_icon('unlock') ?></span>
                        <span data-bg-lock-label>พื้นหลัง: อิสระ</span>
                    </button>
                    <span id="cert-zoom-label" class="cert-zoom-pill" aria-label="ขนาดการย่อแสดงผลแคนวาส">100%</span>
                </div>
            </div>

            <div id="canvas-container" class="canvas-container">
                <div id="canvas-scale-stage" class="canvas-scale-stage">
                    <div id="canvas-scale-wrapper" class="canvas-scale-wrapper">
                        <?php render_certificate_canvas($settings, $sampleAttempt, [
                            'id' => 'certificate-preview',
                            'interactive' => true,
                            'canvas_classes' => 'a4-canvas shrink-0 select-none',
                        ]); ?>
                    </div>

                    <!-- เส้นไกด์ดูดแนวอัจฉริยะ (อยู่นอก #certificate-preview ไม่ติดไปตอน Export) -->
                    <div id="cert-snap-guides" class="cert-snap-guides" aria-hidden="true"></div>

                    <!-- ป้ายบอกขนาดกว้าง × สูง / ฟอนต์ / องศา แบบเรียลไทม์ -->
                    <div id="cert-dim-tooltip" class="cert-dim-tooltip" role="status" aria-live="off" hidden></div>

                    <!-- แถบเครื่องมือลอยใต้กล่องข้อความที่เลือก -->
                    <div id="cert-quick-toolbar" class="cert-quick-toolbar" role="toolbar" aria-label="โหมดย่อ-ขยายกล่องข้อความที่เลือก" hidden>
                        <button type="button" class="cert-qt-btn" data-text-mode-btn="proportional" aria-pressed="false" title="ย่อ-ขยายฟอนต์และกล่องตามอัตราส่วน 1:1">
                            <?= cert_designer_icon('aspect-lock') ?>
                            <span>ล็อกอัตราส่วน</span>
                        </button>
                        <button type="button" class="cert-qt-btn" data-text-mode-btn="autofit" aria-pressed="false" title="ย่อขนาดฟอนต์อัตโนมัติให้พอดีกรอบ">
                            <?= cert_designer_icon('autofit') ?>
                            <span>Auto-Fit</span>
                        </button>
                        <button type="button" class="cert-qt-btn" data-text-mode-btn="wrap" aria-pressed="true" title="ตัดคำขึ้นบรรทัดใหม่อัตโนมัติตามความกว้างกล่อง">
                            <?= cert_designer_icon('text-wrap') ?>
                            <span>ตัดคำอัตโนมัติ</span>
                        </button>
                        <button type="button" class="cert-qt-btn" data-text-mode-btn="squeeze" aria-pressed="false" title="บีบอัดตัวอักษรให้อยู่ในบรรทัดเดิมโดยไม่ล้นขอบ">
                            <?= cert_designer_icon('squeeze') ?>
                            <span>บีบอัดตัวอักษร</span>
                        </button>
                    </div>
                </div>
            </div>

            <p class="cert-stage-hint">ลากมุม: ย่อ-ขยายคงสัดส่วน 1:1 · ลากขอบซ้าย-ขวา: ปรับความกว้างกล่อง · Shift+หมุน: ล็อกทีละ 15° · Alt+ลาก: อิสระไม่ดูดแนว · Ctrl+S บันทึก</p>
            <p id="cert-live-status" class="sr-only" role="status" aria-live="polite"></p>
        </section>
    </div>
</div>

<script type="application/json" id="cert-designer-config"><?= json_encode([
    'subjectTitle' => $certificateSubjectTitle,
    'sampleName' => (string) $sampleAttempt['learner_name'],
    'sampleCourse' => (string) $sampleAttempt['course_title'],
    'sampleCode' => (string) $sampleAttempt['certificate_code'],
    'sampleDate' => certificate_issue_date($sampleAttempt),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script defer src="<?= e($base) ?>/assets/js/admin-certificate-designer.js?v=<?= $designerJsVer ?>"></script>

<?php render_footer(); ?>
