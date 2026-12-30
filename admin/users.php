<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_admin();
migrate_legacy_admin_accounts();
$currentAdmin = current_admin_user();
ensure_tambon_admin_schema();

$oldUserForms = pull_old_input('admin_users');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) post('action');
    try {
        require_valid_csrf_token();
        if ($action === 'grant_admin') {
            $targetEmail = (string) post('email');
            grant_admin_role($targetEmail);
            log_admin_action('user.grant_admin', 'user', null, 'มอบสิทธิ์ผู้ดูแลเว็บไซต์ให้ ' . mb_strtolower(trim($targetEmail), 'UTF-8'));
            flash('มอบสิทธิ์ผู้ดูแลแล้ว');
        } elseif ($action === 'create_tambon') {
            $tambonName = (string) post('tambon_name');
            create_tambon_area($tambonName);
            log_admin_action('tambon.create', 'tambon_area', null, 'เพิ่มพื้นที่ตำบล: ' . trim($tambonName));
            flash('เพิ่มตำบลแล้ว');
        } elseif ($action === 'grant_tambon_admin') {
            $targetEmail = (string) post('email');
            $targetTambonId = (int) post('tambon_id');
            grant_tambon_admin_role($targetEmail, $targetTambonId);
            log_admin_action('user.grant_tambon_admin', 'user', null, 'มอบสิทธิ์ผู้ดูแลตำบลให้ ' . mb_strtolower(trim($targetEmail), 'UTF-8'), ['tambon_id' => $targetTambonId]);
            flash('มอบสิทธิ์ผู้ดูแลตำบลแล้ว');
        } elseif ($action === 'revoke_tambon_admin') {
            $targetId = (int) post('admin_id');
            revoke_tambon_admin_role($targetId);
            log_admin_action('user.revoke_tambon_admin', 'user', $targetId, 'ถอนสิทธิ์ผู้ดูแลตำบลของบัญชี #' . $targetId);
            flash('ถอนสิทธิ์ผู้ดูแลตำบลแล้ว');
        } elseif ($action === 'reset_admin_password') {
            $adminId = (int) post('admin_id');
            $stmt = db()->prepare("SELECT id FROM users WHERE id = ? AND role IN ('admin', 'tambon_admin')");
            $stmt->execute([$adminId]);
            if (!$stmt->fetchColumn()) {
                throw new RuntimeException('ไม่พบบัญชีผู้ดูแลที่ต้องการแก้ไข');
            }
            update_general_user_password($adminId, (string) post('password'));
            log_admin_action('user.reset_admin_password', 'user', $adminId, 'รีเซ็ตรหัสผ่านบัญชีผู้ดูแล #' . $adminId);
            flash('ตั้งรหัสผ่านผู้ดูแลใหม่เรียบร้อยแล้ว');
        } elseif ($action === 'revoke_admin') {
            $targetId = (int) post('admin_id');
            revoke_admin_role($targetId, (int) ($currentAdmin['id'] ?? 0));
            log_admin_action('user.revoke_admin', 'user', $targetId, 'ถอนสิทธิ์ผู้ดูแลเว็บไซต์ของบัญชี #' . $targetId);
            flash('ถอนสิทธิ์ผู้ดูแลแล้ว');
        } elseif ($action === 'save_user_name') {
            $targetId = (int) post('user_id');
            $newDisplayName = (string) post('display_name');
            update_user_display_name($targetId, $newDisplayName);
            log_admin_action('user.update_display_name', 'user', $targetId, 'แก้ไขชื่อผู้เรียน #' . $targetId . ' เป็น ' . normalize_user_display_name($newDisplayName));
            flash('บันทึกชื่อผู้ใช้แล้ว');
        } elseif ($action === 'reset_user_password') {
            $targetId = (int) post('user_id');
            update_general_user_password($targetId, (string) post('password'));
            log_admin_action('user.reset_password', 'user', $targetId, 'รีเซ็ตรหัสผ่านบัญชีผู้เรียน #' . $targetId);
            flash('ตั้งรหัสผ่านประชาชนทั่วไปใหม่เรียบร้อยแล้ว');
        } elseif ($action === 'delete_user') {
            $targetId = (int) post('user_id');
            delete_user_account($targetId);
            log_admin_action('user.delete', 'user', $targetId, 'ลบบัญชีผู้เรียน #' . $targetId);
            flash('ลบบัญชีผู้เรียนแล้ว โดยเก็บประวัติการเรียนเดิมไว้ในระบบ');
        } else {
            throw new RuntimeException('ไม่พบคำสั่งที่ต้องการ');
        }
    } catch (RuntimeException $exception) {
        flash_old_input('admin_users', [
            'action' => $action,
            'email' => (string) post('email', ''),
            'tambon_name' => (string) post('tambon_name', ''),
            'tambon_id' => (string) post('tambon_id', ''),
        ]);
        flash($exception->getMessage(), 'error');
    } catch (Throwable $exception) {
        app_log('admin_users', 'User management action failed', ['action' => $action, 'error' => $exception->getMessage()]);
        flash('ไม่สามารถดำเนินการได้ในขณะนี้ กรุณาลองใหม่อีกครั้ง', 'error');
    }
    $returnQuery = [];
    foreach (['q', 'type', 'group', 'level', 'progress', 'page', 'view_user'] as $paramKey) {
        $val = trim((string) post('return_' . $paramKey, ''));
        if ($val !== '') {
            $returnQuery[$paramKey] = $val;
        }
    }
    $returnAnchor = (string) post('return_anchor', '');
    $returnUrl = 'users.php' . ($returnQuery ? '?' . http_build_query($returnQuery, '', '&', PHP_QUERY_RFC3986) : '');
    if (in_array($returnAnchor, ['learner-list', 'learner-detail'], true)) {
        $returnUrl .= '#' . $returnAnchor;
    }
    redirect($returnUrl);
}

