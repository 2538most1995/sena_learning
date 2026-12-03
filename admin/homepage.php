<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/homepage.php';
require_admin();
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        require_valid_csrf_token();
        $action = is_string(post('action')) ? post('action') : '';
        $expectedDraft = filter_var(post('expected_draft'), FILTER_VALIDATE_INT);
        if ($expectedDraft === false) {
            throw new InvalidArgumentException('กรุณาเปิดตัวจัดการหน้าแรกอีกครั้ง');
        }
        $revision = homepage_commit($action, $expectedDraft, current_admin_user(), $_POST);
        flash(match ($action) {
            'draft' => 'บันทึกฉบับร่าง #' . $revision . ' แล้ว',
            'publish' => 'เผยแพร่หน้าแรกฉบับ #' . $revision . ' แล้ว',
            'rollback' => 'ย้อนกลับและเผยแพร่เป็นฉบับ #' . $revision . ' แล้ว',
        });
    } catch (PDOException $exception) {
        error_log('Homepage builder: ' . $exception->getMessage());
        flash('เชื่อมต่อฐานข้อมูลไม่สำเร็จ กรุณาลองใหม่', 'error');
    } catch (RuntimeException | InvalidArgumentException | DomainException $exception) {
        flash($exception->getMessage(), 'error');
    }
    redirect('homepage.php');
}

