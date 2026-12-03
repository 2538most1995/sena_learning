<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_admin();
ensure_learning_access_columns();

$id = get_int('id');
$course = [
    'title' => '',
    'description' => '',
    'category' => default_course_category(),
    'cover_url' => '',
    'pass_percent' => 80,
    'allow_retake' => 0,
    'certificate_title' => 'เกียรติบัตรการผ่านหลักสูตร',
    'access_mode' => 'login_required',
    'is_published' => 1,
];
$courseCategories = course_categories();

if ($id > 0) {
    $stmt = db()->prepare('SELECT * FROM courses WHERE id = ?');
    $stmt->execute([$id]);
    $course = $stmt->fetch();
    if (!$course) {
        flash('ไม่พบหลักสูตรที่ต้องการแก้ไข', 'error');
        redirect('index.php');
    }
}

$storedCover = (string) ($course['cover_url'] ?? '');
$published = (int) $course['is_published'] === 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo = db();
    $uploadedCover = null;
    $checkedCsrf = false;
    try {
        if ($_POST === []) {
            throw new RuntimeException('ระบบไม่ได้รับข้อมูลฟอร์ม หากเลือกไฟล์ภาพ ให้ลดขนาดไฟล์แล้วลองอีกครั้ง');
        }

        require_valid_csrf_token();
        $checkedCsrf = true;
        foreach (['title', 'description', 'category', 'cover_url', 'pass_percent', 'certificate_title', 'access_mode'] as $field) {
            $value = post($field, (string) $course[$field]);
            $course[$field] = is_string($value) ? trim($value) : '';
        }
        $course['allow_retake'] = isset($_POST['allow_retake']) ? 1 : 0;
        $course['is_published'] = isset($_POST['is_published']) ? 1 : 0;

        $uploadError = (int) ($_FILES['cover_image']['error'] ?? UPLOAD_ERR_NO_FILE);
        if (!in_array($uploadError, [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE], true)) {
            throw new RuntimeException(in_array($uploadError, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? 'ไฟล์ภาพปกมีขนาดเกินที่เซิร์ฟเวอร์รองรับ กรุณาลดขนาดไฟล์แล้วลองอีกครั้ง'
                : 'ระบบรับไฟล์ภาพปกไม่สำเร็จ กรุณาเลือกไฟล์อีกครั้ง');
        }

        $data = [
            $course['title'], $course['description'], normalize_course_category($course['category']),
            $course['cover_url'], (float) $course['pass_percent'], $course['allow_retake'],
            $course['certificate_title'], normalize_course_access_mode($course['access_mode']), $course['is_published'],
        ];

        $pdo->beginTransaction();
        if ($id > 0) {
            $currentCourse = $pdo->prepare('SELECT id FROM courses WHERE id = ? FOR UPDATE');
            $currentCourse->execute([$id]);
            if (!$currentCourse->fetchColumn()) {
                throw new RuntimeException('ไม่พบหลักสูตรที่ต้องการแก้ไข');
            }
            $uploadedCover = save_course_cover_upload($id);
            $data[3] = $uploadedCover ?? $data[3];

            $stmt = $pdo->prepare(
                'UPDATE courses
                 SET title = ?, description = ?, category = ?, cover_url = ?, pass_percent = ?, allow_retake = ?, certificate_title = ?, access_mode = ?, is_published = ?
                 WHERE id = ?'
            );
            $stmt->execute([...$data, $id]);
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO courses (title, description, category, cover_url, pass_percent, allow_retake, certificate_title, access_mode, is_published)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute($data);
            $newId = (int) $pdo->lastInsertId();

            $uploadedCover = save_course_cover_upload($newId);
            if ($uploadedCover !== null) {
                $pdo->prepare('UPDATE courses SET cover_url = ? WHERE id = ?')->execute([$uploadedCover, $newId]);
            }
        }
        $pdo->commit();
        flash($id > 0 ? 'บันทึกหลักสูตรแล้ว' : 'เพิ่มหลักสูตรแล้ว');
        redirect('index.php');
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
            if ($uploadedCover !== null) {
                unlink(__DIR__ . '/../' . $uploadedCover);
            }
        }
        http_response_code($checkedCsrf || $_POST === [] ? 422 : 403);
        if ($exception instanceof RuntimeException && !($exception instanceof PDOException)) {
            flash($exception->getMessage(), 'error');
        } else {
            error_log('Course save failed: ' . $exception->getMessage());
            flash('บันทึกหลักสูตรไม่สำเร็จ กรุณาลองอีกครั้ง', 'error');
        }
    }
}

