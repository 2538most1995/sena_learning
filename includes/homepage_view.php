<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/help_links.php';

const HOMEPAGE_NAV_ITEMS = [
    'welcome' => ['หน้าเรียน', 'home'],
    'resume' => ['เรียนต่อ', 'play'],
    'library' => ['หลักสูตร', 'book'],
    'categories' => ['หมวดหมู่', 'grid'],
    'progress' => ['ความคืบหน้า', 'chart'],
    'stats' => ['สถิติ', 'activity'],
    'certificates' => ['เกียรติบัตร', 'award'],
];

function homepage_section_anchor(string $section): string
{
    return $section === 'library' ? 'learning-library' : 'learning-' . $section;
}

function homepage_icon(string $name): string
{
    $path = match ($name) {
        'home' => '<path d="m3 10 9-7 9 7v10h-6v-6H9v6H3z"/>',
        'book' => '<path d="M12 6v15M3 4h4a5 5 0 0 1 5 4 5 5 0 0 1 5-4h4v15h-5a4 4 0 0 0-4 2 4 4 0 0 0-4-2H3z"/>',
        'play' => '<circle cx="12" cy="12" r="9"/><path d="m10 8 6 4-6 4z"/>',
        'chart' => '<path d="M3 4v16h18M7 16v-3m5 3V8m5 8v-6"/>',
        'activity' => '<path d="M3 12h4l3-7 4 14 3-7h4"/>',
        'award' => '<circle cx="12" cy="8" r="5"/><path d="m8.5 12-2 8 5.5-3 5.5 3-2-8"/>',
        'check' => '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
        'search' => '<circle cx="10.5" cy="10.5" r="5.5"/><path d="m15 15 5 5"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'arrow' => '<path d="M4 12h15m-6-6 6 6-6 6"/>',
        'chevron' => '<path d="m9 7 5 5-5 5"/>',
        'user' => '<circle cx="12" cy="8" r="3.5"/><path d="M5 21v-2a7 7 0 0 1 14 0v2"/>',
        'lock' => '<rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'quiz' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6m-6 4h6m-6 4h3"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 0 1 0 18m0-18a15 15 0 0 0 0 18"/>',
        'leaf' => '<path d="M20 4c-8 0-14 4-14 10a5 5 0 0 0 5 5c6 0 9-6 9-15ZM4 20l9-9"/>',
        'spark' => '<path d="m12 3 2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5L12 3Z"/>',
        'graduation' => '<path d="m2 9 10-5 10 5-10 5-10-5Zm4 2v5c3 3 9 3 12 0v-5m4-2v6"/>',
        'repeat' => '<path d="M21 12a8 8 0 1 1-3-6l3 3m0-5v5h-5"/>',
        'logout' => '<path d="M11 4H5v16h6m3-4 4-4-4-4m-5 4h9"/>',
        default => '',
    };

    return '<svg class="nh-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $path . '</svg>';
}

function homepage_category_icon(string $category): string
{
    return homepage_icon(match ($category) {
        'lifelong' => 'leaf',
        'self_development' => 'spark',
        'qualification_level' => 'graduation',
        default => 'book',
    });
}

function homepage_section_heading(string $title, string $icon): void
{
    ?>
    <h2 class="nh-title"><span class="nh-title-icon"><?= homepage_icon($icon) ?></span><span><?= e($title) ?></span></h2>
    <?php
}

function homepage_course_status(?array $attempt): string
{
    return match ($attempt['status'] ?? null) {
        null => 'not-started',
        'passed' => 'passed',
        'posttest_done' => 'review',
        default => 'learning',
    };
}

function homepage_course_statuses(): array
{
    return [
        'not-started' => 'ยังไม่ได้เริ่ม',
        'learning' => 'กำลังเรียน',
        'review' => 'รอทบทวนผล',
        'passed' => 'ผ่านแล้ว',
    ];
}

