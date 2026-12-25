<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_admin();
ensure_curriculum_tables();

$courseId = get_int('course_id');
$stmt = db()->prepare('SELECT * FROM courses WHERE id = ?');
$stmt->execute([$courseId]);
$course = $stmt->fetch();
if (!$course) {
    flash('ไม่พบหลักสูตร', 'error');
    redirect('index.php');
}

$lessonLabels = [
    'html' => 'บทเรียน HTML / ข้อความ',
    'video' => 'วิดีโอ URL',
    'embed' => 'Embed code',
    'google_drive' => 'Google Drive (เปิดในหน้าเรียน)',
    'link' => 'ลิงก์ภายนอก',
];
$driveLinkError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        require_valid_csrf_token();
        $action = (string) post('action');

        if ($action === 'reorder') {
            $locations = json_decode((string) post('item_locations'), true);
            if (!is_array($locations)) {
                throw new RuntimeException('ลำดับรายการไม่ถูกต้อง');
            }
            $owned = db()->prepare('SELECT id FROM curriculum_items WHERE course_id = ?');
            $owned->execute([$courseId]);
            $ownedIds = array_map('intval', array_column($owned->fetchAll(), 'id'));
            $incomingIds = array_map(fn ($item) => (int) ($item['id'] ?? 0), $locations);
            sort($ownedIds);
            $checkIds = $incomingIds;
            sort($checkIds);
            if ($ownedIds !== $checkIds) {
                throw new RuntimeException('ไม่สามารถจัดลำดับรายการข้ามหลักสูตรได้');
            }
            $sectionStmt = db()->prepare('SELECT id FROM curriculum_sections WHERE course_id = ?');
            $sectionStmt->execute([$courseId]);
            $ownedSections = array_flip(array_map('intval', array_column($sectionStmt->fetchAll(), 'id')));
            $update = db()->prepare('UPDATE curriculum_items SET section_id = ?, sort_order = ?, updated_at = NOW() WHERE id = ? AND course_id = ?');
            $sectionOrders = [];
            foreach ($locations as $location) {
                $sectionId = (int) ($location['section_id'] ?? 0);
                if (!isset($ownedSections[$sectionId])) {
                    throw new RuntimeException('ไม่พบส่วนที่ต้องการจัดลำดับ');
                }
                $sectionOrders[$sectionId] = ($sectionOrders[$sectionId] ?? 0) + 10;
                $update->execute([$sectionId, $sectionOrders[$sectionId], (int) $location['id'], $courseId]);
            }
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true]);
            exit;
        }

        if ($action === 'save_section') {
            $title = trim((string) post('title'));
            if ($title === '') {
                throw new RuntimeException('กรุณากรอกชื่อส่วน');
            }
            $sectionId = (int) post('section_id');
            if ($sectionId > 0) {
                $stmt = db()->prepare('UPDATE curriculum_sections SET title = ?, description = ? WHERE id = ? AND course_id = ?');
                $stmt->execute([$title, trim((string) post('description')), $sectionId, $courseId]);
                flash('บันทึกข้อมูลส่วนแล้ว');
            } else {
                $stmt = db()->prepare('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM curriculum_sections WHERE course_id = ?');
                $stmt->execute([$courseId]);
                $order = (int) $stmt->fetchColumn();
                $stmt = db()->prepare('INSERT INTO curriculum_sections (course_id, title, description, sort_order) VALUES (?, ?, ?, ?)');
                $stmt->execute([$courseId, $title, trim((string) post('description')), $order]);
                flash('เพิ่มส่วนใหม่แล้ว');
            }
        } elseif ($action === 'delete_section') {
            $sectionId = (int) post('section_id');
            $stmt = db()->prepare('SELECT COUNT(*) FROM curriculum_items WHERE section_id = ? AND course_id = ?');
            $stmt->execute([$sectionId, $courseId]);
            if ((int) $stmt->fetchColumn() > 0) {
                throw new RuntimeException('กรุณาย้ายหรือลบรายการภายในส่วนนี้ก่อน');
            }
            $stmt = db()->prepare('SELECT COUNT(*) FROM curriculum_sections WHERE course_id = ?');
            $stmt->execute([$courseId]);
            if ((int) $stmt->fetchColumn() <= 1) {
                throw new RuntimeException('หลักสูตรต้องมีอย่างน้อยหนึ่งส่วน');
            }
            db()->prepare('DELETE FROM curriculum_sections WHERE id = ? AND course_id = ?')->execute([$sectionId, $courseId]);
            flash('ลบส่วนแล้ว');
        } elseif ($action === 'move_section') {
            $sectionId = (int) post('section_id');
            $direction = post('direction') === 'up' ? -1 : 1;
            $sections = curriculum_sections($courseId);
            $index = array_search($sectionId, array_map(fn ($section) => (int) $section['id'], $sections), true);
            $swapIndex = $index === false ? -1 : $index + $direction;
            if ($index !== false && isset($sections[$swapIndex])) {
                $stmt = db()->prepare('UPDATE curriculum_sections SET sort_order = ? WHERE id = ? AND course_id = ?');
                $stmt->execute([(int) $sections[$swapIndex]['sort_order'], $sectionId, $courseId]);
                $stmt->execute([(int) $sections[$index]['sort_order'], (int) $sections[$swapIndex]['id'], $courseId]);
            }
        } elseif ($action === 'move_item') {
            $itemId = (int) post('item_id');
            $direction = post('direction') === 'up' ? -1 : 1;
            $itemStmt = db()->prepare('SELECT id, section_id FROM curriculum_items WHERE id = ? AND course_id = ?');
            $itemStmt->execute([$itemId, $courseId]);
            $targetItem = $itemStmt->fetch();
            if ($targetItem) {
                $listStmt = db()->prepare('SELECT id FROM curriculum_items WHERE course_id = ? AND section_id = ? ORDER BY sort_order ASC, id ASC');
                $listStmt->execute([$courseId, (int) $targetItem['section_id']]);
                $orderedIds = array_map('intval', array_column($listStmt->fetchAll(), 'id'));
                $index = array_search($itemId, $orderedIds, true);
                $swapIndex = $index === false ? -1 : $index + $direction;
                if ($index !== false && isset($orderedIds[$swapIndex])) {
                    [$orderedIds[$index], $orderedIds[$swapIndex]] = [$orderedIds[$swapIndex], $orderedIds[$index]];
                    $update = db()->prepare('UPDATE curriculum_items SET sort_order = ?, updated_at = NOW() WHERE id = ? AND course_id = ?');
                    foreach ($orderedIds as $pos => $orderedId) {
                        $update->execute([($pos + 1) * 10, $orderedId, $courseId]);
                    }
                    flash('ปรับลำดับรายการแล้ว');
                }
            }
        } elseif ($action === 'toggle_requirement') {
            db()->prepare('UPDATE curriculum_items SET requires_previous = ? WHERE id = ? AND course_id = ?')
                ->execute([isset($_POST['requires_previous']) ? 1 : 0, (int) post('item_id'), $courseId]);
            flash('อัปเดตเงื่อนไขการเรียนแล้ว');
        } elseif ($action === 'set_quiz_role') {
            $quizRole = normalize_curriculum_quiz_role((string) post('quiz_role', 'auto'));
            db()->prepare("UPDATE curriculum_items SET quiz_role = ? WHERE id = ? AND course_id = ? AND item_type = 'quiz_set'")
                ->execute([$quizRole, (int) post('item_id'), $courseId]);
            flash('อัปเดตประเภทชุดข้อสอบแล้ว');
        } elseif ($action === 'delete_item') {
            $stmt = db()->prepare('SELECT item_type, lesson_id FROM curriculum_items WHERE id = ? AND course_id = ?');
            $stmt->execute([(int) post('item_id'), $courseId]);
            $item = $stmt->fetch();
            if (!$item) {
                throw new RuntimeException('ไม่พบรายการที่ต้องการลบ');
            }
            if ($item['item_type'] === 'lesson') {
                db()->prepare('DELETE FROM lessons WHERE id = ? AND course_id = ?')->execute([(int) $item['lesson_id'], $courseId]);
            } else {
                db()->prepare('DELETE FROM curriculum_items WHERE id = ? AND course_id = ?')->execute([(int) post('item_id'), $courseId]);
            }
            flash('นำรายการออกจากลำดับแล้ว');
        } elseif ($action === 'save_lesson') {
            $title = trim((string) post('title'));
            $contentType = (string) post('content_type', 'html');
            $content = trim((string) post('content'));
            $sectionId = (int) post('section_id');
            $lessonId = (int) post('lesson_id');
            if ($contentType === 'google_drive' && google_drive_preview_url($content) === null) {
                $driveLinkError = 'กรุณาวางลิงก์แชร์ของไฟล์จาก Google Drive หรือ Google Docs, Sheets และ Slides';
                throw new RuntimeException($driveLinkError);
            }
            if ($contentType === 'link') {
                $content = normalize_lesson_link_url($content);
                if ($content === '') {
                    throw new RuntimeException('กรุณากรอก URL ลิงก์ที่ขึ้นต้นด้วย http:// หรือ https://');
                }
            }
            if ($title === '' || $content === '' || !isset($lessonLabels[$contentType])) {
                throw new RuntimeException('กรุณากรอกข้อมูลบทเรียนหรือสื่อให้ครบ');
            }
            $stmt = db()->prepare('SELECT COUNT(*) FROM curriculum_sections WHERE id = ? AND course_id = ?');
            $stmt->execute([$sectionId, $courseId]);
            if ((int) $stmt->fetchColumn() !== 1) {
                throw new RuntimeException('ไม่พบส่วนที่เลือก');
            }
            $supportsDuration = in_array($contentType, ['video', 'embed'], true);
            $supportsSeekControl = $contentType === 'video' || ($contentType === 'embed' && is_youtube_content($content));
            $allowSeek = $supportsSeekControl && !isset($_POST['allow_seek']) ? 0 : 1;
            $durationValue = trim((string) post('video_duration_seconds'));
            $videoDurationSeconds = $supportsDuration && $durationValue !== ''
                ? max(0, (int) $durationValue)
                : null;
            if ($videoDurationSeconds === 0) {
                $videoDurationSeconds = null;
            }
            if ($contentType === 'google_drive') {
                ensure_lesson_google_drive_type();
            }
            if ($lessonId > 0) {
                db()->prepare('UPDATE lessons SET title = ?, content_type = ?, content = ?, allow_seek = ?, video_duration_seconds = ? WHERE id = ? AND course_id = ?')
                    ->execute([$title, $contentType, $content, $allowSeek, $videoDurationSeconds, $lessonId, $courseId]);
            } else {
                db()->prepare('INSERT INTO lessons (course_id, title, content_type, content, allow_seek, video_duration_seconds, sort_order) VALUES (?, ?, ?, ?, ?, ?, 1)')
                    ->execute([$courseId, $title, $contentType, $content, $allowSeek, $videoDurationSeconds]);
                $lessonId = (int) db()->lastInsertId();
            }
            $itemId = sync_curriculum_item($courseId, 'lesson', $lessonId, $sectionId);
            db()->prepare('UPDATE curriculum_items SET section_id = ?, requires_previous = ? WHERE id = ? AND course_id = ?')
                ->execute([$sectionId, isset($_POST['requires_previous']) ? 1 : 0, $itemId, $courseId]);
            flash('บันทึกบทเรียนหรือสื่อแล้ว');
        } elseif ($action === 'place_quiz_set') {
            $quizSetId = (int) post('quiz_set_id');
            $sectionId = (int) post('section_id');
            $stmt = db()->prepare('SELECT COUNT(*) FROM curriculum_sections WHERE id = ? AND course_id = ?');
            $stmt->execute([$sectionId, $courseId]);
            if ((int) $stmt->fetchColumn() !== 1) {
                throw new RuntimeException('ไม่พบส่วนที่เลือก');
            }
            $stmt = db()->prepare(
                'SELECT COUNT(*) FROM quiz_sets qs
                 WHERE qs.id = ?
                   AND EXISTS (SELECT 1 FROM quiz_set_questions qsq WHERE qsq.quiz_set_id = qs.id)'
            );
            $stmt->execute([$quizSetId]);
            if ((int) $stmt->fetchColumn() !== 1) {
                throw new RuntimeException('กรุณาเลือกชุดข้อสอบที่มีคำถามแล้ว');
            }
            $itemId = sync_curriculum_item($courseId, 'quiz_set', $quizSetId, $sectionId);
            $quizRole = normalize_curriculum_quiz_role((string) post('quiz_role', 'auto'));
            db()->prepare('UPDATE curriculum_items SET section_id = ?, requires_previous = ?, quiz_role = ? WHERE id = ? AND course_id = ?')
                ->execute([$sectionId, isset($_POST['requires_previous']) ? 1 : 0, $quizRole, $itemId, $courseId]);
            flash('เพิ่มชุดข้อสอบลงในลำดับแล้ว');
        }
    } catch (Throwable $e) {
        if ((string) post('action') === 'reorder') {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($driveLinkError === null) {
            flash($e->getMessage(), 'error');
        }
    }
    if ($driveLinkError === null) {
        redirect('lessons.php?course_id=' . $courseId);
    }
    http_response_code(422);
}

