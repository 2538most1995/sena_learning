<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

// Preserve old bookmarks while all authentication uses the shared login.
redirect(course_manager_dashboard(require_course_manager()));
