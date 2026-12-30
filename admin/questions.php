<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_admin();
ensure_curriculum_tables();
ensure_public_quiz_sharing_tables();

const QUIZ_JSON_MAX_BYTES = 2 * 1024 * 1024;

$courseId = get_int('course_id');
$stmt = db()->prepare('SELECT * FROM courses WHERE id = ?');
$stmt->execute([$courseId]);
$course = $stmt->fetch();
if (!$course) {
    flash('ไม่พบหลักสูตร', 'error');
    redirect('index.php');
}

$exampleJson = json_encode([[
    'type' => 'single_choice',
    'prompt' => 'ข้อใดคือเป้าหมายของบทเรียนนี้',
    'choices' => ['ทบทวนความเข้าใจ', 'ลบข้อมูล', 'ปิดหลักสูตร'],
    'answers' => ['ทบทวนความเข้าใจ'],
    'explanation' => 'ชุดข้อสอบใช้ทบทวนความเข้าใจของผู้เรียน',
]], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
if (($_GET['download'] ?? '') === 'json_example') {
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="sena-question-example.json"');
    echo $exampleJson;
    exit;
}

$oldQuestionForms = pull_old_input('admin_questions');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) post('action');
    try {
        if (request_exceeded_post_max_size()) {
            throw new RuntimeException('ขนาดข้อมูลหรือไฟล์ที่ส่งเกินขีดจำกัดของเซิร์ฟเวอร์ กรุณาลดขนาดไฟล์แล้วลองใหม่อีกครั้ง');
        }
        require_valid_csrf_token();
        if ($action === 'save_set') {
            $title = trim((string) post('title'));
            if ($title === '') {
                throw new RuntimeException('กรุณากรอกชื่อชุดข้อสอบ');
            }
            $setId = (int) post('set_id');
            if ($setId > 0) {
                db()->prepare('UPDATE quiz_sets SET title = ?, description = ?, shuffle_questions = ?, shuffle_choices = ? WHERE id = ?')
                    ->execute([$title, trim((string) post('description')), isset($_POST['shuffle_questions']) ? 1 : 0, isset($_POST['shuffle_choices']) ? 1 : 0, $setId]);
                flash('บันทึกชุดข้อสอบแล้ว');
            } else {
                db()->prepare('INSERT INTO quiz_sets (course_id, title, description, shuffle_questions, shuffle_choices) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$courseId, $title, trim((string) post('description')), isset($_POST['shuffle_questions']) ? 1 : 0, isset($_POST['shuffle_choices']) ? 1 : 0]);
                $setId = (int) db()->lastInsertId();
                flash('สร้างชุดข้อสอบกลางแล้ว');
            }
            redirect('questions.php?course_id=' . $courseId . '&set_id=' . $setId);
        }

        $setId = (int) post('set_id');
        $stmt = db()->prepare('SELECT * FROM quiz_sets WHERE id = ?');
        $stmt->execute([$setId]);
        $set = $stmt->fetch();
        if (!$set) {
            throw new RuntimeException('ไม่พบชุดข้อสอบ');
        }
        $ownerCourseId = (int) $set['course_id'];

        if ($action === 'save_share') {
            $savedShare = save_public_quiz_share($setId, [
                'public_title' => post('public_title'),
                'welcome_message' => post('welcome_message'),
                'pass_percent' => post('pass_percent'),
                'certificate_mode' => post('certificate_mode', 'course'),
                'theme' => post('theme'),
                'is_active' => isset($_POST['is_active']),
            ]);
            log_admin_action(
                'quiz_share.save',
                'public_quiz_share',
                (int) ($savedShare['id'] ?? 0),
                'อัปเดตลิงก์แชร์แบบทดสอบสาธารณะ: ' . (string) ($savedShare['public_title'] ?? ''),
                ['is_active' => (int) ($savedShare['is_active'] ?? 0)]
            );
            flash('บันทึกลิงก์แชร์แบบทดสอบแล้ว ลิงก์นี้ไม่มีวันหมดอายุ');
        } elseif ($action === 'delete_set') {
            if (public_quiz_share_for_set($setId)) {
                throw new RuntimeException('ชุดข้อสอบนี้มีลิงก์แชร์และผลสอบสาธารณะ จึงไม่สามารถลบได้ คุณสามารถปิดลิงก์ได้จากส่วนแชร์แบบทดสอบ');
            }
            $stmt = db()->prepare('SELECT COUNT(*) FROM curriculum_items WHERE quiz_set_id = ?');
            $stmt->execute([$setId]);
            if ((int) $stmt->fetchColumn() > 0) {
                throw new RuntimeException('ชุดข้อสอบนี้ถูกใช้ในลำดับการเรียน กรุณานำออกจากลำดับก่อน');
            }
            db()->prepare('DELETE FROM quiz_sets WHERE id = ?')->execute([$setId]);
            log_admin_action('quiz_set.delete', 'quiz_set', $setId, 'ลบชุดข้อสอบ: ' . (string) $set['title']);
            flash('ลบชุดข้อสอบแล้ว');
            redirect('questions.php?course_id=' . $courseId);
        } elseif ($action === 'delete_question') {
            $questionId = (int) post('question_id');
            // ADM-003: Prevent leaving an active curriculum or public-shared quiz set with 0 questions (learner deadlock).
            $qCountStmt = db()->prepare('SELECT COUNT(*) FROM quiz_set_questions WHERE quiz_set_id = ?');
            $qCountStmt->execute([$setId]);
            $currentQuestionCount = (int) $qCountStmt->fetchColumn();
            if ($currentQuestionCount <= 1) {
                $inCurriculum = db()->prepare('SELECT COUNT(*) FROM curriculum_items WHERE quiz_set_id = ?');
                $inCurriculum->execute([$setId]);
                $activeShare = db()->prepare('SELECT COUNT(*) FROM public_quiz_shares WHERE quiz_set_id = ? AND is_active = 1');
                $activeShare->execute([$setId]);
                if ((int) $inCurriculum->fetchColumn() > 0 || (int) $activeShare->fetchColumn() > 0) {
                    throw new RuntimeException('ไม่สามารถลบคำถามข้อสุดท้ายของชุดข้อสอบที่ใช้งานอยู่ในหลักสูตรหรือลิงก์แชร์สาธารณะได้ กรุณาเพิ่มคำถามใหม่ก่อน หรือนำชุดข้อสอบออกจากลำดับการเรียน/ปิดลิงก์แชร์ก่อน');
                }
            }
            $unlink = db()->prepare('DELETE FROM quiz_set_questions WHERE quiz_set_id = ? AND question_id = ?');
            $unlink->execute([$setId, $questionId]);
            if ($unlink->rowCount() === 0) {
                throw new RuntimeException('ไม่พบคำถามในชุดข้อสอบนี้');
            }
            db()->prepare(
                'DELETE FROM questions WHERE id = ?
                 AND NOT EXISTS (SELECT 1 FROM quiz_set_questions WHERE question_id = ?)
                 AND NOT EXISTS (SELECT 1 FROM question_progress WHERE question_id = ?)
                 AND NOT EXISTS (SELECT 1 FROM public_quiz_answers WHERE question_id = ?)'
            )->execute([$questionId, $questionId, $questionId, $questionId]);
            log_admin_action('quiz_question.delete', 'question', $questionId, 'นำคำถาม #' . $questionId . ' ออกจากชุดข้อสอบ #' . $setId);
            flash('นำคำถามออกจากชุดแล้ว');
        } elseif ($action === 'import_excel') {
            $excelFile = $_FILES['excel_file'] ?? [];
            $excelError = $excelFile['error'] ?? UPLOAD_ERR_NO_FILE;
            if ($excelError === UPLOAD_ERR_INI_SIZE || $excelError === UPLOAD_ERR_FORM_SIZE) {
                throw new RuntimeException('ไฟล์ Excel ต้องมีขนาดไม่เกิน 5 MB');
            }
            $tmpPath = $excelFile['tmp_name'] ?? '';
            $origName = (string) ($excelFile['name'] ?? '');
            if ($excelError !== UPLOAD_ERR_OK || !is_string($tmpPath) || !is_uploaded_file($tmpPath)) {
                throw new RuntimeException('กรุณาเลือกไฟล์ Excel');
            }
            if (filesize($tmpPath) > 5 * 1024 * 1024) {
                throw new RuntimeException('ไฟล์ Excel ต้องมีขนาดไม่เกิน 5 MB');
            }
            if (strtolower(pathinfo($origName, PATHINFO_EXTENSION)) !== 'xlsx') {
                throw new RuntimeException('รองรับเฉพาะไฟล์ .xlsx เท่านั้น');
            }
            $excelMime = mime_content_type($tmpPath) ?: '';
            $allowedExcelMimes = [
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/zip',
                'application/x-zip-compressed',
                'application/octet-stream',
            ];
            $magic = file_get_contents($tmpPath, false, null, 0, 4);
            if (!in_array($excelMime, $allowedExcelMimes, true) || $magic !== "PK\x03\x04") {
                throw new RuntimeException('ไฟล์ที่เลือกไม่ใช่ไฟล์ Excel (.xlsx) ที่ถูกต้อง');
            }
            $count = import_questions_from_excel($ownerCourseId, 'post', $tmpPath, $setId);
            flash('นำเข้าคำถามจาก Excel จำนวน ' . $count . ' ข้อแล้ว');
        } elseif ($action === 'import_json' || $action === 'import_json_file') {
            $json = $action === 'import_json_file' ? uploaded_quiz_json() : post('json_data');
            if (!is_string($json) || strlen($json) > QUIZ_JSON_MAX_BYTES) {
                throw new RuntimeException('ข้อมูล JSON ต้องมีขนาดไม่เกิน 2 MB');
            }
            $count = import_questions($ownerCourseId, 'post', $json, $setId);
            flash('นำเข้าคำถาม JSON จำนวน ' . $count . ' ข้อแล้ว');
        } elseif ($action === 'save_question') {
            $type = (string) post('question_type', 'single_choice');
            $allowed = ['single_choice', 'multiple_choice', 'true_false', 'short_answer'];
            $choices = array_values(array_filter(array_map('trim', explode("\n", (string) post('choices'))), fn ($value) => $value !== ''));
            $answers = array_values(array_filter(array_map('trim', explode("\n", (string) post('answers'))), fn ($value) => $value !== ''));
            if ($type === 'true_false' && !$choices) {
                $choices = ['ถูก', 'ผิด'];
            }
            if (!in_array($type, $allowed, true) || trim((string) post('prompt')) === '' || !$answers) {
                throw new RuntimeException('กรุณากรอกคำถามและเฉลยให้ครบ');
            }
            if ($type !== 'short_answer' && !$choices) {
                throw new RuntimeException('ข้อสอบปรนัยต้องมีตัวเลือกอย่างน้อย 1 ตัวเลือก');
            }
            db()->prepare(
                "INSERT INTO questions (course_id, quiz_type, question_type, prompt, choices, correct_answers, explanation, sort_order)
                 VALUES (?, 'post', ?, ?, ?, ?, ?, 1)"
            )->execute([
                $ownerCourseId,
                $type,
                trim((string) post('prompt')),
                json_encode($choices, JSON_UNESCAPED_UNICODE),
                json_encode($answers, JSON_UNESCAPED_UNICODE),
                trim((string) post('explanation')),
            ]);
            add_question_to_quiz_set($setId, (int) db()->lastInsertId());
            flash('เพิ่มคำถามในชุดแล้ว');
        }
        redirect('questions.php?course_id=' . $courseId . '&set_id=' . $setId);
    } catch (RuntimeException $e) {
        flash_old_input('admin_questions', [
            'action' => $action,
            'question_type' => (string) post('question_type', 'single_choice'),
            'prompt' => (string) post('prompt', ''),
            'choices' => (string) post('choices', ''),
            'answers' => (string) post('answers', ''),
            'explanation' => (string) post('explanation', ''),
            'json_data' => (string) post('json_data', ''),
        ]);
        flash($e->getMessage(), 'error');
        redirect('questions.php?course_id=' . $courseId . ((int) post('set_id') > 0 ? '&set_id=' . (int) post('set_id') : ''));
    } catch (Throwable $e) {
        app_log('admin_questions', 'Question management error', ['action' => $action, 'error' => $e->getMessage()]);
        flash('ไม่สามารถดำเนินการได้ในขณะนี้ กรุณาลองใหม่อีกครั้ง', 'error');
        redirect('questions.php?course_id=' . $courseId . ((int) post('set_id') > 0 ? '&set_id=' . (int) post('set_id') : ''));
    }
}

