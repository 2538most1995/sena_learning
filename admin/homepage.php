<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/homepage.php';
require_admin();
header('Cache-Control: no-store');

function builder_icon(string $name): string
{
    $path = match ($name) {
        'check' => '<path d="m5 12 4 4L19 6"/>',
        'external' => '<path d="M12 5H5v14h14v-7M13 5h6v6m0-6-9 9"/>',
        'focus' => '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="3"/>',
        'star' => '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9z"/>',
        'bolt' => '<path d="m13 2-8 12h6l-1 8 9-12h-6z"/>',
        'accessible' => '<circle cx="12" cy="4" r="1.5"/><path d="m4 8 8 1 8-1m-8 1v5m0 0-4 7m4-7 4 7"/>',
        'route' => '<circle cx="6" cy="6" r="2"/><circle cx="18" cy="18" r="2"/><path d="M8 6h8a3 3 0 0 1 0 6H8a3 3 0 0 0 0 6h8"/>',
        default => null,
    };
    if ($path === null) {
        return admin_workspace_icon(match ($name) {
            'grid' => 'layout', 'style' => 'paint', 'desktop' => 'monitor', 'mobile' => 'phone', 'draft' => 'save',
            default => $name,
        });
    }
    return '<svg class="builder-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $path . '</svg>';
}

$oldHomepage = pull_old_input('admin_homepage');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = is_string(post('action')) ? post('action') : '';
    try {
        require_valid_csrf_token();
        $expectedDraft = filter_var(post('expected_draft'), FILTER_VALIDATE_INT);
        if ($expectedDraft === false) {
            throw new InvalidArgumentException('กรุณาเปิดตัวจัดการหน้าแรกอีกครั้ง');
        }
        $revision = homepage_commit($action, $expectedDraft, current_admin_user(), $_POST);
        if (in_array($action, ['publish', 'rollback'], true)) {
            log_admin_action(
                'homepage.' . $action,
                'homepage_revision',
                $revision,
                ($action === 'publish' ? 'เผยแพร่หน้าแรกฉบับ #' : 'ย้อนกลับและเผยแพร่หน้าแรกฉบับ #') . $revision
            );
        }
        flash(match ($action) {
            'draft' => 'บันทึกฉบับร่าง #' . $revision . ' แล้ว',
            'publish' => 'เผยแพร่หน้าแรกฉบับ #' . $revision . ' แล้ว',
            'rollback' => 'ย้อนกลับและเผยแพร่เป็นฉบับ #' . $revision . ' แล้ว',
        });
    } catch (PDOException $exception) {
        app_log('homepage_builder', 'Database error', ['error' => $exception->getMessage()]);
        flash_old_input('admin_homepage', [
            'template' => (string) post('template', ''),
            'card' => (string) post('card', ''),
            'theme' => is_array(post('theme', [])) ? post('theme', []) : [],
        ]);
        flash('เชื่อมต่อฐานข้อมูลไม่สำเร็จ กรุณาลองใหม่', 'error');
    } catch (RuntimeException | InvalidArgumentException | DomainException $exception) {
        flash_old_input('admin_homepage', [
            'template' => (string) post('template', ''),
            'card' => (string) post('card', ''),
            'theme' => is_array(post('theme', [])) ? post('theme', []) : [],
        ]);
        flash($exception->getMessage(), 'error');
    }
    redirect('homepage.php');
}