$admins = db()->query(
    "SELECT id, display_name, email, username, last_login_at, role, tambon_id
     FROM users WHERE role IN ('admin', 'tambon_admin') ORDER BY role, created_at, id"
)->fetchAll();
$tambonAreas = tambon_areas();
$search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100, 'UTF-8');
$type = (string) ($_GET['type'] ?? '');
$groupFilter = trim((string) ($_GET['group'] ?? ''));
$levelFilter = trim((string) ($_GET['level'] ?? ''));
$progressFilter = trim((string) ($_GET['progress'] ?? ''));
$viewUserId = get_int('view_user');
if (!in_array($type, ['', 'general', 'google', 'student'], true)) {
    $type = '';
}
if (!in_array($progressFilter, ['', 'started', 'passed', 'certificate', 'not_started'], true)) {
    $progressFilter = '';
}

$groupOptions = [];
$levelOptions = [];
foreach (db()->query(
    'SELECT DISTINCT skr_class_name, skr_group_code, skr_level_name, skr_level
     FROM users
     WHERE user_type = "student"
     ORDER BY skr_class_name, skr_group_code, skr_level_name, skr_level'
)->fetchAll() as $studentOption) {
    $groupCode = trim((string) ($studentOption['skr_group_code'] ?? ''));
    $className = trim((string) ($studentOption['skr_class_name'] ?? ''));
    $groupKey = $groupCode !== '' ? 'code:' . $groupCode : ($className !== '' ? 'name:' . $className : '');
    if ($groupKey !== '') {
        $groupLabel = $className !== '' ? $className : $groupCode;
        if ($groupCode !== '' && strpos($groupLabel, $groupCode) === false) {
            $groupLabel .= ' (' . $groupCode . ')';
        }
        $groupOptions[$groupKey] = $groupLabel;
    }

    $levelValue = trim((string) ($studentOption['skr_level_name'] ?? ''));
    if ($levelValue === '') {
        $levelValue = trim((string) ($studentOption['skr_level'] ?? ''));
    }
    if ($levelValue !== '') {
        $levelOptions[$levelValue] = $levelValue;
    }
}
if (!isset($groupOptions[$groupFilter])) {
    $groupFilter = '';
}
if (!isset($levelOptions[$levelFilter])) {
    $levelFilter = '';
}
if ($type === 'general' || $type === 'google') {
    $groupFilter = '';
    $levelFilter = '';
}

$conditions = [];
$params = [];
if ($search !== '') {
    $conditions[] = "(u.display_name LIKE ? ESCAPE '=' OR u.email LIKE ? ESCAPE '=' OR u.username LIKE ? ESCAPE '=' OR u.student_id LIKE ? ESCAPE '='
        OR u.skr_class_name LIKE ? ESCAPE '=' OR u.skr_group_code LIKE ? ESCAPE '=' OR u.skr_level_name LIKE ? ESCAPE '=')";
    $like = '%' . escape_like_pattern($search) . '%';
    $params = array_fill(0, 7, $like);
}
if ($type === 'student') {
    $conditions[] = 'u.user_type = "student"';
} elseif ($type === 'google') {
    $conditions[] = 'u.user_type = "general" AND u.google_id IS NOT NULL AND u.google_id <> ""';
} elseif ($type === 'general') {
    $conditions[] = 'u.user_type = "general" AND (u.google_id IS NULL OR u.google_id = "")';
}
if ($groupFilter !== '') {
    if (str_starts_with($groupFilter, 'code:')) {
        $conditions[] = 'TRIM(u.skr_group_code) = ?';
        $params[] = substr($groupFilter, 5);
    } elseif (str_starts_with($groupFilter, 'name:')) {
        $conditions[] = 'TRIM(u.skr_class_name) = ?';
        $params[] = substr($groupFilter, 5);
    } else {
        $conditions[] = 'COALESCE(NULLIF(TRIM(u.skr_class_name), ""), NULLIF(TRIM(u.skr_group_code), "")) = ?';
        $params[] = $groupFilter;
    }
}
if ($levelFilter !== '') {
    $conditions[] = 'COALESCE(NULLIF(TRIM(u.skr_level_name), ""), NULLIF(TRIM(u.skr_level), "")) = ?';
    $params[] = $levelFilter;
}

$learned = 'SELECT 1 FROM attempts p WHERE p.user_id = u.id';
$passed = $learned . ' AND p.status = "passed"';
$issued = $passed . ' AND p.certificate_code IS NOT NULL AND p.certificate_code <> ""';
$progressCondition = match ($progressFilter) {
    'started' => "EXISTS ($learned)",
    'passed' => "EXISTS ($passed)",
    'certificate' => "EXISTS ($issued)",
    'not_started' => "NOT EXISTS ($learned)",
    default => '',
};
if ($progressCondition !== '') {
    $conditions[] = $progressCondition;
}
$where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
$count = db()->prepare('SELECT COUNT(*) FROM users u' . $where);
$count->execute($params);
$userTotal = (int) $count->fetchColumn();
$userPageSize = 50;
$userPageCount = max(1, (int) ceil($userTotal / $userPageSize));
$userPage = min(max(1, get_int('page', 1)), $userPageCount);
$userOffset = ($userPage - 1) * $userPageSize;

