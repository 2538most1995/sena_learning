<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/quiz_review.php';
require_once __DIR__ . '/includes/quiz_form.php';

$attempt = require_attempt();
ensure_curriculum_tables();
db()->prepare("UPDATE attempts SET status = 'learning', updated_at = NOW() WHERE id = ? AND status IN ('registered','pretest_done')")
    ->execute([(int) $attempt['id']]);

$quizError = false;
$submittedAnswers = is_array($_POST['answers'] ?? null) ? $_POST['answers'] : [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $item = curriculum_item_for_attempt($attempt, (int) post('item_id'));
        if (!$item || (int) $item['is_accessible'] !== 1) {
            throw new RuntimeException('กรุณาเรียนรายการก่อนหน้าให้ครบก่อน');
        }

        if (post('action') === 'complete_lesson') {
            if ($item['item_type'] !== 'lesson' || lesson_requires_video_completion($item)) {
                throw new RuntimeException('วิดีโอต้องดูจนจบก่อนจึงจะบันทึกได้');
            }
            mark_lesson_completed((int) $attempt['id'], (int) $item['lesson_id'], 'manual');
            finalize_curriculum_attempt((int) $attempt['id']);
            flash('บันทึกว่าเรียนรายการนี้จบแล้ว');
        } elseif (post('action') === 'answer_quiz_set') {
            if ($item['item_type'] !== 'quiz_set') {
                throw new RuntimeException('ไม่พบชุดข้อสอบในลำดับนี้');
            }
            $result = save_curriculum_quiz_set_answers((int) $attempt['id'], $item, is_array($_POST['answers'] ?? null) ? $_POST['answers'] : []);
            finalize_curriculum_attempt((int) $attempt['id']);
            flash('บันทึกชุดข้อสอบแล้ว ได้คะแนน ' . $result['correct'] . '/' . $result['total'] . ' และปลดล็อกรายการถัดไปแล้ว');
        }
    } catch (Throwable $e) {
        flash($e->getMessage(), 'error');
        $quizError = post('action') === 'answer_quiz_set' && isset($item) && $item
            && (int) $item['is_accessible'] === 1 && $item['item_type'] === 'quiz_set';
    }
    if (!$quizError) {
        redirect(attempt_url('lesson.php', $attempt));
    }
}

$summary = curriculum_summary($attempt);
$items = $summary['items'];
$selected = null;
$requestedItemId = $quizError ? (int) post('item_id') : get_int('item');
foreach ($items as $item) {
    if ((int) $item['id'] === $requestedItemId && ((int) $item['is_accessible'] === 1 || (int) $item['is_completed'] === 1)) {
        $selected = $item;
        break;
    }
}
if (!$selected) {
    foreach ($items as $item) {
        if ((int) $item['is_accessible'] === 1 && (int) $item['is_completed'] !== 1) {
            $selected = $item;
            break;
        }
    }
}
if (!$selected && $items) {
    $selected = $items[0];
}

$progressPercent = $summary['required'] > 0 ? (int) round(($summary['completed'] / $summary['required']) * 100) : 100;
$selectedPosition = $selected ? array_search((int) $selected['id'], array_map(static fn (array $item): int => (int) $item['id'], $items), true) + 1 : 0;
$isDriveLesson = $selected ? lesson_is_google_drive($selected) : false;
$isReviewingDrive = ($selected['content_type'] ?? '') === 'google_drive' && $requestedItemId === (int) $selected['id'];
$videoWatchToken = '';
if ($selected && $selected['item_type'] === 'lesson' && lesson_requires_video_completion($selected)) {
    $videoWatchToken = start_video_watch_session(
        (int) $attempt['id'],
        (int) $selected['lesson_id'],
        (int) ($selected['video_duration_seconds'] ?? 0)
    );
}

function lesson_icon(string $icon): string
{
    $path = match ($icon) {
        'back' => '<path d="M19 12H5m6-6-6 6 6 6"/>',
        'list' => '<path d="M9 6h12M9 12h12M9 18h12M3 6h.01M3 12h.01M3 18h.01"/>',
        'chevron' => '<path d="m9 18 6-6-6-6"/>',
        'done' => '<path d="m5 12 4 4L19 6"/>',
        'lock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'quiz' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6m-6 4h6m-6 4h4"/>',
        'video' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m10 9 5 3-5 3z"/>',
        'external' => '<path d="M14 4h6v6m0-6-9 9m7-1v6a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
        'book' => '<path d="M12 6v15M3 4h4a5 5 0 0 1 5 4 5 5 0 0 1 5-4h4v15h-4a5 5 0 0 0-5 2 5 5 0 0 0-5-2H3z"/>',
    };
    return '<svg class="learner-lesson-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $path . '</svg>';
}