function homepage_query_value(string $key): string
{
    $value = $_GET[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function homepage_color_luminance(string $color): float
{
    $channels = [];
    foreach (str_split(ltrim($color, '#'), 2) as $hex) {
        $value = hexdec($hex) / 255;
        $channels[] = $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
    }
    return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
}

function homepage_library_url(string $query = '', string $category = '', string $status = ''): string
{
    $filters = array_filter(['q' => $query, 'category' => $category, 'status' => $status], static fn (string $value): bool => $value !== '');
    return app_base_url() . '/index.php' . ($filters ? '?' . http_build_query($filters) : '') . '#learning-library';
}

function homepage_certificate_filters(array $data): array
{
    return array_filter([
        'q' => $data['query'],
        'category' => $data['category'],
        'status' => $data['status'],
    ], static fn (string $value): bool => $value !== '');
}

function homepage_attempt_url(array $attempt): string
{
    $page = in_array($attempt['status'], ['posttest_done', 'passed'], true) ? 'result.php' : 'lesson.php';
    return attempt_url(app_base_url() . '/' . $page, $attempt);
}

function homepage_load_learning_data(bool $preview): array
{
    ensure_learning_access_columns();
    ensure_curriculum_tables();
    ensure_lesson_video_settings_columns();
    $user = current_user();
    $categories = course_categories();
    $statuses = homepage_course_statuses();
    $query = $preview ? '' : mb_substr(homepage_query_value('q'), 0, 150, 'UTF-8');
    $category = $preview ? '' : homepage_query_value('category');
    $status = $preview ? '' : homepage_query_value('status');
    $category = isset($categories[$category]) ? $category : '';
    $status = isset($statuses[$status]) ? $status : '';

    $courses = db()->query(
        "SELECT c.id, c.title, c.description, c.cover_url, c.category, c.access_mode, c.allow_retake,
                COALESCE(lm.lessons, 0) AS lessons,
                COALESCE(lm.video_duration_seconds, 0) AS video_duration_seconds,
                COALESCE(qm.questions, 0) AS questions
         FROM courses c
         LEFT JOIN (
             SELECT ci.course_id, COUNT(*) AS lessons, SUM(l.video_duration_seconds) AS video_duration_seconds
             FROM curriculum_items ci
             INNER JOIN courses published ON published.id = ci.course_id AND published.is_published = 1
             INNER JOIN lessons l ON l.id = ci.lesson_id
             WHERE ci.item_type = 'lesson'
             GROUP BY ci.course_id
         ) lm ON lm.course_id = c.id
         LEFT JOIN (
             SELECT ci.course_id, COUNT(*) AS questions
             FROM curriculum_items ci
             INNER JOIN courses published ON published.id = ci.course_id AND published.is_published = 1
             INNER JOIN quiz_set_questions qsq ON qsq.quiz_set_id = ci.quiz_set_id
             INNER JOIN questions q ON q.id = qsq.question_id
             WHERE ci.item_type = 'quiz_set'
             GROUP BY ci.course_id
         ) qm ON qm.course_id = c.id
         WHERE c.is_published = 1
         ORDER BY CASE c.title
             WHEN 'การพัฒนาที่ยั่งยืนในชีวิตประจำวัน' THEN 1
             WHEN 'ความปลอดภัยไซเบอร์สำหรับทุกคน' THEN 2
             WHEN 'การเงินส่วนบุคคลอย่างชาญฉลาด' THEN 3
             WHEN 'สุขภาพดีเริ่มที่ตัวเรา' THEN 4
             ELSE 10 END, c.created_at ASC, c.id ASC"
    )->fetchAll();

    $attempts = $user ? latest_user_attempts_by_course((int) $user['id']) : session_guest_attempts();
    $certificates = $user ? user_certificate_attempts_by_course((int) $user['id']) : session_guest_attempts(true);
    $certificates = array_filter($certificates, static fn (array $row): bool => $row['status'] === 'passed' && !empty($row['certificate_code']));
    $activeAttempts = array_intersect_key(
        array_filter($attempts, static fn (array $row): bool => $row['status'] !== 'passed'),
        array_flip(array_column($courses, 'id'))
    );
    $progressCounts = curriculum_progress_counts(array_keys($activeAttempts), $activeAttempts);
    $categoryCounts = array_fill_keys(array_keys($categories), 0);
    $statusCounts = array_fill_keys(array_keys($statuses), 0);
    $tracked = [];
    $matching = [];
    $percentSum = 0;
    foreach ($courses as $course) {
        $id = (int) $course['id'];
        $course['category'] = normalize_course_category($course['category']);
        $course['attempt'] = $attempts[$id] ?? null;
        $course['certificate'] = $certificates[$id] ?? null;
        $course['status'] = homepage_course_status($course['attempt']);
        $course['percent'] = $course['attempt']
            ? attempt_progress_percent($course['attempt'], $progressCounts[$id] ?? null)
            : 0;
        $categoryCounts[$course['category']]++;
        $statusCounts[$course['status']]++;
        $percentSum += $course['percent'];
        if ($course['attempt']) {
            $tracked[] = $course;
        }
        if (($category === '' || $course['category'] === $category)
            && ($status === '' || $course['status'] === $status)
            && ($query === '' || mb_stripos($course['title'], $query) !== false || mb_stripos($course['description'], $query) !== false)) {
            $matching[] = $course;
        }
    }
    usort($tracked, static fn (array $a, array $b): int =>
        [$b['attempt']['updated_at'], (int) $b['attempt']['id']] <=> [$a['attempt']['updated_at'], (int) $a['attempt']['id']]);
    $resume = null;
    foreach ($tracked as $course) {
        if ($course['status'] !== 'passed') {
            $resume = $course;
            break;
        }
    }
    uasort($certificates, static fn (array $a, array $b): int =>
        [$b['updated_at'], (int) $b['id']] <=> [$a['updated_at'], (int) $a['id']]);

    return [
        'user' => $user,
        'total' => count($courses),
        'matching' => $matching,
        'tracked' => $tracked,
        'resume' => $resume,
        'certificates' => $certificates,
        'overall' => $courses ? (int) round($percentSum / count($courses)) : 0,
        'categories' => $categories,
        'categoryCounts' => $categoryCounts,
        'statusCounts' => $statusCounts,
        'query' => $query,
        'category' => $category,
        'status' => $status,
        'filters' => $query !== '' || $category !== '' || $status !== '',
    ];
}

function homepage_nav_items(array $enabled, string $style, bool $mobile = false): array
{
    $order = $mobile ? ['welcome', 'library', 'progress', 'certificates', 'resume', 'categories', 'stats'] : match ($style) {
        'top' => ['welcome', 'library', 'progress', 'certificates'],
        'inline' => ['library', 'categories', 'certificates'],
        'minimal' => ['resume', 'library', 'progress'],
        'tiles' => $enabled,
        'dock' => ['welcome', 'resume', 'library', 'certificates'],
        'featured' => ['library', 'categories', 'resume'],
        'shortcuts' => ['library', 'resume', 'certificates', 'progress'],
        'expanded' => ['welcome', 'library', 'categories', 'resume', 'progress', 'certificates', 'stats'],
        'steps' => ['resume', 'progress', 'library', 'certificates'],
        default => $enabled,
    };
    $items = array_intersect($order, $enabled);
    return $mobile ? array_slice($items, 0, 4) : $items;
}

function homepage_render_nav(array $items, string $style): void
{
    if (!$items) {
        return;
    }
    ?>
    <nav class="nh-nav nh-nav-<?= e($style) ?>" aria-label="<?= $style === 'bottom' ? 'ทางลัดสำหรับมือถือ' : 'เมนูหน้าเรียน' ?>">
        <?php foreach ($items as $key): ?>
        <a href="#<?= e(homepage_section_anchor($key)) ?>">
            <?= homepage_icon(HOMEPAGE_NAV_ITEMS[$key][1]) ?>
            <span><?= e(HOMEPAGE_NAV_ITEMS[$key][0]) ?></span>
        </a>
        <?php endforeach; ?>
    </nav>
    <?php
}

function homepage_render_account(?array $user, bool $preview, string $base): void
{
    if (!$user) {
        homepage_action('เข้าสู่ระบบ', $base . '/auth/login.php', 'primary', $preview, 'user');
        return;
    }
    ?>
    <details class="nh-account" data-homepage-account>
        <summary>
            <span class="nh-account-avatar" aria-hidden="true">
                <?php if (!empty($user['avatar_url']) && preg_match('#^https?://#i', (string) $user['avatar_url'])): ?>
                    <img src="<?= e($user['avatar_url']) ?>" alt="" referrerpolicy="no-referrer">
                <?php else: ?>
                    <?= e(mb_substr((string) $user['display_name'], 0, 1, 'UTF-8')) ?>
                <?php endif; ?>
            </span>
            <span class="nh-account-name"><?= e($user['display_name']) ?></span>
            <span class="nh-sr-only">เมนูบัญชี</span>
            <?= homepage_icon('chevron') ?>
        </summary>
        <div class="nh-account-popover">
            <div class="nh-account-info">
                <strong><?= e($user['display_name']) ?></strong>
                <?php if ($user['user_type'] === 'student'): ?>
                    <span>นักศึกษา ศกร.</span>
                    <?php if (!empty($user['skr_class_name'])): ?><span>กลุ่มเรียน <?= e($user['skr_class_name']) ?></span><?php endif; ?>
                    <?php if (!empty($user['skr_district_name'])): ?><span>อำเภอ <?= e($user['skr_district_name']) ?></span><?php endif; ?>
                <?php elseif (!empty($user['email'])): ?>
                    <span><?= e($user['email']) ?></span>
                <?php endif; ?>
            </div>
            <?php if (($dashboard = course_manager_dashboard($user)) !== null): ?>
            <?php homepage_action($user['role'] === 'tambon_admin' ? 'จัดการหลักสูตรตำบล' : 'จัดการเว็บไซต์', $base . '/admin/' . $dashboard, 'ghost', $preview, 'grid'); ?>
            <?php endif; ?>
            <?php if ($user['user_type'] === 'general'): ?>
            <?php homepage_action('โปรไฟล์ / เปลี่ยนชื่อ-รหัสผ่าน', $base . '/auth/profile.php', 'ghost', $preview, 'user'); ?>
            <?php endif; ?>
            <?php homepage_action('วิธีใช้งานและศูนย์ช่วยเหลือ', help_url(), 'ghost', $preview, 'book'); ?>
            <?php if ($preview): ?>
            <span class="nh-button nh-button-ghost"><?= homepage_icon('logout') ?><span>ออกจากระบบ</span></span>
            <?php else: ?>
            <form method="post" action="<?= e($base) ?>/auth/logout.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <button type="submit" class="nh-button nh-button-ghost"><?= homepage_icon('logout') ?><span>ออกจากระบบ</span></button>
            </form>
            <?php endif; ?>
        </div>
    </details>
    <?php
}

function homepage_action(string $label, string $href, string $variant, bool $preview, string $icon = ''): void
{
    $class = 'nh-button nh-button-' . $variant;
    $content = ($icon === '' ? '' : homepage_icon($icon)) . '<span>' . e($label) . '</span>';
    if ($preview && !str_starts_with($href, '#')) {
        echo '<span class="' . e($class) . '">' . $content . '</span>';
        return;
    }
    echo '<a class="' . e($class) . '" href="' . e($href) . '">' . $content . '</a>';
}

function homepage_course_cover(array $course, bool $priority = false): void
{
    $cover = public_upload_url($course['cover_url']);
    ?>
    <div class="nh-cover nh-cover-<?= e($course['category']) ?><?= $cover ? ' nh-cover-image' : '' ?>">
        <?php if ($cover): ?>
            <img src="<?= e($cover) ?>" alt="" width="800" height="450" <?= $priority ? 'fetchpriority="high"' : 'loading="lazy"' ?> decoding="async" referrerpolicy="no-referrer">
        <?php else: ?>
            <?= homepage_category_icon($course['category']) ?>
        <?php endif; ?>
    </div>
    <?php
}

function homepage_meter(int $percent, string $label): void
{
    ?>
    <div class="nh-meter">
        <progress value="<?= $percent ?>" max="100" aria-label="<?= e($label) ?>"></progress>
        <strong aria-hidden="true"><?= $percent ?>%</strong>
    </div>
    <?php
}

function homepage_render_course_actions(array $course, bool $isMember, bool $preview, array $filters): void
{
    $start = app_base_url() . '/start.php';
    $courseId = (int) $course['id'];
    $startUrl = $start . '?course_id=' . $courseId;
    $attempt = $course['attempt'];
    $retake = $attempt && $attempt['status'] === 'passed' && (int) $course['allow_retake'] === 1;
    if ($attempt) {
        $viewResult = in_array($course['status'], ['passed', 'review'], true);
        homepage_action($viewResult ? 'ดูผลการเรียน' : 'เรียนต่อ', homepage_attempt_url($attempt), 'primary', $preview, $viewResult ? 'chart' : 'play');
    }
    if (!$attempt || $retake) {
        $label = $retake ? 'เรียนซ้ำ' : 'เริ่มเรียน';
        $variant = $retake ? 'ghost' : 'primary';
        $icon = $retake ? 'repeat' : 'play';
        if ($isMember && !$preview) {
            ?>
            <form action="<?= e($start) ?>" method="post" data-disable-on-submit>
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="course_id" value="<?= $courseId ?>">
                <button class="nh-button nh-button-<?= e($variant) ?>" type="submit"><?= homepage_icon($icon) ?><span><?= e($label) ?></span></button>
            </form>
            <?php
        } elseif ($isMember || course_is_public($course)) {
            homepage_action($isMember || $retake ? $label : 'กรอกชื่อและเริ่มเรียน', $startUrl, $variant, $preview, $icon);
        } else {
            homepage_action('เข้าสู่ระบบเพื่อเริ่มเรียน', $startUrl, 'outline', $preview, 'lock');
        }
    }
    if ($course['certificate']) {
        $certificateUrl = attempt_url(app_base_url() . '/certificate.php', $course['certificate'], ['from' => 'library'] + $filters);
        homepage_action('เปิดเกียรติบัตร', $certificateUrl, 'ghost', $preview, 'award');
    }
}

function homepage_render_course(array $course, bool $isMember, bool $preview, bool $priority, array $filters): void
{
    $status = $course['status'];
    $statusIcon = match ($status) {
        'learning' => 'activity',
        'passed' => 'check',
        'review' => 'clock',
        default => '',
    };
    $duration = format_learning_duration((int) $course['video_duration_seconds']);
    ?>
    <article class="nh-course" data-course-id="<?= (int) $course['id'] ?>">
        <?php homepage_course_cover($course, $priority); ?>
        <div class="nh-course-body">
            <div class="nh-course-labels">
                <span class="nh-category-label"><?= e(course_category_label($course['category'])) ?></span>
                <span class="nh-status nh-status-<?= e($status) ?>"><?= $statusIcon === '' ? '' : homepage_icon($statusIcon) ?><?= e(homepage_course_statuses()[$status]) ?></span>
            </div>
            <h3 title="<?= e($course['title']) ?>"><?= e($course['title']) ?></h3>
            <?php if ($course['description'] !== ''): ?>
                <p class="nh-course-description"><?= e($course['description']) ?></p>
            <?php endif; ?>
            <ul class="nh-metadata" aria-label="ข้อมูลหลักสูตร">
                <li><?= homepage_icon('book') ?> <?= (int) $course['lessons'] ?> บทเรียน</li>
                <li><?= homepage_icon('quiz') ?> <?= (int) $course['questions'] ?> ข้อสอบ</li>
                <?php if ($duration !== ''): ?><li><?= homepage_icon('clock') ?> <?= e($duration) ?></li><?php endif; ?>
                <li><?= homepage_icon(course_is_public($course) ? 'globe' : 'lock') ?> <?= e(course_access_label($course['access_mode'])) ?></li>
            </ul>
            <?php if ($course['attempt']): ?>
                <?php homepage_meter($course['percent'], 'ความคืบหน้า ' . $course['title']); ?>
            <?php endif; ?>
            <div class="nh-course-actions"><?php homepage_render_course_actions($course, $isMember, $preview, $filters); ?></div>
        </div>
    </article>
    <?php
}

function homepage_render_welcome(array $data, array $enabled, bool $preview): void
{
    $user = $data['user'];
    ?>
    <div class="nh-welcome-copy">
        <h2><?= $user ? 'สวัสดี ' . e($user['display_name']) : 'พื้นที่เรียนรู้ของคุณ' ?></h2>
        <p><?= $user ? 'เรียนต่อจากจุดเดิม หรือค้นหาหลักสูตรใหม่ได้เลย' : 'เลือกหลักสูตรที่สนใจ และเรียนได้ตามเวลาของคุณ' ?></p>
    </div>
    <div class="nh-welcome-action">
        <?php if (in_array('library', $enabled, true)): ?>
            <?php homepage_action('สำรวจหลักสูตร', '#learning-library', 'outline', $preview, 'arrow'); ?>
        <?php endif; ?>
    </div>
    <span class="nh-welcome-art" aria-hidden="true"><?= homepage_icon('book') ?></span>
    <?php
}

function homepage_render_resume(array $data, array $enabled, bool $preview): void
{
    $course = $data['resume'];
    $otherInProgress = [];
    if ($course) {
        foreach ($data['tracked'] as $item) {
            if ($item['status'] !== 'passed' && (int) $item['id'] !== (int) $course['id']) {
                $otherInProgress[] = $item;
                if (count($otherInProgress) >= 2) {
                    break;
                }
            }
        }
    }
    ?>
    <div class="nh-section-heading flex flex-wrap items-center justify-between gap-2">
        <?php homepage_section_heading('เรียนต่อจากครั้งล่าสุด', 'play'); ?>
        <?php if ($course): ?>
            <span class="nh-status nh-status-<?= e($course['status']) ?>">
                <?= homepage_icon($course['status'] === 'review' ? 'clock' : 'activity') ?>
                <?= e(homepage_course_statuses()[$course['status']] ?? 'กำลังเรียน') ?> · <?= (int) $course['percent'] ?>%
            </span>
        <?php endif; ?>
    </div>
    <?php if (!$course): ?>
        <div class="nh-resume-empty-card">
            <div class="nh-resume-empty-copy">
                <span class="nh-symbol"><?= homepage_icon('play') ?></span>
                <div class="min-w-0">
                    <strong>พร้อมเริ่มเรียนหลักสูตรใหม่แล้ว</strong>
                    <p>เมื่อคุณเริ่มเรียนหลักสูตรใด ระบบจะจำบทเรียนล่าสุดไว้ให้กลับมาเรียนต่อได้ทันที</p>
                </div>
            </div>
            <?php if (in_array('library', $enabled, true)): ?>
                <div class="nh-resume-empty-actions">
                    <?php homepage_action('สำรวจ ' . (int) $data['total'] . ' หลักสูตร', '#learning-library', 'primary', $preview, 'arrow'); ?>
                </div>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <?php
        $duration = format_learning_duration((int) ($course['video_duration_seconds'] ?? 0));
        $updatedLabel = !empty($course['attempt']['updated_at'])
            ? date('d/m/Y', strtotime((string) $course['attempt']['updated_at']))
            : '';
        ?>
        <div class="nh-resume-card">
            <?php homepage_course_cover($course); ?>
            <div class="nh-resume-copy">
                <div class="nh-resume-kicker">
                    <span class="nh-category-label"><?= e(course_category_label($course['category'])) ?></span>
                    <?php if ($updatedLabel !== ''): ?>
                        <span class="nh-resume-date">ล่าสุด <?= e($updatedLabel) ?></span>
                    <?php endif; ?>
                </div>
                <h3 title="<?= e($course['title']) ?>"><?= e($course['title']) ?></h3>
                <ul class="nh-metadata nh-resume-meta" aria-label="ข้อมูลหลักสูตรที่เรียนต่อ">
                    <li><?= homepage_icon('book') ?> <?= (int) $course['lessons'] ?> บทเรียน</li>
                    <li><?= homepage_icon('quiz') ?> <?= (int) $course['questions'] ?> ข้อสอบ</li>
                    <?php if ($duration !== ''): ?><li><?= homepage_icon('clock') ?> <?= e($duration) ?></li><?php endif; ?>
                </ul>
                <?php homepage_meter($course['percent'], 'ความคืบหน้า ' . $course['title']); ?>
                <div class="nh-resume-cta">
                    <?php homepage_action($course['status'] === 'review' ? 'ดูผลการเรียน' : 'เรียนต่อทันที', homepage_attempt_url($course['attempt']), 'primary', $preview, 'arrow'); ?>
                </div>
            </div>
        </div>
        <?php if ($otherInProgress): ?>
            <div class="nh-resume-queue">
                <span class="nh-resume-queue-label">เรียนค้างไว้อื่น ๆ</span>
                <div class="nh-resume-queue-list">
                    <?php foreach ($otherInProgress as $queued): ?>
                        <?php if ($preview): ?>
                            <span class="nh-resume-chip">
                                <span class="nh-resume-chip-title" title="<?= e($queued['title']) ?>"><?= e($queued['title']) ?></span>
                                <span class="nh-resume-chip-pct"><?= (int) $queued['percent'] ?>%</span>
                            </span>
                        <?php else: ?>
                            <a class="nh-resume-chip" href="<?= e(homepage_attempt_url($queued['attempt'])) ?>" title="<?= e($queued['title']) ?>">
                                <span class="nh-resume-chip-title"><?= e($queued['title']) ?></span>
                                <span class="nh-resume-chip-pct"><?= (int) $queued['percent'] ?>%</span>
                                <?= homepage_icon('chevron') ?>
                            </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php elseif (!empty($course['description'])): ?>
            <p class="nh-resume-summary"><?= e($course['description']) ?></p>
        <?php endif; ?>
    <?php endif; ?>
    <?php
}

function homepage_render_stats(array $data, array $embeddedSections = [], bool $preview = false): void
{
    $counts = $data['statusCounts'];
    $stats = [
        ['หลักสูตรที่เปิดเรียน', $data['total'], 'book'],
        ['กำลังเรียน', $counts['learning'] + $counts['review'], 'activity'],
        ['ผ่านแล้ว', $counts['passed'], 'check'],
    ];
    $hasProgress = in_array('progress', $embeddedSections, true);
    $hasCategories = in_array('categories', $embeddedSections, true);
    $hasCertificates = in_array('certificates', $embeddedSections, true);
    $hasHub = $hasProgress || $hasCategories || $hasCertificates;
    $latestProgress = $hasProgress && !empty($data['tracked']) ? $data['tracked'][0] : null;
    $latestCertificate = $hasCertificates && !empty($data['certificates']) ? array_values($data['certificates'])[0] : null;
    $certificateQuery = ['from' => 'certificates'] + homepage_certificate_filters($data);
    ?>
    <div class="nh-section-heading flex flex-wrap items-center justify-between gap-2">
        <?php homepage_section_heading('สถิติการเรียน', 'activity'); ?>
        <?php if ($hasProgress): ?>
            <span class="nh-count">ความคืบหน้า <?= (int) $data['overall'] ?>%</span>
        <?php endif; ?>
    </div>
    <dl class="nh-stats-list">
        <?php foreach ($stats as [$label, $count, $icon]): ?>
            <div>
                <dt><span class="nh-symbol nh-symbol-<?= e($icon) ?>"><?= homepage_icon($icon) ?></span><span><?= e($label) ?></span></dt>
                <dd><?= $count ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>
    <?php if ($hasHub): ?>
        <div class="nh-stats-hub">
            <?php if ($hasProgress): ?>
                <div id="learning-progress" class="nh-stats-latest" data-homepage-section="progress">
                    <span class="nh-stats-latest-icon is-progress" aria-hidden="true"><?= homepage_icon('chart') ?></span>
                    <div class="nh-stats-latest-copy">
                        <span class="nh-stats-latest-kicker">ความคืบหน้าล่าสุด</span>
                        <?php if ($latestProgress): ?>
                            <?php if ($preview): ?>
                                <strong title="<?= e($latestProgress['title']) ?>"><?= e($latestProgress['title']) ?></strong>
                            <?php else: ?>
                                <a href="<?= e(homepage_attempt_url($latestProgress['attempt'])) ?>" title="<?= e($latestProgress['title']) ?>"><?= e($latestProgress['title']) ?></a>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="nh-stats-latest-empty">ความคืบหน้าเฉลี่ย <?= (int) $data['overall'] ?>%</span>
                        <?php endif; ?>
                    </div>
                    <?php if ($latestProgress): ?>
                        <span class="nh-stats-latest-pct"><?= (int) $latestProgress['percent'] ?>%</span>
                    <?php endif; ?>
                    <button type="button" class="nh-hub-pill" data-hub-open="progress" <?= $preview ? 'disabled' : '' ?>>
                        <span>ทั้งหมด<?= count($data['tracked']) ? ' (' . count($data['tracked']) . ')' : '' ?></span>
                        <?= homepage_icon('chevron') ?>
                    </button>
                </div>
            <?php endif; ?>

            <?php if ($hasCertificates): ?>
                <div id="learning-certificates" class="nh-stats-latest" data-homepage-section="certificates">
                    <span class="nh-stats-latest-icon is-cert" aria-hidden="true"><?= homepage_icon('award') ?></span>
                    <div class="nh-stats-latest-copy">
                        <span class="nh-stats-latest-kicker">เกียรติบัตรล่าสุด<?= count($data['certificates']) ? ' · ' . count($data['certificates']) . ' ใบ' : '' ?></span>
                        <?php if ($latestCertificate): ?>
                            <strong title="<?= e($latestCertificate['course_title']) ?>"><?= e($latestCertificate['course_title']) ?></strong>
                        <?php else: ?>
                            <span class="nh-stats-latest-empty">จะแสดงเมื่อผ่านเกณฑ์หลักสูตร</span>
                        <?php endif; ?>
                    </div>
                    <div class="nh-stats-latest-actions">
                        <?php if ($latestCertificate): ?>
                            <?php homepage_action('เปิดดู', attempt_url(app_base_url() . '/certificate.php', $latestCertificate, $certificateQuery), 'outline', $preview); ?>
                        <?php endif; ?>
                        <button type="button" class="nh-hub-pill" data-hub-open="certificates" <?= $preview ? 'disabled' : '' ?>>
                            <span>ทั้งหมด<?= count($data['certificates']) ? ' (' . count($data['certificates']) . ')' : '' ?></span>
                            <?= homepage_icon('chevron') ?>
                        </button>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($hasCategories): ?>
                <div id="learning-categories" class="nh-stats-latest" data-homepage-section="categories">
                    <span class="nh-stats-latest-icon is-cat" aria-hidden="true"><?= homepage_icon('grid') ?></span>
                    <div class="nh-stats-latest-copy">
                        <span class="nh-stats-latest-kicker">หมวดหมู่การเรียนรู้</span>
                        <strong><?= count($data['categories']) ?> หมวด · <?= (int) $data['total'] ?> หลักสูตร</strong>
                    </div>
                    <button type="button" class="nh-hub-pill" data-hub-open="categories" <?= $preview ? 'disabled' : '' ?>>
                        <span>เลือกหมวด</span>
                        <?= homepage_icon('chevron') ?>
                    </button>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php
}

function homepage_render_hub_dialog(array $data, array $embeddedSections, array $enabled, bool $preview): void
{
    if (!$embeddedSections || $preview) {
        return;
    }
    $tabLabels = [
        'progress' => ['ความคืบหน้า', 'chart', $data['overall'] . '%'],
        'certificates' => ['เกียรติบัตร', 'award', count($data['certificates']) . ' ใบ'],
        'categories' => ['หมวดหมู่', 'grid', count($data['categories']) . ' หมวด'],
    ];
    $firstTab = $embeddedSections[0];
    ?>
    <dialog id="nh-hub-dialog" class="nh-hub-dialog" closedby="any" aria-labelledby="nh-hub-dialog-title">
        <div class="nh-hub-sheet">
            <span class="nh-hub-grabber" aria-hidden="true"></span>
            <header class="nh-hub-dialog-header">
                <h2 id="nh-hub-dialog-title">ภาพรวมการเรียนของคุณ</h2>
                <form method="dialog">
                    <button type="submit" class="nh-hub-close" aria-label="ปิดหน้าต่าง" autofocus>
                        <svg class="nh-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
                    </button>
                </form>
            </header>

            <?php if (count($embeddedSections) > 1): ?>
                <div class="nh-hub-tabs" role="tablist" aria-label="เลือกดูรายละเอียด">
                    <?php foreach ($embeddedSections as $tabId): ?>
                        <?php [$label, $icon, $meta] = $tabLabels[$tabId]; ?>
                        <button type="button" role="tab" id="nh-hub-tab-<?= e($tabId) ?>" class="nh-hub-tab" data-hub-tab="<?= e($tabId) ?>" aria-selected="<?= $tabId === $firstTab ? 'true' : 'false' ?>">
                            <?= homepage_icon($icon) ?>
                            <span><?= e($label) ?></span>
                            <small><?= e($meta) ?></small>
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="nh-hub-dialog-body">
                <?php foreach ($embeddedSections as $tabId): ?>
                    <div id="nh-hub-panel-<?= e($tabId) ?>" class="nh-hub-panel" role="tabpanel" aria-labelledby="nh-hub-tab-<?= e($tabId) ?>"<?= $tabId === $firstTab ? '' : ' hidden' ?>>
                        <?php match ($tabId) {
                            'progress' => homepage_render_progress($data, false),
                            'certificates' => homepage_render_certificates($data, false),
                            'categories' => homepage_render_categories($data, $enabled, false),
                        }; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </dialog>
    <?php
}

function homepage_render_progress(array $data, bool $preview): void
{
    ?>
    <?php homepage_section_heading('ความคืบหน้าการเรียน', 'chart'); ?>
    <div class="nh-overall">
        <span class="nh-progress-ring" style="--complete: <?= $data['overall'] ?>%" aria-hidden="true">
            <span><?= $data['overall'] ?>%</span>
        </span>
        <div class="min-w-0">
            <strong>ความคืบหน้าเฉลี่ย</strong>
            <p>จากหลักสูตรที่เปิดเรียนทั้งหมด</p>
            <span class="nh-sr-only"><?= $data['overall'] ?>%</span>
        </div>
    </div>
    <?php if ($data['tracked']): ?>
    <ul class="nh-progress-list" aria-label="ความคืบหน้ารายหลักสูตร">
        <?php foreach ($data['tracked'] as $course): ?>
        <li>
            <?php if ($preview): ?><strong title="<?= e($course['title']) ?>"><?= e($course['title']) ?></strong>
            <?php else: ?><a href="<?= e(homepage_attempt_url($course['attempt'])) ?>" title="<?= e($course['title']) ?>"><?= e($course['title']) ?></a><?php endif; ?>
            <?php homepage_meter($course['percent'], 'ความคืบหน้า ' . $course['title']); ?>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <?php
}

function homepage_render_library(array $data, bool $preview): void
{
    $count = count($data['matching']);
    ?>
    <div class="nh-section-heading flex flex-wrap items-baseline justify-between gap-2">
        <?php homepage_section_heading('คลังหลักสูตร', 'book'); ?>
        <span class="nh-count"><?= $count ?><?= $data['filters'] ? ' จาก ' . $data['total'] : '' ?> หลักสูตร</span>
    </div>
    <form class="nh-filters" method="get" action="<?= e(homepage_library_url()) ?>" role="search" aria-label="ค้นหาหลักสูตร">
        <div class="nh-search">
            <label for="homepage-search" class="nh-sr-only">ชื่อหลักสูตรหรือคำอธิบาย</label>
            <?= homepage_icon('search') ?>
            <input id="homepage-search" type="search" name="q" maxlength="150" placeholder="ค้นหาหลักสูตร" value="<?= e($data['query']) ?>" <?= $preview ? 'disabled' : '' ?>>
        </div>
        <label for="homepage-category" class="nh-sr-only">หมวดหมู่หลักสูตร</label>
        <select id="homepage-category" name="category" <?= $preview ? 'disabled' : '' ?>>
            <option value="">ทุกหมวดหมู่</option>
            <?php foreach ($data['categories'] as $id => $label): ?>
            <option value="<?= e($id) ?>" <?= $id === $data['category'] ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
        <label for="homepage-status" class="nh-sr-only">สถานะการเรียน</label>
        <select id="homepage-status" name="status" <?= $preview ? 'disabled' : '' ?>>
            <option value="">ทุกสถานะ</option>
            <?php foreach (homepage_course_statuses() as $id => $label): ?>
                <option value="<?= e($id) ?>" <?= $id === $data['status'] ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="nh-button nh-button-primary" type="submit" <?= $preview ? 'disabled' : '' ?>>ค้นหา</button>
    </form>
    <?php if ($data['filters']): ?>
        <?php homepage_action('ล้างตัวกรอง', homepage_library_url(), 'ghost', $preview); ?>
    <?php endif; ?>
    <?php if (!$count): ?>
        <p class="nh-empty"><?= $data['filters'] ? 'ไม่พบหลักสูตรที่ตรงกับตัวกรองนี้' : 'ยังไม่มีหลักสูตรเปิดให้เรียนในขณะนี้' ?></p>
    <?php else: ?>
        <div class="nh-course-grid">
            <?php
            $filters = homepage_certificate_filters($data);
            $priorityAssigned = false;
            foreach ($data['matching'] as $course):
                $hasCoverImage = public_upload_url($course['cover_url']) !== '';
                $isPriorityCover = !$priorityAssigned && $hasCoverImage;
                if ($isPriorityCover) {
                    $priorityAssigned = true;
                }
                homepage_render_course($course, $data['user'] !== null, $preview, $isPriorityCover, $filters);
            endforeach;
            ?>
        </div>
    <?php endif; ?>
    <?php
}

function homepage_render_categories(array $data, array $enabled, bool $preview): void
{
    $linked = !$preview && in_array('library', $enabled, true);
    ?>
    <?php homepage_section_heading('หมวดหมู่การเรียนรู้', 'grid'); ?>
    <ul class="nh-category-list">
        <?php foreach ($data['categories'] as $key => $label): ?>
            <li>
                <?php if ($linked): ?>
                <a href="<?= e(homepage_library_url($data['query'], $key, $data['status'])) ?>" <?= $key === $data['category'] ? 'aria-current="true"' : '' ?>>
                <?php else: ?><div><?php endif; ?>
                    <span class="nh-category-mark nh-cover-<?= e($key) ?>"><?= homepage_category_icon($key) ?></span>
                    <span class="nh-category-copy">
                        <strong><?= e($label) ?></strong>
                        <span><?= $data['categoryCounts'][$key] ?> หลักสูตร</span>
                    </span>
                    <?php if ($linked): ?><?= homepage_icon('chevron') ?><?php endif; ?>
                <?php if ($linked): ?></a><?php else: ?></div><?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php
}

function homepage_render_certificates(array $data, bool $preview): void
{
    $certificates = $data['certificates'];
    $certificateQuery = ['from' => 'certificates'] + homepage_certificate_filters($data);
    ?>
    <div class="nh-section-heading flex flex-wrap items-baseline justify-between gap-2">
        <?php homepage_section_heading('เกียรติบัตรของฉัน', 'award'); ?>
        <span class="nh-count"><?= count($certificates) ?> ใบ</span>
    </div>
    <?php if (!$certificates): ?>
        <div class="nh-empty-inline">
            <span class="nh-symbol nh-symbol-award"><?= homepage_icon('lock') ?></span>
            <p>เกียรติบัตรจะแสดงเมื่อคุณผ่านเกณฑ์ของหลักสูตร</p>
        </div>
    <?php else: ?>
        <ul class="nh-certificate-list">
            <?php foreach ($certificates as $certificate): ?>
            <li>
                <span class="nh-symbol nh-symbol-award"><?= homepage_icon('award') ?></span>
                <span class="min-w-0">
                    <strong title="<?= e($certificate['course_title']) ?>"><?= e($certificate['course_title']) ?></strong>
                    <span>ออกเมื่อ <?= e(date('d/m/Y', strtotime($certificate['updated_at']))) ?></span>
                </span>
                <?php homepage_action('เปิดเกียรติบัตร', attempt_url(app_base_url() . '/certificate.php', $certificate, $certificateQuery), 'outline', $preview); ?>
            </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php
}

function render_learning_homepage(array $settings, bool $preview = false): void
{
    $base = app_base_url();
    $data = homepage_load_learning_data($preview);
    $flash = $preview ? null : flash();
    $definition = homepage_templates()[$settings['template']];
    $navStyle = $definition['nav'];
    $cardStyle = $settings['card'] === 'template' ? $definition['card'] : $settings['card'];
    $theme = $settings['theme'];
    $primaryLuminance = homepage_color_luminance($theme['primary']);
    $themeColors = implode(';', [
        '--theme-primary:' . $theme['primary'],
        '--page-background:' . $theme['background'],
        '--radius:' . $theme['radius'] . 'px',
        '--on-primary:' . ($primaryLuminance < 0.179 ? '#fff' : '#000'),
        '--primary-border:' . ($primaryLuminance > 0.30 ? '#5a7172' : $theme['primary']),
        '--page-ink:' . (homepage_color_luminance($theme['background']) < 0.179 ? '#fff' : '#000'),
        '--accent-ink:' . ($primaryLuminance <= 0.14 ? $theme['primary'] : '#143d36'),
    ]);
    $enabled = array_column(array_filter($settings['sections'], static fn (array $section): bool => $section['enabled']), 'id');
    $navItems = homepage_nav_items($enabled, $navStyle);
    $mobileNavItems = homepage_nav_items($enabled, $navStyle, true);
    $headerNav = in_array($navStyle, ['top', 'minimal', 'featured'], true);
    $fileVersion = filemtime(__DIR__ . '/../assets/css/homepage.css');
    $tokensVersion = is_file(__DIR__ . '/../assets/css/tokens.css') ? filemtime(__DIR__ . '/../assets/css/tokens.css') : 1;
    $typeVersion = filemtime(__DIR__ . '/../assets/css/type.css');
    $utilVersion = filemtime(__DIR__ . '/../assets/css/homepage-utilities.css');
    $metaDesc = 'ระบบจัดการเรียนรู้ออนไลน์ สกร.ระดับอำเภอเสนา เรียนรู้ตามลำดับ ทำแบบทดสอบ และรับเกียรติบัตรออนไลน์ได้ทุกอุปกรณ์';
    ?>
    <!doctype html>
    <html lang="th">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="referrer" content="same-origin">
        <title><?= $preview ? 'ตัวอย่างหน้าเรียน' : 'หน้าเรียน' ?> | <?= APP_NAME ?></title>
        <?php if ($preview): ?>
        <meta name="robots" content="noindex, nofollow">
        <?php else: ?>
        <meta name="description" content="<?= e($metaDesc) ?>">
        <link rel="canonical" href="<?= e(APP_URL . '/index.php') ?>">
        <meta property="og:title" content="<?= e('หน้าเรียน | ' . APP_NAME) ?>">
        <meta property="og:description" content="<?= e($metaDesc) ?>">
        <meta property="og:type" content="website">
        <meta property="og:url" content="<?= e(APP_URL . '/index.php') ?>">
        <meta property="og:image" content="<?= e(APP_URL . '/assets/images/sena-learning-logo.png') ?>">
        <meta name="twitter:card" content="summary">
        <?php endif; ?>
        <link rel="icon" href="<?= e($base) ?>/favicon.ico" sizes="any">
        <link rel="icon" type="image/png" sizes="32x32" href="<?= e($base) ?>/assets/images/favicon-32x32.png">
        <link rel="apple-touch-icon" href="<?= e($base) ?>/assets/images/apple-touch-icon.png">
        <link rel="stylesheet" href="<?= e($base) ?>/assets/css/tokens.css?v=<?= $tokensVersion ?>">
        <link rel="stylesheet" href="<?= e($base) ?>/assets/css/type.css?v=<?= $typeVersion ?>">
        <?php if ($theme['font'] === 'noto'): ?>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Sans+Thai:wght@400;500;600;700;800&display=swap">
        <?php endif; ?>
        <link rel="stylesheet" href="<?= e($base) ?>/assets/css/homepage-utilities.css?v=<?= $utilVersion ?>">
        <link rel="stylesheet" href="<?= e($base) ?>/assets/css/homepage.css?v=<?= $fileVersion ?>">
        <?php help_load_view_assets(!$preview); ?>
        <?php if (!$preview && $data['user']): ?>
        <script src="<?= e($base) ?>/assets/js/homepage-account.js?v=<?= filemtime(__DIR__ . '/../assets/js/homepage-account.js') ?>" defer></script>
        <?php endif; ?>
    </head>
    <body class="nh-page nh-template-<?= e($settings['template']) ?> nh-font-<?= e($theme['font']) ?> nh-spacing-<?= e($theme['spacing']) ?> nh-pattern-<?= e($theme['pattern']) ?> nh-card-<?= e($cardStyle) ?><?= $mobileNavItems ? ' nh-has-bottom-nav' : '' ?>" style="<?= e($themeColors) ?>" data-homepage-template="<?= e($settings['template']) ?>" data-homepage-preview="<?= $preview ? 'true' : 'false' ?>">
        <a class="nh-skip" href="#main-content">ข้ามไปยังเนื้อหา</a>
        <header class="nh-header">
            <div class="nh-header-inner flex items-center justify-between">
                <?php $brand = $preview ? 'span' : 'a'; ?>
                <<?= $brand ?> class="nh-brand" <?= $preview ? '' : 'href="' . e($base) . '/index.php"' ?>>
                    <img src="<?= e($base) ?>/assets/images/sena-learning-logo.png" width="44" height="44" alt="">
                    <span class="min-w-0">
                        <strong><?= APP_NAME ?></strong>
                        <span><?= APP_TAGLINE ?></span>
                    </span>
                </<?= $brand ?>>
                <?php if ($headerNav): ?><?php homepage_render_nav($navItems, $navStyle); ?><?php endif; ?>
                <div class="hc-home-actions">
                    <?php if ($preview): ?>
                        <span class="hc-nav-link hc-home-help" aria-label="วิธีใช้งานและศูนย์ช่วยเหลือ"><?= help_icon('help') ?><span>วิธีใช้งาน</span></span>
                    <?php else: ?>
                        <a class="hc-nav-link hc-home-help" href="<?= e(help_url()) ?>" aria-label="วิธีใช้งานและศูนย์ช่วยเหลือ" title="วิธีใช้งานและศูนย์ช่วยเหลือ" data-help-tour-fallback><?= help_icon('help') ?><span>วิธีใช้งาน</span></a>
                    <?php endif; ?>
                    <?php homepage_render_account($data['user'], $preview, $base); ?>
                </div>
            </div>
        </header>
        <div class="nh-shell<?= (!$headerNav && $navItems) ? ' nh-shell-' . e($navStyle) : '' ?>">
            <?php if (!$headerNav): ?><?php homepage_render_nav($navItems, $navStyle); ?><?php endif; ?>
            <main id="main-content" class="nh-main min-w-0" tabindex="-1">
                <h1 class="nh-sr-only">หน้าเรียน SENA Learning</h1>
                <?php if ($flash): ?>
                    <p class="nh-flash nh-flash-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>" role="<?= $flash['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($flash['message']) ?></p>
                <?php endif; ?>
                <?php if (!$preview && $data['user'] && $data['user']['user_type'] === 'general' && (int) ($data['user']['name_confirmed'] ?? 1) === 0): ?>
                    <div class="nh-flash hc-name-setup-banner" role="status">
                        <span>กรุณาตั้งชื่อ-นามสกุลจริงสำหรับแสดงบนเกียรติบัตรก่อนเริ่มเรียน</span>
                        <a class="nh-button nh-button-primary" href="<?= e($base) ?>/auth/profile.php?setup=1">ตั้งชื่อ-นามสกุล</a>
                    </div>
                <?php endif; ?>
                <?php if (!$enabled): ?><p class="nh-empty">ยังไม่มีส่วนที่เปิดแสดงในหน้าเรียน</p><?php endif; ?>
                <?php
                $embedCandidates = ['progress', 'certificates', 'categories'];
                $embedIntoStats = $settings['template'] === 'dashboard' && in_array('stats', $enabled, true);
                $embeddedSections = $embedIntoStats
                    ? array_values(array_intersect($embedCandidates, $enabled))
                    : [];
                $renderHomepageSection = static function (string $section) use ($data, $enabled, $preview, $embeddedSections): void {
                    ?>
                    <section id="<?= e(homepage_section_anchor($section)) ?>" class="nh-section nh-section-<?= e($section) ?><?= ($section === 'stats' && $embeddedSections) ? ' nh-stats-has-hub' : '' ?>" data-homepage-section="<?= e($section) ?>">
                        <?php match ($section) {
                            'welcome' => homepage_render_welcome($data, $enabled, $preview),
                            'resume' => homepage_render_resume($data, $enabled, $preview),
                            'stats' => homepage_render_stats($data, $embeddedSections, $preview),
                            'progress' => homepage_render_progress($data, $preview),
                            'library' => homepage_render_library($data, $preview),
                            'certificates' => homepage_render_certificates($data, $preview),
                            'categories' => homepage_render_categories($data, $enabled, $preview),
                        }; ?>
                    </section>
                    <?php
                };
                $stripMembers = ['progress', 'categories', 'certificates'];
                $supportsOverviewStrip = !$embedIntoStats && in_array($settings['template'], ['featured', 'quick'], true);
                $visibleSections = $embedIntoStats
                    ? array_values(array_diff($enabled, $embeddedSections))
                    : $enabled;
                $sectionCount = count($visibleSections);
                for ($idx = 0; $idx < $sectionCount; $idx++):
                    if ($supportsOverviewStrip && in_array($visibleSections[$idx], $stripMembers, true)) {
                        $group = [];
                        while ($idx < $sectionCount && in_array($visibleSections[$idx], $stripMembers, true)) {
                            $group[] = $visibleSections[$idx];
                            $idx++;
                        }
                        $idx--;
                        if (count($group) >= 2):
                            ?>
                            <div class="nh-overview-strip" style="--hub-cols: <?= count($group) ?>">
                                <?php foreach ($group as $memberSection): ?>
                                    <?php $renderHomepageSection($memberSection); ?>
                                <?php endforeach; ?>
                            </div>
                            <?php
                            continue;
                        endif;
                        $renderHomepageSection($group[0]);
                        continue;
                    }
                    $renderHomepageSection($visibleSections[$idx]);
                endfor;
                ?>
            </main>
        </div>
        <?php homepage_render_hub_dialog($data, $embeddedSections, $enabled, $preview); ?>
        <?php homepage_render_nav($mobileNavItems, 'bottom'); ?>
        <?php if (!$preview): ?>
            <?php render_help_tour(false); ?>
        <?php endif; ?>
        <footer class="nh-footer hc-home-footer">
            <div class="hc-home-footer-inner">
                <div class="hc-home-footer-brand">
                    <strong><?= APP_NAME ?></strong>
                    <span class="hc-dot" aria-hidden="true">·</span>
                    <span><?= APP_TAGLINE ?></span>
                </div>
                <?php if (!$preview): ?>
                    <div class="hc-home-footer-actions">
                        <a class="hc-footer-pill" href="<?= e(help_url()) ?>"><?= help_icon('help') ?><span>วิธีใช้งานและศูนย์ช่วยเหลือ</span></a>
                        <button type="button" class="hc-footer-pill" data-help-tour-trigger hidden><?= help_icon('play') ?><span>ดูขั้นตอนแนะนำ</span></button>
                    </div>
                <?php endif; ?>
                <p class="hc-home-credit">พัฒนาและออกแบบระบบโดย <strong><?= e(SENA_DEVELOPER_CREDIT) ?></strong></p>
            </div>
        </footer>
    </body>
    </html>
    <?php
}