function uploaded_quiz_json(): string
{
    $file = $_FILES['json_file'] ?? [];
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('ไฟล์ JSON ต้องมีขนาดไม่เกิน 2 MB');
    }
    $path = $file['tmp_name'] ?? null;
    $name = $file['name'] ?? null;
    if ($error !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path) || !is_string($name)) {
        throw new RuntimeException('กรุณาเลือกไฟล์ JSON แล้วลองใหม่');
    }
    if (filesize($path) > QUIZ_JSON_MAX_BYTES) {
        throw new RuntimeException('ไฟล์ JSON ต้องมีขนาดไม่เกิน 2 MB');
    }
    if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'json'
        || !in_array(mime_content_type($path), ['application/json', 'text/json', 'text/plain'], true)) {
        throw new RuntimeException('กรุณาเลือกไฟล์ .json ที่บันทึกเป็นข้อความ UTF-8');
    }
    $contents = file_get_contents($path, false, null, 0, QUIZ_JSON_MAX_BYTES + 1);
    if ($contents === false) {
        throw new RuntimeException('อ่านไฟล์ JSON ไม่สำเร็จ กรุณาเลือกไฟล์ใหม่');
    }
    return $contents;
}

$sets = quiz_sets($courseId);
$selectedSetId = get_int('set_id', (int) ($sets[0]['id'] ?? 0));
$selectedSet = null;
foreach ($sets as $set) {
    if ((int) $set['id'] === $selectedSetId) {
        $selectedSet = $set;
        break;
    }
}
$questions = $selectedSet ? quiz_set_questions((int) $selectedSet['id']) : [];
$selectedShare = $selectedSet ? public_quiz_share_for_set((int) $selectedSet['id']) : null;
$shareUrl = $selectedShare ? public_quiz_share_url($selectedShare) : '';
$currentCertificateMode = normalize_public_quiz_certificate_mode((string) ($selectedShare['certificate_mode'] ?? 'course'));
$quizThemes = public_quiz_themes();
$questionLabels = ['single_choice' => 'ปรนัย 1 คำตอบ', 'multiple_choice' => 'เลือกได้หลายคำตอบ', 'true_false' => 'ถูก / ผิด', 'short_answer' => 'คำตอบสั้น'];
$search = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 160) : '';
$scope = ($_GET['scope'] ?? '') === 'current' ? 'current' : 'all';
$visibleSets = array_filter($sets, static function (array $set) use ($courseId, $scope, $search): bool {
    if ($scope === 'current' && (int) $set['course_id'] !== $courseId && empty($set['is_used_in_current_course'])) {
        return false;
    }
    $searchText = implode(' ', [$set['title'], $set['course_title'] ?? '', $set['description'] ?? '']);
    return $search === '' || mb_stripos($searchText, $search) !== false;
});
$libraryQuery = ['course_id' => $courseId, 'q' => $search, 'scope' => $scope];