$sections = curriculum_sections($courseId);
$items = curriculum_items($courseId);
$itemsBySection = [];
foreach ($items as $item) {
    $itemsBySection[(int) $item['section_id']][] = $item;
}
$lessonCount = count(array_filter($items, fn ($item) => $item['item_type'] === 'lesson'));
$quizSetCount = count($items) - $lessonCount;
$allQuizSets = quiz_sets($courseId);
$availableQuizSets = array_values(array_filter($allQuizSets, fn ($set) => (int) $set['question_count'] > 0));
$panel = $driveLinkError !== null ? 'lesson' : (string) ($_GET['panel'] ?? '');
$selectedSectionId = get_int('section_id', (int) ($sections[0]['id'] ?? 0));
$editingLesson = null;
$editingSection = null;
if ($panel === 'lesson' && get_int('edit') > 0) {
    $stmt = db()->prepare('SELECT l.*, ci.section_id, ci.requires_previous FROM lessons l INNER JOIN curriculum_items ci ON ci.lesson_id = l.id WHERE l.id = ? AND l.course_id = ?');
    $stmt->execute([get_int('edit'), $courseId]);
    $editingLesson = $stmt->fetch() ?: null;
    $selectedSectionId = (int) ($editingLesson['section_id'] ?? $selectedSectionId);
}
if ($panel === 'section' && get_int('edit') > 0) {
    $stmt = db()->prepare('SELECT * FROM curriculum_sections WHERE id = ? AND course_id = ?');
    $stmt->execute([get_int('edit'), $courseId]);
    $editingSection = $stmt->fetch() ?: null;
}
$lessonForm = $editingLesson ?? [];
if ($driveLinkError !== null) {
    $selectedSectionId = $sectionId;
    $lessonForm = [
        'id' => $lessonId,
        'title' => $title,
        'content_type' => $contentType,
        'content' => $content,
        'requires_previous' => isset($_POST['requires_previous']) ? 1 : 0,
    ];
}
$isDriveLesson = ($lessonForm['content_type'] ?? 'html') === 'google_drive';