$stmt = db()->prepare(
    'SELECT u.id, u.user_type, u.role, u.tambon_id, u.display_name, u.email, u.username,
            u.google_id, u.student_id, u.skr_class_name, u.skr_level_name, page.learned_course_count,
            COUNT(DISTINCT CASE WHEN a.status = "passed" THEN a.course_id END) AS completed_course_count,
            COUNT(DISTINCT CASE WHEN a.status = "passed" AND a.certificate_code IS NOT NULL AND a.certificate_code <> "" THEN a.course_id END) AS certificate_count
     FROM (
         SELECT u.id, u.created_at, COUNT(DISTINCT a.course_id) AS learned_course_count
         FROM users u
         LEFT JOIN attempts a ON a.user_id = u.id' . $where . '
         GROUP BY u.id
         ORDER BY learned_course_count DESC, u.created_at DESC, u.id DESC
         LIMIT ' . $userPageSize . ' OFFSET ' . $userOffset . '
     ) page
     INNER JOIN users u ON u.id = page.id
     LEFT JOIN attempts a ON a.user_id = u.id
     GROUP BY page.id, page.created_at, page.learned_course_count, u.id
     ORDER BY page.learned_course_count DESC, page.created_at DESC, page.id DESC'
);
$stmt->execute($params);
$users = $stmt->fetchAll();

$activeFilters = [
    'q' => $search,
    'type' => $type,
    'group' => $groupFilter,
    'level' => $levelFilter,
    'progress' => $progressFilter,
];
$hasActiveFilters = count(array_filter($activeFilters, static fn ($value): bool => (string) $value !== '')) > 0;
$userListParams = $activeFilters + ($userPage > 1 ? ['page' => $userPage] : []);

function admin_users_url(array $params = []): string
{
    $query = [];
    foreach ($params as $key => $value) {
        if (trim((string) $value) !== '') {
            $query[$key] = (string) $value;
        }
    }

    return 'users.php' . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
}

function admin_user_account_type(array $user): string
{
    if (($user['user_type'] ?? '') === 'student') {
        return 'student';
    }
    if (!empty($user['google_id'])) {
        return 'google';
    }

    return 'general';
}

function admin_user_account_type_label(array $user): string
{
    return match (admin_user_account_type($user)) {
        'student' => 'นักศึกษา ศกร.',
        'google' => 'ประชาชน (Google)',
        default => 'ประชาชนทั่วไป',
    };
}

function admin_user_account_type_class(array $user): string
{
    return match (admin_user_account_type($user)) {
        'student' => 'bg-blue-100 text-blue-700',
        'google' => 'bg-amber-100 text-amber-800',
        default => 'bg-emerald-100 text-emerald-700',
    };
}

function admin_user_progress_status_label(string $status): string
{
    return [
        'registered' => 'ลงทะเบียน',
        'pretest_done' => 'ทำก่อนเรียนแล้ว',
        'learning' => 'กำลังเรียน',
        'posttest_done' => 'ทำหลังเรียนแล้ว',
        'passed' => 'จบและผ่าน',
    ][$status] ?? $status;
}

function admin_user_progress_status_class(string $status): string
{
    return $status === 'passed'
        ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100'
        : 'bg-slate-100 text-slate-700 ring-1 ring-slate-200';
}

$selectedUser = null;
$selectedUserCourses = [];
if ($viewUserId > 0) {
    $selectedUserStmt = db()->prepare(
        'SELECT u.id, u.display_name, u.user_type, u.email, u.google_id, u.student_id, u.skr_class_name, u.skr_level_name,
                COUNT(DISTINCT a.course_id) AS learned_course_count,
                COUNT(DISTINCT CASE WHEN a.status = "passed" THEN a.course_id END) AS completed_course_count,
                COUNT(DISTINCT CASE WHEN a.status = "passed" AND a.certificate_code IS NOT NULL AND a.certificate_code <> "" THEN a.course_id END) AS certificate_count
         FROM users u
         LEFT JOIN attempts a ON a.user_id = u.id
         WHERE u.id = ?
         GROUP BY u.id'
    );
    $selectedUserStmt->execute([$viewUserId]);
    $selectedUser = $selectedUserStmt->fetch() ?: null;

    if ($selectedUser) {
        $selectedCoursesStmt = db()->prepare(
            'SELECT a.course_id, a.certificate_code, a.status, a.post_score, a.post_total, a.updated_at,
                    c.title AS course_title, c.category AS course_category
             FROM attempts a
             INNER JOIN courses c ON c.id = a.course_id
             WHERE a.user_id = ?
             ORDER BY c.title ASC,
                CASE
                    WHEN a.status = "passed" AND a.certificate_code IS NOT NULL AND a.certificate_code <> "" THEN 3
                    WHEN a.status = "passed" THEN 2
                    ELSE 1
                END DESC,
                a.updated_at DESC,
                a.id DESC'
        );
        $selectedCoursesStmt->execute([$viewUserId]);
        while ($courseAttempt = $selectedCoursesStmt->fetch()) {
            $courseId = (int) $courseAttempt['course_id'];
            if (!isset($selectedUserCourses[$courseId])) {
                $selectedUserCourses[$courseId] = $courseAttempt;
            }
        }
    }
}

