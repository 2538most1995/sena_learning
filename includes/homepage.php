<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

function homepage_sections(): array
{
    return [
        'welcome' => 'ต้อนรับ',
        'resume' => 'เรียนต่อ',
        'stats' => 'สถิติการเรียน',
        'progress' => 'ความคืบหน้า',
        'library' => 'คลังหลักสูตร',
        'certificates' => 'เกียรติบัตร',
        'categories' => 'หมวดหมู่',
    ];
}

function homepage_templates(): array
{
    $layouts = [
        'dashboard' => ['Learning Dashboard', 'ภาพรวมการเรียนและหลักสูตรในหน้าเดียว', 'top', 'cover', 'welcome resume stats progress categories certificates library'],
        'marketplace' => ['Course Marketplace', 'ค้นหาหลักสูตรก่อน แล้วเลือกดูข้อมูลการเรียนของตนเอง', 'inline', 'cover', 'welcome library categories resume stats progress certificates'],
        'workspace' => ['Study Workspace', 'แถบนำทางด้านข้างพร้อมแผงเรียนต่อและความคืบหน้า', 'rail', 'horizontal', 'welcome resume progress library stats certificates categories'],
        'focus' => ['Focus Learning', 'เริ่มจากบทเรียนล่าสุดในคอลัมน์เดียว', 'minimal', 'horizontal', 'resume welcome progress library stats certificates categories'],
        'explorer' => ['Learning Explorer', 'สำรวจจากหมวดหมู่ผ่านเมนูแบบช่องและการ์ดขนาดใหญ่', 'tiles', 'cover', 'welcome categories library resume progress stats certificates'],
        'progress' => ['Personal Progress', 'แผงติดตามความคืบหน้าและสถิติการเรียนอยู่ส่วนบน', 'rail', 'compact', 'welcome progress stats resume certificates library categories'],
        'academic' => ['Academic Portal', 'หน้ารวมหลักสูตรแบบสารบัญพร้อมเมนูสองชั้น', 'stacked', 'horizontal', 'welcome stats categories library resume progress certificates'],
        'featured' => ['Featured Learning', 'ให้พื้นที่กับหลักสูตรแรกของคลัง พร้อมรายการหลักสูตรด้านข้าง', 'featured', 'cover', 'welcome library resume stats categories progress certificates'],
        'mobile' => ['Mobile First', 'รายการคอลัมน์เดียวและเมนูด้านล่างทุกขนาดหน้าจอ', 'dock', 'horizontal', 'welcome resume library stats progress certificates categories'],
        'certificates' => ['Certificate Hub', 'แสดงเกียรติบัตรก่อน พร้อมสถิติและคลังหลักสูตรแบบย่อ', 'tiles', 'compact', 'welcome certificates stats progress resume library categories'],
        'quick' => ['Quick Access', 'ทางลัดอยู่ด้านบนและคลังหลักสูตรแบบแถวเปิดดูได้เร็ว', 'shortcuts', 'compact', 'welcome library resume stats progress certificates categories'],
        'accessible' => ['Accessible Learning', 'คอลัมน์กว้าง ตัวอักษรอ่านง่าย และตัวควบคุมขนาดใหญ่', 'expanded', 'horizontal', 'welcome library categories resume progress stats certificates'],
        'categories' => ['Category Discovery', 'หมวดหมู่หลักอยู่ในแผงด้านข้างคู่กับคลังหลักสูตร', 'rail', 'cover', 'welcome categories library stats resume progress certificates'],
        'compact' => ['Compact Campus', 'รวมสถิติและการ์ดขนาดย่อไว้ในตารางหลายคอลัมน์', 'stacked', 'compact', 'welcome stats library resume progress categories certificates'],
        'journey' => ['Learning Journey', 'นำทางตามลำดับจากเรียนต่อไปจนถึงรับเกียรติบัตร', 'steps', 'horizontal', 'welcome resume progress stats library certificates categories'],
    ];

    $templates = [];
    foreach ($layouts as $id => [$name, $description, $nav, $card, $order]) {
        $templates[$id] = ['name' => $name, 'description' => $description, 'nav' => $nav, 'card' => $card, 'order' => explode(' ', $order)];
    }

    return $templates;
}

function homepage_theme_options(): array
{
    return [
        'font' => ['anuphan' => 'Anuphan', 'noto' => 'Noto Sans Thai', 'system' => 'ฟอนต์ระบบ'],
        'spacing' => ['compact' => 'กระชับ', 'balanced' => 'มาตรฐาน', 'roomy' => 'โปร่ง'],
        'pattern' => ['plain' => 'เรียบ', 'soft' => 'ไล่โทน', 'grid' => 'ลายตาราง'],
    ];
}

