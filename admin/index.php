<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_admin();
ensure_learning_access_columns();
ensure_curriculum_tables();

if (!database_ready()) {
    redirect('../install.php');
}
if (!database_migration_applied(db(), 'course-seed-ac31002-hs-v3')) {
    require_once __DIR__ . '/../includes/course_seed_ac31002.php';
    ensure_ac31002_course_seeded();
}

$search = is_string($_GET['q'] ?? null) ? trim(mb_substr($_GET['q'], 0, 120, 'UTF-8')) : '';
$publication = $_GET['publication'] ?? '';
$publication = in_array($publication, ['published', 'unpublished'], true) ? $publication : '';
$filters = array_filter(['q' => $search, 'publication' => $publication], static fn (string $value): bool => $value !== '');
$dashboardUrl = 'index.php' . ($filters ? '?' . http_build_query($filters) : '');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        require_valid_csrf_token();
        $action = (string) post('action');
        if ($action === 'toggle_course_publish') {
            $courseIdTarget = (int) post('course_id');
            $isPublished = (string) post('is_published') === '1';
            $courseTitle = update_course_publish_status($courseIdTarget, $isPublished);
            log_admin_action(
                $isPublished ? 'course.publish' : 'course.unpublish',
                'course',
                $courseIdTarget,
                ($isPublished ? 'เปิดเผยแพร่หลักสูตร: ' : 'ปิดเผยแพร่หลักสูตร: ') . $courseTitle
            );
            flash(($isPublished ? 'เปิดเผยแพร่' : 'ปิดเผยแพร่') . 'หลักสูตร "' . $courseTitle . '" แล้ว');
        } elseif ($action === 'delete_course') {
            $courseIdTarget = (int) post('course_id');
            $deletedTitle = delete_course($courseIdTarget);
            log_admin_action('course.delete', 'course', $courseIdTarget, 'ลบหลักสูตร: ' . $deletedTitle);
            flash('ลบหลักสูตร "' . $deletedTitle . '" แล้ว');
        }
    } catch (RuntimeException $exception) {
        flash($exception->getMessage(), 'error');
    } catch (Throwable $exception) {
        app_log('admin_index', 'Dashboard action failed', ['error' => $exception->getMessage()]);
        flash('ไม่สามารถดำเนินการได้ในขณะนี้ กรุณาลองใหม่อีกครั้ง', 'error');
    }

    redirect($dashboardUrl);
}

