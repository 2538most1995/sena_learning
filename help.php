<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/help_center.php';

$user = current_user();
ensure_help_center_tables();
header('Cache-Control: private, no-store');
header('Referrer-Policy: same-origin');
header('X-Content-Type-Options: nosniff');

$base = app_base_url();
$article = $_GET['article'] ?? '';
$article = is_string($article) ? mb_substr(trim($article), 0, 100, 'UTF-8') : '';
$query = $_GET['q'] ?? '';
$query = is_string($query) ? mb_substr(trim($query), 0, 150, 'UTF-8') : '';
$categoryId = filter_input(INPUT_GET, 'category', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$kind = $_GET['type'] ?? '';
$kind = in_array($kind, ['article', 'faq'], true) ? $kind : '';
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
$isAdmin = ($user['role'] ?? '') === 'admin';
$preview = $isAdmin && ($_GET['preview'] ?? '') === '1';
$entry = $article !== '' ? help_entry_by_slug($article, $user, $preview) : null;
$notFound = $article !== '' && !$entry;
$print = $entry && ($_GET['print'] ?? '') === '1';
if ($notFound) {
    http_response_code(404);
}

$audienceGroups = [];
if ($entry) {
    $assets = help_assets((int) $entry['id'], $user, $preview);
    $video = help_video_embed_url((string) ($entry['video_url'] ?? ''));
    $updated = strtotime((string) $entry['updated_at']);
} elseif (!$notFound) {
    $categories = help_categories($user);
    $entryPage = help_entry_page($user, $query, $categoryId, $kind, $page);
    $entries = $entryPage['rows'];
    $listQuery = array_filter(['q' => $query, 'category' => $categoryId, 'type' => $kind], static fn (string|int $value): bool => $value !== '' && $value !== 0);
    $articles = array_filter($entries, static fn (array $item): bool => $item['kind'] === 'article');
    $faqs = array_filter($entries, static fn (array $item): bool => $item['kind'] === 'faq');
    $isOverview = $listQuery === [] && $page === 1;
    $groupDefs = [
        'learner' => ['สำหรับผู้เรียน (นักศึกษา ศกร. และประชาชนทั่วไป)', 'ขั้นตอนการเข้าสู่ระบบ เลือกหลักสูตร ทำแบบทดสอบ และรับเกียรติบัตร', ['public', 'student', 'general']],
        'tambon_admin' => ['สำหรับครู / ผู้ดูแลระดับตำบล', 'คู่มือการเตรียมหลักสูตรฉบับร่างในพื้นที่ตำบลที่ได้รับมอบหมาย', ['tambon_admin']],
        'admin' => ['สำหรับผู้ดูแลเว็บไซต์', 'คู่มือการจัดการหลักสูตร คลังข้อสอบ เกียรติบัตร หน้าแรก บัญชีผู้ใช้ และศูนย์ช่วยเหลือ', ['admin']],
    ];
    foreach ($groupDefs as $groupKey => [$groupTitle, $groupDesc, $groupAudiences]) {
        $groupCats = array_values(array_filter(
            $categories,
            static fn (array $cat): bool => in_array($cat['audience'], $groupAudiences, true)
        ));
        if ($groupCats) {
            $audienceGroups[$groupKey] = [
                'title' => $groupTitle,
                'description' => $groupDesc,
                'categories' => $groupCats,
            ];
        }
    }
}

$helpMetaDesc = $entry
    ? (trim((string) $entry['summary']) !== '' ? (string) $entry['summary'] : 'คู่มือการใช้งาน ' . (string) $entry['title'] . ' ของระบบ SENA Learning')
    : 'คู่มือการใช้งาน ขั้นตอนเข้าเรียน ทำแบบทดสอบ รับเกียรติบัตร และคำถามที่พบบ่อยของ SENA Learning สกร.ระดับอำเภอเสนา';
$helpCanonical = APP_URL . '/help.php' . ($entry ? '?article=' . rawurlencode((string) $entry['slug']) : '');
render_header($entry['title'] ?? 'วิธีใช้งานและศูนย์ช่วยเหลือ', 'help', $print ? 'hc-print-route' : '', [
    'meta_description' => $helpMetaDesc,
    'canonical' => $notFound ? '' : $helpCanonical,
    'noindex' => $notFound || $preview || $print,
    'skip_app_css' => true,
    'head_html' => '<script defer src="' . e($base) . '/assets/js/help-center.js?v=' . filemtime(__DIR__ . '/assets/js/help-center.js') . '"></script>',
]);
?>
<div class="hc-page">
    <div class="hc-shell">
        <nav class="hc-breadcrumb hc-no-print" aria-label="เส้นทางในศูนย์ช่วยเหลือ">
            <a href="<?= e($base) ?>/index.php">หน้าเรียน</a>
            <span aria-hidden="true">/</span>
            <?php if ($entry || $notFound): ?>
                <a href="<?= e(help_url()) ?>">ศูนย์ช่วยเหลือ</a>
                <?php if ($entry): ?>
                    <span aria-hidden="true">/</span>
                    <a href="<?= e(help_url(['category' => (int) $entry['category_id']])) ?>"><?= e($entry['category_title']) ?></a>
                <?php endif; ?>
            <?php else: ?>
                <span aria-current="page">ศูนย์ช่วยเหลือ</span>
            <?php endif; ?>
        </nav>

        <?php if ($notFound): ?>
            <section class="hc-sheet">
                <h1>ไม่พบคู่มือที่เปิดได้</h1>
                <p>กรุณาตรวจลิงก์หรือเข้าสู่ระบบด้วยบัญชีที่มีสิทธิ์อ่านคู่มือนี้</p>
                <a class="hc-button" href="<?= e(help_url()) ?>">ค้นหาคู่มืออื่น <?= help_icon('arrow') ?></a>
            </section>
        <?php elseif ($entry): ?>
            <div class="hc-reader">
                <article class="hc-sheet hc-article" id="help-article">
                    <?php if ($preview && ($entry['status'] ?? '') !== 'published'): ?>
                        <p class="hc-draft-banner hc-no-print" role="status">กำลังดูตัวอย่างฉบับร่าง (เห็นเฉพาะผู้ดูแลเว็บไซต์เท่านั้น)</p>
                    <?php endif; ?>
                    <div data-help-pdf-content data-help-pdf-filename="<?= e($entry['slug']) ?>" data-asset-root="<?= e($base) ?>/assets">
                        <p class="hc-kicker"><?= e($entry['category_title']) ?></p>
                        <h1><?= e($entry['title']) ?></h1>
                        <?php if ($entry['summary'] !== ''): ?><p class="hc-lead"><?= e($entry['summary']) ?></p><?php endif; ?>
                        <?php if ($updated !== false): ?>
                            <p class="hc-date">ปรับปรุงล่าสุด <time datetime="<?= e(date('c', $updated)) ?>"><?= e(date('d/m/Y H:i', $updated)) ?></time></p>
                        <?php endif; ?>
                        <?php foreach ($assets as $asset): ?>
                            <?php if ($asset['kind'] === 'image'): ?>
                                <figure class="hc-article-media">
                                    <img src="<?= e($base) ?>/help_asset.php?id=<?= (int) $asset['id'] ?><?= $preview ? '&amp;preview=1' : '' ?>" alt="<?= e($asset['label']) ?>" decoding="async">
                                    <?php if ($asset['label'] !== ''): ?><figcaption><?= e($asset['label']) ?></figcaption><?php endif; ?>
                                </figure>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <div class="hc-prose"><?= $entry['body_html'] ?></div>
                        <p class="hc-article-credit hc-print-only"><?= APP_NAME ?> · พัฒนาระบบโดย <?= e(SENA_DEVELOPER_CREDIT) ?></p>
                    </div>
                    <?php if ($video !== null && !$print): ?>
                        <section class="hc-article-video hc-no-print" aria-label="วิดีโอประกอบคู่มือ">
                            <iframe src="<?= e($video) ?>" title="<?= e('วิดีโอประกอบ ' . $entry['title']) ?>" loading="lazy"
                                    referrerpolicy="strict-origin-when-cross-origin" allow="fullscreen; encrypted-media; picture-in-picture" allowfullscreen></iframe>
                        </section>
                    <?php endif; ?>
                </article>
                <aside class="hc-sheet hc-reader-side hc-no-print" aria-label="ดาวน์โหลดคู่มือ">
                    <?php if ($print): ?>
                        <button class="hc-button" type="button" data-help-print hidden>พิมพ์ / บันทึกเป็น PDF</button>
                        <a class="hc-text-link" href="<?= e(help_url(['article' => $entry['slug']])) ?>">กลับไปอ่านคู่มือ</a>
                    <?php else: ?>
                        <button type="button" class="hc-button" data-help-pdf hidden><?= help_icon('download') ?> ดาวน์โหลด PDF</button>
                        <a class="hc-text-link" href="<?= e(help_url(['article' => $entry['slug'], 'print' => '1'])) ?>">เปิดฉบับสำหรับพิมพ์</a>
                        <p class="hc-pdf-status" role="status" data-help-pdf-status></p>
                    <?php endif; ?>
                    <?php foreach ($assets as $asset): ?>
                        <?php if ($asset['kind'] === 'attachment'): ?>
                            <a class="hc-attachment" href="<?= e($base) ?>/help_asset.php?id=<?= (int) $asset['id'] ?><?= $preview ? '&amp;preview=1' : '' ?>">
                                <?= help_icon('download') ?><span><?= e($asset['label'] ?: $asset['file_name']) ?></span>
                            </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <?php if ($isAdmin): ?>
                        <a class="hc-text-link" href="<?= e($base . '/admin/help_center.php?tab=entries&id=' . (int) $entry['id']) ?>#help-cms-editor">แก้ไขคู่มือนี้ใน CMS</a>
                    <?php endif; ?>
                </aside>
            </div>
        <?php else: ?>
            <header class="hc-hero">
                <div class="hc-hero-title">
                    <div>
                        <p class="hc-kicker">SENA Learning Help Center</p>
                        <h1>วิธีใช้งานและศูนย์ช่วยเหลือ</h1>
                        <p>ค้นหาวิธีเข้าเรียน ทำแบบทดสอบ รับเกียรติบัตร และคู่มือการใช้งานตามสิทธิ์ของคุณ</p>
                    </div>
                    <div class="hc-hero-actions">
                        <button type="button" class="hc-button hc-button-hero" data-help-tour-trigger hidden><?= help_icon('play') ?> ดูขั้นตอนแนะนำ</button>
                        <?php if ($isAdmin): ?>
                            <a class="hc-button hc-button-hero" href="<?= e($base) ?>/admin/help_center.php"><?= help_icon('book') ?> จัดการคู่มือ</a>
                        <?php endif; ?>
                    </div>
                </div>
                <form method="get" action="<?= e(help_url()) ?>" class="hc-search" role="search">
                    <div>
                        <label for="help-search">ค้นหาคู่มือและคำถาม</label>
                        <input id="help-search" name="q" type="search" maxlength="150" value="<?= e($query) ?>" placeholder="เช่น เข้าสู่ระบบ หรือ เกียรติบัตร">
                    </div>
                    <div>
                        <label for="help-category">หมวดหมู่</label>
                        <select id="help-category" name="category">
                            <option value="0">ทุกหมวดหมู่</option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?= (int) $category['id'] ?>"<?= (int) $category['id'] === $categoryId ? ' selected' : '' ?>><?= e($category['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="help-kind">ประเภท</label>
                        <select id="help-kind" name="type">
                            <option value="">ทั้งหมด</option>
                            <option value="article"<?= $kind === 'article' ? ' selected' : '' ?>>คู่มือ</option>
                            <option value="faq"<?= $kind === 'faq' ? ' selected' : '' ?>>คำถามที่พบบ่อย</option>
                        </select>
                    </div>
                    <button type="submit" class="hc-button"><?= help_icon('search') ?> ค้นหา</button>
                </form>
            </header>

            <?php if ($isOverview): ?>
                <section class="hc-section" aria-labelledby="help-start-title">
                    <h2 id="help-start-title">คำชี้แจงการเข้าใช้งานและขั้นตอนการเรียนรู้</h2>
                    <div class="hc-audience-grid">
                        <a class="hc-topic hc-topic-student" href="<?= e(help_url(['article' => 'student-sign-in'])) ?>">
                            <span class="hc-step-icon"><?= help_icon('book') ?></span>
                            <span>
                                <span class="hc-topic-badge">นักศึกษา ศกร.</span>
                                <strong>เข้าสู่ระบบด้วยเลขบัตรประชาชน 13 หลัก</strong>
                                <small>เลือกแท็บ “นักศึกษา ศกร.” ระบบจะเชื่อมข้อมูลการเรียนและความคืบหน้ากับประวัตินักศึกษาโดยอัตโนมัติ</small>
                            </span>
                            <span class="hc-topic-arrow"><?= help_icon('arrow') ?></span>
                        </a>
                        <a class="hc-topic hc-topic-general" href="<?= e(help_url(['article' => 'general-account'])) ?>">
                            <span class="hc-step-icon"><?= help_icon('account') ?></span>
                            <span>
                                <span class="hc-topic-badge">ประชาชนทั่วไป</span>
                                <strong>เริ่มเรียนสาธารณะ หรือสมัครสมาชิกฟรี</strong>
                                <small>หลักสูตรสาธารณะกรอกชื่อแล้วเรียนได้ทันที หรือสมัครสมาชิกด้วยอีเมล Google / LINE เพื่อเก็บเกียรติบัตร</small>
                            </span>
                            <span class="hc-topic-arrow"><?= help_icon('arrow') ?></span>
                        </a>
                    </div>
                    <ol class="hc-steps">
                        <?php foreach (help_learning_steps() as $index => [$icon, $title, $description]): ?>
                            <li>
                                <div class="hc-step-marker">
                                    <span class="hc-step-icon"><?= help_icon($icon) ?></span>
                                    <span class="hc-step-num">ขั้นตอน <?= $index + 1 ?></span>
                                </div>
                                <h3><?= e($title) ?></h3>
                                <p><?= e($description) ?></p>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </section>
                <?php if ($audienceGroups): ?>
                    <nav class="hc-section" aria-label="หมวดหมู่คู่มือตามสิทธิ์การใช้งาน">
                        <h2>เลือกหมวดคู่มือตามสิทธิ์การใช้งาน</h2>
                        <div class="hc-role-groups">
                            <?php foreach ($audienceGroups as $groupKey => $group): ?>
                                <div class="hc-role-group is-<?= e($groupKey) ?>">
                                    <div class="hc-role-group-head">
                                        <h3><?= e($group['title']) ?></h3>
                                        <p><?= e($group['description']) ?></p>
                                    </div>
                                    <div class="hc-category-list">
                                        <?php foreach ($group['categories'] as $category): ?>
                                            <a href="<?= e(help_url(['category' => (int) $category['id']])) ?>"><?= help_icon('book') ?> <?= e($category['title']) ?></a>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </nav>
                <?php endif; ?>
            <?php else: ?>
                <p class="hc-result-count">แสดง <?= count($entries) ?> รายการในหน้านี้<?= $query !== '' ? ' สำหรับ “' . e($query) . '”' : '' ?> <a href="<?= e(help_url()) ?>"><?= $listQuery ? 'ล้างตัวกรอง' : 'กลับไปหน้าแรกของคู่มือ' ?></a></p>
            <?php endif; ?>

            <?php if (!$entries): ?>
                <div class="hc-sheet"><p>ไม่พบคู่มือหรือคำถาม ลองค้นด้วยคำอื่นหรือเลือกหมวดหมู่ใหม่</p></div>
            <?php endif; ?>
            <?php if ($articles): ?>
                <section class="hc-section" aria-labelledby="help-articles-title">
                    <h2 id="help-articles-title">คู่มือการใช้งาน</h2>
                    <ul class="hc-articles">
                        <?php foreach ($articles as $item): ?>
                            <li>
                                <a class="hc-article-card" href="<?= e(help_url(['article' => $item['slug']])) ?>">
                                    <span class="hc-card-category"><?= e($item['category_title']) ?></span>
                                    <strong><?= e($item['title']) ?></strong>
                                    <span class="hc-card-summary"><?= e($item['summary']) ?></span>
                                    <span class="hc-card-action">อ่านคู่มือ <?= help_icon('arrow') ?></span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>
            <?php if ($faqs): ?>
                <section class="hc-section" aria-labelledby="help-faq-title" id="help-faq">
                    <div class="hc-section-head">
                        <h2 id="help-faq-title">คำถามที่พบบ่อย (FAQ)</h2>
                        <button type="button" class="hc-button hc-button-outline hc-faq-toggle" data-faq-toggle-all aria-expanded="false" hidden>
                            <span class="hc-expand-label">เปิดทั้งหมด</span>
                            <span class="hc-collapse-label">ปิดทั้งหมด</span>
                        </button>
                    </div>
                    <div class="hc-faq" data-faq-accordion>
                        <?php foreach ($faqs as $faq): ?>
                            <details>
                                <summary><span><?= e($faq['title']) ?></span><?= help_icon('chevron') ?></summary>
                                <div class="hc-prose">
                                    <?= $faq['body_html'] ?>
                                    <p><a href="<?= e(help_url(['article' => $faq['slug']])) ?>">เปิดคำตอบและดาวน์โหลด PDF</a></p>
                                </div>
                            </details>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
            <?php if ($page > 1 || $entryPage['has_next']): ?>
                <nav class="hc-hero-actions hc-section" aria-label="เปลี่ยนหน้ารายการคู่มือ">
                    <?php if ($page > 1): ?>
                        <a class="hc-button hc-button-outline" rel="prev" href="<?= e(help_url($listQuery + ['page' => $page - 1])) ?>">หน้าก่อนหน้า</a>
                    <?php endif; ?>
                    <span class="hc-button hc-button-plain" aria-current="page">หน้า <?= $page ?></span>
                    <?php if ($entryPage['has_next']): ?>
                        <a class="hc-button hc-button-outline" rel="next" href="<?= e(help_url($listQuery + ['page' => $page + 1])) ?>">หน้าถัดไป</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
            <?php render_help_tour(); ?>
        <?php endif; ?>
    </div>
</div>
<?php render_footer(); ?>
