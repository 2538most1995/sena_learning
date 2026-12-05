<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/help_links.php';

function admin_workspace_icon(string $icon): string
{
    $paths = match ($icon) {
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'book' => '<path d="M4 19a2 2 0 0 1 2-2h14M6 3h14v18H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Zm2 5h8m-8 4h5"/>',
        'publish' => '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m20 0v-2a4 4 0 0 0-3-3.9M16 3a4 4 0 0 1 0 8"/><circle cx="9" cy="7" r="4"/>',
        'edit' => '<path d="M12 20h9m-17 0v-4L16 4a2.8 2.8 0 0 1 4 4L8 20H4Z"/>',
        'list' => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
        'quiz' => '<path d="M7 3h10a2 2 0 0 1 2 2v16H5V5a2 2 0 0 1 2-2Zm2 5h6m-6 4h6m-6 4h3"/>',
        'award' => '<circle cx="12" cy="9" r="5"/><path d="m9 13-1 8 4-2 4 2-1-8"/>',
        'share' => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 10.5 6.8-4m-6.8 7 6.8 4"/>',
        'trash' => '<path d="M4 7h16M6 7l1 14h10l1-14M9 7V4h6v3m-5 4v6m4-6v6"/>',
        'layout' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18m-11 0v11"/>',
        'chart' => '<path d="M4 4v16h16m-12-4v-4m5 4V8m5 8v-6"/>',
        'more' => '<circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/>',
        'chevron-down' => '<path d="m6 9 6 6 6-6"/>',
        'paint' => '<path d="M12 21a9 9 0 1 1 9-9c0 .9-.8 1.5-1.6 1.5H16a2.4 2.4 0 0 0-2.4 2.4c0 .8.4 1.1.4 2.1 0 1.7-.7 3-2 3Z"/><path d="M7.5 12h.01m2-4h.01m4-1h.01m3.5 3h.01"/>',
        'monitor' => '<rect x="3" y="4" width="18" height="13" rx="2"/><path d="M12 17v3m-4 0h8"/>',
        'tablet' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M11 17h2"/>',
        'phone' => '<rect x="7" y="3" width="10" height="18" rx="2"/><path d="M11 17h2"/>',
        'history' => '<path d="M3 12a9 9 0 1 1 2.7 6.4M3 12V6m0 6h6m3-5v5l3 2"/>',
        'save' => '<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h12l4 4v12a2 2 0 0 1-2 2ZM8 3v5h8V3M7 21v-8h10v8"/>',
        'refresh' => '<path d="M20 7v5h-5M4 17v-5h5m10.4 0A8 8 0 0 0 6 6m12 12a8 8 0 0 1-13.4-6"/>',
        'layers' => '<path d="m12 3 9 5-9 5-9-5 9-5Zm9 9-9 5-9-5m18 4-9 5-9-5"/>',
        'search' => '<circle cx="10.5" cy="10.5" r="5.5"/><path d="m15 15 5 5"/>',
        'help' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 0 1 5 0c0 1.8-2.5 2.1-2.5 4m0 4h.01"/>',
        default => '',
    };
    return '<svg class="admin-icon" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $paths . '</svg>';
}