render_header('จัดลำดับบทเรียนและสื่อ', 'admin');
?>
<section class="curriculum-admin">
    <div class="curriculum-admin-shell">
        <div class="curriculum-page-heading">
            <div>
                <a href="index.php" class="curriculum-back-link">← กลับหลังบ้าน</a>
                <h1>จัดลำดับบทเรียนและสื่อ</h1>
                <p><?= e($course['title']) ?></p>
            </div>
            <div class="curriculum-heading-actions">
                <a href="questions.php?course_id=<?= $courseId ?>" class="curriculum-secondary-button">คลังชุดข้อสอบ</a>
                <a href="lessons.php?course_id=<?= $courseId ?>&panel=section" class="curriculum-primary-button">+ เพิ่มส่วน</a>
            </div>
        </div>
        <div class="curriculum-summary">
            <div><strong><?= count($sections) ?></strong><span>ส่วน</span></div>
            <div><strong><?= $lessonCount ?></strong><span>บทเรียน / สื่อ</span></div>
            <div><strong><?= $quizSetCount ?></strong><span>ชุดข้อสอบในลำดับ</span></div>
            <p>แบ่งเนื้อหาเป็นส่วน เพิ่มสื่อหรือเลือกชุดข้อสอบจากคลังกลาง แล้วลากรายการข้ามส่วนเพื่อจัดลำดับใหม่ <?php render_help_tooltip('เงื่อนไขต้องเรียนก่อนและวิดีโอ', 'เปิดสวิตช์ "ต้องเรียนก่อน" เพื่อล็อกรายการจนกว่าผู้เรียนจะทำรายการก่อนหน้าครบ สำหรับวิดีโอที่ติดตาม ระบบจะบันทึกเมื่อดูจนจบ', 'admin-curriculum'); ?></p>
        </div>

        <?php foreach ($sections as $sectionIndex => $section): ?>
            <?php $sectionItems = $itemsBySection[(int) $section['id']] ?? []; ?>
            <div class="curriculum-board curriculum-section-board">
                <div class="curriculum-board-header">
                    <div>
                        <span class="curriculum-section-dot" aria-hidden="true"></span>
                        <h2 class="inline text-base font-extrabold text-ink">ส่วนที่ <?= $sectionIndex + 1 ?> · <?= e($section['title']) ?></h2>
                    </div>
                    <div class="curriculum-section-actions">
                        <span><?= count($sectionItems) ?> รายการ</span>
                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="move_section">
                            <input type="hidden" name="section_id" value="<?= (int) $section['id'] ?>">
                            <button type="submit" name="direction" value="up" title="เลื่อนส่วนขึ้น" aria-label="<?= e('เลื่อนส่วน ' . $section['title'] . ' ขึ้น') ?>"<?= $sectionIndex === 0 ? ' disabled' : '' ?>>↑</button>
                            <button type="submit" name="direction" value="down" title="เลื่อนส่วนลง" aria-label="<?= e('เลื่อนส่วน ' . $section['title'] . ' ลง') ?>"<?= $sectionIndex === count($sections) - 1 ? ' disabled' : '' ?>>↓</button>
                        </form>
                        <a href="lessons.php?course_id=<?= $courseId ?>&panel=section&edit=<?= (int) $section['id'] ?>">แก้ไขส่วน</a>
                    </div>
                </div>
                <div class="curriculum-list" data-section-id="<?= (int) $section['id'] ?>">
                    <?php if (!$sectionItems): ?><div class="curriculum-empty"><strong>ยังไม่มีรายการในส่วนนี้</strong><p>เพิ่มบทเรียน หรือเลือกชุดข้อสอบจากคลังกลาง</p></div><?php endif; ?>
                    <?php foreach ($sectionItems as $index => $item): ?>
                        <?php $isQuizSet = $item['item_type'] === 'quiz_set'; ?>
                        <?php
                        $effectiveQuizRole = (string) ($item['effective_quiz_role'] ?? 'post');
                        $configuredQuizRole = normalize_curriculum_quiz_role((string) ($item['quiz_role'] ?? 'auto'));
                        $rowDescription = $isQuizSet
                            ? (int) $item['quiz_question_total'] . ' ข้อ · ' . ($effectiveQuizRole === 'pre' ? 'ก่อนเรียน (ไม่คิดเกณฑ์เกียรติบัตร)' : 'หลังเรียน (คิดคะแนนเกียรติบัตร)')
                            : ($lessonLabels[$item['content_type']] ?? $item['content_type']);
                        if (!$isQuizSet && !empty($item['video_duration_seconds'])) {
                            $durationLabel = format_learning_duration((int) ($item['video_duration_seconds'] ?? 0));
                            $rowDescription .= $durationLabel !== '' ? ' · ' . $durationLabel : '';
                        } elseif (!$isQuizSet && lesson_requires_video_completion($item)) {
                            $rowDescription .= ' · ยังไม่ระบุเวลา';
                        }
                        if (!$isQuizSet && lesson_requires_video_completion($item)) {
                            $rowDescription .= (int) ($item['allow_seek'] ?? 1) === 1 ? ' · กรอได้' : ' · ห้ามกรอข้าม';
                        }
                        ?>
                        <article class="curriculum-row <?= $isQuizSet ? 'is-question' : '' ?>" draggable="true" data-item-id="<?= (int) $item['id'] ?>">
                            <span class="curriculum-drag" title="ลากเพื่อจัดลำดับ" aria-hidden="true">⋮⋮</span>
                            <span class="curriculum-order"><?= $index + 1 ?></span>
                            <span class="curriculum-type-icon <?= $isQuizSet ? 'is-question' : '' ?>" aria-hidden="true">
                                <?php if ($isQuizSet): ?><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 7h8M8 12h8M8 17h5"/><rect x="4" y="3.75" width="16" height="16.5" rx="2"/></svg>
                                <?php else: ?><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9.25 8 6 4-6 4V8Z"/><rect x="3.75" y="5.25" width="16.5" height="13.5" rx="2"/></svg><?php endif; ?>
                            </span>
                            <div class="curriculum-row-copy">
                                <strong><?= e($item['title']) ?></strong>
                                <span><?= e($rowDescription) ?></span>
                            </div>
                            <div class="curriculum-row-controls">
                                <?php if ($isQuizSet): ?>
                                    <form method="post" class="curriculum-role-form">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="set_quiz_role">
                                        <input type="hidden" name="item_id" value="<?= (int) $item['id'] ?>">
                                        <select name="quiz_role" class="curriculum-role-select <?= $effectiveQuizRole === 'pre' ? 'is-pre' : 'is-post' ?>" aria-label="<?= e('ประเภทชุดข้อสอบ ' . $item['title']) ?>" onchange="this.form.submit()">
                                            <option value="auto" <?= $configuredQuizRole === 'auto' ? 'selected' : '' ?>>อัตโนมัติ (<?= $effectiveQuizRole === 'pre' ? 'ก่อนเรียน' : 'หลังเรียน' ?>)</option>
                                            <option value="pre" <?= $configuredQuizRole === 'pre' ? 'selected' : '' ?>>ก่อนเรียน (ไม่คิดเกียรติบัตร)</option>
                                            <option value="post" <?= $configuredQuizRole === 'post' ? 'selected' : '' ?>>หลังเรียน (คิดเกียรติบัตร)</option>
                                        </select>
                                    </form>
                                <?php endif; ?>
                                <form method="post" class="curriculum-switch-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="toggle_requirement"><input type="hidden" name="item_id" value="<?= (int) $item['id'] ?>"><label class="curriculum-switch"><span>ต้องเรียนก่อน</span><input type="checkbox" name="requires_previous" value="1" <?= (int) $item['requires_previous'] === 1 ? 'checked' : '' ?> onchange="this.form.submit()"><i></i></label></form>
                                <?php if (count($sectionItems) > 1): ?>
                                <form method="post" class="inline-flex items-center gap-1">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="move_item">
                                    <input type="hidden" name="item_id" value="<?= (int) $item['id'] ?>">
                                    <button type="submit" name="direction" value="up" class="curriculum-icon-button" title="เลื่อนขึ้น" aria-label="<?= e('เลื่อน ' . $item['title'] . ' ขึ้น') ?>"<?= $index === 0 ? ' disabled' : '' ?>>↑</button>
                                    <button type="submit" name="direction" value="down" class="curriculum-icon-button" title="เลื่อนลง" aria-label="<?= e('เลื่อน ' . $item['title'] . ' ลง') ?>"<?= $index === count($sectionItems) - 1 ? ' disabled' : '' ?>>↓</button>
                                </form>
                                <?php endif; ?>
                                <?php if ($isQuizSet): ?>
                                    <a class="curriculum-icon-button" href="questions.php?course_id=<?= $courseId ?>&set_id=<?= (int) $item['quiz_set_id'] ?>" title="จัดการชุดข้อสอบ" aria-label="<?= e('จัดการชุดข้อสอบ ' . $item['title']) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14.5 5.5 4 4M5 19l3.7-.8L19 7.9a1.4 1.4 0 0 0 0-2l-.9-.9a1.4 1.4 0 0 0-2 0L5.8 15.3 5 19Z"/></svg></a>
                                <?php else: ?>
                                    <a class="curriculum-icon-button" href="lessons.php?course_id=<?= $courseId ?>&panel=lesson&section_id=<?= (int) $section['id'] ?>&edit=<?= (int) $item['lesson_id'] ?>" title="แก้ไข" aria-label="<?= e('แก้ไขบทเรียน ' . $item['title']) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14.5 5.5 4 4M5 19l3.7-.8L19 7.9a1.4 1.4 0 0 0 0-2l-.9-.9a1.4 1.4 0 0 0-2 0L5.8 15.3 5 19Z"/></svg></a>
                                <?php endif; ?>
                                <form method="post" onsubmit="return confirm('ยืนยันการนำรายการนี้ออกจากลำดับ?')"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete_item"><input type="hidden" name="item_id" value="<?= (int) $item['id'] ?>"><button type="submit" class="curriculum-icon-button is-danger" title="ลบ" aria-label="<?= e('นำ ' . $item['title'] . ' ออกจากลำดับ') ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4.75 7.25h14.5M9 7.25v-2h6v2m-8.5 0 .75 12h9.5l.75-12M10 10.5v5.5m4-5.5v5.5"/></svg></button></form>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
                <div class="curriculum-board-footer">
                    <a href="lessons.php?course_id=<?= $courseId ?>&panel=lesson&section_id=<?= (int) $section['id'] ?>" class="curriculum-primary-button">+ เพิ่มบทเรียน / สื่อ</a>
                    <a href="lessons.php?course_id=<?= $courseId ?>&panel=quiz_set&section_id=<?= (int) $section['id'] ?>" class="curriculum-outline-button">+ เลือกชุดข้อสอบ</a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if (in_array($panel, ['lesson', 'quiz_set', 'section'], true)): ?>
        <a class="curriculum-drawer-backdrop" href="lessons.php?course_id=<?= $courseId ?>" aria-label="ปิด"></a>
        <?php if ($panel === 'quiz_set'): ?>
        <?php
        $targetSectionTitle = '';
        foreach ($sections as $sectionOption) {
            if ((int) $sectionOption['id'] === $selectedSectionId) {
                $targetSectionTitle = (string) $sectionOption['title'];
                break;
            }
        }
        $courseQuizSetTotal = count(array_filter($availableQuizSets, fn ($set) => (int) ($set['course_id'] ?? 0) === $courseId));
        $unusedQuizSetTotal = count(array_filter($availableQuizSets, fn ($set) => (int) ($set['usage_count'] ?? 0) === 0));
        ?>
        <aside class="curriculum-drawer quiz-picker" role="dialog" aria-modal="true" aria-labelledby="quiz-picker-title" data-quiz-picker data-close-href="lessons.php?course_id=<?= $courseId ?>">
            <header class="quiz-picker-header">
                <span class="quiz-picker-header-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M8 7h8M8 12h8M8 17h5"/><rect x="4" y="3.75" width="16" height="16.5" rx="2"/></svg></span>
                <div class="quiz-picker-header-copy">
                    <span>คลังข้อสอบกลาง</span>
                    <h2 id="quiz-picker-title">เลือกชุดข้อสอบ</h2>
                    <?php if ($targetSectionTitle !== ''): ?><p>เพิ่มลงใน <strong><?= e($targetSectionTitle) ?></strong></p><?php endif; ?>
                </div>
                <a class="quiz-picker-close" href="lessons.php?course_id=<?= $courseId ?>" aria-label="ปิด"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></a>
            </header>
            <form method="post" class="quiz-picker-form" data-quiz-picker-form>
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="place_quiz_set">
                <input type="hidden" name="section_id" value="<?= $selectedSectionId ?>">
                <?php if ($availableQuizSets): ?>
                    <div class="quiz-picker-toolbar">
                        <label class="quiz-picker-search">
                            <span class="sr-only">ค้นหาชุดข้อสอบ</span>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.25 4.25"/></svg>
                            <input type="search" data-quiz-search placeholder="พิมพ์ชื่อชุดข้อสอบ หรือชื่อหลักสูตร..." autocomplete="off" autofocus aria-controls="quiz-picker-list">
                            <button type="button" class="quiz-picker-clear" data-quiz-clear hidden aria-label="ล้างคำค้นหา"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 7l10 10M17 7 7 17"/></svg></button>
                        </label>
                        <div class="quiz-picker-filters" role="group" aria-label="กรองชุดข้อสอบ">
                            <button type="button" class="is-active" data-quiz-filter="all" aria-pressed="true">ทั้งหมด <span><?= count($availableQuizSets) ?></span></button>
                            <button type="button" data-quiz-filter="course" aria-pressed="false">หลักสูตรนี้ <span><?= $courseQuizSetTotal ?></span></button>
                            <button type="button" data-quiz-filter="unused" aria-pressed="false">ยังไม่ถูกใช้ <span><?= $unusedQuizSetTotal ?></span></button>
                        </div>
                        <p class="quiz-picker-count" data-quiz-count aria-live="polite">แสดง <?= count($availableQuizSets) ?> จาก <?= count($availableQuizSets) ?> ชุด</p>
                    </div>
                    <div class="quiz-picker-list" id="quiz-picker-list" role="radiogroup" aria-label="รายการชุดข้อสอบ">
                        <?php foreach ($availableQuizSets as $set): ?>
                            <?php
                            $setUsage = (int) ($set['usage_count'] ?? 0);
                            $setIsCourse = (int) ($set['course_id'] ?? 0) === $courseId;
                            $setCourseTitle = (string) ($set['course_title'] ?? '');
                            ?>
                            <label class="quiz-picker-item" data-quiz-item data-search="<?= e(mb_strtolower((string) $set['title'] . ' ' . $setCourseTitle)) ?>" data-course="<?= $setIsCourse ? '1' : '0' ?>" data-unused="<?= $setUsage === 0 ? '1' : '0' ?>">
                                <input type="radio" name="quiz_set_id" value="<?= (int) $set['id'] ?>" required>
                                <span class="quiz-picker-item-icon" aria-hidden="true"><?= (int) $set['question_count'] ?><small>ข้อ</small></span>
                                <span class="quiz-picker-item-copy">
                                    <strong data-quiz-title><?= e($set['title']) ?></strong>
                                    <?php if ($setCourseTitle !== ''): ?><span class="quiz-picker-item-course" data-quiz-course><?= e($setCourseTitle) ?></span><?php endif; ?>
                                    <span class="quiz-picker-item-tags">
                                        <?php if ($setIsCourse): ?><em class="is-course">หลักสูตรนี้</em><?php endif; ?>
                                        <?php if ($setUsage > 0): ?><em class="is-used">ใช้แล้ว <?= $setUsage ?> จุด</em><?php else: ?><em class="is-new">ยังไม่ถูกใช้</em><?php endif; ?>
                                    </span>
                                </span>
                                <span class="quiz-picker-item-check" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m6 12.5 4 4 8-9"/></svg></span>
                            </label>
                        <?php endforeach; ?>
                        <div class="quiz-picker-empty" data-quiz-empty hidden>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.25 4.25M8.5 11h5"/></svg>
                            <strong>ไม่พบชุดข้อสอบที่ตรงกับคำค้นหา</strong>
                            <span>ลองพิมพ์คำอื่น หรือเปลี่ยนตัวกรอง</span>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="quiz-picker-empty is-static">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 7h8M8 12h8M8 17h5"/><rect x="4" y="3.75" width="16" height="16.5" rx="2"/></svg>
                        <strong>ยังไม่มีชุดข้อสอบที่มีคำถามพร้อมใช้</strong>
                        <span>สร้างชุดข้อสอบและเพิ่มคำถามในคลังก่อน แล้วกลับมาเลือกที่นี่</span>
                    </div>
                <?php endif; ?>
                <footer class="quiz-picker-footer">
                    <div class="quiz-picker-role-row">
                        <span class="quiz-picker-role-label">ประเภทข้อสอบ</span>
                        <div class="quiz-picker-role-options" role="radiogroup" aria-label="ประเภทข้อสอบ">
                            <label><input type="radio" name="quiz_role" value="auto" checked><span>อัตโนมัติ</span></label>
                            <label><input type="radio" name="quiz_role" value="pre"><span>ก่อนเรียน (ไม่คิดเกียรติบัตร)</span></label>
                            <label><input type="radio" name="quiz_role" value="post"><span>หลังเรียน (คิดเกียรติบัตร)</span></label>
                        </div>
                    </div>
                    <label class="quiz-picker-check"><input type="checkbox" name="requires_previous" value="1" checked><span><strong>ต้องเรียนรายการก่อนหน้าให้ครบ</strong><small>ผู้เรียนจะเปิดชุดข้อสอบเมื่อผ่านลำดับก่อนหน้าแล้ว</small></span></label>
                    <div class="quiz-picker-actions">
                        <a class="quiz-picker-link" href="questions.php?course_id=<?= $courseId ?>">+ สร้างชุดข้อสอบใหม่ในคลัง</a>
                        <?php if ($availableQuizSets): ?><button type="submit" class="quiz-picker-submit" data-quiz-submit><span data-quiz-submit-label>เพิ่มชุดข้อสอบในส่วนนี้</span></button><?php endif; ?>
                    </div>
                </footer>
            </form>
        </aside>
        <?php else: ?>
        <?php
        $modalSectionTitle = '';
        $modalSectionNumber = count($sections) + 1;
        foreach ($sections as $sectionIndex => $sectionOption) {
            if ((int) $sectionOption['id'] === $selectedSectionId) {
                $modalSectionTitle = (string) $sectionOption['title'];
            }
            if ($editingSection && (int) $sectionOption['id'] === (int) $editingSection['id']) {
                $modalSectionNumber = $sectionIndex + 1;
            }
        }
        $editingSectionItemTotal = $editingSection ? count($itemsBySection[(int) $editingSection['id']] ?? []) : 0;
        $currentLessonType = (string) ($lessonForm['content_type'] ?? 'html');
        if (!isset($lessonLabels[$currentLessonType])) {
            $currentLessonType = 'html';
        }
        $lessonTypeMeta = [
            'html' => ['desc' => 'ข้อความหรือโค้ด HTML', 'icon' => '<path d="M7 4.75h7l4 4V19.25H7z"/><path d="M14 4.75v4h4M9.5 12.5h6M9.5 15.5h4"/>'],
            'video' => ['desc' => 'ติดตามการดูจนจบ', 'icon' => '<rect x="3.75" y="5.25" width="16.5" height="13.5" rx="2.5"/><path d="m10 9 5 3-5 3V9Z"/>'],
            'embed' => ['desc' => 'iframe จาก YouTube, Canva', 'icon' => '<path d="m8.5 8-4 4 4 4M15.5 8l4 4-4 4M13.25 6.5l-2.5 11"/>'],
            'google_drive' => ['desc' => 'PDF, Docs, Slides', 'icon' => '<path d="M9 4.75h6l5.25 9-3 5.5H6.75l-3-5.5L9 4.75Z"/><path d="M9 4.75 14.25 14h6M15 4.75 9.75 14l-3 5.25M3.75 13.75h10.5"/>'],
            'link' => ['desc' => 'เปิดเว็บไซต์ภายนอก', 'icon' => '<path d="M10 14a4 4 0 0 0 5.66 0l2.83-2.83a4 4 0 0 0-5.66-5.66l-1.06 1.06"/><path d="M14 10a4 4 0 0 0-5.66 0l-2.83 2.83a4 4 0 0 0 5.66 5.66l1.06-1.06"/>'],
        ];
        ?>
        <aside class="curriculum-drawer quiz-picker curriculum-modal <?= $panel === 'section' ? 'is-compact' : 'is-editor' ?>" role="dialog" aria-modal="true" aria-labelledby="curriculum-modal-title" data-curriculum-modal data-close-href="lessons.php?course_id=<?= $courseId ?>">
            <header class="quiz-picker-header">
                <?php if ($panel === 'section'): ?>
                    <span class="quiz-picker-header-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m12 4 8.25 4.25L12 12.5 3.75 8.25 12 4Z"/><path d="m3.75 12 8.25 4.25L20.25 12M3.75 15.75 12 20l8.25-4.25"/></svg></span>
                    <div class="quiz-picker-header-copy">
                        <span>ส่วนของหลักสูตร</span>
                        <h2 id="curriculum-modal-title"><?= $editingSection ? 'แก้ไขส่วน' : 'เพิ่มส่วนใหม่' ?></h2>
                        <p><?= $editingSection ? 'ส่วนที่ ' . $modalSectionNumber . ' · มี ' . $editingSectionItemTotal . ' รายการ' : 'จัดกลุ่มบทเรียนและชุดข้อสอบให้ผู้เรียนเห็นเป็นลำดับชัดเจน' ?></p>
                    </div>
                <?php else: ?>
                    <span class="quiz-picker-header-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3.75" y="5.25" width="16.5" height="13.5" rx="2.5"/><path d="m10 9 5 3-5 3V9Z"/></svg></span>
                    <div class="quiz-picker-header-copy">
                        <span>บทเรียน / สื่อ</span>
                        <h2 id="curriculum-modal-title"><?= $editingLesson ? 'แก้ไขบทเรียน / สื่อ' : 'เพิ่มบทเรียน / สื่อ' ?></h2>
                        <?php if ($modalSectionTitle !== ''): ?><p><?= $editingLesson ? 'อยู่ใน' : 'เพิ่มลงใน' ?> <strong><?= e($modalSectionTitle) ?></strong></p><?php endif; ?>
                    </div>
                <?php endif; ?>
                <a class="quiz-picker-close" href="lessons.php?course_id=<?= $courseId ?>" aria-label="ปิด"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></a>
            </header>
            <?php if ($panel === 'section'): ?>
                <?php if ($editingSection): ?><form method="post" id="section-delete-form" hidden onsubmit="return confirm('ยืนยันการลบส่วนนี้?')"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete_section"><input type="hidden" name="section_id" value="<?= (int) $editingSection['id'] ?>"></form><?php endif; ?>
                <form method="post" class="quiz-picker-form curriculum-modal-form" data-section-form>
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="save_section">
                    <input type="hidden" name="section_id" value="<?= (int) ($editingSection['id'] ?? 0) ?>">
                    <div class="curriculum-modal-body">
                        <div class="curriculum-modal-field">
                            <div class="curriculum-modal-label"><label for="section-title">ชื่อส่วน <b aria-hidden="true">*</b></label><span data-char-count="section-title">0/255</span></div>
                            <input id="section-title" name="title" required maxlength="255" autocomplete="off" autofocus value="<?= e($editingSection['title'] ?? '') ?>" placeholder="เช่น ส่วนที่ <?= $modalSectionNumber ?> พื้นฐานสำคัญ" data-section-title>
                            <?php if (!$editingSection): ?>
                                <div class="curriculum-modal-chips" aria-label="ชื่อที่ใช้บ่อย">
                                    <span>ใช้บ่อย:</span>
                                    <?php foreach (['บทนำ', 'แบบทดสอบก่อนเรียน', 'เนื้อหาหลัก', 'กิจกรรมฝึกปฏิบัติ', 'แบบทดสอบหลังเรียน', 'สรุปบทเรียน'] as $suggestion): ?>
                                        <button type="button" data-section-suggestion="<?= e($suggestion) ?>"><?= e($suggestion) ?></button>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="curriculum-modal-field">
                            <div class="curriculum-modal-label"><label for="section-description">คำอธิบาย <i>ไม่บังคับ</i></label></div>
                            <textarea id="section-description" name="description" rows="4" placeholder="อธิบายสั้น ๆ ว่าผู้เรียนจะได้เรียนรู้อะไรในส่วนนี้" data-section-description><?= e($editingSection['description'] ?? '') ?></textarea>
                        </div>
                        <div class="curriculum-modal-preview" aria-live="polite">
                            <span class="curriculum-modal-preview-label">ตัวอย่างที่ผู้เรียนจะเห็น</span>
                            <div class="curriculum-modal-preview-card">
                                <span class="curriculum-modal-preview-number"><?= $modalSectionNumber ?></span>
                                <div>
                                    <strong data-section-preview-title><?= e(($editingSection['title'] ?? '') !== '' ? $editingSection['title'] : 'ชื่อส่วนจะแสดงที่นี่') ?></strong>
                                    <small data-section-preview-description><?= e(($editingSection['description'] ?? '') !== '' ? $editingSection['description'] : 'คำอธิบายของส่วน') ?></small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <footer class="quiz-picker-footer">
                        <div class="quiz-picker-actions">
                            <?php if ($editingSection): ?>
                                <?php
                                $canDeleteSection = $editingSectionItemTotal === 0 && count($sections) > 1;
                                $deleteSectionReason = $editingSectionItemTotal > 0
                                    ? 'ลบได้เมื่อย้ายหรือลบรายการภายในส่วนนี้ออกหมดแล้ว'
                                    : (count($sections) <= 1 ? 'หลักสูตรต้องมีอย่างน้อย 1 ส่วน' : '');
                                ?>
                                <button type="submit" form="section-delete-form" class="curriculum-modal-delete"<?= !$canDeleteSection ? ' disabled title="' . e($deleteSectionReason) . '"' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4.75 7.25h14.5M9 7.25v-2h6v2m-8.5 0 .75 12h9.5l.75-12"/></svg>ลบส่วนนี้</button>
                            <?php else: ?>
                                <a class="quiz-picker-link is-muted" href="lessons.php?course_id=<?= $courseId ?>">ยกเลิก</a>
                            <?php endif; ?>
                            <button type="submit" class="quiz-picker-submit" data-modal-submit><span><?= $editingSection ? 'บันทึกการแก้ไข' : 'สร้างส่วนใหม่' ?></span></button>
                        </div>
                        <?php if ($editingSection && !$canDeleteSection): ?><p class="curriculum-modal-note"><?= e($deleteSectionReason) ?></p><?php endif; ?>
                    </footer>
                </form>
            <?php else: ?>
                <form method="post" class="quiz-picker-form curriculum-modal-form lesson-editor-form">
                    <input type="hidden" name="action" value="save_lesson">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="lesson_id" value="<?= (int) ($lessonForm['id'] ?? 0) ?>">
                    <input type="hidden" name="section_id" value="<?= $selectedSectionId ?>">
                    <div class="curriculum-modal-body">
                        <div class="curriculum-modal-field">
                            <div class="curriculum-modal-label"><label for="lesson-title">ชื่อบทเรียนหรือสื่อ <b aria-hidden="true">*</b></label></div>
                            <input id="lesson-title" name="title" required autocomplete="off"<?= $driveLinkError === null ? ' autofocus' : '' ?> value="<?= e($lessonForm['title'] ?? '') ?>" placeholder="เช่น ความรู้เบื้องต้นเกี่ยวกับพลเมืองดิจิทัล">
                        </div>
                        <fieldset class="curriculum-modal-field">
                            <legend class="curriculum-modal-label"><span>ชนิดสื่อ</span></legend>
                            <div class="lesson-type-grid">
                                <?php foreach ($lessonLabels as $value => $label): ?>
                                    <label class="lesson-type-option">
                                        <input type="radio" name="content_type" value="<?= e($value) ?>" <?= $currentLessonType === $value ? 'checked' : '' ?>>
                                        <span class="lesson-type-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><?= $lessonTypeMeta[$value]['icon'] ?? '' ?></svg></span>
                                        <strong><?= e(preg_replace('/\s*\(.*\)$/u', '', $label)) ?></strong>
                                        <small><?= e($lessonTypeMeta[$value]['desc'] ?? '') ?></small>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                        <div class="curriculum-modal-field">
                            <div class="curriculum-modal-label">
                                <label for="lesson-content">
                                    <span data-lesson-content-label<?= $isDriveLesson ? ' hidden' : '' ?>>เนื้อหา / URL / Embed code</span>
                                    <span data-drive-link-label<?= $isDriveLesson ? '' : ' hidden' ?>>ลิงก์แชร์ Google Drive</span>
                                    <b aria-hidden="true">*</b>
                                </label>
                            </div>
                            <textarea id="lesson-content" name="content" rows="<?= $isDriveLesson ? 2 : 7 ?>" required<?= $isDriveLesson ? ' inputmode="url" spellcheck="false" aria-describedby="lesson-drive-hint' . ($driveLinkError !== null ? ' lesson-drive-error' : '') . '"' : '' ?><?= $driveLinkError !== null ? ' aria-invalid="true" autofocus' : '' ?>><?= e($lessonForm['content'] ?? '') ?></textarea>
                            <p class="curriculum-modal-hint" data-lesson-type-hint></p>
                        </div>
                        <div data-drive-settings<?= $isDriveLesson ? '' : ' hidden' ?>>
                            <?php if ($driveLinkError !== null): ?>
                                <p id="lesson-drive-error" class="curriculum-drawer-hint is-error" role="alert"><?= e($driveLinkError) ?></p>
                            <?php endif; ?>
                            <p id="lesson-drive-hint" class="curriculum-drawer-hint">คัดลอกลิงก์แชร์ของไฟล์ เช่น PDF, Google Docs, Sheets หรือ Slides ผู้เรียนต้องมีสิทธิ์ดูไฟล์ หากต้องการให้ทุกคนในหลักสูตรสาธารณะเปิดได้ ให้ตั้งค่าแชร์เป็น “ทุกคนที่มีลิงก์” และเลือกสิทธิ์ “ผู้มีสิทธิ์อ่าน”</p>
                        </div>
                        <div class="curriculum-video-settings" data-video-settings hidden>
                            <div class="curriculum-video-settings-heading">
                                <div class="flex items-center gap-1.5">
                                    <strong>ตั้งค่าวิดีโอ</strong>
                                    <?php render_help_tooltip('การติดตามวิดีโอและป้องกันการข้าม', 'วิดีโอ URL และ YouTube Embed จะบันทึกเรียนจบอัตโนมัติเมื่อเล่นจนจบ หากปิดการกรอ ผู้เรียนย้อนดูได้แต่ข้ามช่วงที่ยังไม่ดูไม่ได้', 'admin-curriculum'); ?>
                                </div>
                                <span>วิดีโอ URL และ YouTube Embed ตรวจเวลาได้อัตโนมัติ ส่วน Embed อื่นกรอกเวลาเองได้</span>
                            </div>
                            <label class="quiz-picker-check">
                                <input type="checkbox" name="allow_seek" value="1" <?= (int) ($lessonForm['allow_seek'] ?? 1) === 1 ? 'checked' : '' ?>>
                                <span><strong>อนุญาตให้กรอวิดีโอได้</strong><small>เมื่อปิด ผู้เรียนย้อนกลับได้ แต่จะลากข้ามไปยังช่วงที่ยังไม่ได้ดูไม่ได้ รองรับวิดีโอ URL และ YouTube Embed</small></span>
                            </label>
                            <div class="curriculum-video-duration-row">
                                <label for="lesson-duration">ความยาววิดีโอ (วินาที)</label>
                                <div>
                                    <input id="lesson-duration" type="number" min="1" step="1" name="video_duration_seconds" value="<?= e((string) ($lessonForm['video_duration_seconds'] ?? '')) ?>" placeholder="กดตรวจเวลาจากวิดีโอ">
                                    <button type="button" class="curriculum-detect-duration" data-detect-video-duration>ตรวจเวลาจากวิดีโอ</button>
                                </div>
                            </div>
                            <p class="curriculum-video-duration-status" data-video-duration-status>ระบบจะแสดงเวลาเรียนรวมของหลักสูตรจากค่านี้</p>
                        </div>
                    </div>
                    <footer class="quiz-picker-footer">
                        <label class="quiz-picker-check"><input type="checkbox" name="requires_previous" value="1" <?= (int) ($lessonForm['requires_previous'] ?? 1) === 1 ? 'checked' : '' ?>><span><strong>ต้องเรียนรายการก่อนหน้าให้ครบ</strong><small>ผู้เรียนจะเปิดรายการนี้ได้เมื่อผ่านลำดับก่อนหน้าแล้ว</small></span></label>
                        <div class="quiz-picker-actions">
                            <a class="quiz-picker-link is-muted" href="lessons.php?course_id=<?= $courseId ?>">ยกเลิก</a>
                            <button type="submit" class="quiz-picker-submit" data-modal-submit><span><?= $editingLesson ? 'บันทึกการแก้ไข' : 'เพิ่มบทเรียน / สื่อ' ?></span></button>
                        </div>
                    </footer>
                </form>
            <?php endif; ?>
        </aside>
        <?php endif; ?>
    <?php endif; ?>