$courses = db()->query(
    "SELECT c.*,
        (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS lesson_count,
        (SELECT COUNT(*) FROM curriculum_items ci WHERE ci.course_id = c.id) AS curriculum_count,
        (SELECT COUNT(*) FROM curriculum_items ci WHERE ci.course_id = c.id AND ci.item_type = 'quiz_set') AS quiz_set_count,
        (SELECT COUNT(DISTINCT COALESCE(CONCAT('user:', a.user_id), CONCAT('guest:', TRIM(a.learner_name))))
         FROM attempts a WHERE a.course_id = c.id) AS learner_count
     FROM courses c
     ORDER BY c.created_at DESC, c.id DESC"
)->fetchAll();
$tambonAreas = array_filter(array_column($courses, 'tambon_id')) ? tambon_areas() : [];

$publishedCourseCount = 0;
$totalCurriculumCount = 0;
$totalLessonCount = 0;
$totalQuizSetCount = 0;
$totalLearnerCount = 0;
foreach ($courses as $course) {
    $publishedCourseCount += (int) $course['is_published'] === 1 ? 1 : 0;
    $totalCurriculumCount += (int) $course['curriculum_count'];
    $totalLessonCount += (int) $course['lesson_count'];
    $totalQuizSetCount += (int) $course['quiz_set_count'];
    $totalLearnerCount += (int) $course['learner_count'];
}
$metrics = admin_dashboard_metrics();
$certificateCount = $metrics['certificates_total'];
$latestCourse = $courses[0] ?? null;
$visibleCourses = array_filter($courses, static function (array $course) use ($search, $publication): bool {
    $published = (int) $course['is_published'] === 1;
    return ($publication === '' || $published === ($publication === 'published'))
        && ($search === '' || mb_stripos($course['title'], $search) !== false || mb_stripos($course['description'], $search) !== false);
});

$summary = [
    ['book', 'หลักสูตรทั้งหมด', $metrics['courses_total']],
    ['publish', 'เปิดเผยแพร่', $metrics['courses_published']],
    ['users', 'ผู้เรียนผ่าน (ไม่ซ้ำ)', $metrics['passed_learners_distinct']],
    ['award', 'เกียรติบัตรที่ออก', $certificateCount],
];
$csrf = e(csrf_token());
render_header('จัดการการเรียนรู้', 'admin');
?>
<section class="admin-workspace" aria-labelledby="workspace-title">
    <div class="workspace-heading">
        <div>
            <h1 id="workspace-title">จัดการการเรียนรู้</h1>
            <p>หลักสูตร บทเรียน ข้อสอบ และเกียรติบัตร</p>
        </div>
        <a class="workspace-button workspace-primary" href="course_form.php">
            <?= admin_workspace_icon('plus') ?> เพิ่มหลักสูตร
        </a>
    </div>

    <dl class="workspace-metrics" aria-label="ภาพรวมการเรียนรู้">
        <?php foreach ($summary as [$icon, $label, $value]): ?>
        <div class="workspace-metric is-<?= e($icon) ?>">
            <dt><span class="workspace-metric-icon"><?= admin_workspace_icon($icon) ?></span><?= e($label) ?></dt>
            <dd><?= number_format($value) ?></dd>
        </div>
        <?php endforeach; ?>
    </dl>

    <section class="workspace-directory" id="admin-courses" aria-labelledby="workspace-courses-title">
        <div class="workspace-directory-heading">
            <div>
                <h2 id="workspace-courses-title">หลักสูตร</h2>
                <p><?= number_format($totalCurriculumCount) ?> รายการในลำดับเรียน · <?= number_format($totalLessonCount) ?> บทเรียน · <?= number_format($totalQuizSetCount) ?> ชุดข้อสอบในลำดับเรียน</p>
            </div>
            <?php if ($latestCourse): ?>
                <a class="workspace-latest" href="course_form.php?id=<?= (int) $latestCourse['id'] ?>">
                    <span>เพิ่มล่าสุด</span>
                    <strong><?= e($latestCourse['title']) ?></strong>
                </a>
            <?php endif; ?>
        </div>

        <form class="workspace-filters" method="get" action="index.php#admin-courses" aria-label="ค้นหาและกรองหลักสูตร">
            <label class="workspace-search">
                <span class="sr-only">ค้นหาหลักสูตร</span>
                <?= admin_workspace_icon('search') ?>
                <input type="search" name="q" value="<?= e($search) ?>" placeholder="ค้นหาชื่อหรือคำอธิบายหลักสูตร" maxlength="120">
            </label>
            <label>
                <span class="sr-only">สถานะการเผยแพร่</span>
                <select name="publication">
                    <option value="">ทุกสถานะ</option>
                    <option value="published" <?= $publication === 'published' ? 'selected' : '' ?>>เผยแพร่แล้ว</option>
                    <option value="unpublished" <?= $publication === 'unpublished' ? 'selected' : '' ?>>ยังไม่เผยแพร่</option>
                </select>
            </label>
            <button class="workspace-button workspace-filter-submit" type="submit">ค้นหา</button>
            <?php if ($filters): ?><a class="workspace-clear" href="index.php#admin-courses">ล้างตัวกรอง</a><?php endif; ?>
        </form>

        <div class="workspace-result-heading">
            <p><?= $filters ? count($visibleCourses) . ' จาก ' : '' ?><?= count($courses) ?> หลักสูตร</p>
        </div>
        <?php if (!$visibleCourses): ?>
            <p class="workspace-empty"><?= $filters ? 'ไม่พบหลักสูตรที่ตรงกับคำค้นหาหรือตัวกรอง' : 'ยังไม่มีหลักสูตร เริ่มได้จากปุ่มเพิ่มหลักสูตรด้านบน' ?></p>
        <?php else: ?>
            <ul class="workspace-course-list">
                <?php foreach ($visibleCourses as $course):
                    $id = (int) $course['id'];
                    $cover = public_upload_url($course['cover_url']);
                    $isPublished = (int) $course['is_published'] === 1;
                    $deleteMessage = 'ยืนยันการลบหลักสูตร ' . $course['title'] . '? ข้อมูลบทเรียน ข้อสอบ ความคืบหน้าผู้เรียน และเกียรติบัตรของหลักสูตรนี้จะถูกลบด้วย';
                    $deleteMessageJson = json_encode($deleteMessage, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                    ?>
                    <li class="workspace-course" aria-labelledby="workspace-course-<?= $id ?>">
                        <div class="workspace-course-main">
                            <div class="workspace-course-cover">
                                <?php if ($cover !== ''): ?>
                                    <img src="<?= e($cover) ?>" alt="" width="120" height="68" loading="lazy" decoding="async" referrerpolicy="no-referrer">
                                <?php else: ?><?= admin_workspace_icon('book') ?><?php endif; ?>
                            </div>
                            <div class="workspace-course-name">
                                <h3 id="workspace-course-<?= $id ?>"><a href="course_form.php?id=<?= $id ?>"><?= e($course['title']) ?></a></h3>
                                <p><?= e(course_category_label($course['category'])) ?> · <?= e(course_access_label($course['access_mode'])) ?></p>
                                <?php if (isset($tambonAreas[(int) ($course['tambon_id'] ?? 0)])): ?>
                                    <p><?= e($tambonAreas[(int) $course['tambon_id']]) ?></p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <form method="post" class="workspace-publication">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="action" value="toggle_course_publish">
                            <input type="hidden" name="course_id" value="<?= $id ?>">
                            <input type="hidden" name="is_published" value="<?= $isPublished ? '0' : '1' ?>">
                            <button class="workspace-publish-switch" type="submit" role="switch" aria-checked="<?= $isPublished ? 'true' : 'false' ?>"
                                aria-label="<?= e('การเผยแพร่หลักสูตร ' . $course['title']) ?>">
                                <span class="workspace-switch-track" aria-hidden="true"></span>
                                <span aria-hidden="true"><?= $isPublished ? 'เผยแพร่แล้ว' : 'ยังไม่เผยแพร่' ?></span>
                            </button>
                        </form>

                        <ul class="workspace-course-counts">
                            <li><?= (int) $course['curriculum_count'] ?> รายการ</li>
                            <li><?= (int) $course['lesson_count'] ?> บทเรียน</li>
                            <li><?= (int) $course['quiz_set_count'] ?> ชุดข้อสอบ</li>
                            <li><a href="attempts.php?course_id=<?= $id ?>&amp;audience=all"><?= (int) $course['learner_count'] ?> ผู้เรียน <span aria-hidden="true">↗</span></a></li>
                        </ul>

                        <div class="workspace-course-actions" role="group" aria-label="<?= e('จัดการหลักสูตร ' . $course['title']) ?>">
                            <a class="workspace-action is-edit" href="course_form.php?id=<?= $id ?>" aria-label="<?= e('แก้ไขหลักสูตร ' . $course['title']) ?>"><?= admin_workspace_icon('edit') ?> แก้ไข</a>
                            <a class="workspace-action is-order" href="lessons.php?course_id=<?= $id ?>" aria-label="<?= e('จัดลำดับบทเรียน ' . $course['title']) ?>"><?= admin_workspace_icon('list') ?> จัดลำดับ</a>
                            <a class="workspace-action is-quiz" href="questions.php?course_id=<?= $id ?>" aria-label="<?= e('จัดการข้อสอบ ' . $course['title']) ?>"><?= admin_workspace_icon('quiz') ?> ข้อสอบ</a>
                            <a class="workspace-action is-award" href="certificate_settings.php?course_id=<?= $id ?>" aria-label="<?= e('ตั้งค่าเกียรติบัตร ' . $course['title']) ?>"><?= admin_workspace_icon('award') ?> เกียรติบัตร</a>
                            <button class="workspace-action is-share" type="button" data-course-share data-course-title="<?= e($course['title']) ?>"
                                data-course-url="<?= e(course_share_url($id)) ?>" data-course-published="<?= $isPublished ? '1' : '0' ?>"
                                aria-label="<?= e('แชร์หลักสูตร ' . $course['title']) ?>">
                                <?= admin_workspace_icon('share') ?> แชร์
                            </button>
                            <details class="workspace-more">
                                <summary class="workspace-action" aria-label="<?= e('ตัวเลือกเพิ่มเติมของหลักสูตร ' . $course['title']) ?>"><?= admin_workspace_icon('more') ?> เพิ่มเติม</summary>
                                <form method="post" onsubmit="return confirm(<?= e($deleteMessageJson ?: '""') ?>)">
                                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                    <input type="hidden" name="action" value="delete_course">
                                    <input type="hidden" name="course_id" value="<?= $id ?>">
                                    <button class="workspace-action is-danger" type="submit" aria-label="<?= e('ลบหลักสูตร ' . $course['title']) ?>"><?= admin_workspace_icon('trash') ?> ลบหลักสูตร</button>
                                </form>
                            </details>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</section>
<dialog id="course-share-dialog" class="course-share-dialog" closedby="any" aria-labelledby="course-share-title" aria-describedby="course-share-description">
    <div class="course-share-dialog__header">
        <div>
            <h2 id="course-share-title">แชร์หลักสูตร</h2>
        </div>
        <button type="button" class="course-share-dialog__close" data-course-share-close aria-label="ปิดหน้าต่างแชร์หลักสูตร">×</button>
    </div>
    <div class="course-share-dialog__body">
        <p id="course-share-description">ผู้เรียนเปิดลิงก์หรือสแกน QR Code แล้วจะเข้าสู่หลักสูตรนี้โดยตรง</p>
        <div id="course-share-publish-note" class="course-share-dialog__notice" hidden role="note">
            หลักสูตรนี้ยังปิดเผยแพร่ ผู้เรียนจะเปิดลิงก์ได้หลังจากเปิดสถานะเผยแพร่แล้ว
        </div>
        <div class="course-share-dialog__content">
            <div class="course-share-dialog__link">
                <label for="course-share-url">ลิงก์หลักสูตร</label>
                <input id="course-share-url" type="text" readonly>
                <div class="course-share-dialog__actions">
                    <button type="button" class="course-share-primary" id="copy-course-share">คัดลอกลิงก์</button>
                    <button type="button" class="course-share-secondary" id="native-course-share">แชร์ลิงก์</button>
                    <a class="course-share-secondary" id="open-course-share" href="#" target="_blank" rel="noopener noreferrer">เปิดหน้าหลักสูตร ↗</a>
                </div>
                <p id="course-share-status" class="course-share-dialog__status" role="status" aria-live="polite"></p>
            </div>
            <div class="course-share-dialog__qr">
                <div id="course-share-qr" role="img" aria-label="QR Code สำหรับหลักสูตร"></div>
                <button type="button" id="download-course-qr">ดาวน์โหลด QR Code</button>
            </div>
        </div>
    </div>
</dialog>
<script src="<?= e(app_base_url()) ?>/assets/vendor/qrcode-1.0.0.min.js"></script>
<script>
(() => {
    const dialog = document.getElementById('course-share-dialog');
    const title = document.getElementById('course-share-title');
    const urlInput = document.getElementById('course-share-url');
    const qrContainer = document.getElementById('course-share-qr');
    const status = document.getElementById('course-share-status');
    const publishNote = document.getElementById('course-share-publish-note');
    const copyButton = document.getElementById('copy-course-share');
    const shareButton = document.getElementById('native-course-share');
    const openLink = document.getElementById('open-course-share');
    const downloadButton = document.getElementById('download-course-qr');
    const closeButton = dialog?.querySelector('[data-course-share-close]');
    if (!dialog || !title || !urlInput || !qrContainer || !status || !publishNote || !copyButton || !shareButton || !openLink || !downloadButton || !closeButton) return;

    let courseTitle = '';
    let triggerButton = null;

    const setStatus = (message, isError = false) => {
        status.textContent = message;
        status.classList.toggle('is-error', isError);
    };

    const copyShareUrl = async () => {
        try {
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(urlInput.value);
            } else {
                urlInput.focus();
                urlInput.select();
                if (!document.execCommand('copy')) throw new Error('copy failed');
            }
            setStatus('คัดลอกลิงก์แล้ว พร้อมส่งให้ผู้เรียนได้ทันที');
        } catch (error) {
            setStatus('คัดลอกอัตโนมัติไม่ได้ กรุณาเลือกลิงก์แล้วคัดลอกด้วยตนเอง', true);
        }
    };

    document.querySelectorAll('[data-course-share]').forEach((button) => {
        button.addEventListener('click', () => {
            triggerButton = button;
            courseTitle = button.dataset.courseTitle || 'หลักสูตร';
            const shareUrl = button.dataset.courseUrl || '';
            title.textContent = `แชร์หลักสูตร “${courseTitle}”`;
            urlInput.value = shareUrl;
            openLink.href = shareUrl;
            publishNote.hidden = button.dataset.coursePublished === '1';
            status.textContent = '';
            status.classList.remove('is-error');
            qrContainer.replaceChildren();
            downloadButton.disabled = false;

            if (typeof QRCode === 'function') {
                new QRCode(qrContainer, {
                    text: shareUrl,
                    width: 184,
                    height: 184,
                    colorDark: '#083344',
                    colorLight: '#ffffff',
                    correctLevel: QRCode.CorrectLevel.H,
                });
            } else {
                qrContainer.textContent = 'ไม่สามารถสร้าง QR Code ได้';
                downloadButton.disabled = true;
                setStatus('ยังคัดลอกลิงก์ไปแชร์ได้ตามปกติ แต่ไม่สามารถสร้าง QR Code ในขณะนี้', true);
            }

            shareButton.hidden = typeof navigator.share !== 'function';
            dialog.showModal();
            closeButton.focus();
        });
    });

    copyButton.addEventListener('click', copyShareUrl);
    shareButton.addEventListener('click', async () => {
        try {
            await navigator.share({ title: courseTitle, text: `เข้าเรียนหลักสูตร ${courseTitle}`, url: urlInput.value });
            setStatus('เปิดเมนูแชร์แล้ว');
        } catch (error) {
            if (error?.name !== 'AbortError') {
                await copyShareUrl();
            }
        }
    });
    downloadButton.addEventListener('click', () => {
        const canvas = qrContainer.querySelector('canvas');
        const image = qrContainer.querySelector('img');
        const dataUrl = canvas ? canvas.toDataURL('image/png') : (image ? image.src : '');
        if (!dataUrl) {
            setStatus('ยังไม่สามารถดาวน์โหลด QR Code ได้ กรุณาลองใหม่', true);
            return;
        }
        const link = document.createElement('a');
        link.href = dataUrl;
        link.download = `QR-${courseTitle.replace(/[\\/:*?"<>|]+/g, '-')}.png`;
        document.body.appendChild(link);
        link.click();
        link.remove();
        setStatus('ดาวน์โหลด QR Code แล้ว');
    });
    closeButton.addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) dialog.close();
    });
    dialog.addEventListener('close', () => {
        triggerButton?.focus();
        triggerButton = null;
    });
})();
</script>
<?php render_footer(); ?>