render_header('จัดการผู้ใช้', 'admin');
?>
<section class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
    <div>
        <a href="index.php" class="text-sm font-bold text-sea">กลับหลังบ้าน</a>
        <div class="mt-3 flex flex-wrap items-center gap-2">
            <h1 class="text-3xl font-extrabold">จัดการผู้ใช้</h1>
            <?php render_help_tooltip('การมอบสิทธิ์ผู้ดูแล', 'ผู้ดูแลเว็บไซต์จัดการได้ทุกเมนู ส่วนผู้ดูแลระดับตำบลจัดการเฉพาะฉบับร่างหลักสูตรในพื้นที่ที่ได้รับมอบหมาย', 'admin-users'); ?>
        </div>
        <p class="mt-2 text-sm text-slate-600">จัดการบัญชีผู้เรียน รหัสผ่าน และสิทธิ์ผู้ดูแลเว็บไซต์</p>
    </div>

    <div class="mt-8 grid grid-cols-1 gap-5 lg:grid-cols-[360px_1fr]">
        <form method="post" class="min-w-0 rounded-lg border border-slate-200 bg-white p-5 shadow-sm" data-disable-on-submit>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="grant_admin">
            <div class="flex items-center gap-2">
                <h2 class="text-xl font-extrabold">มอบสิทธิ์ผู้ดูแลเว็บไซต์</h2>
                <?php render_help_tooltip('สิทธิ์ผู้ดูแลเว็บไซต์', 'เข้าถึงเมนูหลังบ้านทั้งหมด ได้แก่ หลักสูตร บทเรียน คลังข้อสอบ เกียรติบัตร หน้าแรก บัญชีผู้ใช้ และระบบจัดการศูนย์ช่วยเหลือ', 'admin-users'); ?>
            </div>
            <p class="mt-1 text-sm text-slate-600">ใช้บัญชีประชาชนทั่วไปที่สมัครและเข้าสู่ระบบได้แล้ว</p>
            <label class="mt-4 block text-sm font-bold text-slate-700" for="admin_email">อีเมลบัญชีผู้ใช้</label>
            <input id="admin_email" name="email" type="email" required autocomplete="off" value="<?= e(($oldUserForms['action'] ?? '') === 'grant_admin' ? (string) ($oldUserForms['email'] ?? '') : '') ?>" class="mt-1.5 w-full rounded-lg border border-slate-400 px-3 py-2 text-sm">
            <button class="mt-4 w-full min-h-[44px] rounded-lg bg-sea px-4 py-2.5 text-sm font-bold text-white hover:bg-teal-700">มอบสิทธิ์ผู้ดูแล</button>
        </form>

        <div class="min-w-0 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-5 py-4">
                <h2 class="text-xl font-extrabold">รายชื่อผู้ดูแล</h2>
                <p class="mt-1 text-xs text-slate-600">ผู้ดูแลใช้บัญชีเดียวกับหน้าเรียน</p>
            </div>
            <div class="overflow-x-auto" tabindex="0" role="region" aria-label="ตารางรายชื่อผู้ดูแลระบบ">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-extrabold uppercase tracking-wide text-slate-600">
                        <tr><th class="px-4 py-3">บัญชี</th><th class="px-4 py-3">เข้าสู่ระบบล่าสุด</th><th class="px-4 py-3">ตั้งรหัสใหม่</th><th class="relative px-4 py-3"><span class="sr-only">จัดการสิทธิ์</span></th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                    <?php foreach ($admins as $admin): ?>
                        <?php $isTambonAdmin = $admin['role'] === 'tambon_admin'; ?>
                        <tr class="align-top">
                            <td class="px-4 py-4">
                                <strong class="block"><?= e((string) $admin['display_name']) ?></strong>
                                <span class="admin-user-account-line"><?= $isTambonAdmin ? e('ผู้ดูแลตำบล · ' . ($tambonAreas[(int) $admin['tambon_id']] ?? 'ยังไม่ระบุพื้นที่')) : 'ผู้ดูแลเว็บไซต์' ?></span>
                                <span class="text-xs text-slate-500"><?= e((string) ($admin['email'] ?? $admin['username'])) ?></span>
                                <?php if ((int) $admin['id'] === (int) ($currentAdmin['id'] ?? 0)): ?><span class="ml-1 rounded-full bg-teal-100 px-2 py-0.5 text-[11px] font-bold text-teal-700">กำลังใช้งาน</span><?php endif; ?>
                            </td>
                            <td class="px-4 py-4 text-slate-500"><?= e((string) ($admin['last_login_at'] ?? '-')) ?></td>
                            <td class="px-4 py-4">
                                <form method="post" class="flex min-w-0 flex-wrap gap-2" onsubmit="return confirm('ยืนยันตั้งรหัสผ่านใหม่ให้บัญชีผู้ดูแลนี้หรือไม่? เซสชันอื่นของบัญชีนี้จะถูกออกจากระบบทันที')">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="reset_admin_password">
                                    <input type="hidden" name="admin_id" value="<?= (int) $admin['id'] ?>">
                                    <input name="password" type="password" required minlength="12" autocomplete="new-password" placeholder="รหัสใหม่อย่างน้อย 12 ตัว" aria-label="ตั้งรหัสผ่านใหม่ให้บัญชี <?= e((string) ($admin['email'] ?? $admin['username'])) ?>" class="min-w-0 flex-1 rounded-lg border border-slate-400 px-3 py-2 text-xs">
                                    <button class="rounded-lg border border-sea px-3 py-2 text-xs font-bold text-sea hover:bg-teal-50" aria-label="<?= e('บันทึกรหัสผ่านใหม่ให้ ' . (string) $admin['display_name']) ?>">บันทึก</button>
                                </form>
                            </td>
                            <td class="px-4 py-4">
                                <?php if ((int) $admin['id'] !== (int) ($currentAdmin['id'] ?? 0)): ?>
                                <form method="post" onsubmit="return confirm('ถอนสิทธิ์ผู้ดูแลจากบัญชีนี้หรือไม่?')">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="<?= $isTambonAdmin ? 'revoke_tambon_admin' : 'revoke_admin' ?>">
                                    <input type="hidden" name="admin_id" value="<?= (int) $admin['id'] ?>">
                                    <button class="text-xs font-bold text-red-700 hover:underline" aria-label="<?= e('ถอนสิทธิ์ผู้ดูแลของ ' . (string) $admin['display_name']) ?>">ถอนสิทธิ์</button>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <section class="mt-8 rounded-lg border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="tambon-admin-title">
        <div class="flex flex-wrap items-center gap-2">
            <h2 id="tambon-admin-title" class="text-xl font-extrabold">ผู้ดูแลระดับตำบล</h2>
            <?php render_help_tooltip('ขอบเขตสิทธิ์ครู / ผู้ดูแลระดับตำบล', 'ใช้บัญชีเดิมเพื่อสร้างและแก้ไขฉบับร่างหลักสูตรเฉพาะตำบลที่ได้รับมอบหมาย และอ่านคู่มือสำหรับครูในศูนย์ช่วยเหลือได้', 'admin-users'); ?>
        </div>
        <p class="mt-1 text-sm text-slate-600">ผู้ดูแลตำบลใช้บัญชีเดิมเพื่อสร้างและแก้ไขฉบับร่างหลักสูตรในพื้นที่ที่ได้รับมอบหมาย ผู้ดูแลเว็บไซต์ตรวจและเผยแพร่หลักสูตร</p>
        <div class="mt-4 grid grid-cols-1 gap-5 lg:grid-cols-[360px_1fr]">
            <form method="post" class="min-w-0 rounded-lg border border-slate-200 p-4">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="create_tambon">
                <h3 class="font-extrabold">เพิ่มตำบล</h3>
                <label class="mt-4 block text-sm font-bold text-slate-700" for="tambon_name">ชื่อตำบล</label>
                <input id="tambon_name" name="tambon_name" required maxlength="120" value="<?= e(($oldUserForms['action'] ?? '') === 'create_tambon' ? (string) ($oldUserForms['tambon_name'] ?? '') : '') ?>" aria-describedby="tambon-name-hint" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <p id="tambon-name-hint" class="mt-1 text-xs text-slate-600">ระบุอำเภอหรือจังหวัดต่อท้ายได้เมื่อชื่อตำบลซ้ำกัน</p>
                <button type="submit" class="mt-4 rounded-lg border border-teal-600 px-4 py-2.5 text-sm font-bold text-sea">เพิ่มตำบล</button>
            </form>
            <?php if ($tambonAreas): ?>
                <form method="post" class="min-w-0 rounded-lg border border-slate-200 p-4">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="grant_tambon_admin">
                    <h3 class="font-extrabold">มอบสิทธิ์ผู้ดูแลตำบล</h3>
                    <label class="mt-4 block text-sm font-bold text-slate-700" for="tambon_admin_email">อีเมลบัญชีผู้ใช้</label>
                    <input id="tambon_admin_email" name="email" type="email" required autocomplete="off" value="<?= e(($oldUserForms['action'] ?? '') === 'grant_tambon_admin' ? (string) ($oldUserForms['email'] ?? '') : '') ?>" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <label class="mt-4 block text-sm font-bold text-slate-700" for="tambon_admin_area">ตำบลที่รับผิดชอบ</label>
                    <select id="tambon_admin_area" name="tambon_id" required class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        <option value="">เลือกตำบล</option>
                        <?php $oldTambonId = ($oldUserForms['action'] ?? '') === 'grant_tambon_admin' ? (int) ($oldUserForms['tambon_id'] ?? 0) : 0; ?>
                        <?php foreach ($tambonAreas as $areaId => $areaName): ?>
                            <option value="<?= (int) $areaId ?>" <?= $oldTambonId === (int) $areaId ? 'selected' : '' ?>><?= e($areaName) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="mt-4 rounded-lg bg-sea px-4 py-2.5 text-sm font-bold text-white hover:bg-teal-700">มอบสิทธิ์ผู้ดูแลตำบล</button>
                </form>
            <?php else: ?>
                <p class="rounded-lg bg-slate-50 p-4 text-sm text-slate-600">เพิ่มตำบลแรกเพื่อเลือกพื้นที่ให้ผู้ดูแลได้</p>
            <?php endif; ?>
        </div>
    </section>

    <div id="learner-list" class="mb-4 mt-10">
        <h2 class="text-2xl font-extrabold">บัญชีผู้เรียน</h2>
        <p class="mt-1 text-sm text-slate-600">ค้นหารายบุคคล ดูจำนวนหลักสูตรที่เริ่มเรียน จำนวนที่จบและผ่าน รวมถึงเกียรติบัตรที่ได้รับ</p>
    </div>

    <form method="get" class="attempt-filter-panel admin-user-filter-panel" aria-label="ตัวกรองผู้เรียนรายบุคคล">
        <div class="attempt-filter-field attempt-filter-search">
            <label for="user-search">ค้นหาผู้เรียน</label>
            <input id="user-search" type="search" name="q" value="<?= e($search) ?>" placeholder="ชื่อ อีเมล รหัส หรือกลุ่มเรียน">
        </div>
        <div class="attempt-filter-field">
            <label for="user-type">ประเภท</label>
            <select id="user-type" name="type">
                <option value="">ทุกประเภท</option>
                <option value="student" <?= $type === 'student' ? 'selected' : '' ?>>นักศึกษา ศกร.</option>
                <option value="google" <?= $type === 'google' ? 'selected' : '' ?>>ประชาชน (Google)</option>
                <option value="general" <?= $type === 'general' ? 'selected' : '' ?>>ประชาชนทั่วไป (อีเมล/ทั่วไป)</option>
            </select>
        </div>
        <div class="attempt-filter-field">
            <label for="user-group">กลุ่มเรียน</label>
            <select id="user-group" name="group">
                <option value="">ทุกกลุ่มเรียน</option>
                <?php foreach ($groupOptions as $value => $label): ?>
                    <option value="<?= e((string) $value) ?>" <?= $groupFilter === (string) $value ? 'selected' : '' ?>><?= e((string) $label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="attempt-filter-field">
            <label for="user-level">ระดับ</label>
            <select id="user-level" name="level">
                <option value="">ทุกระดับ</option>
                <?php foreach ($levelOptions as $value => $label): ?>
                    <option value="<?= e((string) $value) ?>" <?= $levelFilter === (string) $value ? 'selected' : '' ?>><?= e((string) $label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="attempt-filter-field">
            <label for="user-progress">ผลการเรียน</label>
            <select id="user-progress" name="progress">
                <option value="">ทั้งหมด</option>
                <option value="started" <?= $progressFilter === 'started' ? 'selected' : '' ?>>เริ่มเรียนแล้ว</option>
                <option value="passed" <?= $progressFilter === 'passed' ? 'selected' : '' ?>>จบและผ่านแล้ว</option>
                <option value="certificate" <?= $progressFilter === 'certificate' ? 'selected' : '' ?>>มีเกียรติบัตร</option>
                <option value="not_started" <?= $progressFilter === 'not_started' ? 'selected' : '' ?>>ยังไม่เริ่มเรียน</option>
            </select>
        </div>
        <div class="attempt-filter-actions">
            <button type="submit">กรองข้อมูล</button>
            <?php if ($hasActiveFilters): ?><a href="users.php#learner-list">ล้างตัวกรอง</a><?php endif; ?>
        </div>
    </form>

    <p class="admin-user-result-summary" role="status">
        พบ <strong><?= $userTotal ?></strong> คน<?= $hasActiveFilters ? ' ตามตัวกรองที่เลือก' : '' ?>
        <?php if ($userPageCount > 1): ?> · แสดง <?= $userOffset + 1 ?>–<?= $userOffset + count($users) ?><?php endif; ?>
    </p>

    <?php if ($selectedUser): ?>
        <section id="learner-detail" class="admin-user-detail-card" aria-labelledby="learner-detail-heading">
            <div class="admin-user-detail-header">
                <div>
                    <span class="admin-user-detail-kicker">ประวัติการเรียนรายบุคคล</span>
                    <h2 id="learner-detail-heading"><?= e((string) $selectedUser['display_name']) ?></h2>
                    <p>
                        <?= e(admin_user_account_type_label($selectedUser)) ?>
                        <?php if (!empty($selectedUser['student_id'])): ?> · รหัส <?= e((string) $selectedUser['student_id']) ?><?php endif; ?>
                        <?php if (!empty($selectedUser['email'])): ?> · <?= e((string) $selectedUser['email']) ?><?php endif; ?>
                    </p>
                    <?php if (!empty($selectedUser['skr_class_name']) || !empty($selectedUser['skr_level_name'])): ?>
                        <p>กลุ่มเรียน <?= e((string) ($selectedUser['skr_class_name'] ?: '-')) ?> · ระดับ <?= e((string) ($selectedUser['skr_level_name'] ?: '-')) ?></p>
                    <?php endif; ?>
                </div>
                <a href="<?= e(admin_users_url($userListParams)) ?>#learner-list">ปิดรายละเอียด</a>
            </div>
            <div class="admin-user-detail-metrics" aria-label="สรุปผลการเรียน">
                <div><span>หลักสูตรที่เริ่ม</span><strong><?= (int) $selectedUser['learned_course_count'] ?></strong><small>หลักสูตรไม่ซ้ำ</small></div>
                <div><span>จบและผ่าน</span><strong><?= (int) $selectedUser['completed_course_count'] ?></strong><small>ผ่านตามเกณฑ์</small></div>
                <div><span>เกียรติบัตร</span><strong><?= (int) $selectedUser['certificate_count'] ?></strong><small>ใบที่เปิดดูได้</small></div>
            </div>
            <?php if ($selectedUserCourses): ?>
                <div class="overflow-x-auto" tabindex="0" role="region" aria-label="<?= e('ตารางประวัติการเรียนของ ' . (string) $selectedUser['display_name']) ?>">
                    <table class="attempt-table admin-user-course-table">
                        <thead>
                            <tr><th>หลักสูตร</th><th>สถานะ</th><th>คะแนนหลังเรียน</th><th>อัปเดตล่าสุด</th><th>เกียรติบัตร</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($selectedUserCourses as $courseAttempt): ?>
                                <?php
                                $certificateCode = trim((string) ($courseAttempt['certificate_code'] ?? ''));
                                $hasCertificate = (string) $courseAttempt['status'] === 'passed' && $certificateCode !== '';
                                ?>
                                <tr>
                                    <td class="attempt-name-cell">
                                        <span class="admin-user-course-category"><?= e(course_category_label((string) ($courseAttempt['course_category'] ?? ''))) ?></span>
                                        <?= e((string) $courseAttempt['course_title']) ?>
                                    </td>
                                    <td><span class="rounded-md px-2 py-1 text-xs font-bold <?= admin_user_progress_status_class((string) $courseAttempt['status']) ?>"><?= e(admin_user_progress_status_label((string) $courseAttempt['status'])) ?></span></td>
                                    <td><?= e(format_score($courseAttempt['post_score'] !== null ? (int) $courseAttempt['post_score'] : null, $courseAttempt['post_total'] !== null ? (int) $courseAttempt['post_total'] : null)) ?></td>
                                    <td class="text-slate-500"><?= e((string) $courseAttempt['updated_at']) ?></td>
                                    <td>
                                        <?php if ($hasCertificate): ?>
                                            <a class="attempt-certificate-link" href="../certificate_view.php?code=<?= e(rawurlencode($certificateCode)) ?>" target="_blank" rel="noopener noreferrer" aria-label="ดูเกียรติบัตรหลักสูตร <?= e((string) $courseAttempt['course_title']) ?> ของ <?= e((string) $selectedUser['display_name']) ?> (เปิดแท็บใหม่)">ดูเกียรติบัตร</a>
                                        <?php else: ?>
                                            <span class="attempt-certificate-empty">ยังไม่มี</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="attempt-empty-state admin-user-detail-empty"><strong>ยังไม่เริ่มเรียนหลักสูตร</strong><span>เมื่อผู้เรียนเริ่มหลักสูตร ประวัติจะปรากฏในส่วนนี้</span></div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <div class="admin-user-list-panel">
        <div class="overflow-x-auto" tabindex="0" role="region" aria-label="ตารางบัญชีผู้เรียน">
            <table class="admin-user-list-table">
                <thead>
                    <tr><th>ชื่อผู้เรียน</th><th>ประเภท / บัญชี</th><th>กลุ่มเรียน / ระดับ</th><th>สรุปการเรียน</th><th>จัดการรหัสผ่าน</th><th>จัดการ</th></tr>
                </thead>
                <tbody>
                <?php foreach ($users as $user): ?>
                    <?php $uName = (string) $user['display_name']; ?>
                    <tr>
                        <td>
                            <form method="post" class="admin-user-name-form">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="save_user_name">
                                <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                                <?php foreach ($userListParams as $rk => $rv): ?><?php if ((string) $rv !== ''): ?><input type="hidden" name="return_<?= e((string) $rk) ?>" value="<?= e((string) $rv) ?>"><?php endif; ?><?php endforeach; ?>
                                <input type="hidden" name="return_anchor" value="learner-list">
                                <input name="display_name" required value="<?= e($uName) ?>" aria-label="ชื่อผู้เรียน <?= e($uName) ?>">
                                <button aria-label="<?= e('บันทึกชื่อของ ' . $uName) ?>">บันทึกชื่อ</button>
                            </form>
                        </td>
                        <td>
                            <span class="rounded-full px-2.5 py-1 text-xs font-bold <?= e(admin_user_account_type_class($user)) ?>"><?= e(admin_user_account_type_label($user)) ?></span>
                            <?php if (!empty($user['email']) || !empty($user['username'])): ?><span class="admin-user-account-line"><?= e((string) ($user['email'] ?? $user['username'])) ?></span><?php endif; ?>
                            <?php if ($user['role'] === 'admin'): ?><span class="admin-user-account-line">ผู้ดูแลเว็บไซต์</span><?php endif; ?>
                            <?php if ($user['role'] === 'tambon_admin'): ?><span class="admin-user-account-line"><?= e('ผู้ดูแลตำบล · ' . ($tambonAreas[(int) $user['tambon_id']] ?? 'ยังไม่ระบุพื้นที่')) ?></span><?php endif; ?>
                            <?php if (!empty($user['student_id'])): ?><span class="admin-user-account-line">รหัส <?= e((string) $user['student_id']) ?></span><?php endif; ?>
                        </td>
                        <td>
                            <?php if ($user['user_type'] === 'student'): ?>
                                <strong class="admin-user-group-name"><?= e((string) ($user['skr_class_name'] ?: 'ไม่ระบุกลุ่มเรียน')) ?></strong>
                                <span class="admin-user-account-line"><?= e((string) ($user['skr_level_name'] ?: 'ไม่ระบุระดับ')) ?></span>
                            <?php else: ?>
                                <span class="text-slate-600">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="admin-user-learning-summary">
                                <span><strong><?= (int) $user['learned_course_count'] ?></strong> เริ่มเรียน</span>
                                <span><strong><?= (int) $user['completed_course_count'] ?></strong> จบและผ่าน</span>
                                <span><strong><?= (int) $user['certificate_count'] ?></strong> เกียรติบัตร</span>
                            </div>
                            <a class="admin-user-detail-link" href="<?= e(admin_users_url($userListParams + ['view_user' => (int) $user['id']])) ?>#learner-detail" aria-label="<?= e('ดูประวัติการเรียนของ ' . $uName) ?>">ดูประวัติรายคน</a>
                        </td>
                        <td>
                            <?php if ($user['role'] !== 'learner'): ?>
                                <span class="text-xs text-slate-600">จัดการจากรายการผู้ดูแล</span>
                            <?php elseif ($user['user_type'] === 'general'): ?>
                                <form method="post" class="admin-user-password-form" onsubmit="return confirm('ยืนยันตั้งรหัสผ่านใหม่ให้บัญชีผู้เรียนนี้หรือไม่?')">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="reset_user_password">
                                    <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                                    <?php foreach ($userListParams as $rk => $rv): ?><?php if ((string) $rv !== ''): ?><input type="hidden" name="return_<?= e((string) $rk) ?>" value="<?= e((string) $rv) ?>"><?php endif; ?><?php endforeach; ?>
                                    <input type="hidden" name="return_anchor" value="learner-list">
                                    <input name="password" type="password" required minlength="8" autocomplete="new-password" placeholder="รหัสใหม่อย่างน้อย 8 ตัว" aria-label="ตั้งรหัสผ่านใหม่ให้ <?= e($uName) ?>">
                                    <button aria-label="<?= e('บันทึกรหัสผ่านใหม่ให้ ' . $uName) ?>">บันทึก</button>
                                </form>
                            <?php else: ?>
                                <span class="text-xs text-slate-600">จัดการจากระบบ ศกร.</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($user['role'] === 'learner'): ?>
                            <form method="post" onsubmit="return confirm('ลบบัญชีผู้ใช้นี้หรือไม่? ประวัติการเรียนเดิมจะยังคงอยู่')">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="delete_user">
                                <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                                <?php foreach ($userListParams as $rk => $rv): ?><?php if ((string) $rv !== ''): ?><input type="hidden" name="return_<?= e((string) $rk) ?>" value="<?= e((string) $rv) ?>"><?php endif; ?><?php endforeach; ?>
                                <input type="hidden" name="return_anchor" value="learner-list">
                                <button class="admin-user-delete-button" aria-label="<?= e('ลบบัญชีผู้ใช้ ' . $uName) ?>">ลบ</button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$users): ?><tr><td colspan="6" class="admin-user-empty-row">ไม่พบผู้เรียนตามตัวกรองที่เลือก</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php if ($userPageCount > 1): ?>
        <nav class="mt-4 flex flex-wrap items-center gap-4 text-sm" aria-label="หน้าแสดงบัญชีผู้เรียน">
            <?php if ($userPage > 1): ?>
                <a class="font-bold text-sea" rel="prev" href="<?= e(admin_users_url($activeFilters + ['page' => $userPage - 1])) ?>#learner-list">← หน้าก่อนหน้า</a>
            <?php endif; ?>
            <span>หน้า <?= $userPage ?> / <?= $userPageCount ?></span>
            <?php if ($userPage < $userPageCount): ?>
                <a class="font-bold text-sea" rel="next" href="<?= e(admin_users_url($activeFilters + ['page' => $userPage + 1])) ?>#learner-list">หน้าถัดไป →</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>

    <?php $recentAuditLogs = fetch_admin_audit_logs(50); ?>
    <details id="admin-audit-log" class="mt-10 rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
        <summary class="cursor-pointer text-lg font-extrabold text-ink">บันทึกกิจกรรมผู้ดูแลระบบล่าสุด (Audit Log · <?= count($recentAuditLogs) ?> รายการ)</summary>
        <p class="mt-1 text-sm text-slate-600">บันทึกแบบ append-only สำหรับการเปลี่ยนแปลงสิทธิ์ รีเซ็ตรหัสผ่าน แก้ไขชื่อผู้เรียน จัดการหลักสูตร ข้อสอบ หน้าแรก และเกียรติบัตร</p>
        <div class="mt-4 overflow-x-auto" tabindex="0" role="region" aria-label="ตารางบันทึกกิจกรรมผู้ดูแลระบบ">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-extrabold uppercase tracking-wide text-slate-600">
                    <tr><th class="px-3 py-2.5">เวลา</th><th class="px-3 py-2.5">ผู้ดำเนินการ</th><th class="px-3 py-2.5">คำสั่ง</th><th class="px-3 py-2.5">รายละเอียด</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($recentAuditLogs as $auditRow): ?>
                        <tr>
                            <td class="whitespace-nowrap px-3 py-2.5 text-xs text-slate-600"><?= e((string) $auditRow['created_at']) ?></td>
                            <td class="px-3 py-2.5 font-semibold text-slate-800"><?= e((string) $auditRow['actor_name']) ?> <span class="text-xs font-normal text-slate-600">(<?= e((string) $auditRow['actor_role']) ?>)</span></td>
                            <td class="whitespace-nowrap px-3 py-2.5"><code class="rounded bg-slate-100 px-1.5 py-0.5 text-xs"><?= e((string) $auditRow['action']) ?></code></td>
                            <td class="px-3 py-2.5 text-slate-700"><?= e((string) $auditRow['summary']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$recentAuditLogs): ?>
                        <tr><td colspan="4" class="px-3 py-6 text-center text-slate-600">ยังไม่มีบันทึกกิจกรรมผู้ดูแลระบบ</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </details>
</section>
<?php render_footer(); ?>