</section>
<script>
(() => {
    const csrfToken = <?= json_encode(csrf_token(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const lists = [...document.querySelectorAll('.curriculum-list')];
    let dragging = null;
    const save = async () => {
        const locations = lists.flatMap((list) => [...list.querySelectorAll('.curriculum-row')].map((row) => ({ id: Number(row.dataset.itemId), section_id: Number(list.dataset.sectionId) })));
        const form = new FormData();
        form.append('csrf_token', csrfToken);
        form.append('action', 'reorder');
        form.append('item_locations', JSON.stringify(locations));
        const response = await fetch(window.location.href, {
            method: 'POST',
            body: form,
            headers: { 'X-CSRF-Token': csrfToken }
        });
        if (response.ok) window.location.reload();
    };
    document.querySelectorAll('.curriculum-row').forEach((row) => {
        row.addEventListener('dragstart', () => { dragging = row; row.classList.add('is-dragging'); });
        row.addEventListener('dragend', () => { row.classList.remove('is-dragging'); dragging = null; save(); });
    });
    lists.forEach((list) => list.addEventListener('dragover', (event) => {
        event.preventDefault();
        if (!dragging) return;
        const row = event.target.closest('.curriculum-row');
        if (!row) return list.appendChild(dragging);
        const rect = row.getBoundingClientRect();
        list.insertBefore(dragging, event.clientY > rect.top + rect.height / 2 ? row.nextSibling : row);
    }));
})();

(() => {
    const picker = document.querySelector('[data-quiz-picker]');
    if (!picker) return;
    const form = picker.querySelector('[data-quiz-picker-form]');
    const search = picker.querySelector('[data-quiz-search]');
    const clear = picker.querySelector('[data-quiz-clear]');
    const count = picker.querySelector('[data-quiz-count]');
    const empty = picker.querySelector('[data-quiz-empty]');
    const submit = picker.querySelector('[data-quiz-submit]');
    const submitLabel = picker.querySelector('[data-quiz-submit-label]');
    const filters = [...picker.querySelectorAll('[data-quiz-filter]')];
    const items = [...picker.querySelectorAll('[data-quiz-item]')];
    const defaultLabel = submitLabel ? submitLabel.textContent : '';
    let activeFilter = 'all';

    document.body.classList.add('has-quiz-picker');

    const highlight = (node, terms) => {
        if (!node) return;
        const text = node.dataset.original ?? node.textContent;
        node.dataset.original = text;
        node.textContent = '';
        if (!terms.length) {
            node.textContent = text;
            return;
        }
        const lower = text.toLocaleLowerCase('th');
        const ranges = [];
        terms.forEach((term) => {
            let index = lower.indexOf(term);
            while (term && index !== -1) {
                ranges.push([index, index + term.length]);
                index = lower.indexOf(term, index + term.length);
            }
        });
        ranges.sort((a, b) => a[0] - b[0]);
        let cursor = 0;
        ranges.forEach(([start, end]) => {
            if (start < cursor) return;
            node.append(text.slice(cursor, start));
            const mark = document.createElement('mark');
            mark.textContent = text.slice(start, end);
            node.append(mark);
            cursor = end;
        });
        node.append(text.slice(cursor));
    };

    const apply = () => {
        const query = (search?.value || '').trim().toLocaleLowerCase('th');
        const terms = query.split(/\s+/).filter(Boolean);
        let visible = 0;
        items.forEach((item) => {
            const matchesText = terms.every((term) => item.dataset.search.includes(term));
            const matchesFilter = activeFilter === 'all'
                || (activeFilter === 'course' && item.dataset.course === '1')
                || (activeFilter === 'unused' && item.dataset.unused === '1');
            const show = matchesText && matchesFilter;
            item.hidden = !show;
            if (show) {
                visible += 1;
                highlight(item.querySelector('[data-quiz-title]'), terms);
                highlight(item.querySelector('[data-quiz-course]'), terms);
            }
        });
        if (empty) empty.hidden = visible > 0;
        if (clear) clear.hidden = query === '';
        if (count) count.textContent = `แสดง ${visible} จาก ${items.length} ชุด`;
    };

    const syncSelection = () => {
        const checked = form.querySelector('input[name="quiz_set_id"]:checked');
        items.forEach((item) => item.classList.toggle('is-selected', item.contains(checked)));
        if (submit) submit.disabled = !checked;
        if (submitLabel) {
            const title = checked?.closest('[data-quiz-item]')?.querySelector('[data-quiz-title]')?.dataset.original
                ?? checked?.closest('[data-quiz-item]')?.querySelector('[data-quiz-title]')?.textContent;
            submitLabel.textContent = checked ? `เพิ่ม “${title}”` : 'เลือกชุดข้อสอบก่อน';
            if (!checked && !items.length) submitLabel.textContent = defaultLabel;
        }
    };

    search?.addEventListener('input', apply);
    search?.addEventListener('keydown', (event) => {
        const visibleItems = items.filter((item) => !item.hidden);
        if (event.key === 'ArrowDown' && visibleItems.length) {
            event.preventDefault();
            visibleItems[0].querySelector('input').focus();
        }
        if (event.key === 'Enter') {
            event.preventDefault();
            if (visibleItems.length === 1) {
                visibleItems[0].querySelector('input').checked = true;
                syncSelection();
                submit?.focus();
            }
        }
    });
    clear?.addEventListener('click', () => {
        search.value = '';
        apply();
        search.focus();
    });
    filters.forEach((button) => button.addEventListener('click', () => {
        activeFilter = button.dataset.quizFilter;
        filters.forEach((other) => {
            other.classList.toggle('is-active', other === button);
            other.setAttribute('aria-pressed', other === button ? 'true' : 'false');
        });
        apply();
    }));
    form.addEventListener('change', syncSelection);
    form.addEventListener('submit', () => {
        if (submit) {
            submit.disabled = true;
            submitLabel.textContent = 'กำลังเพิ่ม...';
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') window.location.href = picker.dataset.closeHref;
        if (event.key === 'Tab') {
            const focusable = [...picker.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])')].filter((el) => !el.closest('[hidden]'));
            if (focusable.length) {
                const first = focusable[0];
                const last = focusable[focusable.length - 1];
                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus();
                }
            }
        }
        if (event.key === '/' && document.activeElement !== search && search) {
            event.preventDefault();
            search.focus();
        }
    });

    apply();
    syncSelection();
})();

(() => {
    const modal = document.querySelector('[data-curriculum-modal]');
    if (!modal) return;
    document.body.classList.add('has-quiz-picker');
    let dirty = false;
    let submitting = false;
    modal.addEventListener('input', () => { dirty = true; });
    modal.addEventListener('change', () => { dirty = true; });
    modal.querySelectorAll('form').forEach((form) => form.addEventListener('submit', (event) => {
        if (event.defaultPrevented) return;
        submitting = true;
        const button = form.querySelector('[data-modal-submit]');
        if (button) {
            button.disabled = true;
            button.querySelector('span').textContent = 'กำลังบันทึก...';
        }
    }));
    const close = () => {
        if (dirty && !submitting && !confirm('ยังไม่ได้บันทึกการเปลี่ยนแปลง ต้องการปิดหรือไม่?')) return;
        window.location.href = modal.dataset.closeHref;
    };
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') close();
        if (event.key === 'Tab') {
            const focusable = [...modal.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])')].filter((el) => !el.closest('[hidden]'));
            if (focusable.length) {
                const first = focusable[0];
                const last = focusable[focusable.length - 1];
                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus();
                }
            }
        }
    });
    document.querySelectorAll('.quiz-picker-close, .curriculum-drawer-backdrop, .curriculum-modal .quiz-picker-link.is-muted').forEach((link) => link.addEventListener('click', (event) => {
        if (!dirty) return;
        event.preventDefault();
        close();
    }));

    const sectionForm = modal.querySelector('[data-section-form]');
    if (!sectionForm) return;
    const title = sectionForm.querySelector('[data-section-title]');
    const description = sectionForm.querySelector('[data-section-description]');
    const counter = sectionForm.querySelector('[data-char-count]');
    const previewTitle = sectionForm.querySelector('[data-section-preview-title]');
    const previewDescription = sectionForm.querySelector('[data-section-preview-description]');
    const sync = () => {
        const value = title.value.trim();
        counter.textContent = `${title.value.length}/255`;
        previewTitle.textContent = value || 'ชื่อส่วนจะแสดงที่นี่';
        previewTitle.classList.toggle('is-placeholder', value === '');
        const text = description.value.trim();
        previewDescription.textContent = text || 'คำอธิบายของส่วน';
        previewDescription.classList.toggle('is-placeholder', text === '');
        sectionForm.querySelectorAll('[data-section-suggestion]').forEach((chip) => chip.classList.toggle('is-active', chip.dataset.sectionSuggestion === value));
    };
    sectionForm.querySelectorAll('[data-section-suggestion]').forEach((chip) => chip.addEventListener('click', () => {
        title.value = chip.dataset.sectionSuggestion;
        dirty = true;
        sync();
        title.focus();
    }));
    title.addEventListener('input', sync);
    description.addEventListener('input', sync);
    sync();
})();