function homepage_card_options(): array
{
    return ['template' => 'ตามเทมเพลต', 'cover' => 'ภาพปกด้านบน', 'horizontal' => 'ภาพปกด้านข้าง', 'compact' => 'รายการแบบย่อ'];
}

function homepage_default_settings(string $template = 'dashboard'): array
{
    $templates = homepage_templates();
    $template = isset($templates[$template]) ? $template : 'dashboard';

    return [
        'template' => $template,
        'sections' => array_map(static fn (string $id): array => ['id' => $id, 'enabled' => true], $templates[$template]['order']),
        'theme' => ['primary' => '#0b6b60', 'background' => '#f5f9f7', 'font' => 'anuphan', 'radius' => 16, 'spacing' => 'balanced', 'pattern' => 'plain'],
        'card' => 'template',
    ];
}

function homepage_clean_settings(array $settings): array
{
    $template = is_string($settings['template'] ?? null) ? $settings['template'] : 'dashboard';
    $clean = homepage_default_settings($template);

    $enabledById = [];
    foreach ((array) ($settings['sections'] ?? []) as $section) {
        $id = is_array($section) ? ($section['id'] ?? null) : null;
        if (is_string($id) && isset(homepage_sections()[$id]) && !array_key_exists($id, $enabledById)) {
            $enabledById[$id] = (bool) ($section['enabled'] ?? true);
        }
    }
    foreach ($clean['sections'] as $section) {
        $enabledById[$section['id']] ??= true;
    }
    $clean['sections'] = [];
    foreach ($enabledById as $id => $enabled) {
        $clean['sections'][] = ['id' => $id, 'enabled' => $enabled];
    }

    // Upgrade legacy default dashboard order so the overview trio sits above the course library.
    if (
        $template === 'dashboard'
        && array_column($clean['sections'], 'id') === ['welcome', 'resume', 'stats', 'library', 'progress', 'categories', 'certificates']
    ) {
        $clean['sections'] = array_map(
            static fn (string $id): array => ['id' => $id, 'enabled' => $enabledById[$id] ?? true],
            ['welcome', 'resume', 'stats', 'progress', 'categories', 'certificates', 'library']
        );
    }

    $theme = is_array($settings['theme'] ?? null) ? $settings['theme'] : [];
    foreach (['primary', 'background'] as $key) {
        if (is_string($theme[$key] ?? null) && preg_match('/^#[0-9A-Fa-f]{6}$/D', $theme[$key])) {
            $clean['theme'][$key] = strtolower($theme[$key]);
        }
    }
    foreach (homepage_theme_options() as $key => $options) {
        if (is_string($theme[$key] ?? null) && isset($options[$theme[$key]])) {
            $clean['theme'][$key] = $theme[$key];
        }
    }
    $radius = $theme['radius'] ?? null;
    if (is_scalar($radius) && filter_var($radius, FILTER_VALIDATE_INT) !== false) {
        $clean['theme']['radius'] = max(0, min(32, (int) $radius));
    }
    if (is_string($settings['card'] ?? null) && isset(homepage_card_options()[$settings['card']])) {
        $clean['card'] = $settings['card'];
    }

    return $clean;
}

function homepage_settings_from_form(array $form): array
{
    $template = $form['template'] ?? null;
    $templates = homepage_templates();
    if (!is_string($template) || !isset($templates[$template])) {
        throw new InvalidArgumentException('กรุณาเลือกเทมเพลตที่มีในระบบ');
    }
    $order = ($form['order_for'] ?? null) === $template && is_array($form['section_order'] ?? null)
        ? $form['section_order']
        : $templates[$template]['order'];
    $enabled = is_array($form['enabled'] ?? null) ? $form['enabled'] : [];
    $sections = [];
    foreach ($order as $id) {
        if (is_string($id) && isset(homepage_sections()[$id])) {
            $sections[] = ['id' => $id, 'enabled' => in_array($id, $enabled, true)];
        }
    }

    return homepage_clean_settings([
        'template' => $template,
        'sections' => $sections,
        'theme' => $form['theme'] ?? [],
        'card' => $form['card'] ?? null,
    ]);
}

function homepage_decode_settings(string $json): array
{
    $settings = json_decode($json, true);
    return is_array($settings) ? homepage_clean_settings($settings) : homepage_default_settings();
}

