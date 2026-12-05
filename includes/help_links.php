<?php
declare(strict_types=1);

const SENA_DEVELOPER_CREDIT = 'นายวุฒิพล กำมา (ครูโมส)';

function help_url(array $query = []): string
{
    return app_base_url() . '/help.php' . ($query ? '?' . http_build_query($query) : '');
}

function help_icon(string $name): string
{
    $shape = match ($name) {
        'account' => '<circle cx="12" cy="8" r="3.5"/><path d="M5 21v-2a7 7 0 0 1 14 0v2"/>',
        'book' => '<path d="M12 6v14M3 4h4a5 5 0 0 1 5 4 5 5 0 0 1 5-4h4v14h-4a5 5 0 0 0-5 2 5 5 0 0 0-5-2H3z"/>',
        'play' => '<circle cx="12" cy="12" r="9"/><path d="m10 8 6 4-6 4z"/>',
        'award' => '<circle cx="12" cy="9" r="5"/><path d="m9 13-2 8 5-3 5 3-2-8"/>',
        'search' => '<circle cx="10.5" cy="10.5" r="5.5"/><path d="m15 15 5 5"/>',
        'download' => '<path d="M12 3v12m-4-4 4 4 4-4M4 16v4a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-4"/>',
        'arrow' => '<path d="M4 12h15m-6-6 6 6-6 6"/>',
        'chevron' => '<path d="m6 9 6 6 6-6"/>',
        default => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 0 1 5 0c0 1.8-2.5 2.1-2.5 4m0 4h.01"/>',
    };
    return '<svg class="hc-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $shape . '</svg>';
}

function help_load_view_assets(bool $scripts = false): void
{
    static $cssLoaded = false;
    static $jsLoaded = false;
    $base = app_base_url();
    if (!$cssLoaded) {
        $cssLoaded = true;
        ?>
        <link rel="stylesheet" href="<?= e($base) ?>/assets/css/help-center.css?v=<?= filemtime(__DIR__ . '/../assets/css/help-center.css') ?>">
        <?php
    }
    if ($scripts && !$jsLoaded) {
        $jsLoaded = true;
        ?>
        <script defer src="<?= e($base) ?>/assets/js/help-center.js?v=<?= filemtime(__DIR__ . '/../assets/js/help-center.js') ?>"></script>
        <?php
    }
}

function help_learning_steps(): array
{
    return [
        ['account', 'เลือกวิธีเข้าเรียน', 'นักศึกษาเข้าจากแท็บนักศึกษา ศกร. ประชาชนทั่วไปใช้บัญชีที่สมัครไว้ ส่วนหลักสูตรสาธารณะบางหลักสูตรให้กรอกชื่อก่อนเริ่มเรียน'],
        ['book', 'ค้นหาและเลือกหลักสูตร', 'เลือกหลักสูตรจากคลัง หรือค้นหาด้วยชื่อและกรองตามหมวดหมู่ จากนั้นกดเริ่มเรียนหรือเรียนต่อ'],
        ['play', 'เรียนและทำแบบทดสอบตามลำดับ', 'อ่านสื่อ ดูวิดีโอ และตอบคำถามตามรายการที่จัดไว้ ทำรายการที่จำเป็นให้ครบเพื่อเปิดขั้นถัดไป'],
        ['award', 'ดูผลและรับเกียรติบัตร', 'เปิดสรุปผลการเรียน เมื่อผ่านเกณฑ์ให้เปิดเกียรติบัตรเพื่อบันทึกเป็น PNG หรือ PDF'],
    ];
}

function render_help_tour(bool $autoStart = false): void
{
    $steps = help_learning_steps();
    ?>
    <dialog class="hc-tour" id="help-learning-tour" closedby="any" data-help-tour<?= $autoStart ? ' data-help-tour-auto' : '' ?>
            aria-labelledby="help-tour-title-1" aria-describedby="help-tour-description-1">
        <div class="hc-tour-body">
            <header class="hc-tour-header">
                <strong>แนะนำการใช้งาน SENA Learning</strong>
                <button type="button" class="hc-button hc-button-plain" data-tour-skip>ข้าม</button>
            </header>
            <div class="hc-tour-meta">
                <p class="hc-tour-progress" data-tour-progress aria-live="polite">ขั้นตอน 1 / <?= count($steps) ?></p>
                <div class="hc-tour-dots" aria-hidden="true">
                    <?php foreach ($steps as $index => $_): ?>
                        <span data-tour-dot<?= $index === 0 ? ' class="is-active"' : '' ?>></span>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php foreach ($steps as $index => [$icon, $title, $description]): ?>
                <section data-tour-step<?= $index === 0 ? '' : ' hidden' ?>>
                    <span class="hc-step-icon"><?= help_icon($icon) ?></span>
                    <h2 id="help-tour-title-<?= $index + 1 ?>" tabindex="-1"><?= e($title) ?></h2>
                    <p id="help-tour-description-<?= $index + 1 ?>"><?= e($description) ?></p>
                </section>
            <?php endforeach; ?>
            <div class="hc-tour-actions">
                <button type="button" class="hc-button hc-button-outline" data-tour-back disabled>ย้อนกลับ</button>
                <a class="hc-text-link hc-tour-help-link" href="<?= e(help_url()) ?>">เปิดศูนย์ช่วยเหลือ</a>
                <button type="button" class="hc-button" data-tour-next>ถัดไป</button>
            </div>
        </div>
    </dialog>
    <?php
}

