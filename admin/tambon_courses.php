<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';

$manager = require_course_manager();
if ($manager['role'] === 'admin') {
    redirect('index.php');
}
$areaId = (int) $manager['tambon_id'];
$areas = tambon_areas();
$stmt = db()->prepare(
    'SELECT id, title, category, cover_url, is_published FROM courses WHERE tambon_id = ? ORDER BY is_published, updated_at DESC, id DESC'
);
$stmt->execute([$areaId]);
$courses = $stmt->fetchAll();

render_header('หลักสูตรตำบล', 'admin');
?>
<section class="admin-workspace tambon-workspace" aria-labelledby="tambon-title">
    <header class="workspace-heading">
        <div>
            <h1 id="tambon-title">หลักสูตรในพื้นที่ <?= e($areas[$areaId]) ?></h1>
            <p>เตรียมชื่อ คำอธิบาย หมวดหมู่ และภาพปก เพื่อให้ผู้ดูแลเว็บไซต์ตรวจและเผยแพร่</p>
        </div>
        <a class="workspace-button workspace-primary" href="course_form.php"><?= admin_workspace_icon('plus') ?> สร้างฉบับร่าง</a>
    </header>
    <div class="workspace-directory">
        <div class="workspace-directory-heading">
            <h2>หลักสูตรในความรับผิดชอบ</h2>
            <p><?= count($courses) ?> หลักสูตร</p>
        </div>
        <?php if (!$courses): ?>
            <p class="workspace-empty">ยังไม่มีหลักสูตรในตำบลนี้</p>
        <?php else: ?>
            <ul class="workspace-course-list">
                <?php foreach ($courses as $course): ?>
                    <?php $isPublished = (int) $course['is_published'] === 1; ?>
                    <li class="workspace-course">
                        <div class="workspace-course-main">
                            <div class="workspace-course-cover">
                                <?php if (!empty($course['cover_url'])): ?>
                                    <img src="<?= e(public_upload_url($course['cover_url'])) ?>" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer">
                                <?php else: ?><?= admin_workspace_icon('book') ?><?php endif; ?>
                            </div>
                            <div class="workspace-course-name">
                                <h3><?= e($course['title']) ?></h3>
                                <p><?= e(course_category_label($course['category'])) ?> · <?= $isPublished ? 'เผยแพร่แล้ว' : 'ฉบับร่าง' ?></p>
                            </div>
                        </div>
                        <div class="workspace-course-actions">
                            <?php if ($isPublished): ?>
                                <a class="workspace-action" href="../start.php?course_id=<?= (int) $course['id'] ?>"><?= admin_workspace_icon('book') ?> ดูหลักสูตร</a>
                            <?php else: ?>
                                <a class="workspace-action is-edit" href="course_form.php?id=<?= (int) $course['id'] ?>"><?= admin_workspace_icon('edit') ?> แก้ไขฉบับร่าง</a>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</section>
<?php render_footer(); ?>
