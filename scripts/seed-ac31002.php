#!/usr/bin/env php
<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once __DIR__ . '/../includes/course_seed_ac31002.php';

ensure_learning_access_columns();
ensure_course_quiz_shuffle_columns();
ensure_curriculum_tables();
ensure_lesson_video_settings_columns();

$courseId = seed_or_upgrade_ac31002_course(db());
ensure_ac31002_course_seeded();

echo "Course ready (ID: {$courseId}): " . AC31002_COURSE_TITLE . "\n";
