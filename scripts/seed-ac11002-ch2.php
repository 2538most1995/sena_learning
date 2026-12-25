#!/usr/bin/env php
<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once __DIR__ . '/../includes/course_seed_ac11002_ch2.php';

ensure_learning_access_columns();
ensure_course_quiz_shuffle_columns();
ensure_curriculum_tables();
ensure_lesson_video_settings_columns();

$courseId = seed_ac11002_ch2_course(db());
ensure_ac11002_ch2_course_seeded();

echo "Course ready (ID: {$courseId}): " . AC11002_CH2_COURSE_TITLE . "\n";