(() => {
    const form = document.querySelector('.lesson-editor-form');
    if (!form) return;
    const typeInputs = [...form.querySelectorAll('[name="content_type"]')];
    const typeInput = { get value() { return (typeInputs.find((input) => input.checked) || typeInputs[0]).value; } };
    const typeHint = form.querySelector('[data-lesson-type-hint]');
    const typeConfig = {
        html: { label: 'เนื้อหาบทเรียน', placeholder: 'พิมพ์เนื้อหา หรือวางโค้ด HTML ของบทเรียน', hint: 'รองรับข้อความธรรมดาและ HTML เช่น หัวข้อ รูปภาพ ตาราง', rows: 7 },
        video: { label: 'URL วิดีโอ', placeholder: 'https://www.youtube.com/watch?v=... หรือ https://.../video.mp4', hint: 'ระบบจะบันทึกว่าเรียนจบเมื่อผู้เรียนดูวิดีโอจนจบ', rows: 3 },
        embed: { label: 'Embed code', placeholder: '<iframe src="https://..."></iframe>', hint: 'คัดลอกโค้ดฝังจาก YouTube, Canva, Google Slides หรือเว็บอื่น', rows: 5 },
        google_drive: { label: 'ลิงก์แชร์ Google Drive', placeholder: 'https://drive.google.com/file/d/.../view', hint: '', rows: 2 },
        link: { label: 'URL ลิงก์ภายนอก', placeholder: 'https://...', hint: 'ผู้เรียนจะเห็นปุ่มเปิดลิงก์นี้ในหน้าเรียน', rows: 2 },
    };
    const contentInput = form.querySelector('[name="content"]');
    const durationInput = form.querySelector('[name="video_duration_seconds"]');
    const settings = form.querySelector('[data-video-settings]');
    const driveSettings = form.querySelector('[data-drive-settings]');
    const contentLabel = form.querySelector('[data-lesson-content-label]');
    const driveLabel = form.querySelector('[data-drive-link-label]');
    const driveError = form.querySelector('#lesson-drive-error');
    const detectButton = form.querySelector('[data-detect-video-duration]');
    const status = form.querySelector('[data-video-duration-status]');
    const initialContent = contentInput.value.trim();
    let youtubeApiPromise = null;

    const formatDuration = (seconds) => {
        const total = Math.max(1, Math.round(seconds));
        const minutes = Math.floor(total / 60);
        const remaining = total % 60;
        return minutes > 0 ? `${minutes}:${String(remaining).padStart(2, '0')} นาที` : `${remaining} วินาที`;
    };
    const setStatus = (message, isError = false) => {
        status.textContent = message;
        status.classList.toggle('is-error', isError);
    };
    const updateVisibility = () => {
        typeInputs.forEach((input) => input.closest('.lesson-type-option')?.classList.toggle('is-selected', input.checked));
        settings.hidden = !['video', 'embed'].includes(typeInput.value);
        const isDrive = typeInput.value === 'google_drive';
        driveSettings.hidden = !isDrive;
        contentLabel.hidden = isDrive;
        driveLabel.hidden = !isDrive;
        const config = typeConfig[typeInput.value] || typeConfig.html;
        contentLabel.textContent = config.label;
        contentInput.placeholder = config.placeholder;
        if (typeHint) {
            typeHint.textContent = config.hint;
            typeHint.hidden = config.hint === '';
        }
        contentInput.rows = config.rows;
        contentInput.inputMode = isDrive ? 'url' : '';
        if (isDrive) {
            contentInput.setAttribute('spellcheck', 'false');
            const hasError = driveError && !driveError.hidden;
            contentInput.setAttribute('aria-describedby', hasError ? 'lesson-drive-hint lesson-drive-error' : 'lesson-drive-hint');
            if (hasError) contentInput.setAttribute('aria-invalid', 'true');
        } else {
            contentInput.removeAttribute('spellcheck');
            contentInput.removeAttribute('aria-describedby');
            contentInput.removeAttribute('aria-invalid');
        }
    };
    const youtubeIdFromContent = (value) => {
        const match = value.match(/(?:youtu\.be\/|youtube(?:-nocookie)?\.com\/(?:embed\/|shorts\/|live\/|watch\?(?:[^#]*&)?v=))([A-Za-z0-9_-]{6,})/i);
        return match ? match[1] : '';
    };
    const loadYouTubeApi = () => {
        if (window.YT && window.YT.Player) return Promise.resolve();
        if (youtubeApiPromise) return youtubeApiPromise;
        youtubeApiPromise = new Promise((resolve) => {
            const previousReady = window.onYouTubeIframeAPIReady;
            window.onYouTubeIframeAPIReady = () => {
                if (typeof previousReady === 'function') previousReady();
                resolve();
            };
            if (!document.querySelector('script[src="https://www.youtube.com/iframe_api"]')) {
                const script = document.createElement('script');
                script.src = 'https://www.youtube.com/iframe_api';
                document.head.appendChild(script);
            }
        });
        return youtubeApiPromise;
    };
    const detectYouTubeDuration = async (videoId) => {
        await loadYouTubeApi();
        return new Promise((resolve, reject) => {
            const holder = document.createElement('div');
            holder.style.cssText = 'position:fixed;left:-9999px;top:-9999px;width:1px;height:1px;';
            document.body.appendChild(holder);
            let player;
            const finish = (callback, value) => {
                if (player && typeof player.destroy === 'function') player.destroy();
                holder.remove();
                callback(value);
            };
            player = new YT.Player(holder, {
                videoId,
                events: {
                    onReady: (event) => {
                        const seconds = Math.round(event.target.getDuration());
                        seconds > 0 ? finish(resolve, seconds) : finish(reject, new Error('ไม่พบความยาววิดีโอ'));
                    },
                    onError: () => finish(reject, new Error('YouTube ไม่สามารถอ่านวิดีโอนี้ได้'))
                }
            });
        });
    };
    const detectNativeDuration = (url) => new Promise((resolve, reject) => {
        const video = document.createElement('video');
        video.preload = 'metadata';
        video.onloadedmetadata = () => {
            const seconds = Math.round(video.duration);
            video.removeAttribute('src');
            seconds > 0 ? resolve(seconds) : reject(new Error('ไม่พบความยาววิดีโอ'));
        };
        video.onerror = () => reject(new Error('ไม่สามารถอ่านข้อมูลวิดีโอจาก URL นี้ได้'));
        video.src = url;
    });

    detectButton.addEventListener('click', async () => {
        const content = contentInput.value.trim();
        if (!content) {
            setStatus('กรุณาวาง URL หรือ Embed code ก่อนตรวจเวลา', true);
            return;
        }
        detectButton.disabled = true;
        setStatus('กำลังตรวจความยาววิดีโอ...');
        try {
            const youtubeId = youtubeIdFromContent(content);
            const seconds = youtubeId
                ? await detectYouTubeDuration(youtubeId)
                : await detectNativeDuration(content);
            durationInput.value = String(seconds);
            setStatus(`ตรวจพบ ${formatDuration(seconds)} และจะนำไปรวมเป็นเวลาเรียนของหลักสูตร`);
        } catch (error) {
            setStatus(`${error.message} กรุณากรอกจำนวนวินาทีด้วยตนเอง`, true);
        } finally {
            detectButton.disabled = false;
        }
    });
    contentInput.addEventListener('input', () => {
        if (driveError && !driveError.hidden) {
            driveError.hidden = true;
            contentInput.removeAttribute('aria-invalid');
            if (typeInput.value === 'google_drive') contentInput.setAttribute('aria-describedby', 'lesson-drive-hint');
        }
        if (contentInput.value.trim() !== initialContent) {
            durationInput.value = '';
            setStatus('เนื้อหาวิดีโอเปลี่ยนแล้ว กรุณาตรวจเวลาใหม่ก่อนบันทึก');
        }
    });
    contentInput.addEventListener('blur', () => {
        if (!settings.hidden && contentInput.value.trim() && !durationInput.value) {
            detectButton.click();
        }
    });
    typeInputs.forEach((input) => input.addEventListener('change', updateVisibility));
    updateVisibility();
})();
</script>
<?php render_footer(); ?>