function render_admin_header(string $base, array $adminUser): void
{
    $page = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $isTambonAdmin = $adminUser['role'] === 'tambon_admin';
    $coursesPages = ['index.php', 'course_form.php', 'lessons.php', 'questions.php', 'certificate_settings.php'];
    $items = $isTambonAdmin ? [
        ['admin/tambon_courses.php', 'หลักสูตรตำบล', 'book', in_array($page, ['tambon_courses.php', 'course_form.php'], true)],
        ['help.php', 'ศูนย์ช่วยเหลือ', 'help', false],
    ] : [
        ['admin/index.php#admin-courses', 'หลักสูตร', 'book', in_array($page, $coursesPages, true)],
        ['admin/homepage.php', 'จัดการหน้าแรก', 'layout', $page === 'homepage.php'],
        ['admin/attempts.php', 'ผลการเรียน', 'chart', in_array($page, ['attempts.php', 'attempt_review.php'], true)],
        ['admin/users.php', 'บัญชีผู้ใช้', 'users', $page === 'users.php'],
        ['admin/help_center.php', 'ศูนย์ช่วยเหลือ', 'help', $page === 'help_center.php'],
    ];
    ?>
    <header class="admin-shell-header<?= $isTambonAdmin ? ' is-tambon-admin' : '' ?>">
        <div class="admin-shell-header-inner">
            <a class="admin-shell-brand" href="<?= e($base . '/admin/' . course_manager_dashboard($adminUser)) ?>">
                <img src="<?= e($base) ?>/assets/images/sena-learning-logo.png" width="40" height="40" alt="">
                <span><strong><?= APP_NAME ?></strong><small><?= $isTambonAdmin ? 'ผู้ดูแลระดับตำบล' : 'ระบบจัดการเว็บไซต์' ?></small></span>
            </a>
            <nav class="admin-shell-nav" aria-label="เมนูหลังบ้าน">
                <?php foreach ($items as [$href, $label, $icon, $selected]): ?>
                    <a href="<?= e($base . '/' . $href) ?>"<?= $selected ? ' class="is-current" aria-current="true"' : '' ?>>
                        <?= admin_workspace_icon($icon) ?><span><?= e($label) ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>
            <details class="admin-shell-account" id="admin-shell-account">
                <summary>
                    <span class="admin-shell-avatar" aria-hidden="true"><?= e(mb_substr((string) $adminUser['display_name'], 0, 1, 'UTF-8')) ?></span>
                    <span class="admin-shell-account-label"><?= e((string) $adminUser['display_name']) ?></span>
                    <span class="sr-only">เมนูบัญชีผู้ดูแลระบบ</span>
                    <?= admin_workspace_icon('chevron-down') ?>
                </summary>
                <div class="admin-shell-account-menu">
                    <strong><?= e((string) $adminUser['display_name']) ?></strong>
                    <a href="<?= e($base) ?>/index.php">ไปหน้าเรียน</a>
                    <a href="<?= e(help_url()) ?>">อ่านคู่มือการใช้งาน</a>
                    <?php if ($adminUser['user_type'] === 'general'): ?>
                        <a href="<?= e($base) ?>/auth/profile.php">โปรไฟล์ / เปลี่ยนชื่อ-รหัสผ่าน</a>
                    <?php endif; ?>
                    <form method="post" action="<?= e($base) ?>/auth/logout.php">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <button type="submit">ออกจากระบบ</button>
                    </form>
                </div>
            </details>
        </div>
    </header>
    <?php
}