$state = homepage_editor_state();
$draft = $state['draft'];
$templates = homepage_templates();
$sections = homepage_sections();
$history = homepage_history(get_int('before'));
$hasOlder = count($history) > 12;
$history = array_slice($history, 0, 12);
$actions = ['initial' => 'ค่าเริ่มต้น', 'draft' => 'บันทึกฉบับร่าง', 'publish' => 'เผยแพร่', 'rollback' => 'เผยแพร่ย้อนหลัง'];
$assets = e(app_base_url()) . '/assets';
$csrf = e(csrf_token());
$previewQuery = http_build_query(['revision' => $state['draft_id']]);
render_header('ตัวจัดการหน้าแรก', 'admin');
?>
<link rel="stylesheet" href="<?= $assets ?>/css/homepage-utilities.css?v=<?= filemtime(__DIR__ . '/../assets/css/homepage-utilities.css') ?>">
<link rel="stylesheet" href="<?= $assets ?>/css/homepage-builder.css?v=<?= filemtime(__DIR__ . '/../assets/css/homepage-builder.css') ?>">
<section class="home-builder mx-auto w-full" aria-labelledby="builder-title">
    <div class="builder-heading">
        <div>
            <a class="builder-back" href="index.php">กลับไปหลังบ้าน</a>
            <h1 id="builder-title">ตัวจัดการหน้าแรก</h1>
            <p>เลือกเทมเพลตและจัดวางส่วนต่าง ๆ ของหน้าเรียน</p>
            <a class="builder-text-button builder-jump-preview" href="#builder-preview">ไปยังตัวอย่างหน้าเรียน</a>
        </div>
        <div class="builder-live">
            <div><span class="builder-live-dot" aria-hidden="true"></span> เผยแพร่แล้ว <strong>#<?= $state['published_id'] ?></strong></div>
            <p><?= e($templates[$state['published']['template']]['name']) ?></p>
            <a href="../index.php">เปิดหน้าเรียน</a>
        </div>
    </div>

    <div class="builder-grid">
        <form method="post" action="homepage.php" class="builder-editor" id="homepage-editor">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="expected_draft" value="<?= $state['draft_id'] ?>">
            <input type="hidden" name="order_for" value="<?= e($draft['template']) ?>">
            <fieldset class="builder-panel">
                <legend>เทมเพลตหน้าเรียน</legend>
                <div class="builder-template-grid">
                    <?php foreach ($templates as $id => $template): ?>
                        <label class="builder-template">
                            <input class="sr-only" type="radio" name="template" value="<?= e($id) ?>"
                                data-section-order="<?= e(implode(' ', $template['order'])) ?>" <?= $draft['template'] === $id ? 'checked' : '' ?>
                                aria-describedby="template-<?= e($id) ?>-description">
                            <span class="builder-thumbnail thumb-layout-<?= e($id) ?> thumb-nav-<?= e($template['nav']) ?>" aria-hidden="true">
                                <span class="builder-thumbnail-nav"><i></i><i></i><i></i></span>
                                <span class="builder-thumbnail-sections">
                                    <?php foreach ($template['order'] as $sectionId): ?><i class="thumb-section-<?= e($sectionId) ?>"></i><?php endforeach; ?>
                                </span>
                            </span>
                            <span class="builder-template-name"><?= e($template['name']) ?></span>
                            <span class="builder-template-description" id="template-<?= e($id) ?>-description"><?= e($template['description']) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>

            <fieldset class="builder-panel">
                <legend>ส่วนประกอบหน้าเรียน</legend>
                <p class="builder-hint">ลากเพื่อจัดลำดับ หรือใช้ปุ่มขึ้นและลง</p>
                <ol class="builder-sections" id="builder-sections">
                    <?php foreach ($draft['sections'] as $section):
                        $id = $section['id'];
                        $name = $sections[$id];
                        ?>
                        <li data-section="<?= e($id) ?>" data-label="<?= e($name) ?>">
                            <input type="hidden" name="section_order[]" value="<?= e($id) ?>">
                            <span class="builder-drag" aria-hidden="true" hidden>⠿</span>
                            <label><input type="checkbox" name="enabled[]" value="<?= e($id) ?>" <?= $section['enabled'] ? 'checked' : '' ?>> <?= e($name) ?></label>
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

            <fieldset class="builder-panel">
                <legend>รูปแบบและการ์ดหลักสูตร</legend>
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

            <div class="builder-save">
                <p id="builder-edit-status" role="status"><?= $state['draft_id'] === $state['published_id'] ? 'กำลังแก้ไขฉบับที่เผยแพร่' : 'กำลังแก้ไขฉบับร่าง #' . $state['draft_id'] ?></p>
                <button type="submit" class="builder-button" name="action" value="draft">บันทึกฉบับร่าง</button>
                <button type="submit" class="builder-button builder-primary" name="action" value="publish">เผยแพร่หน้าแรก</button>
            </div>
        </form>

        <section class="builder-preview" id="builder-preview" aria-labelledby="builder-preview-title">
            <div class="builder-preview-header">
                <h2 id="builder-preview-title">ตัวอย่างหน้าเรียน</h2>
                <button type="submit" class="builder-text-button" form="homepage-editor" formaction="homepage_preview.php"
                    formtarget="homepage-preview" id="builder-preview-submit">รีเฟรชตัวอย่าง</button>
            </div>
            <div class="builder-device-controls" role="group" aria-label="ขนาดหน้าจอตัวอย่าง" hidden>
                <button type="button" data-preview-width="1440" data-preview-height="900" aria-pressed="true">Desktop</button>
                <button type="button" data-preview-width="768" data-preview-height="900" aria-pressed="false">Tablet</button>
                <button type="button" data-preview-width="390" data-preview-height="760" aria-pressed="false">Mobile</button>
                <span id="builder-device-size">1440 px</span>
            </div>
            <div class="builder-preview-stage">
                <div class="builder-frame-box">
                    <iframe id="builder-preview-frame" name="homepage-preview" sandbox="allow-same-origin" title="ตัวอย่างเทมเพลตหน้าเรียน"
                        src="homepage_preview.php?<?= e($previewQuery) ?>" width="1440" height="900"></iframe>
                </div>
            </div>
        </section>

        <section class="builder-history" id="history" aria-labelledby="builder-history-title">
            <h2 id="builder-history-title">ประวัติการแก้ไข</h2>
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
