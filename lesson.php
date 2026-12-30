<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/quiz_review.php';
require_once __DIR__ . '/includes/quiz_form.php';

send_private_no_referrer_headers();
$attempt = require_attempt();
ensure_curriculum_tables();
db()->prepare("UPDATE attempts SET status = 'learning', updated_at = NOW() WHERE id = ? AND status IN ('registered','pretest_done')")
    ->execute([(int) $attempt['id']]);

$isAttemptPassed = (string) ($attempt['status'] ?? '') === 'passed';
$quizError = false;
$retryRequested = !$isAttemptPassed && get_int('retry') === 1;
$submittedAnswers = is_array($_POST['answers'] ?? null) ? $_POST['answers'] : [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        require_valid_csrf_token();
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
            if ($isAttemptPassed) {
                throw new RuntimeException('รอบการเรียนนี้สอบผ่านและบันทึกผลทางการแล้ว ไม่สามารถส่งคำตอบทับได้');
            }
            if ($item['item_type'] !== 'quiz_set') {
                throw new RuntimeException('ไม่พบชุดข้อสอบในลำดับนี้');
            }
            if ((int) $item['is_completed'] === 1 && (!$retryRequested || get_int('item') !== (int) $item['id'])) {
                throw new RuntimeException('ชุดข้อสอบนี้ส่งแล้ว หากต้องการส่งคำตอบอีกครั้ง ให้เลือกทำแบบทดสอบใหม่');
            }
            $result = save_curriculum_quiz_set_answers((int) $attempt['id'], $item, is_array($_POST['answers'] ?? null) ? $_POST['answers'] : []);
            finalize_curriculum_attempt((int) $attempt['id']);
            flash('บันทึกชุดข้อสอบแล้ว ได้คะแนน ' . $result['correct'] . '/' . $result['total'] . ' และปลดล็อกรายการถัดไปแล้ว');
        }
    } catch (RuntimeException $e) {
        flash($e->getMessage(), 'error');
        $quizError = post('action') === 'answer_quiz_set' && isset($item) && $item
            && (int) $item['is_accessible'] === 1 && $item['item_type'] === 'quiz_set';
    } catch (Throwable $e) {
        app_log('lesson', 'Lesson action failed', ['error' => $e->getMessage()]);
        flash('ไม่สามารถบันทึกความคืบหน้าได้ในขณะนี้ กรุณาลองใหม่อีกครั้ง', 'error');
        $quizError = false;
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

$progressPercent = $summary['required'] > 0 ? (int) round(($summary['completed'] / $summary['required']) * 100) : 0;
$selectedPosition = $selected ? array_search((int) $selected['id'], array_map(static fn (array $item): int => (int) $item['id'], $items), true) + 1 : 0;
$isDriveLesson = $selected ? lesson_is_google_drive($selected) : false;
$isReviewingItem = $requestedItemId > 0 && $selected && (int) $selected['id'] === $requestedItemId;
$isRetryingQuiz = !$isAttemptPassed && $isReviewingItem && $retryRequested && get_int('item') === (int) $selected['id'];
$hasAc3WorkshopContent = $selected && ($selected['item_type'] ?? '') === 'lesson'
    && ($selected['content_type'] ?? '') === 'html'
    && str_contains((string) ($selected['content'] ?? ''), 'ac3-');
$videoWatchState = null;
$videoWatchToken = '';
if ($selected && $selected['item_type'] === 'lesson' && lesson_requires_video_completion($selected)) {
    $videoWatchState = video_watch_session_state(
        (int) $attempt['id'],
        (int) $selected['lesson_id'],
        (int) ($selected['video_duration_seconds'] ?? 0)
    );
    $videoWatchToken = (string) $videoWatchState['token'];
}

function format_media_clock(float $seconds): string
{
    $value = max(0, (int) floor($seconds));
    $hours = intdiv($value, 3600);
    $minutes = intdiv($value % 3600, 60);
    $remaining = $value % 60;
    if ($hours > 0) {
        return $hours . ':' . str_pad((string) $minutes, 2, '0', STR_PAD_LEFT) . ':' . str_pad((string) $remaining, 2, '0', STR_PAD_LEFT);
    }

    return $minutes . ':' . str_pad((string) $remaining, 2, '0', STR_PAD_LEFT);
}

function render_locked_video_controls(array $watchState, bool $isYoutube): void
{
    $current = max(0.0, (float) ($watchState['current_position'] ?? 0.0));
    $maxPos = max($current, (float) ($watchState['max_position'] ?? 0.0));
    $duration = max(0.0, (float) ($watchState['duration_seconds'] ?? 0.0));
    $curPct = $duration > 0.0 ? round(min(100.0, max(0.0, ($current / $duration) * 100.0)), 2) : 0.0;
    $watchedPct = $duration > 0.0 ? round(min(100.0, max(0.0, ($maxPos / $duration) * 100.0)), 2) : 0.0;
    $curClock = format_media_clock($current);
    $durClock = $duration > 0.0 ? format_media_clock($duration) : '0:00';
    $fsAttr = $isYoutube ? 'data-youtube-fullscreen' : 'data-video-fullscreen';
    ?>
    <div class="locked-video-controls" data-locked-video-controls>
        <button type="button" class="locked-video-btn is-primary" data-video-toggle aria-label="เล่นหรือพักวิดีโอ">
            <svg class="locked-video-icon" data-icon-play viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5.5v13l11-6.5z" fill="currentColor" stroke="none"/></svg>
            <svg class="locked-video-icon" data-icon-pause viewBox="0 0 24 24" aria-hidden="true" hidden><rect x="6.5" y="5.5" width="4" height="13" rx="1" fill="currentColor" stroke="none"/><rect x="13.5" y="5.5" width="4" height="13" rx="1" fill="currentColor" stroke="none"/></svg>
            <span data-video-toggle-label>เล่น</span>
        </button>
        <button type="button" class="locked-video-btn" data-video-rewind aria-label="ย้อนกลับ 10 วินาที" title="ย้อนกลับ 10 วินาที">
            <svg class="locked-video-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>
            <span>-10 วิ</span>
        </button>
        <div class="locked-video-scrubber" data-video-scrubber role="slider" tabindex="0" aria-label="ตำแหน่งเวลาวิดีโอ (ย้อนดูช่วงที่ดูแล้วได้)" aria-valuemin="0" aria-valuemax="<?= (int) ceil($duration) ?>" aria-valuenow="<?= (int) floor($current) ?>" aria-valuetext="<?= e($curClock . ' จาก ' . $durClock) ?>">
            <div class="locked-video-track">
                <span class="locked-video-watched" data-video-watched style="width: <?= $watchedPct ?>%"></span>
                <span class="locked-video-progress-fill" data-video-progress style="width: <?= $curPct ?>%"></span>
            </div>
            <span class="locked-video-thumb" data-video-thumb style="left: <?= $curPct ?>%"></span>
        </div>
        <div class="locked-video-time" data-video-time>
            <b data-video-current><?= e($curClock) ?></b>
            <i>/</i>
            <span data-video-total><?= e($durClock) ?></span>
        </div>
        <button type="button" class="locked-video-btn is-icon-only" data-video-mute aria-label="เปิดหรือปิดเสียง" title="เปิดหรือปิดเสียง">
            <svg class="locked-video-icon" data-icon-vol-on viewBox="0 0 24 24" aria-hidden="true"><path d="M11 5 6 9H3v6h3l5 4V5z"/><path d="M15.5 8.5a5 5 0 0 1 0 7M18.5 6a8.5 8.5 0 0 1 0 12"/></svg>
            <svg class="locked-video-icon" data-icon-vol-off viewBox="0 0 24 24" aria-hidden="true" hidden><path d="M11 5 6 9H3v6h3l5 4V5z"/><path d="m22 9-6 6M16 9l6 6"/></svg>
        </button>
        <button type="button" class="locked-video-btn" <?= $fsAttr ?> aria-label="ขยายวิดีโอเต็มจอ" title="เต็มจอ">
            <svg class="locked-video-icon" data-icon-fs-enter viewBox="0 0 24 24" aria-hidden="true"><path d="M8 3H5a2 2 0 0 0-2 2v3m18 0V5a2 2 0 0 0-2-2h-3m0 18h3a2 2 0 0 0 2-2v-3M3 16v3a2 2 0 0 0 2 2h3"/></svg>
            <svg class="locked-video-icon" data-icon-fs-exit viewBox="0 0 24 24" aria-hidden="true" hidden><path d="M4 14h6v6M20 10h-6V4M14 10l7-7M10 14l-7 7"/></svg>
            <span data-video-fullscreen-label>เต็มจอ</span>
        </button>
    </div>
    <?php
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

$lessonHeadHtml = '';
if ($hasAc3WorkshopContent && is_file(__DIR__ . '/assets/css/ac31002-workshop.css')) {
    $ac3CssVer = (string) filemtime(__DIR__ . '/assets/css/ac31002-workshop.css');
    $lessonHeadHtml = '<link rel="stylesheet" href="assets/css/ac31002-workshop.css?v=' . $ac3CssVer . '">';
}
render_header('บทเรียน', 'learn', '', ['noindex' => true, 'head_html' => $lessonHeadHtml]);
?>
<section class="learner-curriculum-page">
    <aside class="learner-curriculum-sidebar" aria-label="สารบัญบทเรียน">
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
                            $itemIcon = $item['item_type'] === 'quiz_set'
                                ? 'quiz'
                                : match ($item['content_type']) {
                                    'video', 'embed' => 'video',
                                    'link' => 'external',
                                    default => 'book',
                                };
                            $circleIcon = $isCompleted ? 'done' : ($isLocked ? 'lock' : $itemIcon);
                            $statusLabel = $isLocked ? 'ยังไม่ปลดล็อก' : ($isCompleted ? 'เรียนจบแล้ว' : ($isSelected ? 'กำลังเรียน' : 'พร้อมเรียน'));
                            $stepStateClass = $isSelected ? ' is-selected' : '';
                            $stepStateClass .= $isCompleted ? ' is-completed' : '';
                            $stepStateClass .= $isLocked ? ' is-locked' : '';
                            $stepLabel = $item['item_type'] === 'quiz_set'
                                ? curriculum_quiz_stage_label($item) . ' · ' . $item['title']
                                : $item['title'];
                            $stepTitle = ($index + 1) . '. ' . $stepLabel . ' (' . $statusLabel . ')';
                            ?>
                            <li class="learner-stepper-item<?= $stepStateClass ?>">
                                <?php if ($isLocked): ?>
                                    <div class="learner-stepper-node" title="<?= e($stepTitle) ?>">
                                        <span class="sr-only"><?= e($stepTitle) ?></span>
                                <?php else: ?>
                                    <a class="learner-stepper-node" href="<?= e(attempt_url('lesson.php', $attempt, ['item' => (int) $item['id']])) ?>" title="<?= e($stepTitle) ?>" aria-label="<?= e($stepTitle) ?>"<?= $isSelected ? ' aria-current="step"' : '' ?>>
                                <?php endif; ?>
                                    <span class="learner-stepper-circle">
                                        <?= lesson_icon($circleIcon) ?>
                                        <span class="learner-stepper-badge"><?= $index + 1 ?></span>
                                    </span>
                                    <span class="learner-stepper-label"><?= e($stepLabel) ?></span>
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
                                    ? ['quiz', curriculum_quiz_stage_label($item) . ' · ' . (int) $item['quiz_question_total'] . ' ข้อ']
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
        <?php elseif ($summary['ready'] && !$isReviewingItem): ?>
            <?php $final = finalize_curriculum_attempt((int) $attempt['id']); ?>
            <div class="learner-complete-card">
                <span>เรียนครบทุกลำดับแล้ว</span>
                <h2><?= !empty($final['passed']) ? 'ยอดเยี่ยม คุณผ่านหลักสูตรนี้' : 'เรียนครบแล้ว ลองทบทวนข้อสอบอีกครั้ง' ?></h2>
                <?php if ((int) ($final['post_question_total'] ?? 0) > 0): ?>
                    <p>คะแนนแบบทดสอบหลังเรียน <?= (int) $final['post_question_correct'] ?>/<?= (int) $final['post_question_total'] ?> ข้อ (<?= e((string) ($final['percent'] ?? 0)) ?>%)</p>
                <?php endif; ?>
                <?php if ((int) ($final['pre_question_total'] ?? 0) > 0): ?>
                    <p class="learner-complete-sub">คะแนนแบบทดสอบก่อนเรียน <?= (int) $final['pre_question_correct'] ?>/<?= (int) $final['pre_question_total'] ?> ข้อ (ไม่นำมาคิดเกณฑ์เกียรติบัตร)</p>
                <?php endif; ?>
                <a href="<?= e(attempt_url('result.php', $attempt)) ?>">ดูสรุปผลการเรียน</a>
            </div>
            <?php render_curriculum_quiz_review_links($attempt, $items); ?>
        <?php elseif ($selected): ?>
            <div class="learner-content-heading">
                <div>
                    <span>รายการที่ <?= $selectedPosition ?> จาก <?= count($items) ?></span>
                    <h2><?= e($selected['title']) ?></h2>
                </div>
                <div class="learner-content-heading-actions">
                    <?php if ((int) $selected['is_completed'] === 1): ?><strong><?= lesson_icon('done') ?> เรียนจบแล้ว</strong><?php endif; ?>
                    <?php if ($summary['ready']): ?><a href="<?= e(attempt_url('result.php', $attempt)) ?>" class="learner-heading-result-link">ดูสรุปผลการเรียน</a><?php endif; ?>
                </div>
            </div>

            <article class="lesson-content learner-content-card">
                <?php if ($selected['item_type'] === 'quiz_set'): ?>
                    <?php $quizStage = curriculum_quiz_stage_label($selected); ?>
                    <div class="learner-question-type">
                        <?= lesson_icon('quiz') ?>
                        <?= e('แบบทดสอบ' . $quizStage) ?> · <?= (int) $selected['quiz_question_total'] ?> ข้อ
                        <?php if (($selected['effective_quiz_role'] ?? 'post') === 'pre'): ?>
                            <span class="learner-quiz-role-note is-pre">ไม่นำมาคิดเกณฑ์เกียรติบัตร</span>
                        <?php else: ?>
                            <span class="learner-quiz-role-note is-post">ใช้คิดคะแนนเกียรติบัตร</span>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($selected['quiz_set_description'])): ?><p class="learner-quiz-description"><?= e($selected['quiz_set_description']) ?></p><?php endif; ?>
                    <?php if ((int) $selected['is_completed'] === 1 && !$isRetryingQuiz): ?>
                        <div class="learner-answer-state is-correct">
                            ทำชุดข้อสอบนี้แล้ว ได้คะแนน <?= (int) $selected['quiz_question_correct'] ?>/<?= (int) $selected['quiz_question_total'] ?> ข้อ
                        </div>
                        <?php render_quiz_review(curriculum_quiz_review($attempt, $selected), 'เฉลย' . $quizStage . ' · ' . $selected['title']); ?>
                        <?php if ((int) $selected['is_accessible'] === 1 && !$isAttemptPassed): ?>
                            <a class="learner-heading-result-link mt-4" href="<?= e(attempt_url('lesson.php', $attempt, ['item' => (int) $selected['id'], 'retry' => 1])) ?>">
                                <?= e('ทำแบบทดสอบ' . $quizStage . 'ใหม่') ?>
                            </a>
                        <?php endif; ?>
                    <?php else: ?>
                        <?php
                        $quizQuestions = quiz_form_questions(quiz_set_questions((int) $selected['quiz_set_id']),
                            'course:' . $attempt['id'] . ':' . $selected['id'],
                            !empty($selected['shuffle_questions']), !empty($selected['shuffle_choices']));
                        $missing = $quizError ? quiz_form_missing($quizQuestions, $submittedAnswers) : [];
                        $formParams = ['item' => (int) $selected['id']] + ($isRetryingQuiz ? ['retry' => 1] : []);
                        ?>
                        <?php if ($isRetryingQuiz && (int) $selected['is_completed'] === 1): ?>
                            <a class="learner-heading-result-link mt-4" href="<?= e(attempt_url('lesson.php', $attempt, ['item' => (int) $selected['id']])) ?>">กลับไปดูเฉลย</a>
                        <?php endif; ?>
                        <form method="post" action="<?= e(attempt_url('lesson.php', $attempt, $formParams)) ?>" class="learner-inline-quiz" data-quiz-form novalidate>
                            <?php render_quiz_form_notice($missing); ?>
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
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
                                            <label class="sr-only" for="short-answer-<?= (int) $question['id'] ?>">คำตอบข้อที่ <?= $index + 1 ?></label>
                                            <input id="short-answer-<?= (int) $question['id'] ?>" value="<?= e(is_scalar($given) ? (string) $given : '') ?>" name="answers[<?= (int) $question['id'] ?>]" required placeholder="พิมพ์คำตอบของคุณ" class="mt-4 w-full rounded-lg border border-slate-400 p-4">
                                        <?php else: ?>
                                            <div class="mt-4 grid gap-3">
                                                <?php foreach ($choices as $choice): ?>
                                                    <label class="learner-quiz-option flex cursor-pointer items-start gap-3 rounded-lg border border-slate-200 transition-colors hover:bg-slate-50 has-[:checked]:border-sea has-[:checked]:bg-teal-50/50">
                                                        <input
                                                            type="<?= $isMultiple ? 'checkbox' : 'radio' ?>"
                                                            name="answers[<?= (int) $question['id'] ?>]<?= $isMultiple ? '[]' : '' ?>"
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
                    <?php endif; ?>
                <?php else: ?>
                    <?php if ($selected['content_type'] === 'video'): ?>
                        <?php $youtubeEmbedUrl = youtube_embed_url($selected['content']); ?>
                        <?php $drivePreviewUrl = $youtubeEmbedUrl === null ? google_drive_preview_url((string) $selected['content']) : null; ?>
                        <?php $isLessonCompleted = (int) ($selected['is_completed'] ?? 0) === 1; ?>
                        <?php $allowSeek = (int) ($selected['allow_seek'] ?? 1) === 1 || $isLessonCompleted; ?>
                        <?php
                        $watchDataAttrs = ' data-watch-token="' . e($videoWatchToken) . '"'
                            . ' data-resume-position="' . e(number_format((float) ($videoWatchState['current_position'] ?? 0.0), 2, '.', '')) . '"'
                            . ' data-max-position="' . e(number_format((float) ($videoWatchState['max_position'] ?? 0.0), 2, '.', '')) . '"'
                            . ' data-watched-seconds="' . e(number_format((float) ($videoWatchState['watched_seconds'] ?? 0.0), 2, '.', '')) . '"'
                            . ' data-known-duration="' . e(number_format((float) ($videoWatchState['duration_seconds'] ?? 0.0), 2, '.', '')) . '"';
                        ?>
                        <?php if ($youtubeEmbedUrl !== null): ?>
                            <?php
                            $ytParams = ['enablejsapi' => '1', 'playsinline' => '1', 'rel' => '0'];
                            if (!$allowSeek) {
                                $ytParams['controls'] = '0';
                                $ytParams['disablekb'] = '1';
                                $ytParams['modestbranding'] = '1';
                            }
                            $resumeStartSeconds = (int) floor((float) ($videoWatchState['current_position'] ?? 0.0));
                            if ($resumeStartSeconds >= 2) {
                                $ytParams['start'] = (string) $resumeStartSeconds;
                            }
                            $youtubeIframeSrc = $youtubeEmbedUrl . '?' . http_build_query($ytParams);
                            ?>
                            <div<?= !$allowSeek ? ' class="locked-youtube-player"' : '' ?> data-youtube-lesson="<?= (int) $selected['lesson_id'] ?>" data-allow-seek="<?= $allowSeek ? '1' : '0' ?>"<?= $watchDataAttrs ?>>
                                <?php if (!$allowSeek): ?><div class="locked-youtube-stage"><?php endif; ?>
                                <iframe
                                    id="youtube-lesson-<?= (int) $selected['lesson_id'] ?>"
                                    src="<?= e($youtubeIframeSrc) ?>"
                                    title="<?= e('YouTube video: ' . $selected['title']) ?>"
                                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; fullscreen; gyroscope; picture-in-picture; web-share"
                                    referrerpolicy="strict-origin-when-cross-origin"
                                    allowfullscreen></iframe>
                                <?php if (!$allowSeek): ?>
                                </div>
                                <?php render_locked_video_controls($videoWatchState ?? [], true); ?>
                                <?php endif; ?>
                            </div>
                        <?php elseif ($drivePreviewUrl !== null): ?>
                            <div class="learner-drive-media">
                                <iframe src="<?= e($drivePreviewUrl) ?>" title="<?= e('วิดีโอจาก Google Drive · ' . $selected['title']) ?>" referrerpolicy="no-referrer" allowfullscreen></iframe>
                                <p>สื่อจาก Google Drive ไม่สามารถส่งสัญญาณแจ้งจบวิดีโออัตโนมัติได้ กรุณากดปุ่มด้านล่างเมื่อรับชมจบ</p>
                            </div>
                        <?php else: ?>
                            <?php if ($allowSeek): ?>
                                <video controls src="<?= e($selected['content']) ?>" data-lesson-video="<?= (int) $selected['lesson_id'] ?>" data-allow-seek="1"<?= $watchDataAttrs ?>></video>
                            <?php else: ?>
                                <div class="locked-video-player">
                                    <video preload="metadata" src="<?= e($selected['content']) ?>" data-lesson-video="<?= (int) $selected['lesson_id'] ?>" data-allow-seek="0"<?= $watchDataAttrs ?>></video>
                                    <?php render_locked_video_controls($videoWatchState ?? [], false); ?>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    <?php elseif ($selected['content_type'] === 'embed'): ?>
                        <?php $usesYoutubePlayer = lesson_uses_youtube_player($selected); ?>
                        <?php $isLessonCompleted = (int) ($selected['is_completed'] ?? 0) === 1; ?>
                        <?php $allowSeek = (int) ($selected['allow_seek'] ?? 1) === 1 || $isLessonCompleted; ?>
                        <?php
                        $watchDataAttrs = ' data-watch-token="' . e($videoWatchToken) . '"'
                            . ' data-resume-position="' . e(number_format((float) ($videoWatchState['current_position'] ?? 0.0), 2, '.', '')) . '"'
                            . ' data-max-position="' . e(number_format((float) ($videoWatchState['max_position'] ?? 0.0), 2, '.', '')) . '"'
                            . ' data-watched-seconds="' . e(number_format((float) ($videoWatchState['watched_seconds'] ?? 0.0), 2, '.', '')) . '"'
                            . ' data-known-duration="' . e(number_format((float) ($videoWatchState['duration_seconds'] ?? 0.0), 2, '.', '')) . '"';
                        ?>
                        <?php if ($usesYoutubePlayer): ?><div<?= !$allowSeek ? ' class="locked-youtube-player"' : '' ?> data-youtube-lesson="<?= (int) $selected['lesson_id'] ?>" data-allow-seek="<?= $allowSeek ? '1' : '0' ?>"<?= $watchDataAttrs ?>><?php if (!$allowSeek): ?><div class="locked-youtube-stage"><?php endif; ?><?php endif; ?>
                        <?= sanitize_lesson_embed((string) $selected['content']) ?>
                        <?php if ($usesYoutubePlayer && !$allowSeek): ?>
                        </div>
                        <?php render_locked_video_controls($videoWatchState ?? [], true); ?>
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
                        <?php $safeLessonLink = normalize_lesson_link_url((string) $selected['content']); ?>
                        <div class="learner-link-card">
                            <?php if ($safeLessonLink !== ''): ?>
                                <p>เปิดสื่อการเรียนรู้ในแท็บใหม่ แล้วกลับมากดยืนยันเมื่อเรียนจบ</p>
                                <a target="_blank" rel="noopener noreferrer" href="<?= e($safeLessonLink) ?>">เปิดสื่อการเรียนรู้ ↗</a>
                            <?php else: ?>
                                <p>ลิงก์สื่อการเรียนรู้นี้ไม่ถูกต้อง กรุณาติดต่อผู้สอนเพื่อตรวจสอบลิงก์</p>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <?= sanitize_lesson_html((string) $selected['content']) ?>
                    <?php endif; ?>

                    <?php if (lesson_requires_video_completion($selected)): ?>
                        <?php
                        $videoDurationLabel = format_learning_duration((int) ($selected['video_duration_seconds'] ?? 0));
                        $initialCur = max(0.0, (float) ($videoWatchState['current_position'] ?? 0.0));
                        $initialMax = max($initialCur, (float) ($videoWatchState['max_position'] ?? 0.0));
                        $initialDur = max(0.0, (float) ($videoWatchState['duration_seconds'] ?? 0.0));
                        $isLessonDone = (int) $selected['is_completed'] === 1;
                        $initialPct = $initialDur > 0.0 ? (int) min(100, max(0, round(($initialCur / $initialDur) * 100))) : 0;
                        $initialWatchedPct = $isLessonDone
                            ? 100.0
                            : ($initialDur > 0.0 ? round(min(100.0, max(0.0, ($initialMax / $initialDur) * 100.0)), 2) : 0.0);
                        if ($isLessonDone && $initialCur <= 0.0) {
                            $initialPct = 100;
                        }
                        $isResumedSession = $initialCur >= 2.0;
                        ?>
                        <div class="learner-video-note<?= $isLessonDone ? ' is-completed' : '' ?>" data-video-status-box data-lesson-completed="<?= $isLessonDone ? '1' : '0' ?>" role="status" aria-live="polite">
                            <div class="learner-video-note-head">
                                <div class="learner-video-note-title-group">
                                    <strong data-video-status-title><?= $isLessonDone ? 'ดูวิดีโอนี้จบแล้ว' : 'ดูวิดีโอให้จบเพื่อปลดล็อกรายการถัดไป' ?></strong>
                                    <?php if ($isLessonDone): ?>
                                        <span class="learner-video-review-badge">กรอทบทวนได้</span>
                                    <?php endif; ?>
                                    <span class="learner-video-resume-badge" data-video-resume-badge<?= $isResumedSession ? '' : ' hidden' ?>>ดูต่อจาก <?= e(format_media_clock($initialCur)) ?> (เซสชันเดิม)</span>
                                </div>
                                <div class="learner-video-elapsed-pill" data-video-elapsed-pill>
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                                    <span>เล่นไปแล้ว</span>
                                    <strong data-video-note-current><?= e(format_media_clock($initialCur)) ?></strong>
                                    <i>/</i>
                                    <span data-video-note-total><?= e($initialDur > 0.0 ? format_media_clock($initialDur) : '--:--') ?></span>
                                    <em data-video-note-percent><?= $initialPct ?>%</em>
                                </div>
                            </div>
                            <div class="learner-video-note-bar" aria-hidden="true">
                                <span class="learner-video-note-bar-watched" data-video-note-watched style="width: <?= $initialWatchedPct ?>%"></span>
                                <span class="learner-video-note-bar-fill" data-video-note-progress style="width: <?= $initialPct ?>%"></span>
                            </div>
                            <p class="learner-video-note-sub" data-video-status-text><?= $isLessonDone ? 'บันทึกความคืบหน้าแล้ว · สามารถกรอหรือเลื่อนดูช่วงที่ต้องการทบทวนได้อย่างอิสระ' : 'ระบบจะบันทึกให้อัตโนมัติเมื่อวิดีโอจบ · รีเฟรชหน้าในเซสชันเดิมสามารถดูต่อได้' ?><?= $videoDurationLabel !== '' ? ' · เวลาเรียน ' . e($videoDurationLabel) : '' ?></p>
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
                                <span data-drive-timer-text role="status" aria-live="polite">
                                    <?= $driveRequiredSeconds > 0
                                        ? 'กำลังนับเวลาเรียนอัตโนมัติ (สื่อ Google Drive ไม่รองรับการตรวจจับจบวิดีโอโดยตรง)'
                                        : 'เมื่อดูสื่อจาก Google Drive จบแล้ว กดปุ่มด้านล่างเพื่อไปบทเรียนถัดไป' ?>
                                </span>
                            </div>
                        <?php endif; ?>
                        <form method="post" class="learner-complete-action" data-disable-on-submit<?= $driveRequiredSeconds > 0 ? ' data-drive-auto-complete="' . $driveRequiredSeconds . '"' : '' ?>>
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="complete_lesson">
                            <input type="hidden" name="item_id" value="<?= (int) $selected['id'] ?>">
                            <button type="submit" data-drive-complete-btn><?= $isDriveLesson ? 'ดูจบแล้ว ไปบทเรียนถัดไป' : 'เรียนจบแล้ว ไปขั้นต่อไป' ?></button>
                        </form>
                    <?php elseif ($summary['ready']): ?>
                        <a href="<?= e(attempt_url('result.php', $attempt)) ?>" class="learner-course-back">ดูสรุปผลการเรียน</a>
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

    const statusBox = document.querySelector('[data-video-status-box]');
    const statusTitle = document.querySelector('[data-video-status-title]');
    const statusText = document.querySelector('[data-video-status-text]');
    const noteCurrent = document.querySelector('[data-video-note-current]');
    const noteTotal = document.querySelector('[data-video-note-total]');
    const notePercent = document.querySelector('[data-video-note-percent]');
    const noteProgress = document.querySelector('[data-video-note-progress]');
    const noteWatched = document.querySelector('[data-video-note-watched]');
    const resumeBadge = document.querySelector('[data-video-resume-badge]');
    const defaultStatusTitle = statusTitle ? statusTitle.textContent : '';
    const defaultStatusText = statusText ? statusText.textContent : '';
    const isLessonAlreadyCompleted = statusBox?.dataset.lessonCompleted === '1';
    let tempStatusTimer = null;
    let sessionExpiredLocked = false;

    const setVideoStatus = (title, text, { isError = false, isWarning = false } = {}) => {
        if (tempStatusTimer) {
            window.clearTimeout(tempStatusTimer);
            tempStatusTimer = null;
        }
        if (statusTitle && title) statusTitle.textContent = title;
        if (statusText && text) statusText.textContent = text;
        if (statusBox) {
            statusBox.classList.toggle('is-expired', isError);
            statusBox.classList.toggle('is-warning', isWarning && !isError);
        }
    };

    const showTemporaryVideoNotice = (message) => {
        if (sessionExpiredLocked || !statusText) return;
        if (tempStatusTimer) window.clearTimeout(tempStatusTimer);
        statusText.textContent = message;
        statusBox?.classList.add('is-warning');
        tempStatusTimer = window.setTimeout(() => {
            if (sessionExpiredLocked) return;
            statusText.textContent = defaultStatusText;
            statusBox?.classList.remove('is-warning');
            tempStatusTimer = null;
        }, 3200);
    };

    const showSessionExpired = (message) => {
        sessionExpiredLocked = true;
        if (resumeBadge) resumeBadge.hidden = true;
        setVideoStatus(
            'เซสชันการรับชมหมดอายุแล้ว',
            message || 'หมดเวลาเซสชันแล้ว กรุณารีเฟรชหน้าหรือเข้าสู่ระบบใหม่เพื่อเริ่มดูวิดีโอตั้งแต่ต้น',
            { isError: true }
        );
    };

    const formatMediaTime = (seconds) => {
        const value = Math.max(0, Math.floor(Number(seconds) || 0));
        const hours = Math.floor(value / 3600);
        const minutes = Math.floor((value % 3600) / 60);
        const remainingSeconds = String(value % 60).padStart(2, '0');
        if (hours > 0) {
            return `${hours}:${String(minutes).padStart(2, '0')}:${remainingSeconds}`;
        }
        return `${minutes}:${remainingSeconds}`;
    };

    const updateVideoNoteDisplay = ({ currentTime = 0, maxPosition = 0, duration = 0, resumedFrom = 0 }) => {
        const safeDuration = Math.max(0, Number(duration) || 0);
        const safeCurrent = Math.max(0, safeDuration > 0 ? Math.min(Number(currentTime) || 0, safeDuration) : (Number(currentTime) || 0));
        const safeMax = Math.max(safeCurrent, safeDuration > 0 ? Math.min(Number(maxPosition) || 0, safeDuration) : (Number(maxPosition) || 0));
        const currentRatio = safeDuration > 0 ? Math.min(100, Math.max(0, (safeCurrent / safeDuration) * 100)) : 0;
        const watchedRatio = safeDuration > 0 ? Math.min(100, Math.max(0, (safeMax / safeDuration) * 100)) : 0;

        if (noteCurrent) noteCurrent.textContent = formatMediaTime(safeCurrent);
        if (noteTotal) noteTotal.textContent = safeDuration > 0 ? formatMediaTime(safeDuration) : '--:--';
        if (notePercent) {
            const pct = isLessonAlreadyCompleted && safeCurrent <= 0 ? 100 : Math.round(currentRatio);
            notePercent.textContent = `${pct}%`;
        }
        if (noteProgress) {
            const pct = isLessonAlreadyCompleted && safeCurrent <= 0 ? 100 : currentRatio;
            noteProgress.style.width = `${pct.toFixed(2)}%`;
        }
        if (noteWatched) {
            const pct = isLessonAlreadyCompleted ? 100 : watchedRatio;
            noteWatched.style.width = `${pct.toFixed(2)}%`;
        }
        if (resumeBadge && !sessionExpiredLocked) {
            if (resumedFrom >= 2) {
                resumeBadge.textContent = `ดูต่อจาก ${formatMediaTime(resumedFrom)} (เซสชันเดิม)`;
                resumeBadge.hidden = false;
            } else {
                resumeBadge.hidden = true;
            }
        }
    };

    const STORAGE_PREFIX = 'sena_video_watch:';
    const sessionStorageKey = (lessonId, token) => `${STORAGE_PREFIX}${lessonId}:${token}`;
    const purgeStaleSessionStorage = (lessonId, activeToken) => {
        try {
            const prefix = `${STORAGE_PREFIX}${lessonId}:`;
            const activeKey = activeToken ? sessionStorageKey(lessonId, activeToken) : '';
            const toRemove = [];
            for (let i = 0; i < window.sessionStorage.length; i += 1) {
                const key = window.sessionStorage.key(i);
                if (key && key.startsWith(prefix) && key !== activeKey) {
                    toRemove.push(key);
                }
            }
            toRemove.forEach((key) => window.sessionStorage.removeItem(key));
        } catch (error) {
            // Ignore private-browsing storage restrictions.
        }
    };
    const saveLocalSessionProgress = (lessonId, token, snapshot) => {
        if (!lessonId || !token || sessionExpiredLocked) return;
        try {
            window.sessionStorage.setItem(sessionStorageKey(lessonId, token), JSON.stringify({
                currentPosition: Number(snapshot.currentPosition || 0),
                maxPosition: Number(snapshot.maxPosition || 0),
                watchedSeconds: Number(snapshot.watchedSeconds || 0),
                durationSeconds: Number(snapshot.durationSeconds || 0),
                updatedAt: Date.now()
            }));
        } catch (error) {
            // Ignore storage quota / privacy mode errors.
        }
    };
    const clearLocalSessionProgress = (lessonId, token) => {
        try {
            if (lessonId && token) window.sessionStorage.removeItem(sessionStorageKey(lessonId, token));
            purgeStaleSessionStorage(lessonId, '');
        } catch (error) {
            // Ignore storage errors.
        }
    };
    const loadInitialWatchState = (element, lessonId, allowSeek) => {
        const token = String(element?.dataset.watchToken || '');
        const serverCurrent = Math.max(0, Number(element?.dataset.resumePosition) || 0);
        const serverMax = Math.max(serverCurrent, Number(element?.dataset.maxPosition) || 0);
        const serverWatched = Math.max(0, Number(element?.dataset.watchedSeconds) || 0);
        const serverDuration = Math.max(0, Number(element?.dataset.knownDuration) || 0);

        purgeStaleSessionStorage(lessonId, token);

        let currentPosition = serverCurrent;
        let maxPosition = serverMax;
        let watchedSeconds = serverWatched;
        let durationSeconds = serverDuration;

        if (token) {
            try {
                const raw = window.sessionStorage.getItem(sessionStorageKey(lessonId, token));
                if (raw) {
                    const cached = JSON.parse(raw);
                    const cachedDuration = Math.max(0, Number(cached?.durationSeconds) || 0);
                    if (cachedDuration > durationSeconds) durationSeconds = cachedDuration;

                    const cachedCurrent = Math.max(0, Number(cached?.currentPosition) || 0);
                    const cachedMax = Math.max(cachedCurrent, Number(cached?.maxPosition) || 0);
                    const cachedWatched = Math.max(0, Number(cached?.watchedSeconds) || 0);

                    if (allowSeek) {
                        if (cachedCurrent > 0 || serverCurrent === 0) currentPosition = cachedCurrent;
                        maxPosition = Math.max(maxPosition, cachedMax, currentPosition);
                        watchedSeconds = Math.max(watchedSeconds, cachedWatched);
                    } else {
                        // Allow small grace for the final few seconds before F5 raced sendBeacon,
                        // while preventing DevTools sessionStorage edits from skipping ahead.
                        const maxCeiling = serverMax + 10;
                        const watchedCeiling = serverWatched + 10;
                        maxPosition = Math.max(serverMax, Math.min(cachedMax, maxCeiling));
                        watchedSeconds = Math.max(serverWatched, Math.min(cachedWatched, watchedCeiling));
                        if (cachedCurrent > 0 && cachedCurrent <= maxPosition + 1) {
                            currentPosition = Math.min(cachedCurrent, maxPosition);
                        }
                    }
                }
            } catch (error) {
                // Ignore malformed storage entries.
            }
        }

        if (durationSeconds > 0) {
            maxPosition = Math.min(maxPosition, durationSeconds);
            watchedSeconds = Math.min(watchedSeconds, durationSeconds);
            currentPosition = Math.min(currentPosition, durationSeconds);
            if (durationSeconds > 3 && currentPosition >= durationSeconds - 1.5) {
                currentPosition = Math.max(0, durationSeconds - 2);
            }
        }

        return { token, currentPosition, maxPosition, watchedSeconds, durationSeconds };
    };

    const endpoint = <?= json_encode(attempt_url('mark_lesson.php', $attempt), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const csrfToken = <?= json_encode(csrf_token(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const completingLessons = new Set();

    const clearRetryButton = () => {
        statusBox?.querySelector('[data-video-retry]')?.remove();
    };
    const showRetryButton = (lessonId, evidence, onSuccess) => {
        if (!statusBox) return;
        clearRetryButton();
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.dataset.videoRetry = '1';
        btn.className = 'mt-3 inline-flex min-h-[44px] items-center rounded-lg bg-sea px-4 py-2 text-sm font-bold text-white hover:bg-teal-700';
        btn.textContent = 'ลองบันทึกอีกครั้ง';
        btn.addEventListener('click', () => {
            btn.disabled = true;
            markComplete(lessonId, evidence, onSuccess);
        });
        statusBox.append(btn);
    };

    const fetchWithTimeout = (url, options, timeoutMs) => {
        if (typeof AbortController === 'undefined') {
            return fetch(url, options);
        }
        const controller = new AbortController();
        const timer = window.setTimeout(() => controller.abort(), timeoutMs);
        return fetch(url, { ...options, signal: controller.signal }).finally(() => window.clearTimeout(timer));
    };

    const markComplete = async (lessonId, evidence = {}, onSuccess = null) => {
        if (completingLessons.has(lessonId)) return false;
        completingLessons.add(lessonId);
        clearRetryButton();
        setVideoStatus('กำลังบันทึกความคืบหน้า...', 'ระบบกำลังปลดล็อกและเปิดบทเรียนถัดไป');
        const form = new FormData();
        form.append('csrf_token', csrfToken);
        form.append('lesson_id', String(lessonId));
        Object.entries(evidence).forEach(([key, value]) => form.append(key, String(value ?? '')));
        try {
            const response = await fetchWithTimeout(endpoint, {
                method: 'POST',
                body: form,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': csrfToken
                }
            }, 15000);
            const contentType = String(response.headers.get('content-type') || '');
            if (response.redirected || !contentType.includes('application/json')) {
                clearLocalSessionProgress(lessonId, evidence.watch_token || '');
                showSessionExpired('เซสชันหมดอายุแล้ว กรุณารีเฟรชหน้าหรือเข้าสู่ระบบใหม่เพื่อเริ่มรับชมใหม่');
                return false;
            }
            const result = await response.json().catch(() => ({ ok: false, message: 'ไม่สามารถอ่านผลการบันทึกได้' }));
            if (response.ok && result.ok) {
                if (typeof onSuccess === 'function') onSuccess();
                clearLocalSessionProgress(lessonId, evidence.watch_token || '');
                if (result.next_url) {
                    window.location.href = result.next_url;
                    return true;
                }
                window.location.reload();
                return true;
            }
            if (response.status === 409 || result.expired) {
                clearLocalSessionProgress(lessonId, evidence.watch_token || '');
                showSessionExpired(result.message);
                return false;
            }
            setVideoStatus('ยังไม่สามารถบันทึกการดูวิดีโอได้', result.message || 'กรุณาดูวิดีโอให้ครบอีกครั้ง', { isWarning: true });
            showRetryButton(lessonId, evidence, onSuccess);
            return false;
        } catch (error) {
            setVideoStatus('การเชื่อมต่อขัดข้อง', 'ไม่สามารถส่งผลการดูวิดีโอได้ กรุณาตรวจสอบอินเทอร์เน็ตแล้วกดลองบันทึกอีกครั้ง', { isWarning: true });
            showRetryButton(lessonId, evidence, onSuccess);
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
            driveAutoForm.addEventListener('submit', (event) => {
                if (submitted) {
                    event.preventDefault();
                    return;
                }
                submitted = true;
                completeBtn.disabled = true;
            });
            const renderTimer = () => {
                if (remaining <= 0) {
                    if (timerText) timerText.textContent = 'ครบเวลาเรียนแล้ว กำลังไปบทเรียนถัดไป...';
                    completeBtn.textContent = 'กำลังบันทึก...';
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
                    window.setTimeout(() => {
                        completeBtn.disabled = false;
                        completeBtn.textContent = 'ดูจบแล้ว ไปบทเรียนถัดไป';
                        submitted = false;
                    }, 6000);
                }
            }, 1000);
        }
    }

    const createWatchTracker = (durationGetter, initialState = {}) => {
        const forwardGraceSeconds = 2.0;
        let lastPosition = Math.max(0, Number(initialState.currentPosition) || 0);
        let lastClock = performance.now();
        let watchedSeconds = Math.max(0, Number(initialState.watchedSeconds) || 0);
        let furthestAllowed = Math.max(lastPosition, Number(initialState.maxPosition) || 0);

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
        const snapshot = (currentTime) => ({
            currentPosition: Math.max(0, Number(currentTime) || 0),
            maxPosition: Math.max(0, furthestAllowed),
            watchedSeconds: Math.max(0, watchedSeconds),
            durationSeconds: Math.max(0, Number(durationGetter()) || 0)
        });
        const evidence = (watchToken) => ({
            watch_token: watchToken || '',
            watched_seconds: watchedSeconds.toFixed(2),
            duration_seconds: Math.max(0, Number(durationGetter()) || 0).toFixed(2),
            max_position: furthestAllowed.toFixed(2)
        });

        return {
            allowedPosition,
            canUsePosition,
            evidence,
            finish,
            furthestAllowed: () => furthestAllowed,
            record,
            snapshot,
            syncIfAllowed,
            syncPosition,
            watchedSeconds: () => watchedSeconds
        };
    };

    const createProgressSyncer = ({ lessonId, watchToken, tracker, getCurrentTime, hasStarted }) => {
        let lastServerSyncAt = 0;
        let lastLocalSaveAt = 0;
        let lastSyncedPos = -1;
        let lastSyncedMax = -1;
        let inFlight = false;
        let stopped = false;

        const buildForm = (snap) => {
            const form = new FormData();
            form.append('csrf_token', csrfToken);
            form.append('action', 'sync_progress');
            form.append('lesson_id', String(lessonId));
            form.append('watch_token', watchToken || '');
            form.append('current_position', snap.currentPosition.toFixed(2));
            form.append('max_position', snap.maxPosition.toFixed(2));
            form.append('watched_seconds', snap.watchedSeconds.toFixed(2));
            form.append('duration_seconds', snap.durationSeconds.toFixed(2));
            return form;
        };

        const syncNow = ({ force = false, useBeacon = false } = {}) => {
            if (stopped || sessionExpiredLocked || !watchToken || !hasStarted()) return;
            const snap = tracker.snapshot(getCurrentTime());
            const now = Date.now();

            saveLocalSessionProgress(lessonId, watchToken, snap);
            lastLocalSaveAt = now;

            if (!force) {
                if (inFlight || now - lastServerSyncAt < 4500) return;
                const posMoved = Math.abs(snap.currentPosition - lastSyncedPos) >= 1.5;
                const maxMoved = snap.maxPosition > lastSyncedMax + 0.5;
                if (!posMoved && !maxMoved) return;
            }

            lastServerSyncAt = now;
            lastSyncedPos = snap.currentPosition;
            lastSyncedMax = snap.maxPosition;

            const form = buildForm(snap);
            if (useBeacon && typeof navigator.sendBeacon === 'function') {
                navigator.sendBeacon(endpoint, form);
                return;
            }

            inFlight = true;
            fetchWithTimeout(endpoint, {
                method: 'POST',
                body: form,
                keepalive: useBeacon,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': csrfToken
                }
            }, 10000).then(async (response) => {
                const contentType = String(response.headers.get('content-type') || '');
                if (response.redirected || response.status === 401 || response.status === 403 || response.status === 409 || !contentType.includes('application/json')) {
                    const result = contentType.includes('application/json')
                        ? await response.json().catch(() => null)
                        : null;
                    clearLocalSessionProgress(lessonId, watchToken);
                    showSessionExpired(result?.message);
                    return;
                }
                const result = await response.json().catch(() => null);
                if (result && result.expired) {
                    clearLocalSessionProgress(lessonId, watchToken);
                    showSessionExpired(result.message);
                }
            }).catch(() => {
                // Transient network error: will retry on next heartbeat.
            }).finally(() => {
                inFlight = false;
            });
        };

        const tick = () => {
            if (stopped || sessionExpiredLocked || !watchToken || !hasStarted()) return;
            const now = Date.now();
            if (now - lastLocalSaveAt >= 1000) {
                saveLocalSessionProgress(lessonId, watchToken, tracker.snapshot(getCurrentTime()));
                lastLocalSaveAt = now;
            }
            syncNow({ force: false, useBeacon: false });
        };

        const flushBeforeLeave = () => {
            if (stopped || sessionExpiredLocked || !hasStarted()) return;
            syncNow({ force: true, useBeacon: true });
        };
        const onVisibilityChange = () => {
            if (document.hidden) flushBeforeLeave();
        };

        document.addEventListener('visibilitychange', onVisibilityChange);
        window.addEventListener('pagehide', flushBeforeLeave);
        window.addEventListener('beforeunload', flushBeforeLeave);

        return {
            syncNow,
            tick,
            stop: () => {
                stopped = true;
                document.removeEventListener('visibilitychange', onVisibilityChange);
                window.removeEventListener('pagehide', flushBeforeLeave);
                window.removeEventListener('beforeunload', flushBeforeLeave);
            }
        };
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

    const bindLockedControls = (shell, adapter) => {
        const controls = shell?.querySelector('[data-locked-video-controls]');
        if (!controls) return { update: () => {} };

        const toggleBtn = controls.querySelector('[data-video-toggle]');
        const toggleLabel = controls.querySelector('[data-video-toggle-label]');
        const iconPlay = controls.querySelector('[data-icon-play]');
        const iconPause = controls.querySelector('[data-icon-pause]');
        const rewindBtn = controls.querySelector('[data-video-rewind]');
        const scrubber = controls.querySelector('[data-video-scrubber]');
        const watchedBar = controls.querySelector('[data-video-watched]');
        const progressBar = controls.querySelector('[data-video-progress]');
        const thumb = controls.querySelector('[data-video-thumb]');
        const currentEl = controls.querySelector('[data-video-current]');
        const totalEl = controls.querySelector('[data-video-total]');
        const muteBtn = controls.querySelector('[data-video-mute]');
        const iconVolOn = controls.querySelector('[data-icon-vol-on]');
        const iconVolOff = controls.querySelector('[data-icon-vol-off]');
        const fullscreenBtn = controls.querySelector('[data-youtube-fullscreen], [data-video-fullscreen]');
        const fsLabel = controls.querySelector('[data-video-fullscreen-label]');
        const iconFsEnter = controls.querySelector('[data-icon-fs-enter]');
        const iconFsExit = controls.querySelector('[data-icon-fs-exit]');

        let dragging = false;
        let previewTime = null;

        const renderProgress = (currentTime, maxAllowed, duration) => {
            const safeDuration = Math.max(0, Number(duration) || 0);
            const safeCurrent = Math.max(0, safeDuration > 0 ? Math.min(currentTime, safeDuration) : currentTime);
            const safeMax = Math.max(safeCurrent, safeDuration > 0 ? Math.min(maxAllowed, safeDuration) : maxAllowed);
            const curPct = safeDuration > 0 ? Math.min(100, Math.max(0, (safeCurrent / safeDuration) * 100)) : 0;
            const watchedPct = safeDuration > 0 ? Math.min(100, Math.max(0, (safeMax / safeDuration) * 100)) : 0;

            if (watchedBar) watchedBar.style.width = `${watchedPct.toFixed(2)}%`;
            if (progressBar) progressBar.style.width = `${curPct.toFixed(2)}%`;
            if (thumb) thumb.style.left = `${curPct.toFixed(2)}%`;
            if (currentEl) currentEl.textContent = formatMediaTime(safeCurrent);
            if (totalEl) totalEl.textContent = safeDuration > 0 ? formatMediaTime(safeDuration) : '0:00';
            if (scrubber) {
                scrubber.setAttribute('aria-valuemax', String(Math.ceil(safeDuration)));
                scrubber.setAttribute('aria-valuenow', String(Math.floor(safeCurrent)));
                scrubber.setAttribute('aria-valuetext', `${formatMediaTime(safeCurrent)} จาก ${formatMediaTime(safeDuration)}`);
            }
        };

        const update = () => {
            const playing = Boolean(adapter.isPlaying());
            const muted = Boolean(adapter.isMuted());
            const isFs = activeFullscreenElement() === shell;

            if (toggleLabel) toggleLabel.textContent = playing ? 'พัก' : 'เล่น';
            if (iconPlay) iconPlay.hidden = playing;
            if (iconPause) iconPause.hidden = !playing;
            if (toggleBtn) {
                toggleBtn.setAttribute('aria-pressed', playing ? 'true' : 'false');
                toggleBtn.setAttribute('aria-label', playing ? 'พักวิดีโอ' : 'เล่นวิดีโอ');
            }

            if (iconVolOn) iconVolOn.hidden = muted;
            if (iconVolOff) iconVolOff.hidden = !muted;
            if (muteBtn) {
                muteBtn.setAttribute('aria-label', muted ? 'เปิดเสียง' : 'ปิดเสียง');
                muteBtn.title = muted ? 'เปิดเสียง' : 'ปิดเสียง';
            }

            if (fsLabel) fsLabel.textContent = isFs ? 'ออกเต็มจอ' : 'เต็มจอ';
            if (iconFsEnter) iconFsEnter.hidden = isFs;
            if (iconFsExit) iconFsExit.hidden = !isFs;
            if (fullscreenBtn) {
                fullscreenBtn.setAttribute('aria-label', isFs ? 'ออกจากโหมดเต็มจอ' : 'ขยายวิดีโอเต็มจอ');
            }

            const current = dragging && previewTime !== null ? previewTime : Number(adapter.getCurrentTime()) || 0;
            const duration = Number(adapter.getDuration()) || 0;
            const maxAllowed = Number(adapter.getMaxAllowed()) || 0;
            renderProgress(current, maxAllowed, duration);
        };

        toggleBtn?.addEventListener('click', () => {
            adapter.togglePlay();
            window.setTimeout(update, 60);
        });

        rewindBtn?.addEventListener('click', () => {
            const current = Number(adapter.getCurrentTime()) || 0;
            const target = Math.max(0, current - 10);
            adapter.seekTo(target);
            update();
        });

        muteBtn?.addEventListener('click', () => {
            adapter.toggleMute();
            window.setTimeout(update, 60);
        });

        fullscreenBtn?.addEventListener('click', () => {
            if (activeFullscreenElement() === shell) {
                closeFullscreen();
            } else {
                openFullscreen(shell);
            }
            window.setTimeout(update, 0);
        });

        if (scrubber) {
            const timeFromClientX = (clientX) => {
                const rect = scrubber.getBoundingClientRect();
                const duration = Number(adapter.getDuration()) || 0;
                if (rect.width <= 0 || duration <= 0) return null;
                const ratio = Math.min(1, Math.max(0, (clientX - rect.left) / rect.width));
                return ratio * duration;
            };

            const commitSeek = (target) => {
                if (target === null) return;
                const maxAllowed = Number(adapter.getMaxAllowed()) || 0;
                if (!adapter.allowSeek && target > maxAllowed + 0.5) {
                    adapter.onSeekBlocked?.(maxAllowed);
                    update();
                    return;
                }
                const clamped = !adapter.allowSeek ? Math.min(target, maxAllowed) : target;
                adapter.seekTo(Math.max(0, clamped));
                update();
            };

            scrubber.addEventListener('pointerdown', (event) => {
                const target = timeFromClientX(event.clientX);
                if (target === null) return;
                const maxAllowed = Number(adapter.getMaxAllowed()) || 0;
                if (!adapter.allowSeek && target > maxAllowed + 0.5) {
                    adapter.onSeekBlocked?.(maxAllowed);
                    return;
                }
                dragging = true;
                previewTime = !adapter.allowSeek ? Math.min(target, maxAllowed) : target;
                scrubber.classList.add('is-dragging');
                scrubber.setPointerCapture?.(event.pointerId);
                update();
            });

            scrubber.addEventListener('pointermove', (event) => {
                if (!dragging) return;
                const target = timeFromClientX(event.clientX);
                if (target === null) return;
                const maxAllowed = Number(adapter.getMaxAllowed()) || 0;
                previewTime = !adapter.allowSeek ? Math.min(target, maxAllowed) : target;
                update();
            });

            const finishDrag = (event) => {
                if (!dragging) return;
                dragging = false;
                scrubber.classList.remove('is-dragging');
                const target = previewTime ?? timeFromClientX(event.clientX);
                previewTime = null;
                commitSeek(target);
            };
            scrubber.addEventListener('pointerup', finishDrag);
            scrubber.addEventListener('pointercancel', () => {
                dragging = false;
                previewTime = null;
                scrubber.classList.remove('is-dragging');
                update();
            });

            scrubber.addEventListener('keydown', (event) => {
                const current = Number(adapter.getCurrentTime()) || 0;
                const maxAllowed = Number(adapter.getMaxAllowed()) || 0;
                const duration = Number(adapter.getDuration()) || 0;
                if (duration <= 0) return;
                const seekForward = (delta) => {
                    const next = Math.min(duration, current + delta);
                    if (!adapter.allowSeek && next > maxAllowed + 0.5) {
                        adapter.onSeekBlocked?.(maxAllowed);
                    } else {
                        commitSeek(next);
                    }
                };
                if (event.key === 'ArrowLeft' || event.key === 'ArrowDown') {
                    event.preventDefault();
                    commitSeek(Math.max(0, current - 5));
                } else if (event.key === 'ArrowRight' || event.key === 'ArrowUp') {
                    event.preventDefault();
                    seekForward(5);
                } else if (event.key === 'PageDown') {
                    event.preventDefault();
                    commitSeek(Math.max(0, current - 15));
                } else if (event.key === 'PageUp') {
                    event.preventDefault();
                    seekForward(15);
                } else if (event.key === 'Home') {
                    event.preventDefault();
                    commitSeek(0);
                } else if (event.key === 'End') {
                    event.preventDefault();
                    commitSeek(adapter.allowSeek ? duration : maxAllowed);
                }
            });
        }

        ['fullscreenchange', 'webkitfullscreenchange', 'msfullscreenchange'].forEach((eventName) => {
            document.addEventListener(eventName, update);
        });

        update();
        return { update };
    };

    document.querySelectorAll('[data-lesson-video]').forEach((video) => {
        const lessonId = Number(video.dataset.lessonVideo);
        const allowSeek = video.dataset.allowSeek !== '0';
        const initialState = loadInitialWatchState(video, lessonId, allowSeek);
        let durationSeconds = initialState.durationSeconds;
        let hasStartedPlayback = false;
        let pendingResumePosition = initialState.currentPosition >= 2 ? initialState.currentPosition : null;
        let explicitSeekTime = null;
        let correctingSeek = false;
        const resumedFrom = initialState.currentPosition >= 2 ? initialState.currentPosition : 0;

        const getDuration = () => {
            const mediaDuration = Number(video.duration);
            if (Number.isFinite(mediaDuration) && mediaDuration > 0) durationSeconds = mediaDuration;
            return durationSeconds;
        };
        const getEffectiveCurrentTime = () => {
            if (!hasStartedPlayback) {
                if (explicitSeekTime !== null) return explicitSeekTime;
                if (pendingResumePosition !== null) return pendingResumePosition;
            }
            return Number(video.currentTime) || 0;
        };

        const tracker = createWatchTracker(getDuration, initialState);
        const syncer = createProgressSyncer({
            lessonId,
            watchToken: initialState.token,
            tracker,
            getCurrentTime: getEffectiveCurrentTime,
            hasStarted: () => hasStartedPlayback
        });

        const refreshDisplays = () => {
            updateVideoNoteDisplay({
                currentTime: getEffectiveCurrentTime(),
                maxPosition: tracker.allowedPosition(),
                duration: getDuration(),
                resumedFrom
            });
            lockedControls.update();
        };

        const applyInitialResume = () => {
            if (pendingResumePosition === null) return;
            const duration = getDuration();
            const target = duration > 3
                ? Math.min(pendingResumePosition, Math.max(0, duration - 2))
                : pendingResumePosition;
            if (target >= 2 && Math.abs((Number(video.currentTime) || 0) - target) > 1.0) {
                try {
                    video.currentTime = target;
                    tracker.syncPosition(target);
                } catch (error) {
                    // Metadata not ready yet; will retry on canplay/play.
                    return;
                }
            }
            pendingResumePosition = null;
            refreshDisplays();
        };

        const correctSeek = () => {
            if (allowSeek || correctingSeek || tracker.canUsePosition(video.currentTime)) return false;
            correctingSeek = true;
            const allowed = tracker.allowedPosition();
            video.currentTime = allowed;
            showTemporaryVideoNotice(`ไม่สามารถกรอข้ามช่วงที่ยังไม่ได้ดูได้ (ย้อนดูได้ถึง ${formatMediaTime(allowed)})`);
            window.setTimeout(() => {
                tracker.syncPosition(video.currentTime);
                correctingSeek = false;
                refreshDisplays();
            }, 0);
            return true;
        };

        const shell = video.closest('.locked-video-player');
        const lockedControls = !allowSeek && shell
            ? bindLockedControls(shell, {
                allowSeek: false,
                getCurrentTime: getEffectiveCurrentTime,
                getDuration,
                getMaxAllowed: () => tracker.allowedPosition(),
                isPlaying: () => !video.paused && !video.ended,
                isMuted: () => video.muted,
                togglePlay: () => {
                    if (video.paused || video.ended) {
                        video.play().catch(() => {});
                    } else {
                        video.pause();
                    }
                },
                seekTo: (target) => {
                    pendingResumePosition = null;
                    explicitSeekTime = target;
                    hasStartedPlayback = true;
                    video.currentTime = target;
                    tracker.syncPosition(target);
                    refreshDisplays();
                    syncer.syncNow({ force: true });
                },
                toggleMute: () => {
                    video.muted = !video.muted;
                },
                onSeekBlocked: (maxAllowed) => {
                    showTemporaryVideoNotice(`ไม่สามารถกรอข้ามช่วงที่ยังไม่ได้ดูได้ (ย้อนดูได้ถึง ${formatMediaTime(maxAllowed)})`);
                }
            })
            : { update: () => {} };

        if (!allowSeek) {
            video.controls = false;
            video.disablePictureInPicture = true;
            video.setAttribute('controlsList', 'nodownload noplaybackrate noremoteplayback');
            video.addEventListener('click', () => {
                if (video.paused || video.ended) {
                    video.play().catch(() => {});
                } else {
                    video.pause();
                }
            });
            video.playbackRate = 1;
            video.addEventListener('ratechange', () => {
                if (video.playbackRate !== 1) video.playbackRate = 1;
            });
        }

        if (video.readyState >= 1) {
            applyInitialResume();
        }
        video.addEventListener('loadedmetadata', () => {
            getDuration();
            applyInitialResume();
            refreshDisplays();
        });
        video.addEventListener('canplay', () => {
            if (pendingResumePosition !== null) applyInitialResume();
        }, { once: true });

        video.addEventListener('timeupdate', () => {
            if (!video.paused && !video.ended) {
                hasStartedPlayback = true;
                explicitSeekTime = null;
            }
            if (hasStartedPlayback) {
                tracker.record(video.currentTime, !video.paused && !video.ended, video.seeking, correctingSeek);
                correctSeek();
                syncer.tick();
            }
            refreshDisplays();
        });
        video.addEventListener('seeking', () => {
            correctSeek();
        });
        video.addEventListener('seeked', () => {
            if (!correctSeek()) {
                tracker.syncIfAllowed(video.currentTime);
                if (hasStartedPlayback) syncer.syncNow({ force: true });
                refreshDisplays();
            }
        });
        video.addEventListener('play', () => {
            if (pendingResumePosition !== null) applyInitialResume();
            hasStartedPlayback = true;
            explicitSeekTime = null;
            if (!correctSeek()) tracker.syncIfAllowed(video.currentTime);
            refreshDisplays();
        });
        video.addEventListener('pause', () => {
            if (hasStartedPlayback && !video.ended) syncer.syncNow({ force: true });
            refreshDisplays();
        });
        video.addEventListener('volumechange', refreshDisplays);
        video.addEventListener('ended', () => {
            hasStartedPlayback = true;
            tracker.record(video.currentTime, true, false, correctingSeek);
            tracker.finish(getDuration() || video.currentTime);
            refreshDisplays();
            if (isLessonAlreadyCompleted) {
                clearLocalSessionProgress(lessonId, initialState.token);
                setVideoStatus('ดูวิดีโอนี้จบแล้ว', 'ดูทบทวนจบแล้ว · สามารถกดเล่นซ้ำหรือกรอไปช่วงที่ต้องการได้');
                return;
            }
            markComplete(lessonId, tracker.evidence(initialState.token), () => syncer.stop());
        });

        refreshDisplays();
    });

    const loadYouTubeApi = () => new Promise((resolve, reject) => {
        if (window.YT && window.YT.Player) return resolve();
        let settled = false;
        const done = (ok) => {
            if (settled) return;
            settled = true;
            window.clearTimeout(timer);
            if (ok) resolve();
            else reject(new Error('youtube_api_unavailable'));
        };
        const timer = window.setTimeout(() => done(false), 12000);
        const previousReady = window.onYouTubeIframeAPIReady;
        window.onYouTubeIframeAPIReady = () => {
            if (typeof previousReady === 'function') previousReady();
            done(true);
        };
        if (!document.querySelector('script[src="https://www.youtube.com/iframe_api"]')) {
            const script = document.createElement('script');
            script.src = 'https://www.youtube.com/iframe_api';
            script.onerror = () => done(false);
            document.head.appendChild(script);
        }
    });

    const players = [];
    document.querySelectorAll('[data-youtube-lesson]').forEach((wrapper) => {
        const iframe = wrapper.querySelector('iframe');
        const lessonId = Number(wrapper.dataset.youtubeLesson);
        const allowSeek = wrapper.dataset.allowSeek !== '0';
        if (!iframe || !lessonId) return;

        const initialState = loadInitialWatchState(wrapper, lessonId, allowSeek);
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

        const url = new URL(iframe.src, window.location.href);
        const desiredStart = initialState.currentPosition >= 2 ? String(Math.floor(initialState.currentPosition)) : '';
        const needsReload = url.searchParams.get('enablejsapi') !== '1'
            || (!allowSeek && url.searchParams.get('controls') !== '0')
            || (allowSeek && (url.searchParams.get('controls') === '0' || url.searchParams.get('disablekb') === '1'))
            || (desiredStart !== '' && url.searchParams.get('start') !== desiredStart);
        url.searchParams.set('enablejsapi', '1');
        url.searchParams.set('playsinline', '1');
        url.searchParams.set('rel', '0');
        if (!allowSeek) {
            url.searchParams.set('controls', '0');
            url.searchParams.set('disablekb', '1');
            url.searchParams.set('modestbranding', '1');
        } else {
            url.searchParams.delete('controls');
            url.searchParams.delete('disablekb');
        }
        if (desiredStart !== '') {
            url.searchParams.set('start', desiredStart);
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
        players.push({ iframeId: iframe.id, lessonId, allowSeek, wrapper, initialState, readyPromise });
    });

    if (players.length) {
        const ytApiReady = loadYouTubeApi();
        players.forEach(({ iframeId, lessonId, allowSeek, wrapper, initialState, readyPromise }) => {
            let ytPlayer = null;
            let ytReady = false;
            let pendingPlayOnReady = false;
            let correctingSeek = false;
            let completionTriggered = false;
            let durationSeconds = initialState.durationSeconds;
            let hasStartedPlayback = false;
            let pendingResumePosition = initialState.currentPosition >= 2 ? initialState.currentPosition : null;
            let explicitSeekTime = null;
            const resumedFrom = initialState.currentPosition >= 2 ? initialState.currentPosition : 0;

            const getDuration = () => {
                if (ytReady && ytPlayer && typeof ytPlayer.getDuration === 'function') {
                    const reported = Number(ytPlayer.getDuration()) || 0;
                    if (reported > 0) durationSeconds = reported;
                }
                return durationSeconds;
            };
            const getEffectiveCurrentTime = () => {
                if (!hasStartedPlayback) {
                    if (explicitSeekTime !== null) return explicitSeekTime;
                    if (pendingResumePosition !== null) return pendingResumePosition;
                }
                if (ytReady && ytPlayer && typeof ytPlayer.getCurrentTime === 'function') {
                    return Math.max(0, Number(ytPlayer.getCurrentTime()) || 0);
                }
                return explicitSeekTime ?? pendingResumePosition ?? 0;
            };

            const tracker = createWatchTracker(getDuration, initialState);
            const syncer = createProgressSyncer({
                lessonId,
                watchToken: initialState.token,
                tracker,
                getCurrentTime: getEffectiveCurrentTime,
                hasStarted: () => hasStartedPlayback
            });

            const refreshDisplays = () => {
                updateVideoNoteDisplay({
                    currentTime: getEffectiveCurrentTime(),
                    maxPosition: tracker.allowedPosition(),
                    duration: getDuration(),
                    resumedFrom
                });
                lockedControls.update();
            };

            const lockedControls = !allowSeek
                ? bindLockedControls(wrapper, {
                    allowSeek: false,
                    getCurrentTime: getEffectiveCurrentTime,
                    getDuration,
                    getMaxAllowed: () => tracker.allowedPosition(),
                    isPlaying: () => Boolean(ytReady && window.YT && ytPlayer?.getPlayerState?.() === YT.PlayerState.PLAYING),
                    isMuted: () => Boolean(ytReady && ytPlayer?.isMuted?.()),
                    togglePlay: () => {
                        if (!ytReady || !ytPlayer) {
                            pendingPlayOnReady = true;
                            return;
                        }
                        const state = ytPlayer.getPlayerState?.();
                        if (window.YT && state === YT.PlayerState.PLAYING) {
                            ytPlayer.pauseVideo?.();
                        } else {
                            ytPlayer.playVideo?.();
                        }
                    },
                    seekTo: (target) => {
                        if (!ytReady || !ytPlayer || typeof ytPlayer.seekTo !== 'function') {
                            pendingResumePosition = target;
                            explicitSeekTime = target;
                            tracker.syncPosition(target);
                            refreshDisplays();
                            return;
                        }
                        pendingResumePosition = null;
                        explicitSeekTime = target;
                        hasStartedPlayback = true;
                        tracker.syncPosition(target);
                        ytPlayer.seekTo(target, true);
                        refreshDisplays();
                        syncer.syncNow({ force: true });
                    },
                    toggleMute: () => {
                        if (!ytReady || !ytPlayer) return;
                        if (ytPlayer.isMuted?.()) {
                            ytPlayer.unMute?.();
                        } else {
                            ytPlayer.mute?.();
                        }
                    },
                    onSeekBlocked: (maxAllowed) => {
                        showTemporaryVideoNotice(`ไม่สามารถกรอข้ามช่วงที่ยังไม่ได้ดูได้ (ย้อนดูได้ถึง ${formatMediaTime(maxAllowed)})`);
                    }
                })
                : { update: () => {} };

            refreshDisplays();

            Promise.all([ytApiReady, readyPromise]).then(() => {
                let reviewEndedNotified = false;
                let pollTimer = null;
                const stopPolling = () => {
                    if (pollTimer !== null) {
                        window.clearInterval(pollTimer);
                        pollTimer = null;
                    }
                };
                window.addEventListener('pagehide', stopPolling);

                const triggerComplete = (player) => {
                    stopPolling();
                    const finalDuration = Number(player.getDuration?.()) || durationSeconds;
                    if (finalDuration > 0) durationSeconds = finalDuration;
                    const finalTime = Number(player.getCurrentTime?.()) || durationSeconds;
                    if (isLessonAlreadyCompleted) {
                        if (reviewEndedNotified) return;
                        reviewEndedNotified = true;
                        hasStartedPlayback = true;
                        tracker.syncPosition(finalTime);
                        clearLocalSessionProgress(lessonId, initialState.token);
                        refreshDisplays();
                        setVideoStatus('ดูวิดีโอนี้จบแล้ว', 'ดูทบทวนจบแล้ว · สามารถกดเล่นซ้ำหรือกรอไปช่วงที่ต้องการได้');
                        return;
                    }
                    if (completionTriggered) return;
                    completionTriggered = true;
                    hasStartedPlayback = true;
                    tracker.record(finalTime, true, false, correctingSeek);
                    tracker.finish(durationSeconds || finalTime);
                    refreshDisplays();
                    markComplete(lessonId, tracker.evidence(initialState.token), () => syncer.stop()).then((ok) => {
                        if (!ok) completionTriggered = false;
                    });
                };

                const correctSeek = (player) => {
                    const currentTime = Number(player.getCurrentTime?.()) || 0;
                    if (allowSeek || correctingSeek || tracker.canUsePosition(currentTime)) return false;
                    correctingSeek = true;
                    const allowedPosition = tracker.allowedPosition();
                    player.seekTo(allowedPosition, true);
                    showTemporaryVideoNotice(`ไม่สามารถกรอข้ามช่วงที่ยังไม่ได้ดูได้ (ย้อนดูได้ถึง ${formatMediaTime(allowedPosition)})`);
                    window.setTimeout(() => {
                        tracker.syncPosition(Number(player.getCurrentTime?.()) || allowedPosition);
                        correctingSeek = false;
                        refreshDisplays();
                    }, 250);
                    return true;
                };

                const startPolling = (targetPlayer) => {
                    if (pollTimer !== null) return;
                    pollTimer = window.setInterval(() => {
                        if (!ytReady) return;
                        const state = targetPlayer.getPlayerState?.();
                        const reported = Number(targetPlayer.getDuration?.()) || 0;
                        if (reported > 0) durationSeconds = reported;
                        const isPlaying = state === YT.PlayerState.PLAYING;
                        if (isPlaying) {
                            if (pendingResumePosition !== null) {
                                const current = Number(targetPlayer.getCurrentTime?.()) || 0;
                                const target = pendingResumePosition;
                                pendingResumePosition = null;
                                if (current < target - 2.0) {
                                    targetPlayer.seekTo(target, true);
                                    tracker.syncPosition(target);
                                }
                            }
                            hasStartedPlayback = true;
                            explicitSeekTime = null;
                        }
                        if (hasStartedPlayback) {
                            const currentTime = Number(targetPlayer.getCurrentTime?.()) || 0;
                            tracker.record(currentTime, isPlaying, false, correctingSeek);
                            if (!allowSeek) {
                                if (typeof targetPlayer.getPlaybackRate === 'function' && targetPlayer.getPlaybackRate() !== 1) {
                                    targetPlayer.setPlaybackRate(1);
                                }
                                correctSeek(targetPlayer);
                            }
                            syncer.tick();
                        }
                        refreshDisplays();
                        if (state === YT.PlayerState.ENDED) {
                            triggerComplete(targetPlayer);
                        } else if (!isPlaying && state !== YT.PlayerState.BUFFERING) {
                            stopPolling();
                        }
                    }, 250);
                };

                ytPlayer = new YT.Player(iframeId, {
                    events: {
                        onReady: (event) => {
                            ytReady = true;
                            const reportedDuration = Number(event.target.getDuration?.()) || 0;
                            if (reportedDuration > 0) durationSeconds = reportedDuration;
                            if (!allowSeek && typeof event.target.setPlaybackRate === 'function') {
                                event.target.setPlaybackRate(1);
                            }
                            const initialTime = Number(event.target.getCurrentTime?.()) || 0;
                            if (!allowSeek && !tracker.canUsePosition(initialTime)) {
                                event.target.seekTo(tracker.allowedPosition(), true);
                                tracker.syncPosition(tracker.allowedPosition());
                            } else if (initialTime >= 2) {
                                tracker.syncPosition(initialTime);
                            }
                            if (pendingPlayOnReady) {
                                pendingPlayOnReady = false;
                                event.target.playVideo?.();
                            }
                            refreshDisplays();
                            if (event.target.getPlayerState?.() === YT.PlayerState.PLAYING) {
                                startPolling(event.target);
                            }
                        },
                        onStateChange: (event) => {
                            if (event.data === YT.PlayerState.PLAYING) {
                                reviewEndedNotified = false;
                                const reportedDuration = Number(event.target.getDuration?.()) || 0;
                                if (reportedDuration > 0) durationSeconds = reportedDuration;
                                if (pendingResumePosition !== null) {
                                    const target = pendingResumePosition;
                                    pendingResumePosition = null;
                                    const actual = Number(event.target.getCurrentTime?.()) || 0;
                                    if (actual < target - 2.0) {
                                        event.target.seekTo(target, true);
                                        tracker.syncPosition(target);
                                    }
                                }
                                hasStartedPlayback = true;
                                explicitSeekTime = null;
                                if (!allowSeek && correctSeek(event.target)) {
                                    refreshDisplays();
                                    startPolling(event.target);
                                    return;
                                }
                                tracker.syncIfAllowed(Number(event.target.getCurrentTime?.()) || 0);
                                refreshDisplays();
                                startPolling(event.target);
                                return;
                            }
                            if (event.data === YT.PlayerState.PAUSED) {
                                stopPolling();
                                const pausedTime = Number(event.target.getCurrentTime?.()) || 0;
                                if (allowSeek && pausedTime > 0.5) {
                                    hasStartedPlayback = true;
                                    pendingResumePosition = null;
                                    explicitSeekTime = null;
                                    tracker.syncPosition(pausedTime);
                                }
                                if (hasStartedPlayback) {
                                    if (!allowSeek && correctSeek(event.target)) {
                                        refreshDisplays();
                                        return;
                                    }
                                    syncer.syncNow({ force: true });
                                }
                                refreshDisplays();
                                return;
                            }
                            if (!allowSeek && event.data !== YT.PlayerState.ENDED && hasStartedPlayback && correctSeek(event.target)) {
                                refreshDisplays();
                                return;
                            }
                            if (event.data === YT.PlayerState.ENDED) {
                                triggerComplete(event.target);
                                return;
                            }
                            refreshDisplays();
                        }
                    }
                });
            }).catch(() => {
                setVideoStatus(
                    'ไม่สามารถเชื่อมต่อตัวเล่นวิดีโอ YouTube ได้',
                    'กรุณาตรวจสอบการเชื่อมต่ออินเทอร์เน็ตหรือปิดตัวบล็อกสคริปต์แล้วรีเฟรชหน้านี้อีกครั้ง',
                    { isWarning: true }
                );
            });
        });
    }
})();
</script>
<?php if ($selected && $selected['item_type'] === 'quiz_set'): ?>
<script src="assets/js/quiz-form.js?v=<?= filemtime(__DIR__ . '/assets/js/quiz-form.js') ?>" defer></script>
<?php endif; ?>
<?php if ($hasAc3WorkshopContent && is_file(__DIR__ . '/assets/js/ac31002-workshop.js')): ?>
<script src="assets/js/ac31002-workshop.js?v=<?= filemtime(__DIR__ . '/assets/js/ac31002-workshop.js') ?>" defer></script>
<?php endif; ?>
<script>
(() => {
    const activeStep = document.querySelector('.learner-stepper-item.is-selected');
    if (activeStep && typeof activeStep.scrollIntoView === 'function') {
        activeStep.scrollIntoView({ behavior: 'auto', block: 'nearest', inline: 'center' });
    }
})();
</script>
<?php render_footer(); ?>
