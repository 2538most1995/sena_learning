<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/quiz_review.php';

$attempt = require_attempt();
$summary = curriculum_summary($attempt);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'retake') {
    $postQuizItemIds = [];
    $firstLessonItemId = 0;
    foreach ($summary['items'] as $summaryItem) {
        if ($firstLessonItemId === 0 && ($summaryItem['item_type'] ?? '') === 'lesson') {
            $firstLessonItemId = (int) $summaryItem['id'];
        }
        if (($summaryItem['item_type'] ?? '') === 'quiz_set' && ($summaryItem['effective_quiz_role'] ?? 'post') === 'post') {
            $postQuizItemIds[] = (int) $summaryItem['id'];
        }
    }

    if ($postQuizItemIds) {
        $placeholders = implode(',', array_fill(0, count($postQuizItemIds), '?'));
        $params = array_merge([(int) $attempt['id']], $postQuizItemIds);
        db()->prepare("DELETE FROM question_progress WHERE attempt_id = ? AND (curriculum_item_id IN ($placeholders) OR curriculum_item_id IS NULL)")
            ->execute($params);
    } else {
        db()->prepare("DELETE FROM question_progress WHERE attempt_id = ?")->execute([(int) $attempt['id']]);
    }
    db()->prepare("UPDATE attempts SET status = 'learning', post_score = NULL, post_total = NULL, updated_at = NOW() WHERE id = ? AND status != 'passed'")
        ->execute([(int) $attempt['id']]);

    $target = post('target');
    if ($target === 'quiz' && $postQuizItemIds) {
        redirect(attempt_url('lesson.php', $attempt, ['item' => $postQuizItemIds[0]]));
    }
    if ($target === 'lesson' && $firstLessonItemId > 0) {
        redirect(attempt_url('lesson.php', $attempt, ['item' => $firstLessonItemId]));
    }
    redirect(attempt_url('lesson.php', $attempt));
}

if ($summary['ready']) {
    $summary = finalize_curriculum_attempt((int) $attempt['id']);
    $attempt = get_attempt((int) $attempt['id']) ?: $attempt;
}

$postScore = $attempt['post_score'] !== null ? (int) $attempt['post_score'] : null;
$postTotal = $attempt['post_total'] !== null ? (int) $attempt['post_total'] : null;
$postPercent = ($postTotal !== null && $postTotal > 0 && $postScore !== null)
    ? round(($postScore / $postTotal) * 100, 2)
    : 100;
$hasPreQuiz = (int) ($summary['pre_question_total'] ?? 0) > 0;
$preScore = $hasPreQuiz ? (int) ($summary['pre_question_correct'] ?? 0) : ($attempt['pre_score'] !== null ? (int) $attempt['pre_score'] : null);
$preTotal = $hasPreQuiz ? (int) ($summary['pre_question_total'] ?? 0) : ($attempt['pre_total'] !== null ? (int) $attempt['pre_total'] : null);
$passed = $attempt['status'] === 'passed';
$certificateAttempt = $passed ? certificate_attempt_for_attempt($attempt) : null;
$firstReviewItemId = (int) ($summary['items'][0]['id'] ?? 0);

render_header('ผลการเรียน', 'learn');
?>
<section class="mx-auto max-w-4xl px-4 py-12 sm:px-6 lg:px-8">
    <div class="rounded-lg border border-slate-200 bg-white p-6 text-center shadow-soft sm:p-10">
        <p class="text-sm font-bold text-sea"><?= e($attempt['course_title']) ?></p>
        <h1 class="mt-3 text-4xl font-extrabold"><?= $passed ? 'ยินดีด้วย คุณผ่านหลักสูตร' : 'ยังไม่ผ่านเกณฑ์ ลองทบทวนอีกครั้ง' ?></h1>
        <p class="mt-4 text-slate-600">คะแนนแบบทดสอบหลังเรียนของ <?= e($attempt['learner_name']) ?> คือ <?= e(format_score($postScore, $postTotal)) ?> หรือ <?= e((string) $postPercent) ?>%</p>

        <div class="result-score-grid<?= ($preTotal !== null && $preTotal > 0) ? ' has-four' : '' ?>">
            <div class="result-score-card">
                <p>รายการเรียนรู้</p>
                <strong><?= (int) $summary['completed'] ?>/<?= (int) $summary['required'] ?></strong>
            </div>
            <?php if ($preTotal !== null && $preTotal > 0): ?>
                <div class="result-score-card">
                    <p>คะแนนก่อนเรียน</p>
                    <strong><?= e(format_score($preScore, $preTotal)) ?></strong>
                    <span>ไม่คิดเกณฑ์เกียรติบัตร</span>
                </div>
            <?php endif; ?>
            <div class="result-score-card is-post">
                <p>คะแนนหลังเรียน</p>
                <strong><?= e(format_score($postScore, $postTotal)) ?></strong>
                <span><?= e((string) $postPercent) ?>%</span>
            </div>
            <div class="result-score-card">
                <p>เกณฑ์ผ่านเกียรติบัตร</p>
                <strong><?= e((string) $attempt['pass_percent']) ?>%</strong>
            </div>
        </div>

        <div class="mt-8 flex flex-wrap justify-center gap-3">
            <?php if ($passed): ?>
                <?php if ($certificateAttempt): ?>
                    <a href="<?= e(attempt_url('certificate.php', $attempt, ['from' => 'result'])) ?>" class="rounded-lg bg-sun px-5 py-3 text-sm font-bold text-white hover:bg-amber-600"><?= (int) $certificateAttempt['id'] === (int) $attempt['id'] ? 'เปิดเกียรติบัตร' : 'เปิดเกียรติบัตรใบเดิม' ?></a>
                <?php endif; ?>
                <?php if ($firstReviewItemId > 0): ?>
                    <a href="<?= e(attempt_url('lesson.php', $attempt, ['item' => $firstReviewItemId])) ?>" class="rounded-lg border border-slate-300 px-5 py-3 text-sm font-bold text-slate-700 hover:bg-slate-50 transition-colors">กลับไปทบทวนบทเรียน</a>
                <?php endif; ?>
            <?php else: ?>
                <form method="post" class="flex flex-wrap justify-center gap-3">
                    <input type="hidden" name="action" value="retake">
                    <button type="submit" name="target" value="lesson" class="rounded-lg border border-slate-300 px-5 py-3 text-sm font-bold text-slate-700 hover:bg-slate-50 transition-colors">กลับไปทบทวนบทเรียน</button>
                    <button type="submit" name="target" value="quiz" class="rounded-lg bg-sea px-5 py-3 text-sm font-bold text-white hover:bg-teal-700 transition-colors">ทำข้อสอบหลังเรียนใหม่อีกครั้ง</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <?php foreach ($summary['items'] as $reviewItem): ?>
        <?php if ($reviewItem['item_type'] === 'quiz_set'): ?>
            <?php $reviewPrefix = ($reviewItem['effective_quiz_role'] ?? 'post') === 'pre' ? 'เฉลยก่อนเรียน · ' : 'เฉลยหลังเรียน · '; ?>
            <?php render_quiz_review(curriculum_quiz_review($attempt, $reviewItem), $reviewPrefix . $reviewItem['title']); ?>
        <?php endif; ?>
    <?php endforeach; ?>
</section>
<?php render_footer(); ?>