function render_header(string $title, string $active = '', string $bodyClass = ''): void
{
    $flash = flash();
    $base = app_base_url();
    $isAdminArea = $active === 'admin';
    global $senaLayoutIsAdminArea;
    $senaLayoutIsAdminArea = $isAdminArea;
    $currentUser = current_user();
    $dashboard = course_manager_dashboard($currentUser);
    $adminUser = $isAdminArea && $dashboard !== null ? $currentUser : null;
    $homeUrl = $adminUser ? $base . '/admin/' . $dashboard : $base . '/index.php';
    $cssVersion = (string) filemtime(__DIR__ . '/../assets/css/app.css');
    ?>
    <!doctype html>
    <html lang="th">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <title><?= e($title) ?> | <?= APP_NAME ?></title>
        <link rel="icon" href="<?= e($base) ?>/favicon.ico" sizes="any">
        <link rel="icon" type="image/png" sizes="32x32" href="<?= e($base) ?>/assets/images/favicon-32x32.png">
        <link rel="apple-touch-icon" href="<?= e($base) ?>/assets/images/apple-touch-icon.png">
        <link rel="stylesheet" href="<?= e($base) ?>/assets/css/site-utilities.css?v=<?= filemtime(__DIR__ . '/../assets/css/site-utilities.css') ?>">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Thai:wght@400;500;600;700;800&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="<?= e($base) ?>/assets/css/type.css">
        <link rel="stylesheet" href="<?= e($base) ?>/assets/css/app.css?v=<?= e($cssVersion) ?>">
        <?php if ($isAdminArea): ?>
            <link rel="stylesheet" href="<?= e($base) ?>/assets/css/admin-workspace.css?v=<?= filemtime(__DIR__ . '/../assets/css/admin-workspace.css') ?>">
        <?php endif; ?>
        <?php help_load_view_assets(false); ?>
    </head>
    <body class="<?= $isAdminArea ? 'admin-area' : 'public-area' ?><?= $bodyClass === '' ? '' : ' ' . e($bodyClass) ?> min-h-screen bg-slate-50 font-sans text-ink antialiased">
        <a class="skip-link" href="#main-content">ข้ามไปยังเนื้อหา</a>
        <?php if ($adminUser): ?>
        <?php render_admin_header($base, $adminUser); ?>
        <?php else: ?>
        <header class="site-header <?= $isAdminArea ? 'site-header-admin' : 'site-header-public' ?> sticky top-0 z-40 bg-[#00324d] text-white shadow-sm">
            <div class="site-header-inner mx-auto flex max-w-[1500px] items-center justify-between gap-4 px-4 py-3 sm:px-6 lg:px-8">
                <a href="<?= e($homeUrl) ?>" class="site-brand flex min-w-0 items-center gap-3">
                    <img src="<?= e($base) ?>/assets/images/sena-learning-logo.png" alt="" class="site-logo">
                    <span class="site-brand-copy">
                        <span class="site-brand-name block text-xl font-extrabold tracking-normal"><?= APP_NAME ?></span>
                        <span class="site-brand-tagline block text-xs font-medium text-cyan-100"><?= APP_TAGLINE ?></span>
                    </span>
                </a>
                <nav class="site-header-nav flex shrink-0 items-center gap-1 text-xs font-semibold sm:gap-2 sm:text-sm">
                    <?php if (!$isAdminArea): ?>
                        <a class="nav-link <?= $active === 'learn' ? 'nav-active' : '' ?>" href="<?= e($base) ?>/index.php">หน้าเรียน</a>
                        <a class="nav-link hc-nav-link <?= $active === 'help' ? 'nav-active' : '' ?>" href="<?= e(help_url()) ?>"><?= help_icon('help') ?><span>วิธีใช้งาน</span></a>
                    <?php endif; ?>

                    <?php if ($currentUser): ?>
                    <!-- User dropdown -->
                    <div class="relative" id="user-menu-wrapper">
                        <button id="user-menu-btn"
                                type="button" aria-label="เมนูบัญชี" aria-expanded="false" aria-controls="user-dropdown"
                                class="flex items-center gap-2 rounded-lg border border-white/20 bg-white/10 px-3 py-1.5 text-xs font-semibold text-white hover:bg-white/20 transition-colors">
                            <?php if (!empty($currentUser['avatar_url'])): ?>
                                <img src="<?= e((string) $currentUser['avatar_url']) ?>" alt="" class="h-6 w-6 rounded-full object-cover">
                            <?php else: ?>
                                <span class="grid h-6 w-6 place-items-center rounded-full bg-emerald-500 text-xs font-extrabold">
                                    <?= e(mb_substr((string) $currentUser['display_name'], 0, 1, 'UTF-8')) ?>
                                </span>
                            <?php endif; ?>
                            <span class="hidden max-w-[120px] truncate sm:block"><?= e((string) $currentUser['display_name']) ?></span>
                            <svg class="h-3 w-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div id="user-dropdown"
                             class="hidden absolute right-0 top-full mt-2 w-64 rounded-xl border border-slate-200 bg-white shadow-lg z-50 overflow-hidden">
                            <div class="border-b border-slate-100 px-4 py-3">
                                <p class="text-sm font-extrabold text-ink truncate"><?= e((string) $currentUser['display_name']) ?></p>
                                <?php if (!empty($currentUser['email'])): ?>
                                    <p class="text-xs text-slate-500 truncate mt-0.5"><?= e((string) $currentUser['email']) ?></p>
                                <?php endif; ?>
                                <?php if ($currentUser['user_type'] === 'student'): ?>
                                    <span class="mt-1.5 inline-block rounded-full bg-blue-100 px-2 py-0.5 text-[11px] font-bold text-blue-700">
                                        🎓 นักศึกษา ศกร.<?= !empty($currentUser['student_id']) ? ' (' . e((string) $currentUser['student_id']) . ')' : '' ?>
                                    </span>
                                <?php elseif (!empty($currentUser['google_id'])): ?>
                                    <span class="mt-1.5 inline-block rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-800">
                                        ประชาชน (Google)
                                    </span>
                                <?php else: ?>
                                    <span class="mt-1.5 inline-block rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-bold text-emerald-700">
                                        ประชาชนทั่วไป
                                    </span>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($currentUser['skr_class_name'])): ?>
                            <div class="border-b border-slate-100 px-4 py-2">
                                <p class="text-xs text-slate-500">กลุ่มเรียน: <span class="font-semibold text-slate-700"><?= e((string) $currentUser['skr_class_name']) ?></span></p>
                                <?php if (!empty($currentUser['skr_district_name'])): ?>
                                <p class="text-xs text-slate-500">อำเภอ: <span class="font-semibold text-slate-700"><?= e((string) $currentUser['skr_district_name']) ?></span></p>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                            <?php if ($currentUser['user_type'] === 'general'): ?>
                            <a href="<?= e($base) ?>/auth/profile.php"
                               class="block border-b border-slate-100 px-4 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                โปรไฟล์ / เปลี่ยนชื่อ-รหัสผ่าน
                            </a>
                            <?php endif; ?>
                            <?php if ($dashboard !== null): ?>
                            <a href="<?= e($base . '/admin/' . $dashboard) ?>" class="block border-b border-slate-100 px-4 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                <?= $currentUser['role'] === 'tambon_admin' ? 'จัดการหลักสูตรตำบล' : 'จัดการเว็บไซต์' ?>
                            </a>
                            <?php endif; ?>
                            <a href="<?= e(help_url()) ?>" class="block border-b border-slate-100 px-4 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                วิธีใช้งานและศูนย์ช่วยเหลือ
                            </a>
                            <form method="post" action="<?= e($base) ?>/auth/logout.php">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <button type="submit" class="block w-full px-4 py-3 text-left text-sm font-semibold text-red-600 hover:bg-red-50">
                                    ออกจากระบบ
                                </button>
                            </form>
                        </div>
                    </div>
                    <?php elseif (!$isAdminArea): ?>
                    <!-- Login button -->
                    <a href="<?= e($base) ?>/auth/login.php"
                       class="rounded-lg bg-[#159750] px-3 py-1.5 text-xs font-extrabold text-white hover:bg-emerald-600 transition-colors sm:px-4">
                        เข้าสู่ระบบ
                    </a>
                    <?php else: ?>
                    <span class="hidden text-xs font-bold text-cyan-100 sm:block">สำหรับผู้ดูแลระบบ</span>
                    <?php endif; ?>
                </nav>
            </div>
        </header>
        <?php endif; ?>
        <main id="main-content" tabindex="-1">
            <?php if ($flash): ?>
                <div class="mx-auto max-w-7xl px-4 pt-4 sm:px-6 lg:px-8">
                    <div role="<?= $flash['type'] === 'error' ? 'alert' : 'status' ?>" class="rounded-lg border px-4 py-3 text-sm font-semibold <?= $flash['type'] === 'error' ? 'border-red-200 bg-red-50 text-red-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700' ?>">
                        <?= e($flash['message']) ?>
                    </div>
                </div>
            <?php endif; ?>
            <?php
            $helpContext = $active === 'help' ? null : help_context_for_route($isAdminArea, $currentUser);
            if ($helpContext !== null):
                render_help_context($helpContext[0], $helpContext[1]);
            endif;
            ?>
    <?php
}

