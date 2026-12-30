<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/homepage.php';
require_once __DIR__ . '/includes/homepage_view.php';

if (!database_ready()) {
    render_empty_setup();
    exit;
}

if (!database_migration_applied(db(), 'course-seed-ac31002-hs-v3')) {
    require_once __DIR__ . '/includes/course_seed_ac31002.php';
    ensure_ac31002_course_seeded();
}

render_learning_homepage(homepage_published_settings());