$state = homepage_editor_state();
$draft = $state['draft'];
if (!empty($oldHomepage['template']) && array_key_exists((string) $oldHomepage['template'], homepage_templates())) {
    $draft['template'] = (string) $oldHomepage['template'];
}
if (!empty($oldHomepage['card']) && array_key_exists((string) $oldHomepage['card'], homepage_card_options())) {
    $draft['card'] = (string) $oldHomepage['card'];
}
if (!empty($oldHomepage['theme']) && is_array($oldHomepage['theme'])) {
    foreach (['primary', 'background', 'font', 'spacing', 'pattern', 'radius'] as $tk) {
        if (isset($oldHomepage['theme'][$tk]) && is_scalar($oldHomepage['theme'][$tk])) {
            $draft['theme'][$tk] = $tk === 'radius' ? (int) $oldHomepage['theme'][$tk] : (string) $oldHomepage['theme'][$tk];
        }
    }
}
$templates = homepage_templates();
$templateAppearance = [
    'dashboard' => ['chart', 'teal'], 'marketplace' => ['book', 'indigo'], 'workspace' => ['layers', 'sky'],
    'focus' => ['focus', 'indigo'], 'explorer' => ['grid', 'teal'], 'progress' => ['chart', 'sky'],
    'academic' => ['book', 'indigo'], 'featured' => ['star', 'amber'], 'mobile' => ['mobile', 'sky'],
    'certificates' => ['award', 'amber'], 'quick' => ['bolt', 'teal'], 'accessible' => ['accessible', 'indigo'],
    'categories' => ['grid', 'amber'], 'compact' => ['list', 'sky'], 'journey' => ['route', 'teal'],
];
$sections = homepage_sections();
$history = homepage_history(get_int('before'));
$hasOlder = count($history) > 12;
$history = array_slice($history, 0, 12);
$actions = ['initial' => 'ค่าเริ่มต้น', 'draft' => 'บันทึกฉบับร่าง', 'publish' => 'เผยแพร่', 'rollback' => 'เผยแพร่ย้อนหลัง'];
$assets = e(app_base_url()) . '/assets';
$csrf = e(csrf_token());
$previewQuery = http_build_query(['revision' => $state['draft_id']]);
render_header('ตัวจัดการหน้าแรก', 'admin', '', [
    'head_html' => '<link rel="stylesheet" href="' . $assets . '/css/homepage-builder.css?v=' . filemtime(__DIR__ . '/../assets/css/homepage-builder.css') . '">',
]);
?>
<section class="home-builder mx-auto w-full" aria-labelledby="builder-title">
    <div class="builder-heading">
        <div>
            <a class="builder-back" href="index.php">กลับไปหลังบ้าน</a>
            <h1 id="builder-title">ตัวจัดการหน้าแรก</h1>
            <p>เลือกเทมเพลตและจัดวางส่วนต่าง ๆ ของหน้าเรียน</p>
        </div>
        <aside class="builder-live" aria-label="หน้าเรียนที่เผยแพร่">
            <span class="builder-live-status"><?= builder_icon('check') ?> เผยแพร่แล้ว #<?= $state['published_id'] ?></span>
            <strong><?= e($templates[$state['published']['template']]['name']) ?></strong>
            <a class="builder-text-button" href="../index.php"><?= builder_icon('external') ?> เปิดหน้าเรียนจริง</a>
        </aside>
    </div>

    <nav class="builder-navigation" aria-label="เครื่องมือจัดการหน้าแรก">
        <a href="#builder-templates"><?= builder_icon('grid') ?> เทมเพลต</a>
        <a href="#builder-layout"><?= builder_icon('layers') ?> ส่วนประกอบ</a>
        <a href="#builder-style"><?= builder_icon('style') ?> รูปแบบ</a>
        <a href="#builder-preview"><?= builder_icon('desktop') ?> พรีวิว</a>
        <a href="#history"><?= builder_icon('history') ?> ประวัติ</a>
    </nav>

    <div class="builder-save">
        <div class="builder-save-state">
            <p id="builder-edit-status" role="status"><?= $state['draft_id'] === $state['published_id'] ? 'กำลังแก้ไขฉบับที่เผยแพร่' : 'กำลังแก้ไขฉบับร่าง #' . $state['draft_id'] ?></p>
            <p id="builder-publish-help">ปุ่มเผยแพร่จะนำค่าที่ตั้งอยู่ขึ้นหน้าเรียนทันที</p>
        </div>
        <button type="submit" class="builder-button" form="homepage-editor" name="action" value="draft"><?= builder_icon('draft') ?> บันทึกฉบับร่าง</button>
        <details class="builder-publish-confirm">
            <summary class="builder-button builder-primary" aria-describedby="builder-publish-help"><?= builder_icon('publish') ?> เผยแพร่หน้าแรก</summary>
            <div class="builder-publish-popover">
                <p>ยืนยันนำเทมเพลตและลำดับส่วนที่ตั้งไว้นี้ขึ้นหน้าเรียนจริงทันทีหรือไม่?</p>
                <button type="submit" class="builder-button builder-primary" form="homepage-editor" name="action" value="publish"><?= builder_icon('check') ?> ยืนยันเผยแพร่ทันที</button>
            </div>
        </details>
    </div>

    <div class="builder-grid">
        <form method="post" action="homepage.php" class="builder-editor" id="homepage-editor">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="expected_draft" value="<?= $state['draft_id'] ?>">
            <input type="hidden" name="order_for" value="<?= e($draft['template']) ?>">
            <fieldset class="builder-panel" id="builder-templates">
                <legend><?= builder_icon('grid') ?> เทมเพลตหน้าเรียน</legend>
                <div class="builder-template-grid">
                    <?php foreach ($templates as $id => $template):
                        [$icon, $tone] = $templateAppearance[$id] ?? ['grid', 'teal'];
                        ?>
                        <label class="builder-template" data-tone="<?= e($tone) ?>">
                            <input class="sr-only" type="radio" name="template" value="<?= e($id) ?>"
                                data-section-order="<?= e(implode(' ', $template['order'])) ?>" <?= $draft['template'] === $id ? 'checked' : '' ?>
                                aria-labelledby="template-<?= e($id) ?>-name" aria-describedby="template-<?= e($id) ?>-description">
                            <span class="builder-thumbnail thumb-layout-<?= e($id) ?> thumb-nav-<?= e($template['nav']) ?>" aria-hidden="true">
                                <span class="builder-thumbnail-nav"><i></i><i></i><i></i></span>
                                <span class="builder-thumbnail-sections">
                                    <?php foreach ($template['order'] as $sectionId): ?><i class="thumb-section-<?= e($sectionId) ?>"></i><?php endforeach; ?>
                                </span>
                            </span>
                            <span class="builder-template-selected" aria-hidden="true"><?= builder_icon('check') ?></span>
                            <span class="builder-template-name" id="template-<?= e($id) ?>-name"><?= builder_icon($icon) ?> <?= e($template['name']) ?></span>
                            <span class="builder-template-description" id="template-<?= e($id) ?>-description"><?= e($template['description']) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>

            <fieldset class="builder-panel" id="builder-layout">
                <legend><?= builder_icon('layers') ?> ส่วนประกอบหน้าเรียน</legend>
                <p class="builder-hint">ลากเพื่อจัดลำดับ หรือใช้ปุ่มขึ้นและลง</p>
                <ol class="builder-sections" id="builder-sections">
                    <?php foreach ($draft['sections'] as $section):
                        $id = $section['id'];
                        $name = $sections[$id];
                        ?>
                        <li data-section="<?= e($id) ?>" data-label="<?= e($name) ?>">
                            <input type="hidden" name="section_order[]" value="<?= e($id) ?>">
                            <span class="builder-drag" aria-hidden="true" hidden>⠿</span>
                            <label class="builder-section-switch">
                                <span><?= e($name) ?></span>
                                <input type="checkbox" role="switch" name="enabled[]" value="<?= e($id) ?>" <?= $section['enabled'] ? 'checked' : '' ?>>
                                <span class="builder-switch" aria-hidden="true">
                                    <span class="builder-switch-track"></span>
                                    <span class="builder-switch-on">แสดง</span><span class="builder-switch-off">ซ่อน</span>
                                </span>
                            </label>
                            <div class="builder-move" hidden>
                                <button type="button" data-move="-1" aria-label="ย้าย<?= e($name) ?>ขึ้น">↑</button>
                                <button type="button" data-move="1" aria-label="ย้าย<?= e($name) ?>ลง">↓</button>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <button type="button" class="builder-text-button" id="builder-reset-order" hidden>ใช้ลำดับของเทมเพลต</button>
                <p class="sr-only" id="section-announcement" role="status"></p>
            </fieldset>

            <fieldset class="builder-panel" id="builder-style">
                <legend><?= builder_icon('style') ?> รูปแบบและการ์ดหลักสูตร</legend>
                <div class="builder-theme">
                    <label>สีหลัก <input type="color" name="theme[primary]" value="<?= e($draft['theme']['primary']) ?>"></label>
                    <label>สีพื้นหลัง <input type="color" name="theme[background]" value="<?= e($draft['theme']['background']) ?>"></label>
                    <?php foreach (['font' => 'ฟอนต์', 'spacing' => 'ระยะห่าง', 'pattern' => 'ลายพื้นหลัง'] as $key => $label): ?>
                        <label><?= e($label) ?>
                            <select name="theme[<?= e($key) ?>]">
                                <?php foreach (homepage_theme_options()[$key] as $value => $name): ?>
                                    <option value="<?= e($value) ?>" <?= $draft['theme'][$key] === $value ? 'selected' : '' ?>><?= e($name) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    <?php endforeach; ?>
                    <label>ความโค้ง (px) <input type="number" min="0" max="32" name="theme[radius]" value="<?= (int) $draft['theme']['radius'] ?>" required></label>
                    <label class="builder-card-field">รูปแบบการ์ด
                        <select name="card">
                            <?php foreach (homepage_card_options() as $value => $label): ?>
                                <option value="<?= e($value) ?>" <?= $draft['card'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>
            </fieldset>

        </form>

        <section class="builder-preview" id="builder-preview" aria-labelledby="builder-preview-title">
            <div class="builder-preview-header">
                <h2 id="builder-preview-title"><?= builder_icon('desktop') ?> ตัวอย่างหน้าเรียน</h2>
                <button type="submit" class="builder-text-button" form="homepage-editor" formaction="homepage_preview.php"
                    formtarget="homepage-preview" id="builder-preview-submit"><?= builder_icon('refresh') ?> รีเฟรช</button>
            </div>
            <div class="builder-device-controls" role="group" aria-label="ขนาดหน้าจอตัวอย่าง" hidden>
                <button type="button" data-preview-width="1440" data-preview-height="900" aria-pressed="true"><?= builder_icon('desktop') ?> คอมพิวเตอร์</button>
                <button type="button" data-preview-width="768" data-preview-height="900" aria-pressed="false"><?= builder_icon('tablet') ?> แท็บเล็ต</button>
                <button type="button" data-preview-width="390" data-preview-height="760" aria-pressed="false"><?= builder_icon('mobile') ?> มือถือ</button>
            </div>
            <p class="builder-device-size" id="builder-device-size">1440 px</p>
            <div class="builder-preview-stage">
                <div class="builder-frame-box">
                    <iframe id="builder-preview-frame" name="homepage-preview" sandbox="allow-same-origin" title="ตัวอย่างเทมเพลตหน้าเรียน"
                        src="homepage_preview.php?<?= e($previewQuery) ?>" width="1440" height="900"></iframe>
                </div>
            </div>
        </section>

        <section class="builder-history" id="history" aria-labelledby="builder-history-title">
            <div class="flex items-center gap-2">
                <h2 id="builder-history-title"><?= builder_icon('history') ?> ประวัติการแก้ไข</h2>
                <?php render_help_tooltip('การบันทึกฉบับร่างและย้อนกลับ', 'บันทึกฉบับร่างเพื่อตรวจสอบบนหน้าจอคอมพิวเตอร์ แท็บเล็ต และมือถือก่อนเผยแพร่จริง และสามารถย้อนกลับไปเผยแพร่ฉบับก่อนหน้าได้ทุกเมื่อ', 'admin-homepage'); ?>
            </div>
            <p class="builder-hint">การย้อนกลับจะเผยแพร่ฉบับที่เลือกอีกครั้ง และเก็บฉบับเดิมไว้ในประวัติ</p>
            <ol class="builder-history-list">
                <?php foreach ($history as $revision):
                    $id = (int) $revision['id'];
                    $operation = $revision['action'];
                    $settings = homepage_decode_settings($revision['settings']);
                    ?>
                    <li>
                        <div>
                            <strong>#<?= $id ?> · <?= e($actions[$operation]) ?></strong>
                            <?php if ($id === $state['published_id']): ?><span class="builder-history-badge">เผยแพร่อยู่</span><?php endif; ?>
                            <?php if ($id === $state['draft_id'] && $id !== $state['published_id']): ?><span class="builder-history-badge">ฉบับร่างล่าสุด</span><?php endif; ?>
                            <p><?= e($templates[$settings['template']]['name']) ?><?= $revision['source_revision_id'] ? ' · จาก #' . (int) $revision['source_revision_id'] : '' ?></p>
                            <p><?= e(trim(($revision['editor_name'] ?? '') . ' · ' . $revision['created_at'], ' ·')) ?></p>
                        </div>
                        <div class="builder-history-actions">
                            <a href="homepage_preview.php?revision=<?= $id ?>" target="homepage-preview" class="builder-text-button builder-history-preview">ดูฉบับนี้</a>
                            <?php if ($operation !== 'draft' && $id !== $state['published_id']): ?>
                                <details>
                                    <summary class="builder-text-button">ย้อนกลับ</summary>
                                    <form method="post">
                                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                        <input type="hidden" name="expected_draft" value="<?= $state['draft_id'] ?>">
                                        <input type="hidden" name="revision_id" value="<?= $id ?>">
                                        <button type="submit" class="builder-button" name="action" value="rollback">เผยแพร่ฉบับ #<?= $id ?> อีกครั้ง</button>
                                    </form>
                                </details>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
            <div class="builder-history-pagination">
                <?php if (get_int('before') > 0): ?><a class="builder-text-button" href="homepage.php#history">กลับไปประวัติล่าสุด</a><?php endif; ?>
                <?php if ($hasOlder): ?><a class="builder-text-button" href="?before=<?= (int) end($history)['id'] ?>#history">ประวัติก่อนหน้า</a><?php endif; ?>
            </div>
        </section>
    </div>
</section>
<script defer src="<?= $assets ?>/js/homepage-builder.js?v=<?= filemtime(__DIR__ . '/../assets/js/homepage-builder.js') ?>"></script>
<?php render_footer(); ?>