render_header('คลังชุดข้อสอบกลาง', 'admin');
?>
<section class="quiz-library mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
    <header class="quiz-library-header">
        <div>
            <a class="quiz-library-back" href="lessons.php?course_id=<?= $courseId ?>">← กลับไปจัดลำดับบทเรียน</a>
            <h1>คลังชุดข้อสอบกลาง</h1>
            <p><?= e($course['title']) ?> · มี <?= count($sets) ?> ชุดในคลัง</p>
        </div>
        <a href="questions.php?course_id=<?= $courseId ?>&panel=new_set" class="quiz-library-button is-light"><?= admin_workspace_icon('plus') ?> สร้างชุดข้อสอบ</a>
    </header>

    <div class="quiz-library-layout">
        <aside class="quiz-library-card quiz-library-sidebar" aria-labelledby="quiz-library-sets-heading">
            <div class="quiz-library-filter">
                <h2 id="quiz-library-sets-heading"><?= admin_workspace_icon('quiz') ?> เลือกชุดข้อสอบ</h2>
                <form method="get" class="quiz-library-fields">
                    <input type="hidden" name="course_id" value="<?= $courseId ?>">
                    <?php if ($selectedSet): ?><input type="hidden" name="set_id" value="<?= $selectedSetId ?>"><?php endif; ?>
                    <label for="quiz-library-search">ชื่อชุดหรือหลักสูตร</label>
                    <input id="quiz-library-search" name="q" type="search" maxlength="160" value="<?= e($search) ?>" placeholder="ค้นหาชุดข้อสอบ">
                    <label for="quiz-library-scope">แสดงชุดข้อสอบ</label>
                    <div class="quiz-library-filter-row">
                        <select id="quiz-library-scope" name="scope">
                            <option value="all" <?= $scope === 'all' ? 'selected' : '' ?>>ทุกหลักสูตร</option>
                            <option value="current" <?= $scope === 'current' ? 'selected' : '' ?>>หลักสูตรนี้</option>
                        </select>
                        <button class="quiz-library-button"><?= admin_workspace_icon('search') ?> ค้นหา</button>
                    </div>
                </form>
                <div class="quiz-library-results">
                    <span>พบ <?= count($visibleSets) ?> จาก <?= count($sets) ?> ชุด</span>
                    <?php if ($search !== '' || $scope !== 'all'): ?>
                        <a href="questions.php?course_id=<?= $courseId ?>&set_id=<?= $selectedSetId ?>">ล้างตัวกรอง</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($visibleSets): ?>
                <ul class="quiz-library-set-list" aria-label="ผลการค้นหาชุดข้อสอบ">
                    <?php foreach ($visibleSets as $set): ?>
                        <li>
                            <a href="questions.php?<?= e(http_build_query($libraryQuery + ['set_id' => (int) $set['id']])) ?>#quiz-workspace" class="quiz-library-set"<?= (int) $set['id'] === $selectedSetId ? ' aria-current="true"' : '' ?>>
                                <strong><?= e($set['title']) ?></strong>
                                <?php if (!empty($set['course_title'])): ?><small><?= e($set['course_title']) ?></small><?php endif; ?>
                                <span class="quiz-library-set-meta">
                                    <span><?= (int) $set['question_count'] ?> ข้อ</span>
                                    <span><?= (int) $set['usage_count'] > 0 ? 'ใช้แล้ว ' . (int) $set['usage_count'] . ' จุด' : 'ยังไม่จัดลงหลักสูตร' ?></span>
                                </span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="quiz-library-empty"><?= $sets ? 'ไม่พบชุดข้อสอบที่ตรงกับตัวกรอง' : 'ยังไม่มีชุดข้อสอบ' ?></p>
            <?php endif; ?>
        </aside>

        <div id="quiz-workspace" class="quiz-library-workspace space-y-5">
            <?php if ($selectedSet): ?>
                <section class="quiz-library-card quiz-library-overview" aria-labelledby="quiz-library-set-title">
                    <p class="quiz-library-set-owner"><?= admin_workspace_icon('book') ?> <?= e($selectedSet['course_title']) ?></p>
                    <h2 id="quiz-library-set-title"><?= e($selectedSet['title']) ?></h2>
                    <p class="quiz-library-overview-meta"><?= count($questions) ?> คำถาม · ใช้ในลำดับเรียน <?= (int) $selectedSet['usage_count'] ?> จุด</p>
                    <nav class="quiz-library-shortcuts" aria-label="จัดการชุดข้อสอบที่เลือก">
                        <a href="#quiz-add-question"><?= admin_workspace_icon('plus') ?> เพิ่มคำถาม</a>
                        <a href="#quiz-import"><?= admin_workspace_icon('list') ?> นำเข้าไฟล์</a>
                        <a href="#quiz-share-heading"><?= admin_workspace_icon('share') ?> แชร์แบบทดสอบ</a>
                    </nav>
                    <details class="quiz-library-settings">
                        <summary><?= admin_workspace_icon('edit') ?> ตั้งค่าชุดข้อสอบ</summary>
                        <form method="post" class="quiz-library-fields quiz-library-settings-form">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="save_set"><input type="hidden" name="set_id" value="<?= (int) $selectedSet['id'] ?>">
                            <label>ชื่อชุดข้อสอบ<input name="title" required maxlength="255" value="<?= e($selectedSet['title']) ?>"></label>
                            <label>คำอธิบาย<input name="description" value="<?= e($selectedSet['description'] ?? '') ?>"></label>
                            <div class="quiz-library-form-wide flex flex-wrap gap-3 text-sm text-slate-700">
                                <label class="flex items-center gap-2"><input type="checkbox" name="shuffle_questions" value="1" <?= (int) ($selectedSet['shuffle_questions'] ?? 0) === 1 ? 'checked' : '' ?>> สลับโจทย์</label>
                                <label class="flex items-center gap-2"><input type="checkbox" name="shuffle_choices" value="1" <?= (int) $selectedSet['shuffle_choices'] === 1 ? 'checked' : '' ?>> สลับตัวเลือก</label>
                            </div>
                            <button class="quiz-library-button quiz-library-form-wide"><?= admin_workspace_icon('save') ?> บันทึกข้อมูลชุดข้อสอบ</button>
                        </form>
                    </details>
                </section>

                <section class="quiz-library-card" aria-labelledby="quiz-question-list-heading">
                    <div class="quiz-library-card-heading">
                        <h2 id="quiz-question-list-heading"><?= admin_workspace_icon('list') ?> คำถามในชุด</h2>
                        <span><?= count($questions) ?> ข้อ</span>
                    </div>
                    <?php if ($questions): ?>
                        <ol class="quiz-library-question-list" tabindex="0" aria-labelledby="quiz-question-list-heading">
                            <?php foreach ($questions as $index => $question): ?>
                                <li class="quiz-library-question">
                                    <span class="quiz-library-question-index" aria-hidden="true"><?= $index + 1 ?></span>
                                    <div class="quiz-library-question-copy">
                                        <strong><?= e($question['prompt']) ?></strong>
                                        <small><?= e($questionLabels[$question['question_type']] ?? $question['question_type']) ?></small>
                                    </div>
                                    <form method="post" onsubmit="return confirm('นำคำถามนี้ออกจากชุด?')">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="delete_question">
                                        <input type="hidden" name="set_id" value="<?= $selectedSetId ?>">
                                        <input type="hidden" name="question_id" value="<?= (int) $question['id'] ?>">
                                        <button class="quiz-library-danger" aria-label="นำคำถามข้อที่ <?= $index + 1 ?> ออกจากชุด">นำออก</button>
                                    </form>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    <?php else: ?>
                        <p class="quiz-library-empty">ชุดนี้ยังไม่มีคำถาม เพิ่มคำถามทีละข้อ หรือนำเข้าจากไฟล์ด้านล่างได้เลย</p>
                    <?php endif; ?>
                </section>

                <div class="quiz-library-tools">
                    <form method="post" id="quiz-add-question" class="quiz-library-card quiz-library-tool quiz-library-fields">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="save_question">
                        <input type="hidden" name="set_id" value="<?= $selectedSetId ?>">
                        <h2><?= admin_workspace_icon('plus') ?> เพิ่มคำถาม</h2>
                        <?php
                        $oldQType = ($oldQuestionForms['action'] ?? '') === 'save_question' ? (string) ($oldQuestionForms['question_type'] ?? 'single_choice') : 'single_choice';
                        $oldPrompt = ($oldQuestionForms['action'] ?? '') === 'save_question' ? (string) ($oldQuestionForms['prompt'] ?? '') : '';
                        $oldChoices = ($oldQuestionForms['action'] ?? '') === 'save_question' ? (string) ($oldQuestionForms['choices'] ?? '') : '';
                        $oldAnswers = ($oldQuestionForms['action'] ?? '') === 'save_question' ? (string) ($oldQuestionForms['answers'] ?? '') : '';
                        $oldExplanation = ($oldQuestionForms['action'] ?? '') === 'save_question' ? (string) ($oldQuestionForms['explanation'] ?? '') : '';
                        $oldJsonPaste = ($oldQuestionForms['action'] ?? '') === 'import_json' ? (string) ($oldQuestionForms['json_data'] ?? '') : '';
                        ?>
                        <label>ชนิดข้อสอบ<select name="question_type"><?php foreach ($questionLabels as $value => $label): ?><option value="<?= e($value) ?>" <?= $oldQType === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
                        <label>คำถาม<textarea name="prompt" rows="3" required><?= e($oldPrompt) ?></textarea></label>
                        <label>ตัวเลือก<textarea name="choices" rows="4" placeholder="บรรทัดละ 1 ตัวเลือก"><?= e($oldChoices) ?></textarea></label>
                        <label>เฉลย<textarea name="answers" rows="3" required placeholder="บรรทัดละ 1 คำตอบ"><?= e($oldAnswers) ?></textarea></label>
                        <label>คำอธิบายเฉลย (ถ้ามี)<input name="explanation" value="<?= e($oldExplanation) ?>"></label>
                        <button class="quiz-library-button"><?= admin_workspace_icon('plus') ?> เพิ่มคำถาม</button>
                    </form>

                    <section id="quiz-import" class="quiz-library-card quiz-library-tool" aria-labelledby="quiz-import-heading">
                        <div class="quiz-library-import-heading">
                            <div class="flex items-center gap-1.5">
                                <h2 id="quiz-import-heading"><?= admin_workspace_icon('list') ?> นำเข้าคำถาม</h2>
                                <?php render_help_tooltip('นำเข้าคำถาม JSON / Excel', 'ดาวน์โหลดไฟล์ตัวอย่างเพื่อดูโครงสร้างคอลัมน์ก่อนนำเข้า คำถามที่นำเข้าจะต่อท้ายชุดที่เลือกทันที', 'admin-quiz-library'); ?>
                            </div>
                            <p>เพิ่มต่อท้ายชุด <strong><?= e($selectedSet['title']) ?></strong></p>
                        </div>
                        <form method="post" enctype="multipart/form-data" class="quiz-library-fields quiz-library-import-form">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="import_json_file">
                            <input type="hidden" name="set_id" value="<?= $selectedSetId ?>">
                            <label for="quiz-json-file">ไฟล์ JSON</label>
                            <p id="quiz-json-file-help" class="quiz-library-help">รองรับไฟล์ .json แบบ UTF-8 ขนาดไม่เกิน 2 MB</p>
                            <input id="quiz-json-file" name="json_file" type="file" accept=".json,application/json" aria-describedby="quiz-json-file-help" required>
                            <div class="quiz-library-action-row">
                                <button class="quiz-library-button">นำเข้าไฟล์ JSON</button>
                                <a class="quiz-library-button is-outline" href="questions.php?course_id=<?= $courseId ?>&amp;download=json_example">ดาวน์โหลดตัวอย่าง</a>
                            </div>
                        </form>
                        <details class="quiz-library-settings quiz-library-json-paste">
                            <summary>วางข้อความ JSON</summary>
                            <form method="post" class="quiz-library-fields">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="import_json">
                                <input type="hidden" name="set_id" value="<?= $selectedSetId ?>">
                                <label for="quiz-json-text">ข้อความ JSON</label>
                                <textarea id="quiz-json-text" name="json_data" rows="6" required spellcheck="false" placeholder='[{"type":"single_choice","prompt":"…","choices":["…"],"answers":["…"]}]'><?= e($oldJsonPaste) ?></textarea>
                                <button class="quiz-library-button">นำเข้าข้อความ JSON</button>
                            </form>
                        </details>
                        <form method="post" enctype="multipart/form-data" class="quiz-library-fields quiz-library-import-form">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="import_excel">
                            <input type="hidden" name="set_id" value="<?= $selectedSetId ?>">
                            <label for="quiz-excel-file">ไฟล์ Excel</label>
                            <input id="quiz-excel-file" name="excel_file" type="file" accept=".xlsx" required>
                            <div class="quiz-library-action-row">
                                <button class="quiz-library-button">นำเข้า Excel</button>
                                <a class="quiz-library-button is-outline" href="question_template.php">ดาวน์โหลดเทมเพลต</a>
                            </div>
                        </form>
                    </section>
                </div>

                <section class="quiz-share-panel overflow-hidden rounded-2xl border border-cyan-200 bg-white shadow-sm" aria-labelledby="quiz-share-heading">
                    <div class="quiz-share-panel__header px-5 py-5 text-white sm:px-6">
                        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <div class="mt-1 flex flex-wrap items-center gap-2">
                                    <h2 id="quiz-share-heading" class="text-2xl font-extrabold">แชร์แบบทดสอบให้ทำได้ทันที</h2>
                                    <?php render_help_tooltip('ลิงก์แชร์แบบทดสอบสาธารณะ', 'สร้างลิงก์ถาวรและ QR Code ให้ผู้ทำข้อสอบเข้าทำได้ทันทีโดยไม่ต้องเข้าสู่ระบบ พร้อมเลือกธีมและเกียรติบัตรแยกจากหลักสูตร', 'admin-quiz-sharing'); ?>
                                </div>
                                <p class="mt-2 max-w-2xl text-sm leading-6 text-cyan-50">ผู้รับลิงก์ไม่ต้องเข้าสู่ระบบ ลิงก์ไม่หมดอายุ และสามารถออกเกียรติบัตรเมื่อผ่านเกณฑ์</p>
                            </div>
                            <?php if ($selectedShare): ?>
                                <span class="inline-flex w-fit items-center gap-2 rounded-full bg-white/15 px-3 py-1.5 text-xs font-extrabold ring-1 ring-white/25">
                                    <span class="h-2 w-2 rounded-full <?= (int) $selectedShare['is_active'] === 1 ? 'bg-emerald-300' : 'bg-slate-300' ?>" aria-hidden="true"></span>
                                    <?= (int) $selectedShare['is_active'] === 1 ? 'เปิดรับคำตอบ' : 'ปิดรับคำตอบ' ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($selectedShare): ?>
                        <div class="grid gap-5 border-b border-cyan-100 bg-cyan-50/60 p-5 sm:grid-cols-[minmax(0,1fr)_auto] sm:p-6">
                            <div class="min-w-0">
                                <label for="public-share-url" class="text-sm font-extrabold text-slate-800">ลิงก์ถาวรสำหรับแชร์</label>
                                <div class="mt-2 flex flex-col gap-2 sm:flex-row">
                                    <input id="public-share-url" value="<?= e($shareUrl) ?>" readonly class="min-w-0 flex-1 rounded-xl border border-cyan-200 bg-white px-4 py-3 text-sm text-slate-700 focus:outline-none focus:ring-4 focus:ring-cyan-100">
                                    <button type="button" id="copy-public-share" class="rounded-xl bg-sea px-5 py-3 text-sm font-extrabold text-white hover:bg-teal-700 focus:outline-none focus:ring-4 focus:ring-teal-200">คัดลอกลิงก์</button>
                                    <a href="<?= e($shareUrl) ?>" target="_blank" rel="noopener" class="inline-flex justify-center rounded-xl border border-cyan-200 bg-white px-5 py-3 text-sm font-extrabold text-sea hover:bg-cyan-50 focus:outline-none focus:ring-4 focus:ring-cyan-100">เปิดดู ↗</a>
                                </div>
                                <p id="share-copy-status" class="mt-2 min-h-5 text-xs font-semibold text-teal-700" role="status" aria-live="polite"></p>
                                <div class="mt-3 flex flex-wrap gap-2 text-xs font-bold text-slate-600">
                                    <span class="rounded-full bg-white px-3 py-1.5 ring-1 ring-cyan-100">ส่งคำตอบแล้ว <?= (int) $selectedShare['attempt_count'] ?> คน</span>
                                    <span class="rounded-full bg-white px-3 py-1.5 ring-1 ring-cyan-100">ผ่านเกณฑ์ <?= (int) $selectedShare['passed_count'] ?> คน</span>
                                    <span class="rounded-full bg-white px-3 py-1.5 ring-1 ring-cyan-100">ไม่มีวันหมดอายุ</span>
                                </div>
                            </div>
                            <div class="quiz-share-qr rounded-2xl bg-white p-3 text-center shadow-sm ring-1 ring-cyan-100">
                                <div id="public-share-qr" role="img" class="mx-auto grid min-h-36 min-w-36 place-items-center" aria-label="QR Code สำหรับแบบทดสอบ"></div>
                                <button type="button" id="download-public-qr" class="mt-2 inline-flex min-h-[36px] items-center text-xs font-bold text-sea underline decoration-cyan-300 underline-offset-4">ดาวน์โหลด QR Code</button>
                            </div>
                        </div>
                    <?php endif; ?>

                    <form method="post" class="grid gap-5 p-5 sm:p-6 lg:grid-cols-2">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="save_share">
                        <input type="hidden" name="set_id" value="<?= (int) $selectedSet['id'] ?>">
                        <div>
                            <label for="public_title" class="text-sm font-extrabold text-slate-800">ชื่อที่ผู้ทำข้อสอบจะเห็น</label>
                            <input id="public_title" name="public_title" required maxlength="255" value="<?= e((string) ($selectedShare['public_title'] ?? $selectedSet['title'])) ?>" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-sea focus:outline-none focus:ring-4 focus:ring-teal-100">
                        </div>
                        <div>
                            <label for="pass_percent" class="text-sm font-extrabold text-slate-800">เกณฑ์ผ่าน (%)</label>
                            <input id="pass_percent" name="pass_percent" type="number" min="1" max="100" step="0.01" required value="<?= e((string) ($selectedShare['pass_percent'] ?? $course['pass_percent'] ?? 80)) ?>" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3 text-sm tabular-nums focus:border-sea focus:outline-none focus:ring-4 focus:ring-teal-100">
                        </div>
                        <div class="lg:col-span-2">
                            <label for="welcome_message" class="text-sm font-extrabold text-slate-800">ข้อความต้อนรับ</label>
                            <textarea id="welcome_message" name="welcome_message" rows="3" maxlength="1000" aria-describedby="welcome-message-help" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-sea focus:outline-none focus:ring-4 focus:ring-teal-100"><?= e((string) ($selectedShare['welcome_message'] ?? $selectedSet['description'] ?? '')) ?></textarea>
                            <p id="welcome-message-help" class="mt-1 text-xs text-slate-500">ใช้แนะนำวัตถุประสงค์หรือคำชี้แจงก่อนเริ่มทำแบบทดสอบ</p>
                        </div>
                        <fieldset class="lg:col-span-2">
                            <legend class="text-sm font-extrabold text-slate-800">รูปแบบการตกแต่ง</legend>
                            <div class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                                <?php foreach ($quizThemes as $themeValue => $themeInfo): ?>
                                    <?php $currentTheme = normalize_public_quiz_theme((string) ($selectedShare['theme'] ?? 'ocean')); ?>
                                    <label class="quiz-theme-option quiz-theme-option--<?= e($themeValue) ?> cursor-pointer rounded-xl border border-slate-200 p-3 has-[:checked]:ring-2 has-[:checked]:ring-sea">
                                        <span class="flex items-center gap-2">
                                            <input type="radio" name="theme" value="<?= e($themeValue) ?>" <?= $currentTheme === $themeValue ? 'checked' : '' ?>>
                                            <strong class="text-sm text-slate-800"><?= e($themeInfo['label']) ?></strong>
                                        </span>
                                        <small class="mt-2 block leading-5 text-slate-500"><?= e($themeInfo['description']) ?></small>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                        <fieldset class="lg:col-span-2" aria-describedby="certificate-mode-help">
                            <legend class="text-sm font-extrabold text-slate-800">การออกเกียรติบัตรเมื่อผ่านเกณฑ์</legend>
                            <p id="certificate-mode-help" class="mt-1 text-xs leading-5 text-slate-500">เลือกแหล่งแม่แบบให้ตรงกับประเภทของกิจกรรม เกียรติบัตรที่ออกแล้วจะจดจำแม่แบบที่ใช้ในขณะออก</p>
                            <div class="mt-3 grid gap-3 md:grid-cols-3">
                                <label class="certificate-mode-option flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 has-[:checked]:border-sea has-[:checked]:bg-teal-50 has-[:checked]:ring-2 has-[:checked]:ring-teal-100">
                                    <input type="radio" name="certificate_mode" value="none" class="mt-1 h-4 w-4" <?= $currentCertificateMode === 'none' ? 'checked' : '' ?>>
                                    <span><strong class="block text-sm text-slate-800">ไม่ออกเกียรติบัตร</strong><small class="mt-1 block leading-5 text-slate-500">แสดงเฉพาะคะแนนและผลผ่านเกณฑ์</small></span>
                                </label>
                                <label class="certificate-mode-option flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 has-[:checked]:border-sea has-[:checked]:bg-teal-50 has-[:checked]:ring-2 has-[:checked]:ring-teal-100">
                                    <input type="radio" name="certificate_mode" value="course" class="mt-1 h-4 w-4" <?= $currentCertificateMode === 'course' ? 'checked' : '' ?>>
                                    <span><strong class="block text-sm text-slate-800">ใช้แม่แบบหลักสูตร</strong><small class="mt-1 block leading-5 text-slate-500"><?= e((string) $selectedSet['course_title']) ?></small></span>
                                </label>
                                <label class="certificate-mode-option flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 has-[:checked]:border-sea has-[:checked]:bg-teal-50 has-[:checked]:ring-2 has-[:checked]:ring-teal-100">
                                    <input type="radio" name="certificate_mode" value="custom" class="mt-1 h-4 w-4" <?= $currentCertificateMode === 'custom' ? 'checked' : '' ?>>
                                    <span><strong class="block text-sm text-slate-800">แม่แบบเฉพาะแบบทดสอบ</strong><small class="mt-1 block leading-5 text-slate-500">แยกหัวข้อ ข้อความ โลโก้ ลายเซ็น และตำแหน่งทั้งหมด</small></span>
                                </label>
                            </div>
                            <?php if ($selectedShare): ?>
                                <a href="certificate_settings.php?share_id=<?= (int) $selectedShare['id'] ?>" class="mt-3 inline-flex min-h-11 items-center justify-center rounded-xl border border-amber-300 bg-amber-50 px-5 py-2.5 text-sm font-extrabold text-amber-900 hover:bg-amber-100 focus:outline-none focus:ring-4 focus:ring-amber-100">ออกแบบเกียรติบัตรเฉพาะแบบทดสอบ ↗</a>
                            <?php else: ?>
                                <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800">บันทึกเพื่อสร้างลิงก์แชร์ก่อน แล้วระบบจะแสดงปุ่มออกแบบแม่แบบเฉพาะ</p>
                            <?php endif; ?>
                        </fieldset>
                        <div class="lg:col-span-2">
                            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4">
                                <input type="checkbox" name="is_active" value="1" class="mt-1 h-4 w-4" <?= !$selectedShare || (int) $selectedShare['is_active'] === 1 ? 'checked' : '' ?>>
                                <span><strong class="block text-sm text-slate-800">เปิดรับคำตอบ</strong><small class="mt-1 block leading-5 text-slate-500">ปิดได้ชั่วคราวโดยลิงก์เดิมไม่เปลี่ยน</small></span>
                            </label>
                        </div>
                        <button class="rounded-xl bg-sea px-5 py-3 text-sm font-extrabold text-white shadow-sm hover:bg-teal-700 focus:outline-none focus:ring-4 focus:ring-teal-200 lg:col-span-2"><?= $selectedShare ? 'บันทึกการตั้งค่าการแชร์' : 'สร้างลิงก์แชร์ถาวร' ?></button>
                    </form>
                </section>

                <form method="post" onsubmit="return confirm('ยืนยันการลบชุดข้อสอบนี้?')">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="delete_set">
                    <input type="hidden" name="set_id" value="<?= $selectedSetId ?>">
                    <button class="quiz-library-danger"><?= admin_workspace_icon('trash') ?> ลบชุดข้อสอบนี้</button>
                </form>
            <?php else: ?>
                <div class="rounded-lg border border-slate-200 bg-white p-8 text-center shadow-sm"><h2 class="text-xl font-extrabold">เริ่มสร้างชุดข้อสอบกลาง</h2><p class="mt-2 text-sm text-slate-500">สร้างชุดก่อน แล้วเพิ่มคำถามหรือนำเข้าไฟล์ JSON และ Excel ได้ทันที</p></div>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php if (($_GET['panel'] ?? '') === 'new_set'): ?>
    <a class="curriculum-drawer-backdrop" href="questions.php?course_id=<?= $courseId ?>" aria-label="ปิดหน้าสร้างชุดข้อสอบ"></a>
    <aside class="curriculum-drawer" role="dialog" aria-modal="true" aria-labelledby="new-set-drawer-title" tabindex="-1" data-modal-drawer data-close-href="questions.php?course_id=<?= $courseId ?>">
        <div class="curriculum-drawer-header"><div><span>คลังข้อสอบกลาง</span><h2 id="new-set-drawer-title">สร้างชุดข้อสอบ</h2></div><a href="questions.php?course_id=<?= $courseId ?>" aria-label="ปิดหน้าสร้างชุดข้อสอบ">×</a></div>
        <form method="post" class="curriculum-drawer-form" data-disable-on-submit><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_set"><label>ชื่อชุดข้อสอบ<input name="title" required maxlength="255" placeholder="เช่น แบบทดสอบท้ายส่วนที่ 1"></label><label>คำอธิบาย<textarea name="description" rows="4"></textarea></label><label class="curriculum-form-check"><input type="checkbox" name="shuffle_questions" value="1"><span><strong>สลับลำดับโจทย์</strong><small>สุ่มลำดับคำถามใหม่เมื่อผู้เรียนเปิดชุดข้อสอบ</small></span></label><label class="curriculum-form-check"><input type="checkbox" name="shuffle_choices" value="1"><span><strong>สลับลำดับตัวเลือก</strong><small>สุ่มตัวเลือกใหม่โดยไม่กระทบเฉลย</small></span></label><button type="submit" class="curriculum-save-button">สร้างชุดข้อสอบ</button></form>
    </aside>
    <script>
    (() => {
        const drawer = document.querySelector('[data-modal-drawer]');
        if (!(drawer instanceof HTMLElement)) return;
        const focusables = () => Array.from(drawer.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), textarea:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])'));
        const firstInput = drawer.querySelector('input:not([type="hidden"])');
        if (firstInput instanceof HTMLElement) firstInput.focus(); else drawer.focus();
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                const closeHref = drawer.dataset.closeHref;
                if (closeHref) window.location.assign(closeHref);
                return;
            }
            if (event.key !== 'Tab') return;
            const list = focusables();
            if (!list.length) return;
            const first = list[0];
            const last = list[list.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        });
    })();
    </script>