$pageTitle = $id > 0 ? 'แก้ไขหลักสูตร' : 'เพิ่มหลักสูตร';
$base = app_base_url();
$coverPath = (string) ($course['cover_url'] ?? '');
$coverUrl = public_upload_url($coverPath);
$coverLabel = $coverPath === $storedCover ? 'ภาพปกปัจจุบัน' : 'ภาพจาก URL';
$category = normalize_course_category((string) ($course['category'] ?? ''));
$accessMode = normalize_course_access_mode((string) ($course['access_mode'] ?? ''));
$coverLimits = [];
foreach (['upload_max_filesize' => 'ต่อไฟล์', 'post_max_size' => 'รวมทั้งฟอร์ม'] as $setting => $label) {
    $limit = trim((string) ini_get($setting));
    if ((int) $limit > 0) {
        $limit = ctype_digit($limit) ? $limit . ' ไบต์' : preg_replace('/([KMG])$/i', ' $1B', strtoupper($limit));
        $coverLimits[] = $label . ' ' . $limit;
    }
}
render_header($pageTitle, 'admin');
?>
<link rel="stylesheet" href="<?= e($base) ?>/assets/css/course-form.css?v=<?= filemtime(__DIR__ . '/../assets/css/course-form.css') ?>">
<section class="course-editor" aria-labelledby="course-editor-title">
    <header class="course-editor-header">
        <div>
            <a href="index.php#admin-courses" class="course-editor-back">← กลับหน้าจัดการหลักสูตร</a>
            <h1 id="course-editor-title"><?= e($pageTitle) ?></h1>
            <a href="#course-cover" class="course-editor-cover-jump">ไปที่ภาพปก ↓</a>
        </div>
        <?php if ($id > 0): ?>
            <p class="course-editor-status<?= $published ? ' is-published' : '' ?>"><?= $published ? 'เผยแพร่อยู่' : 'ยังไม่เผยแพร่' ?></p>
        <?php endif; ?>
    </header>

    <form method="post" enctype="multipart/form-data" class="course-editor-form">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <section class="course-editor-panel course-editor-details" aria-labelledby="course-details-title">
            <h2 id="course-details-title">ข้อมูลหลักสูตร</h2>
            <div class="course-editor-field">
                <label for="title">ชื่อหลักสูตร</label>
                <input id="title" name="title" maxlength="255" required value="<?= e($course['title']) ?>">
            </div>
            <div class="course-editor-field">
                <label for="description">คำอธิบาย</label>
                <textarea id="description" name="description" rows="5" required><?= e($course['description']) ?></textarea>
            </div>
            <div class="course-editor-field">
                <label for="category">หมวดหมู่หลักสูตร</label>
                <select id="category" name="category" required>
                    <?php foreach ($courseCategories as $categoryValue => $categoryLabel): ?>
                        <option value="<?= e($categoryValue) ?>" <?= $category === $categoryValue ? 'selected' : '' ?>><?= e($categoryLabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="course-editor-certificate">
                <div class="course-editor-field">
                    <label for="certificate_title">ชื่อบนเกียรติบัตร</label>
                    <input id="certificate_title" name="certificate_title" maxlength="255" required value="<?= e($course['certificate_title']) ?>">
                </div>
                <div class="course-editor-field">
                    <label for="pass_percent">เกณฑ์ผ่าน (%)</label>
                    <input id="pass_percent" name="pass_percent" type="number" min="0" max="100" step="0.01" value="<?= e((string) $course['pass_percent']) ?>">
                </div>
            </div>
        </section>

        <section class="course-editor-panel course-editor-cover" id="course-cover" aria-labelledby="course-cover-title" data-cover-base="<?= e($base) ?>" data-saved-path="<?= e($storedCover) ?>">
            <h2 id="course-cover-title">ภาพปกหลักสูตร</h2>
            <figure class="course-cover-preview">
                <div class="course-cover-frame">
                    <img id="course-cover-preview-image" alt="ตัวอย่างภาพปกหลักสูตร" referrerpolicy="no-referrer" <?= $coverUrl !== '' ? 'src="' . e($coverUrl) . '"' : 'hidden' ?>>
                    <span id="course-cover-placeholder" <?= $coverUrl !== '' ? 'hidden' : '' ?>>ยังไม่มีภาพปก</span>
                </div>
                <figcaption id="course-cover-preview-status" role="status"><?= $coverUrl !== '' ? e($coverLabel) . ' · มุมมอง 16:9' : 'มุมมองภาพปก 16:9' ?></figcaption>
            </figure>
            <div class="course-cover-guide" id="course-cover-guide">
                <p>แนะนำภาพแนวนอน <strong>1200 × 675 พิกเซล</strong> (16:9)</p>
                <p>ควรใช้อย่างน้อย 640 × 360 พิกเซลเพื่อให้ภาพคมชัด วางตัวแบบกลางภาพและเผื่อขอบรอบข้อความสำคัญ การ์ดแนวนอนและแบบย่ออาจใช้กรอบคนละสัดส่วน</p>
            </div>
            <div class="course-editor-field">
                <label for="cover_url">URL ภาพปก</label>
                <input id="cover_url" name="cover_url" type="text" inputmode="url" maxlength="500" value="<?= e($coverPath) ?>" placeholder="https://…" aria-describedby="course-cover-guide course-cover-url-hint">
                <p class="course-editor-hint" id="course-cover-url-hint">ใช้ลิงก์ตรงของไฟล์ภาพ หรือเว้นว่างเพื่อใช้ภาพปกเริ่มต้น</p>
            </div>
            <div class="course-editor-field">
                <label for="cover_image">อัปโหลดภาพปก</label>
                <input id="cover_image" name="cover_image" type="file" accept="image/png,image/jpeg,image/webp" aria-describedby="course-cover-guide course-cover-upload-hint<?= $coverLimits ? ' course-cover-limits' : '' ?>">
                <button class="course-cover-clear" id="course-cover-clear" type="button" hidden>ยกเลิกไฟล์ที่เลือก</button>
                <p class="course-editor-hint" id="course-cover-upload-hint">รองรับ JPG, PNG และ WebP ไฟล์ที่เลือกจะใช้แทน URL เมื่อกดบันทึก แนะนำให้บีบอัดเหลือประมาณ 1 MB เพื่อโหลดเร็ว</p>
                <?php if ($coverLimits): ?>
                    <p class="course-editor-hint" id="course-cover-limits">ขีดจำกัดของเซิร์ฟเวอร์ <?= e(implode(' · ', $coverLimits)) ?></p>
                <?php endif; ?>
            </div>
        </section>

        <section class="course-editor-panel course-editor-publishing" aria-labelledby="course-publishing-title">
            <h2 id="course-publishing-title">การเข้าเรียนและการเผยแพร่</h2>
            <fieldset class="course-editor-access">
                <legend>สิทธิ์การเข้าเรียน</legend>
                <div class="course-editor-choice-list">
                    <label class="course-editor-choice">
                        <input type="radio" name="access_mode" value="public" required <?= $accessMode === 'public' ? 'checked' : '' ?>>
                        <span><strong>สาธารณะ</strong><small>ผู้เรียนกรอกชื่อ–นามสกุลเพื่อเริ่มเรียนและออกเกียรติบัตร</small></span>
                    </label>
                    <label class="course-editor-choice">
                        <input type="radio" name="access_mode" value="login_required" required <?= $accessMode === 'login_required' ? 'checked' : '' ?>>
                        <span><strong>ต้องเข้าสู่ระบบ</strong><small>สำหรับผู้มีบัญชีและนักศึกษาที่เข้าสู่ระบบแล้ว</small></span>
                    </label>
                </div>
            </fieldset>
            <label class="course-editor-check course-editor-publish">
                <input class="sr-only" type="checkbox" name="is_published" value="1" <?= (int) $course['is_published'] === 1 ? 'checked' : '' ?>>
                <span class="workspace-switch-track" aria-hidden="true"></span>
                <span><strong>เปิดเผยแพร่หลักสูตร</strong><small>แสดงหลักสูตรในคลังบนหน้าเรียน</small></span>
            </label>
            <label class="course-editor-check">
                <input type="checkbox" name="allow_retake" value="1" <?= (int) $course['allow_retake'] === 1 ? 'checked' : '' ?>>
                <span><strong>อนุญาตให้เรียนซ้ำ</strong><small>ผู้เรียนที่ผ่านแล้วเริ่มใหม่ได้และใช้เกียรติบัตรใบเดิม</small></span>
            </label>
        </section>

        <div class="course-editor-actions">
            <a href="index.php#admin-courses" class="course-editor-secondary">ยกเลิก</a>
            <button type="submit" class="course-editor-primary">บันทึกหลักสูตร</button>
        </div>
    </form>
</section>
<script defer src="<?= e($base) ?>/assets/js/course-cover-preview.js?v=<?= filemtime(__DIR__ . '/../assets/js/course-cover-preview.js') ?>"></script>
<?php render_footer(); ?>