render_header('บทเรียน', 'learn');
?>
<section class="learner-curriculum-page">
    <aside class="learner-curriculum-sidebar">
        <div class="learner-topbar-head">
            <div class="learner-topbar-title">
                <a href="index.php" class="learner-course-back"><?= lesson_icon('back') ?> กลับหน้าเรียน</a>
                <h1><?= e($attempt['course_title']) ?></h1>
                <p><?= e($attempt['learner_name']) ?></p>
            </div>
            <div class="learner-progress-card">
                <div><span>ความคืบหน้า</span><strong><?= $progressPercent ?>%</strong></div>
                <progress class="learner-progress-track" max="100" value="<?= $progressPercent ?>" aria-label="ความคืบหน้าการเรียน"></progress>
                <small>เรียนจบ <?= (int) $summary['completed'] ?> จาก <?= (int) $summary['required'] ?> รายการ</small>
            </div>
        </div>
        <?php if ($items): ?>
            <div class="learner-stepper-bar">
                <nav class="learner-stepper" aria-label="ลำดับการเรียน">
                    <ol class="learner-stepper-list">
                        <?php foreach ($items as $index => $item): ?>
                            <?php
                            $isSelected = $selectedPosition === $index + 1;
                            $isLocked = (int) $item['is_locked'] === 1;
                            $isCompleted = (int) $item['is_completed'] === 1;
                            [$itemIcon, $itemType] = $item['item_type'] === 'quiz_set'
                                ? ['quiz', 'ชุดข้อสอบ · ' . (int) $item['quiz_question_total'] . ' ข้อ']
                                : match ($item['content_type']) {
                                    'video' => ['video', 'วิดีโอ'],
                                    'embed' => ['video', 'สื่อการเรียนรู้'],
                                    'google_drive' => ['book', 'Google Drive'],
                                    'link' => ['external', 'ลิงก์สื่อ'],
                                    default => ['book', 'บทเรียน'],
                                };
                            $circleIcon = $isCompleted ? 'done' : ($isLocked ? 'lock' : $itemIcon);
                            $statusLabel = $isLocked ? 'ยังไม่ปลดล็อก' : ($isCompleted ? 'เรียนจบแล้ว' : ($isSelected ? 'กำลังเรียน' : 'พร้อมเรียน'));
                            $stepStateClass = $isSelected ? ' is-selected' : '';
                            $stepStateClass .= $isCompleted ? ' is-completed' : '';
                            $stepStateClass .= $isLocked ? ' is-locked' : '';
                            $stepTitle = ($index + 1) . '. ' . $item['title'] . ' (' . $statusLabel . ')';
                            ?>
                            <li class="learner-stepper-item<?= $stepStateClass ?>">
                                <?php if ($isLocked): ?>
                                    <div class="learner-stepper-node" title="<?= e($stepTitle) ?>" aria-label="<?= e($stepTitle) ?>" aria-disabled="true">
                                <?php else: ?>
                                    <a class="learner-stepper-node" href="<?= e(attempt_url('lesson.php', $attempt, ['item' => (int) $item['id']])) ?>" title="<?= e($stepTitle) ?>" aria-label="<?= e($stepTitle) ?>"<?= $isSelected ? ' aria-current="step"' : '' ?>>
                                <?php endif; ?>
                                    <span class="learner-stepper-circle">
                                        <?= lesson_icon($circleIcon) ?>
                                        <span class="learner-stepper-badge"><?= $index + 1 ?></span>
                                    </span>
                                    <span class="learner-stepper-label"><?= e($item['title']) ?></span>
                                <?= $isLocked ? '</div>' : '</a>' ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </nav>
                <details id="learner-course-path" class="learner-path-disclosure">
                    <summary>
                        <?= lesson_icon('list') ?>
                        <span>ดูรายการทั้งหมด (<?= $selectedPosition ?>/<?= count($items) ?>)</span>
                        <?= lesson_icon('chevron') ?>
                    </summary>
                    <nav class="learner-curriculum-nav" aria-label="รายละเอียดลำดับการเรียน">
                        <ol>
                            <?php foreach ($items as $index => $item): ?>
                                <?php
                                $isSelected = $selectedPosition === $index + 1;
                                $isLocked = (int) $item['is_locked'] === 1;
                                $isCompleted = (int) $item['is_completed'] === 1;
                                [$itemIcon, $itemType] = $item['item_type'] === 'quiz_set'
                                    ? ['quiz', 'ชุดข้อสอบ · ' . (int) $item['quiz_question_total'] . ' ข้อ']
                                    : match ($item['content_type']) {
                                        'video' => ['video', 'วิดีโอ'],
                                        'embed' => ['video', 'สื่อการเรียนรู้'],
                                        'google_drive' => ['book', 'Google Drive'],
                                        'link' => ['external', 'ลิงก์สื่อ'],
                                        default => ['book', 'บทเรียน'],
                                    };
                                $duration = format_learning_duration((int) ($item['video_duration_seconds'] ?? 0));
                                $itemClass = $isSelected ? ' is-selected' : '';
                                $itemClass .= $isLocked ? ' is-locked' : '';
                                ?>
                                <li>
                                    <?php if ($isLocked): ?>
                                        <div class="learner-nav-item<?= $itemClass ?>">
                                    <?php else: ?>
                                        <a class="learner-nav-item<?= $itemClass ?>" href="<?= e(attempt_url('lesson.php', $attempt, ['item' => (int) $item['id']])) ?>"<?= $isSelected ? ' aria-current="step"' : '' ?>>
                                    <?php endif; ?>
                                        <span class="learner-nav-icon"><?= lesson_icon($isCompleted ? 'done' : ($isLocked ? 'lock' : $itemIcon)) ?></span>
                                        <span class="learner-nav-copy">
                                            <strong><?= $index + 1 ?>. <?= e($item['title']) ?></strong>
                                            <small><?= e($itemType) ?><?= $duration !== '' ? ' · ' . e($duration) : '' ?></small>
                                        </span>
                                        <span class="learner-nav-status<?= $isLocked ? ' is-locked' : '' ?>">
                                            <?= $isLocked ? 'ล็อก' : ($isCompleted ? 'จบแล้ว' : ($isSelected ? 'กำลังเรียน' : 'เปิดเรียน')) ?>
                                        </span>
                                    <?= $isLocked ? '</div>' : '</a>' ?>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    </nav>
                </details>
            </div>
        <?php endif; ?>
    </aside>

    <div class="learner-curriculum-main">
        <?php if (!$items): ?>
            <div class="learner-content-card learner-empty-state">
                <h2>ยังไม่มีเนื้อหาในหลักสูตรนี้</h2>
                <p>ผู้ดูแลระบบกำลังจัดเตรียมบทเรียน กรุณากลับมาใหม่อีกครั้ง</p>
            </div>
        <?php elseif ($summary['ready'] && !$isReviewingDrive): ?>
            <?php $final = finalize_curriculum_attempt((int) $attempt['id']); ?>
            <div class="learner-complete-card">
                <span>เรียนครบทุกลำดับแล้ว</span>
                <h2><?= !empty($final['passed']) ? 'ยอดเยี่ยม คุณผ่านหลักสูตรนี้' : 'เรียนครบแล้ว ลองทบทวนข้อสอบอีกครั้ง' ?></h2>
                <p>คะแนนข้อสอบรวม <?= (int) $summary['question_correct'] ?>/<?= (int) $summary['question_total'] ?> ข้อ</p>
                <a href="<?= e(attempt_url('result.php', $attempt)) ?>">ดูสรุปผลการเรียน</a>
            </div>
            <?php foreach ($items as $reviewItem): ?>
                <?php if ($reviewItem['item_type'] === 'quiz_set'): ?>
                    <?php render_quiz_review(curriculum_quiz_review($attempt, $reviewItem), 'เฉลย · ' . $reviewItem['title']); ?>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php elseif ($selected): ?>
            <div class="learner-content-heading">
                <div>
                    <span>รายการที่ <?= $selectedPosition ?> จาก <?= count($items) ?></span>
                    <h2><?= e($selected['title']) ?></h2>
                </div>
                <?php if ((int) $selected['is_completed'] === 1): ?><strong><?= lesson_icon('done') ?> เรียนจบแล้ว</strong><?php endif; ?>
            </div>

            <article class="lesson-content learner-content-card">
                <?php if ($selected['item_type'] === 'quiz_set'): ?>
                    <?php
                    $quizQuestions = quiz_form_questions(quiz_set_questions((int) $selected['quiz_set_id']),
                        'course:' . $attempt['id'] . ':' . $selected['id'],
                        !empty($selected['shuffle_questions']), !empty($selected['shuffle_choices']));
                    $missing = $quizError ? quiz_form_missing($quizQuestions, $submittedAnswers) : [];
                    ?>
                    <div class="learner-question-type"><?= lesson_icon('quiz') ?> ชุดข้อสอบ · <?= count($quizQuestions) ?> ข้อ</div>
                    <?php if (!empty($selected['quiz_set_description'])): ?><p class="learner-quiz-description"><?= e($selected['quiz_set_description']) ?></p><?php endif; ?>
                    <?php if ((int) $selected['is_completed'] === 1): ?>
                        <div class="learner-answer-state is-correct">
                            ทำชุดข้อสอบนี้แล้ว ได้คะแนน <?= (int) $selected['quiz_question_correct'] ?>/<?= (int) $selected['quiz_question_total'] ?> ข้อ
                        </div>
                        <?php render_quiz_review(curriculum_quiz_review($attempt, $selected), 'เฉลยแบบทดสอบ'); ?>
                    <?php endif; ?>
                    <form method="post" class="learner-inline-quiz" data-quiz-form novalidate>
                        <?php render_quiz_form_notice($missing); ?>
                        <input type="hidden" name="action" value="answer_quiz_set">
                        <input type="hidden" name="item_id" value="<?= (int) $selected['id'] ?>">
                        <div class="grid gap-6">
                        <?php foreach ($quizQuestions as $index => $question): ?>
                            <?php
                            $choices = json_decode((string) ($question['choices'] ?? '[]'), true) ?: [];
                            $given = $submittedAnswers[(int) $question['id']] ?? '';
                            $isMultiple = $question['question_type'] === 'multiple_choice';
                            ?>
                            <fieldset id="quiz-question-<?= (int) $question['id'] ?>" data-quiz-question data-question-number="<?= $index + 1 ?>" class="learner-quiz-panel rounded-xl border border-slate-200 bg-white shadow-sm">
                                <legend class="text-sm font-bold text-slate-700">ข้อที่ <?= $index + 1 ?></legend>
                                <h3 class="learner-quiz-prompt"><?= e($question['prompt']) ?></h3>
                                <?php if ($question['question_type'] === 'short_answer'): ?>
                                    <input aria-label="คำตอบข้อที่ <?= $index + 1 ?>" value="<?= e(is_scalar($given) ? (string) $given : '') ?>" name="answers[<?= (int) $question['id'] ?>]" required placeholder="พิมพ์คำตอบของคุณ" class="mt-4 w-full rounded-lg border border-slate-300 p-4 focus:border-sea focus:outline-none focus:ring-1 focus:ring-sea">
                                <?php else: ?>
                                    <div class="mt-4 grid gap-3">
                            <?php foreach ($choices as $choice): ?>
                                <label class="learner-quiz-option flex cursor-pointer items-start gap-3 rounded-lg border border-slate-200 transition-colors hover:bg-slate-50 has-[:checked]:border-sea has-[:checked]:bg-teal-50/50">
                                    <input
                                        type="<?= $question['question_type'] === 'multiple_choice' ? 'checkbox' : 'radio' ?>"
                                        name="answers[<?= (int) $question['id'] ?>]<?= $question['question_type'] === 'multiple_choice' ? '[]' : '' ?>"
                                        value="<?= e((string) $choice) ?>"
                                        <?= ($isMultiple ? is_array($given) && in_array((string) $choice, $given, true) : is_scalar($given) && (string) $given === (string) $choice) ? 'checked' : '' ?>
                                        class="mt-1 h-4 w-4 shrink-0 text-sea border-slate-300 focus:ring-sea">
                                    <span class="text-slate-700"><?= e((string) $choice) ?></span>
                                </label>
                            <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </fieldset>
                        <?php endforeach; ?>
                        </div>
                        <div class="mt-8 flex justify-end">
                            <button class="rounded-lg bg-sea px-8 py-3 font-bold text-white shadow-soft transition-all hover:bg-teal-700 hover:shadow-lg"><?= (int) $selected['is_completed'] === 1 ? 'ส่งคำตอบใหม่อีกครั้ง' : 'ส่งชุดข้อสอบและไปต่อ' ?></button>
                        </div>
                    </form>
                <?php else: ?>
                    <?php if ($selected['content_type'] === 'video'): ?>
                        <?php $youtubeEmbedUrl = youtube_embed_url($selected['content']); ?>
                        <?php $drivePreviewUrl = $youtubeEmbedUrl === null ? google_drive_preview_url((string) $selected['content']) : null; ?>
                        <?php $allowSeek = (int) ($selected['allow_seek'] ?? 1) === 1; ?>
                        <?php if ($youtubeEmbedUrl !== null): ?>
                            <?php
                            $ytParams = ['enablejsapi' => '1', 'playsinline' => '1', 'rel' => '0'];
                            if (!$allowSeek) {
                                $ytParams['controls'] = '0';
                                $ytParams['disablekb'] = '1';
                                $ytParams['modestbranding'] = '1';
                            }
                            $youtubeIframeSrc = $youtubeEmbedUrl . '?' . http_build_query($ytParams);
                            ?>
                            <div data-youtube-lesson="<?= (int) $selected['lesson_id'] ?>" data-allow-seek="<?= (int) ($selected['allow_seek'] ?? 1) ?>" data-watch-token="<?= e($videoWatchToken) ?>">
                                <iframe
                                    id="youtube-lesson-<?= (int) $selected['lesson_id'] ?>"
                                    src="<?= e($youtubeIframeSrc) ?>"
                                    title="<?= e('YouTube video: ' . $selected['title']) ?>"
                                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; fullscreen; gyroscope; picture-in-picture; web-share"
                                    referrerpolicy="strict-origin-when-cross-origin"
                                    allowfullscreen></iframe>
                                <?php if (!$allowSeek): ?>
                                    <button type="button" class="locked-youtube-fullscreen" data-youtube-fullscreen aria-label="ขยายวิดีโอเต็มจอ">เต็มจอ</button>
                                <?php endif; ?>
                            </div>
                        <?php elseif ($drivePreviewUrl !== null): ?>
                            <div class="learner-drive-media">
                                <iframe src="<?= e($drivePreviewUrl) ?>" title="<?= e('วิดีโอจาก Google Drive · ' . $selected['title']) ?>" referrerpolicy="no-referrer" allowfullscreen></iframe>
                                <p>สื่อจาก Google Drive ไม่สามารถส่งสัญญาณแจ้งจบวิดีโออัตโนมัติได้ กรุณากดปุ่มด้านล่างเมื่อรับชมจบ</p>
                            </div>
                        <?php else: ?>
                            <?php if ($allowSeek): ?>
                                <video controls src="<?= e($selected['content']) ?>" data-lesson-video="<?= (int) $selected['lesson_id'] ?>" data-allow-seek="1" data-watch-token="<?= e($videoWatchToken) ?>"></video>
                            <?php else: ?>
                                <div class="locked-video-player">
                                    <video preload="metadata" src="<?= e($selected['content']) ?>" data-lesson-video="<?= (int) $selected['lesson_id'] ?>" data-allow-seek="0" data-watch-token="<?= e($videoWatchToken) ?>"></video>
                                    <div class="locked-video-controls" data-locked-video-controls>
                                        <button type="button" class="locked-video-toggle" data-video-toggle aria-label="เล่นหรือพักวิดีโอ">เล่น</button>
                                        <div class="locked-video-progress" aria-hidden="true"><span data-video-progress></span></div>
                                        <span class="locked-video-time" data-video-time>0:00 / 0:00</span>
                                        <button type="button" class="locked-video-mute" data-video-mute aria-label="เปิดหรือปิดเสียง">เสียง</button>
                                        <button type="button" class="locked-video-fullscreen" data-video-fullscreen aria-label="เต็มจอ">เต็มจอ</button>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    <?php elseif ($selected['content_type'] === 'embed'): ?>
                        <?php $usesYoutubePlayer = lesson_uses_youtube_player($selected); ?>
                        <?php $allowSeek = (int) ($selected['allow_seek'] ?? 1) === 1; ?>
                        <?php if ($usesYoutubePlayer): ?><div data-youtube-lesson="<?= (int) $selected['lesson_id'] ?>" data-allow-seek="<?= (int) ($selected['allow_seek'] ?? 1) ?>" data-watch-token="<?= e($videoWatchToken) ?>"><?php endif; ?>
                        <?= $selected['content'] ?>
                        <?php if ($usesYoutubePlayer && !$allowSeek): ?>
                            <button type="button" class="locked-youtube-fullscreen" data-youtube-fullscreen aria-label="ขยายวิดีโอเต็มจอ">เต็มจอ</button>
                        <?php endif; ?>
                        <?php if ($usesYoutubePlayer): ?></div><?php endif; ?>
                    <?php elseif ($selected['content_type'] === 'google_drive'): ?>
                        <?php $drivePreviewUrl = google_drive_preview_url((string) $selected['content']); ?>
                        <div class="learner-drive-media">
                            <?php if ($drivePreviewUrl !== null): ?>
                                <iframe src="<?= e($drivePreviewUrl) ?>" title="<?= e('สื่อจาก Google Drive · ' . $selected['title']) ?>" referrerpolicy="no-referrer" allowfullscreen></iframe>
                                <p>หากเปิดไฟล์ไม่ได้ กรุณาติดต่อผู้สอนเพื่อตรวจสอบสิทธิ์แชร์ใน Google Drive</p>
                            <?php else: ?>
                                <p>ลิงก์สื่อนี้เปิดไม่ได้ กรุณาแจ้งผู้สอนให้ตรวจสอบลิงก์ไฟล์</p>
                            <?php endif; ?>
                        </div>
                    <?php elseif ($selected['content_type'] === 'link'): ?>
                        <div class="learner-link-card">
                            <p>เปิดสื่อการเรียนรู้ในแท็บใหม่ แล้วกลับมากดยืนยันเมื่อเรียนจบ</p>
                            <a target="_blank" rel="noopener" href="<?= e($selected['content']) ?>">เปิดสื่อการเรียนรู้ ↗</a>
                        </div>
                    <?php else: ?>
                        <?= $selected['content'] ?>
                    <?php endif; ?>

                    <?php if (lesson_requires_video_completion($selected)): ?>
                        <?php
                        $videoDurationLabel = format_learning_duration((int) ($selected['video_duration_seconds'] ?? 0));
                        ?>
                        <div class="learner-video-note" data-video-status-box>
                            <strong data-video-status-title><?= (int) $selected['is_completed'] === 1 ? 'ดูวิดีโอนี้จบแล้ว' : 'ดูวิดีโอให้จบเพื่อปลดล็อกรายการถัดไป' ?></strong>
                            <span data-video-status-text><?= (int) $selected['is_completed'] === 1 ? 'บันทึกความคืบหน้าแล้ว' : 'ระบบจะบันทึกให้อัตโนมัติเมื่อวิดีโอจบ' ?><?= $videoDurationLabel !== '' ? ' · เวลาเรียน ' . e($videoDurationLabel) : '' ?></span>
                        </div>
                    <?php elseif ((int) $selected['is_completed'] !== 1): ?>
                        <?php
                        $driveRequiredSeconds = ($isDriveLesson && (int) ($selected['allow_seek'] ?? 1) === 0)
                            ? max(0, (int) ($selected['video_duration_seconds'] ?? 0))
                            : 0;
                        ?>
                        <?php if ($isDriveLesson): ?>
                            <div class="learner-video-note" data-drive-note>
                                <strong>สื่อจาก Google Drive</strong>
                                <span data-drive-timer-text>
                                    <?= $driveRequiredSeconds > 0
                                        ? 'กำลังนับเวลาเรียนอัตโนมัติ (สื่อ Google Drive ไม่รองรับการตรวจจับจบวิดีโอโดยตรง)'
                                        : 'เมื่อดูสื่อจาก Google Drive จบแล้ว กดปุ่มด้านล่างเพื่อไปบทเรียนถัดไป' ?>
                                </span>
                            </div>
                        <?php endif; ?>
                        <form method="post" class="learner-complete-action"<?= $driveRequiredSeconds > 0 ? ' data-drive-auto-complete="' . $driveRequiredSeconds . '"' : '' ?>>
                            <input type="hidden" name="action" value="complete_lesson">
                            <input type="hidden" name="item_id" value="<?= (int) $selected['id'] ?>">
                            <button type="submit" data-drive-complete-btn><?= $isDriveLesson ? 'ดูจบแล้ว ไปบทเรียนถัดไป' : 'เรียนจบแล้ว ไปขั้นต่อไป' ?></button>
                        </form>
                    <?php elseif ($summary['ready']): ?>
                        <a href="<?= e(attempt_url('lesson.php', $attempt)) ?>" class="learner-course-back">ดูสรุปผลการเรียน</a>
                    <?php endif; ?>
                <?php endif; ?>
            </article>
        <?php endif; ?>
    </div>