function ensure_homepage_tables(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }

    db()->exec("CREATE TABLE IF NOT EXISTS homepage_revisions (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        settings JSON NOT NULL,
        action ENUM('initial','draft','publish','rollback') NOT NULL,
        editor_user_id INT UNSIGNED NULL,
        editor_name VARCHAR(255) NULL,
        source_revision_id BIGINT UNSIGNED NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    db()->exec("CREATE TABLE IF NOT EXISTS homepage_state (
        id TINYINT UNSIGNED PRIMARY KEY,
        draft_id BIGINT UNSIGNED NULL,
        published_id BIGINT UNSIGNED NULL,
        CONSTRAINT homepage_draft_fk FOREIGN KEY (draft_id) REFERENCES homepage_revisions(id),
        CONSTRAINT homepage_published_fk FOREIGN KEY (published_id) REFERENCES homepage_revisions(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

function homepage_published_settings(): array
{
    try {
        $json = db()->query('SELECT r.settings FROM homepage_state s JOIN homepage_revisions r ON r.id = s.published_id WHERE s.id = 1')->fetchColumn();
        return $json === false ? homepage_default_settings() : homepage_decode_settings((string) $json);
    } catch (PDOException $exception) {
        // Existing installations can render the default before any editor opens the builder.
        if ($exception->getCode() !== '42S02') {
            throw $exception;
        }
        return homepage_default_settings();
    }
}

function homepage_editor_state(): array
{
    ensure_homepage_tables();
    $pdo = db();
    $state = $pdo->query('SELECT draft_id, published_id FROM homepage_state WHERE id = 1')->fetch();
    if (!$state) {
        $pdo->beginTransaction();
        try {
            $pdo->exec('INSERT IGNORE INTO homepage_state (id) VALUES (1)');
            $state = $pdo->query('SELECT draft_id, published_id FROM homepage_state WHERE id = 1 FOR UPDATE')->fetch();
            if ($state['published_id'] === null) {
                $revision = homepage_insert_revision(homepage_default_settings(), 'initial');
                $pdo->prepare('UPDATE homepage_state SET draft_id = ?, published_id = ? WHERE id = 1')->execute([$revision, $revision]);
                $state = ['draft_id' => $revision, 'published_id' => $revision];
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    $stmt = $pdo->prepare('SELECT id, settings FROM homepage_revisions WHERE id IN (?, ?)');
    $stmt->execute([$state['draft_id'], $state['published_id']]);
    $versions = $stmt->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    return ['draft_id' => (int) $state['draft_id'], 'published_id' => (int) $state['published_id'],
        'draft' => homepage_decode_settings($versions[$state['draft_id']]['settings']),
        'published' => homepage_decode_settings($versions[$state['published_id']]['settings'])];
}

function homepage_insert_revision(array $settings, string $action, ?array $editor = null, ?int $source = null): int
{
    $pdo = db();
    $stmt = $pdo->prepare('INSERT INTO homepage_revisions (settings, action, editor_user_id, editor_name, source_revision_id) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([
        json_encode(homepage_clean_settings($settings), JSON_THROW_ON_ERROR),
        $action,
        $editor['id'] ?? null,
        $editor['display_name'] ?? null,
        $source,
    ]);
    return (int) $pdo->lastInsertId();
}

function homepage_commit(string $action, int $expectedDraft, array $editor, array $form): int
{
    if (!in_array($action, ['draft', 'publish', 'rollback'], true)) {
        throw new InvalidArgumentException('ไม่พบคำสั่งที่ต้องการ');
    }

    homepage_editor_state();
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $state = $pdo->query('SELECT draft_id, published_id FROM homepage_state WHERE id = 1 FOR UPDATE')->fetch();
        if ((int) $state['draft_id'] !== $expectedDraft) {
            throw new DomainException('มีการแก้ไขหน้าแรกจากอีกหน้าต่าง กรุณาตรวจฉบับล่าสุดก่อนบันทึกอีกครั้ง');
        }
        $source = null;
        if ($action === 'rollback') {
            $source = filter_var($form['revision_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $stmt = $pdo->prepare("SELECT settings FROM homepage_revisions WHERE id = ? AND action IN ('initial', 'publish', 'rollback')");
            $stmt->execute([$source]);
            $settings = $stmt->fetchColumn();
            if ($settings === false || (int) $state['published_id'] === $source) {
                throw new DomainException('เลือกฉบับที่เคยเผยแพร่และต่างจากฉบับปัจจุบัน');
            }
            $settings = homepage_decode_settings((string) $settings);
        } else {
            $settings = homepage_settings_from_form($form);
        }
        $revision = homepage_insert_revision($settings, $action, $editor, $source);
        $published = $action === 'draft' ? (int) $state['published_id'] : $revision;
        $pdo->prepare('UPDATE homepage_state SET draft_id = ?, published_id = ? WHERE id = 1')->execute([$revision, $published]);
        $pdo->commit();
        return $revision;
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
}

function homepage_history(int $before = 0): array
{
    $sql = "SELECT id, settings, action, editor_name, source_revision_id, created_at FROM homepage_revisions";
    $stmt = db()->prepare($sql . ($before > 0 ? ' WHERE id < ?' : '') . ' ORDER BY id DESC LIMIT 13');
    $stmt->execute($before > 0 ? [$before] : []);
    return $stmt->fetchAll();
}
