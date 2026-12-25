<?php
declare(strict_types=1);

function curriculum_quiz_stage_label(array $item): string
{
    return ($item['effective_quiz_role'] ?? 'post') === 'pre' ? 'ก่อนเรียน' : 'หลังเรียน';
}

function render_curriculum_quiz_review_links(array $attempt, array $items): void
{
    $completed = array_filter($items, static fn (array $item): bool =>
        $item['item_type'] === 'quiz_set' && (int) $item['is_completed'] === 1);
    if (!$completed) {
        return;
    }
    ?>
    <section class="quiz-review" aria-labelledby="completed-quiz-reviews">
        <h2 id="completed-quiz-reviews" class="font-extrabold">ทบทวนข้อสอบที่ทำแล้ว</h2>
        <ul class="mt-3 grid gap-2">
            <?php foreach ($completed as $item): ?>
                <li>
                    <a class="block rounded-lg border border-slate-300 px-4 py-3 text-sm font-bold text-sea hover:bg-slate-50"
                       href="<?= e(attempt_url('lesson.php', $attempt, ['item' => (int) $item['id']])) ?>">
                        <?= e('ดูเฉลย' . curriculum_quiz_stage_label($item) . ' · ' . $item['title']) ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
    <?php
}

function render_quiz_review(array $questions, string $title, string $answerLabel = 'คำตอบของคุณ'): void
{
    if (!$questions) {
        return;
    }
    $incorrect = count(array_filter($questions, fn ($question) => (int) $question['is_correct'] !== 1));
    ?>
    <details class="quiz-review" open>
        <summary><?= e($title) ?> · ตอบผิด <?= $incorrect ?> จาก <?= count($questions) ?> ข้อ</summary>
        <p class="quiz-review-note">เรียงตามลำดับข้อในชุดข้อสอบ อาจต่างจากลำดับที่สุ่มตอนทำ</p>
        <ol class="quiz-review-list">
            <?php foreach ($questions as $index => $question): ?>
                <?php
                $isCorrect = (int) $question['is_correct'] === 1;
                $given = json_decode((string) $question['submitted_answers'], true);
                $given = is_array($given) ? $given : ($given === null ? [] : [$given]);
                $correct = json_decode((string) $question['correct_answers'], true);
                $correct = is_array($correct) ? $correct : [];
                ?>
                <li class="quiz-review-question <?= $isCorrect ? 'is-correct' : 'is-incorrect' ?>">
                    <p class="quiz-review-prompt">ข้อที่ <?= $index + 1 ?> · <?= e((string) $question['prompt']) ?></p>
                    <p class="quiz-review-status"><?= $isCorrect ? '<span aria-hidden="true">✓</span> ตอบถูก' : '<span aria-hidden="true">✗</span> ตอบผิด' ?></p>
                    <dl>
                        <dt><?= e($answerLabel) ?></dt>
                        <dd><?= e($given ? implode(' / ', array_map('strval', $given)) : 'ไม่ได้ตอบ') ?></dd>
                        <dt><?= $question['question_type'] === 'short_answer' ? 'คำตอบที่ยอมรับ' : 'คำตอบที่ถูกต้อง' ?></dt>
                        <dd><?= e(implode(' / ', array_map('strval', $correct))) ?></dd>
                    </dl>
                    <?php if (trim((string) ($question['explanation'] ?? '')) !== ''): ?>
                        <p class="quiz-review-explanation"><strong>คำอธิบาย:</strong> <?= e((string) $question['explanation']) ?></p>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>
    </details>
    <?php
}