</section>
<script>
(() => {
    const activeStep = document.querySelector('.learner-stepper-item.is-selected');
    if (activeStep) activeStep.scrollIntoView({ behavior: 'auto', inline: 'center', block: 'nearest' });

    const statusTitle = document.querySelector('[data-video-status-title]');
    const statusText = document.querySelector('[data-video-status-text]');
    const setVideoStatus = (title, text) => {
        if (statusTitle && title) statusTitle.textContent = title;
        if (statusText && text) statusText.textContent = text;
    };

    const endpoint = <?= json_encode(attempt_url('mark_lesson.php', $attempt), JSON_UNESCAPED_SLASHES) ?>;
    const completingLessons = new Set();
    const markComplete = async (lessonId, evidence = {}) => {
        if (completingLessons.has(lessonId)) return false;
        completingLessons.add(lessonId);
        setVideoStatus('กำลังบันทึกความคืบหน้า...', 'ระบบกำลังปลดล็อกและเปิดบทเรียนถัดไป');
        const form = new FormData();
        form.append('lesson_id', String(lessonId));
        Object.entries(evidence).forEach(([key, value]) => form.append(key, String(value ?? '')));
        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                body: form,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const result = await response.json().catch(() => ({ ok: false, message: 'ไม่สามารถอ่านผลการบันทึกได้' }));
            if (response.ok && result.next_url) {
                window.location.href = result.next_url;
                return true;
            }
            if (response.ok) {
                window.location.reload();
                return true;
            }
            setVideoStatus('ยังไม่สามารถบันทึกการดูวิดีโอได้', result.message || 'กรุณาดูวิดีโอให้ครบอีกครั้ง');
            return false;
        } catch (error) {
            setVideoStatus('การเชื่อมต่อขัดข้อง', 'ไม่สามารถส่งผลการดูวิดีโอได้ กรุณาลองใหม่');
            return false;
        } finally {
            completingLessons.delete(lessonId);
        }
    };

    const driveAutoForm = document.querySelector('[data-drive-auto-complete]');
    if (driveAutoForm) {
        const requiredSeconds = Math.max(0, Number(driveAutoForm.dataset.driveAutoComplete) || 0);
        const timerText = document.querySelector('[data-drive-timer-text]');
        const completeBtn = driveAutoForm.querySelector('[data-drive-complete-btn]');
        if (requiredSeconds > 0 && completeBtn) {
            let remaining = requiredSeconds;
            let submitted = false;
            completeBtn.disabled = true;
            const renderTimer = () => {
                if (remaining <= 0) {
                    if (timerText) timerText.textContent = 'ครบเวลาเรียนแล้ว กำลังไปบทเรียนถัดไป...';
                    completeBtn.disabled = false;
                    completeBtn.textContent = 'ดูจบแล้ว ไปบทเรียนถัดไป';
                    return;
                }
                const mm = Math.floor(remaining / 60);
                const ss = String(remaining % 60).padStart(2, '0');
                if (timerText) timerText.textContent = `กำลังนับเวลาเรียนสื่อ Google Drive · เหลืออีก ${mm}:${ss} ระบบจะไปบทเรียนถัดไปอัตโนมัติ`;
                completeBtn.textContent = `รอครบเวลา (${mm}:${ss})`;
            };
            renderTimer();
            const timerId = window.setInterval(() => {
                if (document.hidden || submitted) return;
                remaining = Math.max(0, remaining - 1);
                renderTimer();
                if (remaining <= 0) {
                    submitted = true;
                    window.clearInterval(timerId);
                    driveAutoForm.submit();
                }
            }, 1000);
        }
    }

    const createWatchTracker = (durationGetter) => {
        const forwardGraceSeconds = 2.0;
        let lastPosition = 0;
        let lastClock = performance.now();
        let watchedSeconds = 0;
        let furthestAllowed = 0;

        const syncPosition = (position) => {
            lastPosition = Math.max(0, Number(position) || 0);
            lastClock = performance.now();
        };
        const canUsePosition = (position) => Math.max(0, Number(position) || 0) <= furthestAllowed + forwardGraceSeconds;
        const allowedPosition = () => Math.max(0, furthestAllowed);
        const syncIfAllowed = (position) => {
            if (!canUsePosition(position)) return false;
            syncPosition(position);
            return true;
        };
        const record = (position, isPlaying, isSeeking, isCorrecting) => {
            const currentPosition = Math.max(0, Number(position) || 0);
            const now = performance.now();
            const elapsedSeconds = Math.max(0, (now - lastClock) / 1000);
            const mediaDelta = currentPosition - lastPosition;
            const startsFromAllowedRange = lastPosition <= furthestAllowed + forwardGraceSeconds;
            if (isPlaying && startsFromAllowedRange && !isSeeking && !isCorrecting && mediaDelta > 0 && mediaDelta <= Math.max(3.5, elapsedSeconds * 2.5)) {
                const acceptedSeconds = Math.min(mediaDelta, Math.max(elapsedSeconds * 1.5, 0.5));
                watchedSeconds += Math.max(0, acceptedSeconds);
                furthestAllowed = Math.max(furthestAllowed, currentPosition);
                syncPosition(currentPosition);
            } else if (!isPlaying || currentPosition <= furthestAllowed + forwardGraceSeconds) {
                syncPosition(currentPosition);
            } else {
                // Keep lastPosition within allowed range so buffering or seek correction cannot lock out tracking.
                lastClock = now;
            }
            return furthestAllowed;
        };
        const finish = (position) => {
            const duration = Math.max(0, Number(durationGetter()) || 0);
            const finalPos = Math.max(Number(position) || 0, duration);
            if (finalPos > furthestAllowed && finalPos - furthestAllowed <= 4.0) {
                watchedSeconds += finalPos - furthestAllowed;
                furthestAllowed = finalPos;
            }
            syncPosition(finalPos);
        };
        const evidence = (watchToken) => ({
            watch_token: watchToken || '',
            watched_seconds: watchedSeconds.toFixed(2),
            duration_seconds: Math.max(0, Number(durationGetter()) || 0).toFixed(2),
            max_position: furthestAllowed.toFixed(2)
        });

        return { allowedPosition, canUsePosition, evidence, finish, furthestAllowed: () => furthestAllowed, record, syncIfAllowed, syncPosition };
    };

    const formatMediaTime = (seconds) => {
        const value = Math.max(0, Math.floor(Number(seconds) || 0));
        const minutes = Math.floor(value / 60);
        const remainingSeconds = String(value % 60).padStart(2, '0');
        return `${minutes}:${remainingSeconds}`;
    };

    const fallbackFullscreenClass = 'is-viewport-fullscreen';
    const landscapeFullscreenClass = 'is-landscape-fullscreen';
    const setLandscapeFullscreen = (element, enabled) => {
        element.classList.toggle(landscapeFullscreenClass, enabled);
        document.documentElement.classList.toggle('has-landscape-fullscreen', enabled);
        document.body?.classList.toggle('has-landscape-fullscreen', enabled);
    };
    const setFallbackFullscreen = (element, enabled) => {
        element.classList.toggle(fallbackFullscreenClass, enabled);
        document.documentElement.classList.toggle('has-viewport-fullscreen', enabled);
        document.body?.classList.toggle('has-viewport-fullscreen', enabled);
    };
    const activeFullscreenElement = () => (
        document.fullscreenElement
        || document.webkitFullscreenElement
        || document.msFullscreenElement
        || document.querySelector(`.${fallbackFullscreenClass}`)
    );
    const lockLandscapeOrientation = () => {
        const lock = screen.orientation?.lock;
        if (typeof lock !== 'function') return;
        try {
            const result = lock.call(screen.orientation, 'landscape');
            if (result && typeof result.catch === 'function') result.catch(() => {});
        } catch (error) {
            // Some mobile browsers expose orientation lock but reject it outside native fullscreen.
        }
    };
    const unlockOrientation = () => {
        const unlock = screen.orientation?.unlock;
        if (typeof unlock !== 'function') return;
        try {
            unlock.call(screen.orientation);
        } catch (error) {
            // Ignore browser-specific unlock failures.
        }
    };
    const clearFullscreenPresentation = () => {
        document.querySelectorAll(`.${landscapeFullscreenClass}`).forEach((element) => {
            setLandscapeFullscreen(element, false);
        });
        document.querySelectorAll(`.${fallbackFullscreenClass}`).forEach((element) => {
            setFallbackFullscreen(element, false);
        });
        unlockOrientation();
    };
    const openFullscreen = (element) => {
        const useFallbackFullscreen = () => {
            setLandscapeFullscreen(element, true);
            setFallbackFullscreen(element, true);
            lockLandscapeOrientation();
        };
        setLandscapeFullscreen(element, true);
        const request = element.requestFullscreen || element.webkitRequestFullscreen || element.msRequestFullscreen;
        if (!request) {
            useFallbackFullscreen();
            return;
        }
        try {
            const result = element.requestFullscreen
                ? element.requestFullscreen({ navigationUI: 'hide' })
                : request.call(element);
            if (result && typeof result.catch === 'function') {
                result.then(() => lockLandscapeOrientation()).catch(useFallbackFullscreen);
            } else {
                lockLandscapeOrientation();
            }
        } catch (error) {
            useFallbackFullscreen();
        }
    };
    const closeFullscreen = () => {
        const fallbackElement = document.querySelector(`.${fallbackFullscreenClass}`);
        if (fallbackElement) {
            setFallbackFullscreen(fallbackElement, false);
            setLandscapeFullscreen(fallbackElement, false);
            unlockOrientation();
        }
        const exit = document.exitFullscreen || document.webkitExitFullscreen || document.msExitFullscreen;
        if (exit && (document.fullscreenElement || document.webkitFullscreenElement || document.msFullscreenElement)) {
            const result = exit.call(document);
            if (result && typeof result.catch === 'function') result.catch(() => {});
        }
    };
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && document.querySelector(`.${fallbackFullscreenClass}`)) closeFullscreen();
    });
    ['fullscreenchange', 'webkitfullscreenchange', 'msfullscreenchange'].forEach((eventName) => {
        document.addEventListener(eventName, () => {
            if (!document.fullscreenElement && !document.webkitFullscreenElement && !document.msFullscreenElement) {
                clearFullscreenPresentation();
            }
        });
    });

    const installLockedNativeControls = (video) => {
        const shell = video.closest('.locked-video-player');
        if (!shell) return;
        const toggle = shell.querySelector('[data-video-toggle]');
        const mute = shell.querySelector('[data-video-mute]');
        const fullscreen = shell.querySelector('[data-video-fullscreen]');
        const progress = shell.querySelector('[data-video-progress]');
        const time = shell.querySelector('[data-video-time]');
        const update = () => {
            if (toggle) toggle.textContent = video.paused || video.ended ? 'เล่น' : 'พัก';
            if (mute) mute.textContent = video.muted ? 'เปิดเสียง' : 'เสียง';
            if (fullscreen) fullscreen.textContent = activeFullscreenElement() === shell ? 'ออกเต็มจอ' : 'เต็มจอ';
            if (progress) {
                const duration = Number(video.duration) || 0;
                const ratio = duration > 0 ? Math.min(100, Math.max(0, (video.currentTime / duration) * 100)) : 0;
                progress.style.width = `${ratio}%`;
            }
            if (time) time.textContent = `${formatMediaTime(video.currentTime)} / ${formatMediaTime(video.duration)}`;
        };
        const togglePlayback = () => {
            if (video.paused || video.ended) {
                video.play().catch(() => {});
            } else {
                video.pause();
            }
        };
        video.controls = false;
        video.disablePictureInPicture = true;
        video.setAttribute('controlsList', 'nodownload noplaybackrate noremoteplayback');
        video.addEventListener('click', togglePlayback);
        toggle?.addEventListener('click', togglePlayback);
        mute?.addEventListener('click', () => {
            video.muted = !video.muted;
            update();
        });
        fullscreen?.addEventListener('click', () => {
            if (activeFullscreenElement() === shell) {
                closeFullscreen();
            } else {
                openFullscreen(shell);
            }
            window.setTimeout(update, 0);
        });
        document.addEventListener('fullscreenchange', update);
        document.addEventListener('webkitfullscreenchange', update);
        document.addEventListener('msfullscreenchange', update);
        ['loadedmetadata', 'timeupdate', 'play', 'pause', 'volumechange', 'ended'].forEach((eventName) => {
            video.addEventListener(eventName, update);
        });
        update();
    };

    document.querySelectorAll('[data-lesson-video]').forEach((video) => {
        const allowSeek = video.dataset.allowSeek !== '0';
        const tracker = createWatchTracker(() => video.duration);
        let correctingSeek = false;
        const correctSeek = () => {
            if (allowSeek || correctingSeek || tracker.canUsePosition(video.currentTime)) return false;
            correctingSeek = true;
            video.currentTime = tracker.allowedPosition();
            window.setTimeout(() => {
                tracker.syncPosition(video.currentTime);
                correctingSeek = false;
            }, 0);
            return true;
        };
        if (!allowSeek) {
            installLockedNativeControls(video);
            video.playbackRate = 1;
            video.addEventListener('ratechange', () => {
                if (video.playbackRate !== 1) video.playbackRate = 1;
            });
        }
        if (!allowSeek && !tracker.canUsePosition(video.currentTime)) {
            video.currentTime = tracker.allowedPosition();
        }
        tracker.syncPosition(video.currentTime);
        video.addEventListener('timeupdate', () => {
            tracker.record(video.currentTime, !video.paused && !video.ended, video.seeking, correctingSeek);
            correctSeek();
        });
        video.addEventListener('seeking', () => {
            correctSeek();
        });
        video.addEventListener('seeked', () => {
            if (!correctSeek()) tracker.syncIfAllowed(video.currentTime);
        });
        video.addEventListener('play', () => {
            if (!correctSeek()) tracker.syncIfAllowed(video.currentTime);
        });
        video.addEventListener('ended', () => {
            tracker.record(video.currentTime, true, false, correctingSeek);
            tracker.finish(video.duration || video.currentTime);
            markComplete(Number(video.dataset.lessonVideo), tracker.evidence(video.dataset.watchToken));
        });
    });

    const loadYouTubeApi = () => new Promise((resolve) => {
        if (window.YT && window.YT.Player) return resolve();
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

    const players = [];
    document.querySelectorAll('[data-youtube-lesson]').forEach((wrapper) => {
        const iframe = wrapper.querySelector('iframe');
        const lessonId = Number(wrapper.dataset.youtubeLesson);
        const allowSeek = wrapper.dataset.allowSeek !== '0';
        if (!iframe || !lessonId) return;
        const allowValues = new Set(
            String(iframe.getAttribute('allow') || '')
                .split(';')
                .map((value) => value.trim())
                .filter(Boolean)
        );
        [
            'accelerometer',
            'autoplay',
            'clipboard-write',
            'encrypted-media',
            'fullscreen',
            'gyroscope',
            'picture-in-picture',
            'web-share',
        ].forEach((value) => allowValues.add(value));
        iframe.setAttribute('allow', [...allowValues].join('; '));
        iframe.setAttribute('allowfullscreen', '');
        const fullscreenButton = wrapper.querySelector('[data-youtube-fullscreen]');
        if (fullscreenButton) {
            const updateFullscreenLabel = () => {
                const activeElement = activeFullscreenElement();
                fullscreenButton.textContent = activeElement === wrapper ? 'ออกเต็มจอ' : 'เต็มจอ';
            };
            fullscreenButton.addEventListener('click', () => {
                const activeElement = activeFullscreenElement();
                if (activeElement === wrapper) {
                    closeFullscreen();
                } else {
                    openFullscreen(wrapper);
                }
                window.setTimeout(updateFullscreenLabel, 0);
            });
            document.addEventListener('fullscreenchange', updateFullscreenLabel);
            document.addEventListener('webkitfullscreenchange', updateFullscreenLabel);
            document.addEventListener('msfullscreenchange', updateFullscreenLabel);
            updateFullscreenLabel();
        }
        const url = new URL(iframe.src, window.location.href);
        const needsReload = url.searchParams.get('enablejsapi') !== '1'
            || (!allowSeek && url.searchParams.get('controls') !== '0');
        url.searchParams.set('enablejsapi', '1');
        url.searchParams.set('playsinline', '1');
        url.searchParams.set('rel', '0');
        if (!allowSeek) {
            url.searchParams.set('controls', '0');
            url.searchParams.set('disablekb', '1');
            url.searchParams.set('modestbranding', '1');
        }
        iframe.id = iframe.id || `youtube-lesson-${lessonId}`;
        const readyPromise = needsReload
            ? new Promise((resolve) => {
                let done = false;
                const finishLoad = () => {
                    if (done) return;
                    done = true;
                    resolve();
                };
                iframe.addEventListener('load', finishLoad, { once: true });
                window.setTimeout(finishLoad, 1800);
                iframe.src = url.toString();
            })
            : Promise.resolve();
        players.push({ iframeId: iframe.id, lessonId, allowSeek, readyPromise });
    });
    if (players.length) {
        loadYouTubeApi().then(() => players.forEach(({ iframeId, lessonId, allowSeek, readyPromise }) => {
            readyPromise.then(() => {
            let correctingSeek = false;
            let durationSeconds = 0;
            let completionTriggered = false;
            const wrapper = document.querySelector(`[data-youtube-lesson="${lessonId}"]`);
            const tracker = createWatchTracker(() => durationSeconds);
            const triggerComplete = (player) => {
                if (completionTriggered) return;
                completionTriggered = true;
                const finalDuration = Number(player.getDuration?.()) || durationSeconds;
                if (finalDuration > 0) durationSeconds = finalDuration;
                const finalTime = Number(player.getCurrentTime?.()) || durationSeconds;
                tracker.record(finalTime, true, false, correctingSeek);
                tracker.finish(durationSeconds || finalTime);
                markComplete(lessonId, tracker.evidence(wrapper?.dataset.watchToken)).then((ok) => {
                    if (!ok) completionTriggered = false;
                });
            };
            const correctSeek = (player) => {
                const currentTime = Number(player.getCurrentTime()) || 0;
                if (allowSeek || correctingSeek || tracker.canUsePosition(currentTime)) return false;
                correctingSeek = true;
                const allowedPosition = tracker.allowedPosition();
                player.seekTo(allowedPosition, true);
                window.setTimeout(() => {
                    tracker.syncPosition(Number(player.getCurrentTime()) || allowedPosition);
                    correctingSeek = false;
                }, 250);
                return true;
            };
            new YT.Player(iframeId, {
                events: {
                    onReady: (event) => {
                        durationSeconds = Number(event.target.getDuration()) || 0;
                        if (!allowSeek && typeof event.target.setPlaybackRate === 'function') {
                            event.target.setPlaybackRate(1);
                        }
                        const initialTime = Number(event.target.getCurrentTime()) || 0;
                        if (!allowSeek && !tracker.canUsePosition(initialTime)) {
                            event.target.seekTo(tracker.allowedPosition(), true);
                            tracker.syncPosition(tracker.allowedPosition());
                        } else {
                            tracker.syncPosition(initialTime);
                        }
                        window.setInterval(() => {
                            const currentTime = Number(event.target.getCurrentTime()) || 0;
                            const state = event.target.getPlayerState();
                            const reportedDuration = Number(event.target.getDuration()) || 0;
                            if (reportedDuration > 0) durationSeconds = reportedDuration;
                            const isPlaying = state === YT.PlayerState.PLAYING;
                            tracker.record(currentTime, isPlaying, false, correctingSeek);
                            if (!allowSeek) {
                                if (typeof event.target.getPlaybackRate === 'function' && event.target.getPlaybackRate() !== 1) {
                                    event.target.setPlaybackRate(1);
                                }
                                correctSeek(event.target);
                            }
                            if (state === YT.PlayerState.ENDED) {
                                triggerComplete(event.target);
                            }
                        }, 250);
                    },
                    onStateChange: (event) => {
                        if (!allowSeek && event.data !== YT.PlayerState.ENDED && correctSeek(event.target)) {
                            return;
                        }
                        if (event.data === YT.PlayerState.PLAYING) {
                            const reportedDuration = Number(event.target.getDuration()) || 0;
                            if (reportedDuration > 0) durationSeconds = reportedDuration;
                            tracker.syncIfAllowed(Number(event.target.getCurrentTime()) || 0);
                        }
                        if (event.data === YT.PlayerState.ENDED) {
                            triggerComplete(event.target);
                        }
                    }
                }
            });
            });
        }));
    }
})();
</script>
<script src="assets/js/quiz-form.js" defer></script>
<?php render_footer(); ?>