function render_footer(): void
{
    $base = app_base_url();
    global $senaLayoutIsAdminArea;
    $isAdminArea = !empty($senaLayoutIsAdminArea);
    ?>
        </main>
        <?php if ($isAdminArea): ?>
        <footer class="admin-shell-footer">
            <p><?= APP_NAME ?> · ระบบจัดการเว็บไซต์ · <a href="<?= e(help_url()) ?>">ศูนย์ช่วยเหลือและคู่มือการใช้งาน</a> · ผู้พัฒนาระบบ <?= e(SENA_DEVELOPER_CREDIT) ?></p>
        </footer>
        <?php else: ?>
        <footer class="site-footer site-footer-public mt-8 bg-[#00324d] text-white">
            <div class="mx-auto flex max-w-[1500px] flex-col gap-2 px-4 py-5 text-sm text-cyan-50 sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
                <p>© 2026 <?= APP_NAME ?> · ผู้พัฒนาระบบ <?= e(SENA_DEVELOPER_CREDIT) ?></p>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 sm:gap-x-6">
                    <a href="<?= e(help_url()) ?>" class="underline underline-offset-4 hover:text-white">วิธีใช้งานและศูนย์ช่วยเหลือ</a>
                    <span class="min-w-0">เรียนได้ทุกอุปกรณ์</span>
                    <span class="min-w-0">ออกเกียรติบัตรเมื่อผ่านเกณฑ์</span>
                </div>
            </div>
        </footer>
        <?php endif; ?>
        <script>
        var userMenuButton = document.getElementById('user-menu-btn');
        var userDropdown = document.getElementById('user-dropdown');
        function closeUserMenu(restoreFocus) {
            if (!userMenuButton || !userDropdown) return;
            userDropdown.classList.add('hidden');
            userMenuButton.setAttribute('aria-expanded', 'false');
            if (restoreFocus) userMenuButton.focus();
        }
        if (userMenuButton && userDropdown) {
            userMenuButton.addEventListener('click', function() {
                var willOpen = userDropdown.classList.contains('hidden');
                userDropdown.classList.toggle('hidden');
                userMenuButton.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            });
            userDropdown.addEventListener('keydown', function(event) {
                if (event.key === 'Escape') closeUserMenu(true);
            });
        }
        document.addEventListener('click', function(e) {
            var wrapper = document.getElementById('user-menu-wrapper');
            if (wrapper && !wrapper.contains(e.target)) {
                closeUserMenu(false);
            }
        });
        const adminAccount = document.getElementById('admin-shell-account');
        if (adminAccount) {
            document.addEventListener('click', (event) => {
                if (!adminAccount.contains(event.target)) adminAccount.open = false;
            });
            adminAccount.addEventListener('keydown', (event) => {
                if (event.key !== 'Escape' || !adminAccount.open) return;
                event.preventDefault();
                adminAccount.open = false;
                adminAccount.querySelector('summary').focus();
            });
        }
        document.addEventListener('click', (event) => {
            document.querySelectorAll('details[data-hc-popover][open]').forEach((details) => {
                if (!details.contains(event.target)) details.open = false;
            });
        });
        document.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape') return;
            document.querySelectorAll('details[data-hc-popover][open]').forEach((details) => {
                details.open = false;
                const summary = details.querySelector('summary');
                if (summary) summary.focus();
            });
        });
        </script>
    </body>
    </html>
    <?php
}

function render_empty_setup(): void
{
    render_header('ตั้งค่าระบบ', 'learn');
    ?>
    <section class="mx-auto max-w-3xl px-4 py-16 sm:px-6">
        <div class="rounded-lg border border-slate-200 bg-white p-8 shadow-soft">
            <h1 class="text-3xl font-extrabold">ยังไม่ได้ติดตั้งฐานข้อมูล</h1>
            <p class="mt-3 text-slate-600">เปิดหน้าติดตั้งเพื่อสร้างฐานข้อมูลและตารางสำหรับเริ่มใช้งานบน MAMP</p>
            <a href="install.php" class="mt-6 inline-flex items-center justify-center rounded-lg bg-sea px-5 py-3 text-sm font-bold text-white hover:bg-teal-700">เริ่มติดตั้งระบบ</a>
        </div>
    </section>
    <?php
    render_footer();
}