<?php endif; ?>
<?php if ($selectedShare): ?>
<script src="<?= e(app_base_url()) ?>/assets/vendor/qrcode-1.0.0.min.js"></script>
<script>
(() => {
    const shareUrlInput = document.getElementById('public-share-url');
    const copyButton = document.getElementById('copy-public-share');
    const copyStatus = document.getElementById('share-copy-status');
    const qrContainer = document.getElementById('public-share-qr');
    const downloadButton = document.getElementById('download-public-qr');
    if (!shareUrlInput || !copyButton || !copyStatus || !qrContainer || !downloadButton) return;

    const shareUrl = shareUrlInput.value;
    const setStatus = (message, isError = false) => {
        copyStatus.textContent = message;
        copyStatus.classList.toggle('text-red-700', isError);
        copyStatus.classList.toggle('text-teal-700', !isError);
    };

    copyButton.addEventListener('click', async () => {
        try {
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(shareUrl);
            } else {
                shareUrlInput.focus();
                shareUrlInput.select();
                if (!document.execCommand('copy')) throw new Error('copy failed');
            }
            setStatus('คัดลอกลิงก์แล้ว พร้อมนำไปแชร์ได้ทันที');
        } catch (error) {
            setStatus('คัดลอกอัตโนมัติไม่ได้ กรุณาเลือกลิงก์แล้วคัดลอกด้วยตนเอง', true);
        }
    });

    if (typeof QRCode !== 'function') {
        qrContainer.textContent = 'ไม่สามารถโหลด QR Code ได้';
        downloadButton.disabled = true;
        setStatus('ยังคัดลอกลิงก์ไปแชร์ได้ตามปกติ แต่ไม่สามารถสร้าง QR Code ในขณะนี้', true);
        return;
    }

    new QRCode(qrContainer, {
        text: shareUrl,
        width: 144,
        height: 144,
        colorDark: '#083344',
        colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.H,
    });

    downloadButton.addEventListener('click', () => {
        const canvas = qrContainer.querySelector('canvas');
        const image = qrContainer.querySelector('img');
        const dataUrl = canvas ? canvas.toDataURL('image/png') : (image ? image.src : '');
        if (!dataUrl) {
            setStatus('ยังไม่สามารถดาวน์โหลด QR Code ได้ กรุณาลองใหม่', true);
            return;
        }
        const link = document.createElement('a');
        link.href = dataUrl;
        link.download = <?= json_encode('QR-' . (string) $selectedShare['public_title'] . '.png', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        document.body.appendChild(link);
        link.click();
        link.remove();
        setStatus('ดาวน์โหลด QR Code แล้ว');
    });
})();
</script>
<?php endif; ?>
<?php render_footer(); ?>
