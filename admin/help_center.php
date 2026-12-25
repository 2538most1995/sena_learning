<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/help_center.php';

require_admin();
ensure_help_center_tables();

$admin = current_admin_user();
$base = app_base_url();
$tab = ($_GET['tab'] ?? '') === 'categories' ? 'categories' : 'entries';
$selectedId = max(0, get_int('id'));
$creating = ($_GET['new'] ?? '') === '1';
$formError = '';
$submitted = null;

function help_cms_url(array $query = []): string
{
    return app_base_url() . '/admin/help_center.php' . ($query ? '?' . http_build_query($query) : '');
}

function help_cms_input(array $input, string $field, string $default = ''): string
{
    $value = $input[$field] ?? $default;
    return is_string($value) || is_int($value) ? (string) $value : $default;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfValid = false;
    $action = help_cms_input($_POST, 'action');
    $tab = in_array($action, ['save_category', 'delete_category'], true) ? 'categories' : 'entries';
    $selectedId = max(0, (int) help_cms_input($_POST, 'id'));
    $version = (int) help_cms_input($_POST, 'version');
    $actorId = (int) $admin['id'];
    try {
        if ($_POST === []) {
            throw new RuntimeException('ระบบไม่ได้รับข้อมูลฟอร์ม กรุณาตรวจสอบขนาดไฟล์แล้วลองใหม่');
        }
        require_valid_csrf_token();
        $csrfValid = true;
        switch ($action) {
            case 'save_category':
                $selectedId = help_save_category($selectedId, $_POST, $actorId);
                flash('บันทึกหมวดหมู่แล้ว');
                break;
            case 'save_entry':
                $selectedId = help_save_entry($selectedId, $_POST, $actorId, $_FILES);
                flash('บันทึกคู่มือหรือคำถามแล้ว');
                break;
            case 'delete_category':
                help_delete_category($selectedId, $version, $actorId);
                $selectedId = 0;
                flash('ลบหมวดหมู่แล้ว');
                break;
            case 'delete_entry':
                help_delete_entry($selectedId, $version, $actorId);
                $selectedId = 0;
                flash('ลบคู่มือหรือคำถามแล้ว');
                break;
            default:
                throw new InvalidArgumentException('ไม่พบคำสั่งที่ต้องการ');
        }
        redirect($selectedId > 0 ? help_cms_url(['tab' => $tab, 'id' => $selectedId]) . '#help-cms-editor' : help_cms_url(['tab' => $tab]));
    } catch (PDOException $exception) {
        error_log('Help Center CMS: ' . $exception->getMessage());
        http_response_code(500);
        $formError = 'บันทึกข้อมูลไม่สำเร็จ กรุณาลองอีกครั้ง';
    } catch (RuntimeException | InvalidArgumentException | DomainException $exception) {
        http_response_code($csrfValid || $_POST === [] ? 422 : 403);
        $formError = $exception->getMessage();
    }

    if ($csrfValid && in_array($action, ['save_category', 'save_entry'], true)) {
        $submitted = $_POST;
        $creating = $selectedId === 0;
    }
}

$search = mb_substr(trim(help_cms_input($_GET, 'q')), 0, 150);
$categoryId = max(0, (int) help_cms_input($_GET, 'category'));
$kind = help_cms_input($_GET, 'kind');
$kind = in_array($kind, ['article', 'faq'], true) ? $kind : '';
$page = $tab === 'entries' ? (filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1) : 1;
$categories = help_categories($admin, true);
$categoriesById = array_column($categories, null, 'id');
$audiences = help_audiences();
$statuses = ['draft' => 'ฉบับร่าง', 'published' => 'เผยแพร่แล้ว'];
$kinds = ['article' => 'บทความ', 'faq' => 'คำถามที่พบบ่อย'];
if ($tab === 'categories') {
    $records = array_filter($categories, static fn (array $row): bool =>
        $search === '' || mb_stripos($row['title'] . ' ' . ($row['description'] ?? ''), $search) !== false);
    $hasNextPage = false;
} else {
    $entryPage = help_entry_page($admin, $search, $categoryId, $kind, $page, true);
    $records = $entryPage['rows'];
    $hasNextPage = $entryPage['has_next'];
}
$selected = $selectedId > 0
    ? ($tab === 'categories' ? ($categoriesById[$selectedId] ?? null) : help_entry($selectedId, $admin, true))
    : null;