function help_context_for_route(bool $isAdminArea, ?array $user): ?array
{
    $page = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if ($isAdminArea) {
        return match ($page) {
            'index.php' => ['admin-dashboard', 'รวมทางลัดจัดการหลักสูตร ค้นหา เผยแพร่ แชร์ลิงก์ และดาวน์โหลด QR Code'],
            'course_form.php' => ($user['role'] ?? '') === 'tambon_admin'
                ? ['tambon-course-drafts', 'กรอกข้อมูลหลักสูตรและภาพปกในพื้นที่ตำบลที่ได้รับมอบหมายเพื่อส่งตรวจ']
                : ['admin-course', 'ตั้งค่าข้อมูลหลักสูตร ภาพปก เกณฑ์ผ่าน การเข้าเรียน และการเผยแพร่'],
            'tambon_courses.php' => ['tambon-course-drafts', 'จัดการฉบับร่างหลักสูตรในพื้นที่ตำบลที่ได้รับมอบหมาย'],
            'lessons.php' => ['admin-curriculum', 'จัดลำดับส่วน บทเรียน สื่อ วิดีโอ Google Drive ชุดข้อสอบ และเงื่อนไขต้องเรียนก่อน'],
            'questions.php' => ['admin-quiz-library', 'สร้างชุดข้อสอบกลาง นำเข้าคำถามจาก Excel/JSON และแชร์ลิงก์แบบทดสอบสาธารณะ'],
            'homepage.php' => ['admin-homepage', 'เลือกเทมเพลต จัดลำดับส่วน ปรับสีและฟอนต์ ทดลองหลายขนาดหน้าจอ และเผยแพร่'],
            'attempts.php', 'attempt_review.php' => ['admin-results', 'ค้นหาและกรองผู้เรียน ตรวจคะแนน สถานะ คำตอบรายข้อ และเกียรติบัตร'],
            'certificate_settings.php' => ['admin-certificates', 'จัดพื้นหลัง ตราสัญลักษณ์ ลายเซ็น ข้อความ และคัดลอกตำแหน่งเกียรติบัตรก่อนส่งออก'],
            'users.php' => ['admin-users', 'จัดการบัญชีผู้เรียน ตั้งรหัสผ่าน และมอบหรือถอนสิทธิ์ผู้ดูแลเว็บไซต์และผู้ดูแลตำบล'],
            'help_center.php' => ['admin-help-cms', 'เพิ่มและแก้ไขหมวดหมู่ บทความ FAQ สื่อแนบ กลุ่มสิทธิ์ และตรวจประวัติการแก้ไข'],
            default => null,
        };
    }

    return match ($page) {
        'start.php', 'lesson.php', 'quiz.php' => ['study-lessons', 'ดูวิธีเรียนตามลำดับ การดูวิดีโอให้จบ และการส่งชุดข้อสอบ'],
        'result.php', 'certificate.php', 'certificate_view.php' => ['learner-results', 'ดูวิธีตรวจผลการเรียนและบันทึกเกียรติบัตรเป็น PNG หรือ PDF'],
        'profile.php' => ['learner-profile', 'ดูวิธีตรวจข้อมูลบัญชีและเปลี่ยนรหัสผ่านสำหรับประชาชนทั่วไป'],
        'shared_quiz.php' => ['public-quiz', 'ดูวิธีเข้าทำแบบทดสอบจากลิงก์แชร์และเปิดเกียรติบัตร'],
        default => null,
    };
}

function render_help_context(string $slug, string $description): void
{
    ?>
    <aside class="hc-context hc-no-print" aria-label="คู่มือเฉพาะเมนู">
        <details data-hc-popover>
            <summary><?= help_icon('help') ?> <span>คู่มือหน้านี้</span> <?= help_icon('chevron') ?></summary>
            <div class="hc-context-popover">
                <p><?= e($description) ?></p>
                <a href="<?= e(help_url(['article' => $slug])) ?>">อ่านคู่มือเฉพาะเมนู <?= help_icon('arrow') ?></a>
            </div>
        </details>
    </aside>
    <?php
}

function render_help_tooltip(string $label, string $text, string $articleSlug = '', string $articleLabel = 'อ่านคู่มือเพิ่มเติม'): void
{
    ?>
    <details class="hc-tooltip" data-hc-popover>
        <summary aria-label="<?= e('คำอธิบายเพิ่มเติม: ' . $label) ?>" title="<?= e($label) ?>">
            <?= help_icon('help') ?>
        </summary>
        <div class="hc-tooltip-body" role="note">
            <strong><?= e($label) ?></strong>
            <p><?= e($text) ?></p>
            <?php if ($articleSlug !== ''): ?>
                <a href="<?= e(help_url(['article' => $articleSlug])) ?>"><?= e($articleLabel) ?> <?= help_icon('arrow') ?></a>
            <?php endif; ?>
        </div>
    </details>
    <?php
}
