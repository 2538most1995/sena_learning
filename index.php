<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/homepage.php';
require_once __DIR__ . '/includes/homepage_view.php';

if (!database_ready()) {
    render_empty_setup();
    exit;
}

render_learning_homepage(homepage_published_settings());