if ($selectedId > 0 && !$selected && $formError === '') {
    http_response_code(404);
    $formError = 'ไม่พบรายการที่เลือก';
}

$default = [
    'id' => 0, 'version' => 0, 'title' => '', 'slug' => '', 'description' => '', 'summary' => '',
    'audience' => 'public', 'status' => 'draft', 'sort_order' => 100,
    'category_id' => (int) ($categories[0]['id'] ?? 0), 'kind' => $kind ?: 'article',
    'body_html' => '', 'video_url' => '',
];
$editor = array_replace($default, $selected ?? []);
if ($submitted !== null) {
    foreach (array_diff(array_keys($default), ['id', 'body_html']) as $field) {
        $editor[$field] = help_cms_input($submitted, $field, (string) $editor[$field]);
    }
    $body = help_cms_input($submitted, 'body_html');
    if (strlen($body) <= 180000 && mb_check_encoding($body, 'UTF-8')) {
        $editor['body_html'] = help_sanitize_html($body);
    }
}

$editing = $creating || $selected !== null;
$assets = $selected && $tab === 'entries' ? help_assets($selectedId, $admin, true) : [];
$entityKind = $tab === 'categories' ? 'category' : 'entry';
$history = $selected ? help_revisions($entityKind, $selectedId) : [];
$revisionVersion = filter_input(INPUT_GET, 'revision', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$snapshot = in_array($revisionVersion, array_map('intval', array_column($history, 'version')), true)
    ? help_revision_snapshot($entityKind, $selectedId, $revisionVersion)
    : [];
$recent = !$editing ? help_recent_revisions(12) : [];
$historyActions = [
    'create' => 'สร้าง', 'update' => 'ปรับปรุง', 'publish' => 'เผยแพร่',
    'unpublish' => 'นำกลับเป็นฉบับร่าง', 'delete' => 'ลบ', 'seed' => 'เพิ่มคู่มือเริ่มต้น',
];
$filters = ['tab' => $tab] + array_filter(['q' => $search, 'category' => $categoryId, 'kind' => $kind], static fn (string|int $value): bool => $value !== '' && $value !== 0);
$listQuery = $filters + ($page > 1 ? ['page' => $page] : []);
$tabLabel = $tab === 'categories' ? 'หมวดหมู่' : 'บทความและ FAQ';
$canCreate = $tab === 'categories' || $categories !== [];

render_header('จัดการศูนย์ช่วยเหลือ', 'admin', '', [
    'head_html' => '<link rel="stylesheet" href="' . e($base) . '/assets/css/help-center-admin.css?v=' . filemtime(__DIR__ . '/../assets/css/help-center-admin.css') . '">',
]);
?>
<section class="help-cms" aria-labelledby="help-cms-title">
    <header class="help-cms-hero">
        <div>
            <a class="help-cms-back" href="<?= e($base) ?>/admin/index.php">← กลับหลังบ้าน</a>
            <h1 id="help-cms-title">จัดการศูนย์ช่วยเหลือ</h1>
            <p>จัดทำคู่มือและคำถามที่พบบ่อยสำหรับผู้เรียน ครู และผู้ดูแลระบบ</p>
        </div>
        <a class="help-cms-button is-light" href="<?= e($base) ?>/help.php"><?= admin_workspace_icon('book') ?> เปิดศูนย์ช่วยเหลือ</a>
    </header>

    <nav class="help-cms-tabs" aria-label="ส่วนจัดการศูนย์ช่วยเหลือ">
        <a href="<?= e(help_cms_url(['tab' => 'entries'])) ?>"<?= $tab === 'entries' ? ' aria-current="page"' : '' ?>><?= admin_workspace_icon('book') ?> บทความและ FAQ</a>
        <a href="<?= e(help_cms_url(['tab' => 'categories'])) ?>"<?= $tab === 'categories' ? ' aria-current="page"' : '' ?>><?= admin_workspace_icon('layers') ?> หมวดหมู่</a>
    </nav>

    <?php if ($formError !== ''): ?>
        <p class="help-cms-error" id="help-cms-error" role="alert"><?= e($formError) ?></p>
    <?php endif; ?>

    <div class="help-cms-workspace">
        <aside class="help-cms-panel help-cms-list-panel" aria-labelledby="help-cms-list-title">
            <div class="help-cms-panel-head">
                <h2 id="help-cms-list-title"><?= e($tabLabel) ?></h2>
                <?php if ($canCreate): ?>
                    <a class="help-cms-button" href="<?= e(help_cms_url($listQuery + ['new' => 1])) ?>#help-cms-editor"><?= admin_workspace_icon('plus') ?> เพิ่ม<?= $tab === 'categories' ? 'หมวดหมู่' : 'เนื้อหา' ?></a>
                <?php endif; ?>
            </div>
            <form class="help-cms-filter" method="get" action="<?= e(help_cms_url()) ?>">
                <input type="hidden" name="tab" value="<?= e($tab) ?>">
                <label for="help-cms-search">ค้นหา<?= e($tabLabel) ?></label>
                <div class="help-cms-search">
                    <input id="help-cms-search" name="q" type="search" maxlength="150" value="<?= e($search) ?>" placeholder="ค้นหาตามชื่อหรือเนื้อหา">
                    <button class="help-cms-button is-outline" type="submit"><?= admin_workspace_icon('search') ?><span class="sr-only">ค้นหา</span></button>
                </div>
                <?php if ($tab === 'entries'): ?>
                    <div class="help-cms-filter-grid">
                        <label>หมวดหมู่
                            <select name="category">
                                <option value="0">ทุกหมวดหมู่</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?= (int) $category['id'] ?>"<?= $categoryId === (int) $category['id'] ? ' selected' : '' ?>><?= e($category['title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label>ชนิดเนื้อหา
                            <select name="kind">
                                <option value="">ทุกชนิด</option>
                                <?php foreach ($kinds as $value => $label): ?>
                                    <option value="<?= e($value) ?>"<?= $kind === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </div>
                <?php endif; ?>
                <div class="help-cms-filter-summary">
                    <span><?= count($records) ?> รายการ<?= $tab === 'entries' ? ' ในหน้านี้' : '' ?></span>
                    <?php if (count($listQuery) > 1): ?>
                        <a href="<?= e(help_cms_url(['tab' => $tab])) ?>">ล้างตัวกรอง</a>
                    <?php endif; ?>
                </div>
            </form>
            <?php if ($records): ?>
                <ul class="help-cms-records">
                    <?php foreach ($records as $record): ?>
                        <li>
                            <a class="help-cms-record" href="<?= e(help_cms_url($listQuery + ['id' => (int) $record['id']])) ?>#help-cms-editor"<?= $selectedId === (int) $record['id'] ? ' aria-current="true"' : '' ?>>
                                <strong><?= e($record['title']) ?></strong>
                                <?php if ($tab === 'entries'): ?>
                                    <small><?= e($kinds[$record['kind']]) ?> · <?= e($record['category_title']) ?></small>
                                <?php endif; ?>
                                <span class="help-cms-record-meta">
                                    <span class="help-cms-status<?= $record['status'] === 'published' ? ' is-published' : '' ?>"><?= e($statuses[$record['status']]) ?></span>
                                    <span>ลำดับ <?= (int) $record['sort_order'] ?></span>
                                </span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="help-cms-empty-text"><?= $search !== '' || $categoryId || $kind !== '' ? 'ไม่พบรายการตามตัวกรอง' : 'ยังไม่มีรายการในส่วนนี้' ?></p>
            <?php endif; ?>
            <?php if ($page > 1 || $hasNextPage): ?>
                <nav class="help-cms-panel-head" aria-label="เปลี่ยนหน้ารายการเนื้อหา">
                    <?php if ($page > 1): ?>
                        <a class="help-cms-button is-outline" rel="prev" href="<?= e(help_cms_url($filters + ['page' => $page - 1])) ?>">ก่อนหน้า</a>
                    <?php endif; ?>
                    <span aria-current="page">หน้า <?= $page ?></span>
                    <?php if ($hasNextPage): ?>
                        <a class="help-cms-button is-outline" rel="next" href="<?= e(help_cms_url($filters + ['page' => $page + 1])) ?>">ถัดไป</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        </aside>

        <div class="help-cms-main" id="help-cms-editor">
            <?php if (!$editing): ?>
                <div class="help-cms-panel help-cms-empty">
                    <div class="help-cms-empty-icon"><?= admin_workspace_icon($tab === 'categories' ? 'layers' : 'book') ?></div>
                    <h2><?= $canCreate ? 'เลือกรายการที่ต้องการแก้ไข' : 'สร้างหมวดหมู่ก่อนเพิ่มเนื้อหา' ?></h2>
                    <p><?= $canCreate ? 'ค้นหาจากรายการ หรือเพิ่มเนื้อหาใหม่จากปุ่มด้านบน' : 'หมวดหมู่ใช้จัดระเบียบคู่มือและกำหนดกลุ่มผู้อ่าน' ?></p>
                    <?php if (!$canCreate): ?>
                        <a class="help-cms-button" href="<?= e(help_cms_url(['tab' => 'categories', 'new' => 1])) ?>#help-cms-editor"><?= admin_workspace_icon('plus') ?> เพิ่มหมวดหมู่</a>
                    <?php endif; ?>
                </div>
                <?php if ($recent): ?>
                    <section class="help-cms-panel help-cms-history" aria-labelledby="help-cms-recent-title">
                        <h2 id="help-cms-recent-title"><?= admin_workspace_icon('history') ?> การเปลี่ยนแปลงล่าสุด</h2>
                        <ol>
                            <?php foreach ($recent as $revision):
                                $label = help_cms_input($revision, 'title', 'รายการศูนย์ช่วยเหลือ');
                                $revisionTab = $revision['entity_kind'] === 'category' ? 'categories' : 'entries';
                                ?>
                                <li class="help-cms-recent-row">
                                    <?php if ($revision['action'] === 'delete'): ?>
                                        <strong><?= e($label) ?></strong>
                                    <?php else: ?>
                                        <a href="<?= e(help_cms_url(['tab' => $revisionTab, 'id' => (int) $revision['entity_id']])) ?>#help-cms-editor"><?= e($label) ?></a>
                                    <?php endif; ?>
                                    <span><?= e($historyActions[$revision['action']] ?? $revision['action']) ?> · <?= e($revision['actor_name'] ?: 'ระบบ') ?> · <?= e($revision['created_at']) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    </section>
                <?php endif; ?>
            <?php else: ?>
                <form class="help-cms-panel help-cms-form" method="post" enctype="multipart/form-data" action="<?= e(help_cms_url($listQuery)) ?>" aria-labelledby="help-cms-edit-title"<?= $formError !== '' ? ' aria-describedby="help-cms-error"' : '' ?>>
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="<?= $tab === 'categories' ? 'save_category' : 'save_entry' ?>">
                    <input type="hidden" name="id" value="<?= (int) $editor['id'] ?>">
                    <input type="hidden" name="version" value="<?= (int) $editor['version'] ?>">

                    <div class="help-cms-panel-head">
                        <div>
                            <h2 id="help-cms-edit-title"><?= $selected ? 'แก้ไข' : 'เพิ่ม' ?><?= $tab === 'categories' ? 'หมวดหมู่' : 'เนื้อหา' ?></h2>
                            <?php if ($selected): ?>
                                <p>ปรับปรุงล่าสุด <?= e((string) $selected['updated_at']) ?></p>
                            <?php endif; ?>
                        </div>
                        <?php if ($selected && $tab === 'entries'): ?>
                            <?php if ($selected['status'] === 'published'): ?>
                                <a class="help-cms-button is-outline" href="<?= e($base . '/help.php?' . http_build_query(['article' => $selected['slug']])) ?>">อ่านเนื้อหาที่เผยแพร่</a>
                            <?php else: ?>
                                <a class="help-cms-button is-outline" href="<?= e($base . '/help.php?' . http_build_query(['article' => $selected['slug'], 'preview' => 1])) ?>">ดูตัวอย่างฉบับร่าง</a>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>

                    <label for="help-cms-title-input"><?= $tab === 'categories' ? 'ชื่อหมวดหมู่' : 'ชื่อบทความหรือคำถาม' ?></label>
                    <input id="help-cms-title-input" name="title" required maxlength="<?= $tab === 'categories' ? 160 : 220 ?>" value="<?= e((string) $editor['title']) ?>">

                    <?php if ($tab === 'categories'): ?>
                        <label for="help-cms-description">คำอธิบายหมวดหมู่</label>
                        <textarea id="help-cms-description" name="description" rows="3" maxlength="1000"><?= e((string) $editor['description']) ?></textarea>
                    <?php else: ?>
                        <div class="help-cms-form-grid">
                            <label>ชนิดเนื้อหา
                                <select name="kind">
                                    <?php foreach ($kinds as $value => $label): ?>
                                        <option value="<?= e($value) ?>"<?= $editor['kind'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>หมวดหมู่
                                <select name="category_id" required aria-describedby="help-cms-category-help">
                                    <option value="">เลือกหมวดหมู่</option>
                                    <?php foreach ($categories as $category): ?>
                                        <option value="<?= (int) $category['id'] ?>"<?= (int) $editor['category_id'] === (int) $category['id'] ? ' selected' : '' ?>><?= e($category['title'] . ' · ' . $statuses[$category['status']]) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        </div>
                        <p id="help-cms-category-help" class="help-cms-hint">ผู้อ่านจะเห็นเฉพาะรายการที่เผยแพร่แล้วในหมวดหมู่ที่ตนเข้าถึงได้</p>

                        <label for="help-cms-summary">เนื้อหาโดยย่อ</label>
                        <textarea id="help-cms-summary" name="summary" rows="2" maxlength="1000"><?= e((string) $editor['summary']) ?></textarea>

                        <div class="help-cms-editor" data-help-editor>
                            <label id="help-cms-body-label" for="help-cms-body">เนื้อหาคู่มือหรือคำตอบ</label>
                            <p id="help-cms-body-help" class="help-cms-hint">ใส่หัวข้อและลำดับขั้นเพื่อให้อ่านง่าย</p>
                            <textarea id="help-cms-body" name="body_html" rows="10" required aria-describedby="help-cms-body-help"><?= e((string) $editor['body_html']) ?></textarea>
                            <div class="help-cms-rich" data-help-rich hidden>
                                <div class="help-cms-toolbar" role="group" aria-label="จัดรูปแบบเนื้อหา">
                                    <button type="button" data-command="bold" aria-pressed="false"><strong>ตัวหนา</strong></button>
                                    <button type="button" data-command="italic" aria-pressed="false"><em>ตัวเอียง</em></button>
                                    <button type="button" data-command="underline" aria-pressed="false"><u>ขีดเส้นใต้</u></button>
                                    <button type="button" data-command="formatBlock" data-value="h2">หัวข้อ</button>
                                    <button type="button" data-command="formatBlock" data-value="h3">หัวข้อย่อย</button>
                                    <button type="button" data-command="formatBlock" data-value="p">ย่อหน้า</button>
                                    <button type="button" data-command="formatBlock" data-value="blockquote">หมายเหตุ</button>
                                    <button type="button" data-command="insertUnorderedList" aria-pressed="false">รายการ</button>
                                    <button type="button" data-command="insertOrderedList" aria-pressed="false">ลำดับขั้น</button>
                                    <button type="button" data-command="createLink">แทรกลิงก์</button>
                                </div>
                                <div class="help-cms-editable" data-help-editable contenteditable="true" role="textbox" aria-multiline="true" aria-required="true" aria-labelledby="help-cms-body-label" aria-describedby="help-cms-body-help help-cms-editor-message"><?= $editor['body_html'] ?></div>
                                <p class="help-cms-editor-message" id="help-cms-editor-message" data-help-editor-message role="status" hidden></p>
                            </div>
                        </div>

                        <fieldset class="help-cms-fieldset">
                            <legend><?= admin_workspace_icon('layers') ?> สื่อประกอบ</legend>
                            <label for="help-cms-video">ลิงก์วิดีโอ</label>
                            <input id="help-cms-video" name="video_url" type="url" maxlength="2048" placeholder="https://…" value="<?= e((string) $editor['video_url']) ?>" aria-describedby="help-cms-video-help">
                            <p class="help-cms-hint" id="help-cms-video-help">วางลิงก์ YouTube หรือ Google Drive ที่ผู้อ่านมีสิทธิ์เปิด</p>
                            <div class="help-cms-form-grid">
                                <div class="help-cms-upload" data-help-image>
                                    <label for="help-cms-image">อัปโหลดภาพ</label>
                                    <input id="help-cms-image" name="image_file" type="file" accept="image/png,image/jpeg,image/webp" aria-describedby="help-cms-image-help">
                                    <p id="help-cms-image-help" class="help-cms-hint">PNG, JPG หรือ WEBP ไม่เกิน 2 MB พร้อมคำอธิบายภาพ ใช้ภาพตัวอย่างที่ไม่มีข้อมูลผู้เรียนจริง</p>
                                    <img class="help-cms-new-image" data-help-image-preview alt="ตัวอย่างรูปภาพที่เลือก" hidden>
                                    <label for="help-cms-image-alt">ข้อความอธิบายภาพ</label>
                                    <input id="help-cms-image-alt" name="image_alt" maxlength="200" value="<?= e(help_cms_input($submitted ?? [], 'image_alt')) ?>" placeholder="เช่น ตำแหน่งปุ่มเริ่มเรียน">
                                </div>
                                <div class="help-cms-upload">
                                    <label for="help-cms-attachment">อัปโหลดเอกสารแนบ</label>
                                    <input id="help-cms-attachment" name="attachment_file" type="file" accept=".pdf,application/pdf" aria-describedby="help-cms-file-help">
                                    <p id="help-cms-file-help" class="help-cms-hint">ไฟล์ PDF ไม่เกิน 4 MB สำหรับให้ผู้อ่านดาวน์โหลด</p>
                                    <label for="help-cms-attachment-label">ชื่อเอกสารที่แสดง</label>
                                    <input id="help-cms-attachment-label" name="attachment_label" maxlength="200" value="<?= e(help_cms_input($submitted ?? [], 'attachment_label')) ?>" placeholder="เช่น ตัวอย่างแบบฟอร์ม">
                                </div>
                            </div>
                            <?php if ($assets): ?>
                                <ul class="help-cms-assets" aria-label="สื่อที่บันทึกไว้">
                                    <?php foreach ($assets as $asset):
                                        $assetUrl = $base . '/help_asset.php?' . http_build_query(['id' => (int) $asset['id'], 'preview' => 1]);
                                        ?>
                                        <li>
                                            <?php if ($asset['kind'] === 'image'): ?>
                                                <img src="<?= e($assetUrl) ?>" alt="<?= e($asset['label']) ?>" width="80" height="56" loading="lazy">
                                            <?php endif; ?>
                                            <a href="<?= e($assetUrl) ?>"><?= e($asset['label'] ?: $asset['file_name']) ?></a>
                                            <label><input type="checkbox" name="remove_asset_ids[]" value="<?= (int) $asset['id'] ?>"<?= in_array((string) $asset['id'], (array) ($submitted['remove_asset_ids'] ?? []), true) ? ' checked' : '' ?>> นำออกเมื่อบันทึก</label>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </fieldset>
                    <?php endif; ?>

                    <fieldset class="help-cms-fieldset">
                        <legend><?= admin_workspace_icon('publish') ?> การแสดงผล</legend>
                        <div class="help-cms-form-grid is-metadata">
                            <label>กลุ่มผู้อ่าน
                                <select name="audience" aria-describedby="help-cms-audience-help">
                                    <?php foreach ($audiences as $value => $label): ?>
                                        <option value="<?= e($value) ?>"<?= $editor['audience'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>สถานะ
                                <select name="status">
                                    <?php foreach ($statuses as $value => $label): ?>
                                        <option value="<?= e($value) ?>"<?= $editor['status'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>ลำดับ
                                <input name="sort_order" type="number" min="0" max="999999" required value="<?= e((string) $editor['sort_order']) ?>" aria-describedby="help-cms-order-help">
                            </label>
                        </div>
                        <p class="help-cms-hint" id="help-cms-audience-help">เลือกสิทธิ์ให้ตรงกับกลุ่มผู้อ่าน ระบบจะตรวจทั้งสิทธิ์ของหมวดหมู่และของเนื้อหา</p>
                        <p class="help-cms-hint" id="help-cms-order-help">ระบบแสดงลำดับเลขน้อยก่อน เช่น 10, 20, 30</p>
                        <label for="help-cms-slug">ชื่อสำหรับลิงก์</label>
                        <input id="help-cms-slug" name="slug" maxlength="100" value="<?= e((string) $editor['slug']) ?>" pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="เช่น how-to-start" spellcheck="false" aria-describedby="help-cms-slug-help"<?= $selected ? ' readonly' : '' ?>>
                        <p class="help-cms-hint" id="help-cms-slug-help"><?= $selected ? 'ใช้ชื่อเดิมเพื่อให้ลิงก์ที่แชร์ไว้เปิดได้' : 'ใช้อักษรอังกฤษพิมพ์เล็ก ตัวเลข และขีดกลาง หรือเว้นว่างให้ระบบสร้างให้' ?></p>
                    </fieldset>

                    <div class="help-cms-actions">
                        <button class="help-cms-button" type="submit"><?= admin_workspace_icon('save') ?> บันทึก<?= $tab === 'categories' ? 'หมวดหมู่' : 'เนื้อหา' ?></button>
                        <a class="help-cms-button is-outline" href="<?= e(help_cms_url($listQuery)) ?>">กลับรายการ</a>
                    </div>
                </form>

                <?php if ($selected): ?>
                    <section class="help-cms-panel help-cms-history" aria-labelledby="help-cms-history-title">
                        <h2 id="help-cms-history-title"><?= admin_workspace_icon('history') ?> ประวัติการแก้ไข</h2>
                        <?php if ($history): ?>
                            <ol>
                                <?php foreach ($history as $revision):
                                    $version = (int) $revision['version'];
                                    $opened = $version === $revisionVersion && $snapshot !== [];
                                    ?>
                                    <li>
                                        <details<?= $opened ? ' open' : '' ?>>
                                            <summary>
                                                <strong>ฉบับ <?= $version ?> · <?= e($historyActions[$revision['action']] ?? $revision['action']) ?></strong>
                                                <span><?= e((string) $revision['created_at']) ?> · <?= e($revision['actor_name'] ?: 'ระบบ') ?></span>
                                            </summary>
                                            <?php if ($opened): ?>
                                                <dl>
                                                    <dt>ชื่อ</dt><dd><?= e(help_cms_input($snapshot, 'title', (string) $selected['title'])) ?></dd>
                                                    <dt>สถานะ</dt><dd><?= e($statuses[$snapshot['status'] ?? ''] ?? help_cms_input($snapshot, 'status', '—')) ?></dd>
                                                    <dt>กลุ่มผู้อ่าน</dt><dd><?= e($audiences[$snapshot['audience'] ?? ''] ?? '—') ?></dd>
                                                    <?php if (!empty($snapshot['body_html'])): ?>
                                                        <dt>เนื้อหา</dt><dd><?= e(trim(strip_tags((string) $snapshot['body_html']))) ?></dd>
                                                    <?php endif; ?>
                                                </dl>
                                            <?php else: ?>
                                                <a class="help-cms-button is-outline" href="<?= e(help_cms_url($listQuery + ['id' => $selectedId, 'revision' => $version])) ?>#help-cms-history-title">อ่านรายละเอียดฉบับ <?= $version ?></a>
                                            <?php endif; ?>
                                        </details>
                                    </li>
                                <?php endforeach; ?>
                            </ol>
                        <?php else: ?>
                            <p class="help-cms-hint">ยังไม่มีประวัติการแก้ไข</p>
                        <?php endif; ?>
                    </section>

                    <details class="help-cms-panel help-cms-delete">
                        <summary><?= admin_workspace_icon('trash') ?> ลบ<?= $tab === 'categories' ? 'หมวดหมู่' : 'เนื้อหา' ?>นี้</summary>
                        <form method="post" action="<?= e(help_cms_url($listQuery)) ?>" data-disable-on-submit>
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="id" value="<?= (int) $selected['id'] ?>">
                            <input type="hidden" name="version" value="<?= (int) $selected['version'] ?>">
                            <input type="hidden" name="action" value="<?= $tab === 'categories' ? 'delete_category' : 'delete_entry' ?>">
                            <p>ยืนยันการลบ “<?= e($selected['title']) ?>” ออกจากศูนย์ช่วยเหลือ</p>
                            <button class="help-cms-button is-danger" type="submit">ยืนยันการลบ</button>
                        </form>
                    </details>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</section>
<script src="<?= e($base) ?>/assets/js/help-center-editor.js?v=<?= filemtime(__DIR__ . '/../assets/js/help-center-editor.js') ?>" defer></script>
<?php render_footer(); ?>
