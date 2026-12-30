<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';
ensure_curriculum_tables();

header('Content-Type: application/json; charset=utf-8');
send_api_no_store_headers();

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST');
        http_response_code(405);
        echo json_encode(['ok' => false, 'message' => 'method_not_allowed']);
        exit;
    }

    require_valid_csrf_token();
    $attempt = require_attempt();
    $lessonId = (int) post('lesson_id', 0);
    if ($lessonId <= 0) {
        throw new RuntimeException('ไม่พบบทเรียน');
    }

    $stmt = db()->prepare('SELECT id, content_type, content, allow_seek, video_duration_seconds FROM lessons WHERE id = ? AND course_id = ?');
    $stmt->execute([$lessonId, (int) $attempt['course_id']]);
    $lesson = $stmt->fetch();
    if (!$lesson) {
        throw new RuntimeException('บทเรียนไม่ตรงกับหลักสูตรนี้');
    }

    $action = (string) post('action', 'complete');

    // Fast path for 4.5s video watch heartbeats: validate ownership via session watch_token
    // and single-row lesson_progress lookup instead of scanning full curriculum_items().
    if ($action === 'sync_progress') {
        if (!lesson_requires_video_completion($lesson)) {
            echo json_encode(['ok' => true, 'ignored' => true], JSON_UNESCAPED_SLASHES);
            exit;
        }
        $lpStmt = db()->prepare('SELECT completed_at, completion_source FROM lesson_progress WHERE attempt_id = ? AND lesson_id = ? LIMIT 1');
        $lpStmt->execute([(int) $attempt['id'], $lessonId]);
        $lp = $lpStmt->fetch();
        $alreadyCompleted = !empty($lp['completed_at']) && (($lp['completion_source'] ?? '') === 'video');
        $progress = update_video_watch_progress(
            $attempt,
            $lesson,
            (string) post('watch_token', ''),
            (float) post('current_position', 0),
            (float) post('max_position', 0),
            (float) post('watched_seconds', 0),
            (float) post('duration_seconds', 0),
            $alreadyCompleted
        );
        echo json_encode([
            'ok' => true,
            'progress' => $progress,
        ], JSON_UNESCAPED_SLASHES);
        exit;
    }

    $itemStmt = db()->prepare('SELECT id FROM curriculum_items WHERE lesson_id = ? AND course_id = ?');
    $itemStmt->execute([$lessonId, (int) $attempt['course_id']]);
    $item = curriculum_item_for_attempt($attempt, (int) $itemStmt->fetchColumn());
    if (!$item || (int) $item['is_accessible'] !== 1) {
        throw new RuntimeException('กรุณาเรียนรายการก่อนหน้าให้ครบก่อน');
    }

    $alreadyCompleted = (int) ($item['is_completed'] ?? 0) === 1;
    if (lesson_requires_video_completion($lesson)) {
        require_video_completion_evidence($attempt, $lesson, $alreadyCompleted);
    }

    if (!$alreadyCompleted) {
        mark_lesson_completed((int) $attempt['id'], $lessonId, lesson_requires_video_completion($lesson) ? 'video' : 'manual');
    }
    forget_video_watch_session((int) $attempt['id'], $lessonId);
    $summary = finalize_curriculum_attempt((int) $attempt['id']);
    $nextUrl = attempt_url('lesson.php', $attempt);
    $currentFound = false;
    foreach ($summary['items'] as $summaryItem) {
        if ((int) ($summaryItem['lesson_id'] ?? 0) === $lessonId) {
            $currentFound = true;
            continue;
        }
        if ($currentFound && (int) $summaryItem['is_accessible'] === 1 && (int) $summaryItem['is_completed'] !== 1) {
            $nextUrl = attempt_url('lesson.php', $attempt, ['item' => (int) $summaryItem['id']]);
            break;
        }
    }
    if (!empty($summary['ready'])) {
        $nextUrl = attempt_url('result.php', $attempt);
    }

    echo json_encode([
        'ok' => true,
        'completed' => $summary['completed'],
        'required' => $summary['required'],
        'next_url' => $nextUrl,
    ], JSON_UNESCAPED_SLASHES);
} catch (RuntimeException $exception) {
    $statusCode = (int) $exception->getCode() === 409 ? 409 : 400;
    http_response_code($statusCode);
    echo json_encode([
        'ok' => false,
        'expired' => $statusCode === 409,
        'message' => $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $exception) {
    app_log('mark_lesson', 'Unexpected error', ['error' => $exception->getMessage()]);
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'expired' => false,
        'message' => 'ไม่สามารถบันทึกความคืบหน้าได้ในขณะนี้ กรุณาลองใหม่อีกครั้ง',
    ], JSON_UNESCAPED_UNICODE);
}
