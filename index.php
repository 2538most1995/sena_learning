<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/homepage.php';
require_once __DIR__ . '/includes/homepage_view.php';
require_once __DIR__ . '/includes/course_seed_ac11002_ch2.php';

if (!database_ready()) {
    render_empty_setup();
    exit;
}

ensure_ac11002_ch2_course_seeded();
render_learning_homepage(homepage_published_settings());
