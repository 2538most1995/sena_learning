<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/../includes/helpers.php';

$passed = 0;
$failed = 0;

function assert_true(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
}

function assert_same(mixed $expected, mixed $actual, string $label): void
{
    assert_true($expected === $actual, $label . ($expected === $actual ? '' : ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')'));
}

// 1. BE-006 & E2E-005: Lesson HTML & Embed Sanitization
$dirtyHtml = '<script>alert(1)</script><style>body{display:none}</style><svg onload="alert(1)"></svg>'
    . '<a href="//evil.example/phish">bad</a><a href="javascript:alert(1)">js</a>'
    . '<form action="https://evil.example"><input name="stolen"></form>'
    . '<div class="ac3-wrap"><button type="submit" formaction="https://evil.example" onclick="alert(1)" data-choice="S">S จุดแข็ง</button>'
    . '<textarea id="ac3-biz-strength" rows="3"></textarea><input type="text" id="wp3-career"></div>';
$cleanHtml = sanitize_lesson_html($dirtyHtml);
assert_true(!str_contains($cleanHtml, '<script'), 'BE-006: strips <script>');
assert_true(!str_contains($cleanHtml, '<style'), 'BE-006: strips <style>');
assert_true(!str_contains($cleanHtml, '<svg'), 'BE-006: strips <svg>');
assert_true(!str_contains($cleanHtml, '//evil.example'), 'BE-006: blocks protocol-relative // URLs');
assert_true(!str_contains($cleanHtml, 'javascript:'), 'BE-006: blocks javascript: URLs');
assert_true(!str_contains($cleanHtml, '<form'), 'BE-006: strips <form>');
assert_true(!str_contains($cleanHtml, 'formaction'), 'BE-006: strips formaction');
assert_true(!str_contains($cleanHtml, 'onclick'), 'BE-006: strips onclick');
assert_true(str_contains($cleanHtml, 'data-choice="S"') && str_contains($cleanHtml, 'type="button"'), 'E2E-005: preserves AC31002 workshop buttons safely as type="button"');
assert_true(str_contains($cleanHtml, 'id="ac3-biz-strength"') && str_contains($cleanHtml, 'id="wp3-career"'), 'E2E-005: preserves AC31002 textarea and input controls');

$untrustedEmbed = '<iframe src="https://evil.example/frame" allow="camera; microphone"></iframe>';
assert_same('', sanitize_lesson_embed($untrustedEmbed), 'BE-006: blocks non-allowlisted iframe hosts');
$ytEmbed = '<iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ" allow="camera; microphone"></iframe>';
$cleanYt = sanitize_lesson_embed($ytEmbed);
assert_true(str_contains($cleanYt, 'sandbox="allow-scripts') && !str_contains($cleanYt, 'camera'), 'BE-006: enforces sandbox and fixed safe allow on YouTube iframe');

// 2. BE-012: Thai answer normalization, multiple_choice dedupe, pass_percent bounds
assert_same(
    normalize_answer("ค\u{0E4D}\u{0E32}ตอบ\u{200B}  ไทย"),
    normalize_answer("คำตอบ ไทย"),
    'BE-012: normalizes Thai Sara Am (nikhahit+aa), zero-width chars, and whitespace'
);
$mcQuestion = [
    'question_type' => 'multiple_choice',
    'correct_answers' => json_encode(['A', 'B']),
];
assert_true(score_curriculum_question($mcQuestion, ['B', 'A', 'A']), 'BE-012: deduplicates multiple_choice answers');
assert_true(submitted_quiz_answer_is_empty($mcQuestion, ['', '   ']), 'BE-012: treats whitespace-only array as empty submission');
assert_same(80.0, normalize_pass_percent('80'), 'BE-012: accepts valid pass_percent');
$passPercentRejected = false;
try {
    normalize_pass_percent('150');
} catch (RuntimeException) {
    $passPercentRejected = true;
}
assert_true($passPercentRejected, 'BE-012: rejects pass_percent > 100');

// 3. BE-001: Video gate server-side duration anti-bypass
$_SESSION = [];
$watchState = video_watch_session_state(99999, 88888, 1800);
$_POST = [
    'watch_token' => $watchState['token'],
    'duration_seconds' => '5',
    'watched_seconds' => '9999',
    'max_position' => '9999',
];
$bypassBlocked = false;
try {
    require_video_completion_evidence(
        ['id' => 99999],
        ['id' => 88888, 'content_type' => 'video', 'content' => 'https://example.com/v.mp4', 'allow_seek' => 0, 'video_duration_seconds' => 1800],
        false
    );
} catch (RuntimeException) {
    $bypassBlocked = true;
}
assert_true($bypassBlocked, 'BE-001: blocks 2.5s bypass on 1800s locked video when client sends duration_seconds=5');

// Also reject duration=0 when server duration is 0 and allow_seek=0
$watchStateZero = video_watch_session_state(99998, 88887, 0);
$_POST = [
    'watch_token' => $watchStateZero['token'],
    'duration_seconds' => '0',
    'watched_seconds' => '100',
    'max_position' => '100',
];
$zeroDurationBlocked = false;
try {
    require_video_completion_evidence(
        ['id' => 99998],
        ['id' => 88887, 'content_type' => 'video', 'content' => 'https://example.com/v.mp4', 'allow_seek' => 0, 'video_duration_seconds' => 0],
        false
    );
} catch (RuntimeException) {
    $zeroDurationBlocked = true;
}
assert_true($zeroDurationBlocked, 'BE-001: rejects duration=0 completion bypass on locked video');
$_POST = [];

// 4. BE-004: Export API rejects query string api_key
$_GET['api_key'] = 'leaked_in_query';
$_SERVER['HTTP_X_API_KEY'] = '';
$_SERVER['HTTP_AUTHORIZATION'] = '';
assert_same('', request_api_key(), 'BE-004: ignores $_GET[api_key]');
$_SERVER['HTTP_X_API_KEY'] = 'header_secret';
assert_same('header_secret', request_api_key(), 'BE-004: reads X-API-Key header');
unset($_GET['api_key'], $_SERVER['HTTP_X_API_KEY'], $_SERVER['HTTP_AUTHORIZATION']);

// 5. BE-007 & BE-012: XLSX template round-trip + custom sheet path + rich-text inlineStr
$tmpXlsx = tempnam(sys_get_temp_dir(), 'sena_test_xlsx_');
assert_true($tmpXlsx !== false, 'BE-012: allocates temp file for XLSX test');
if ($tmpXlsx !== false) {
    try {
        create_question_template_xlsx($tmpXlsx);
        $rows = read_xlsx_rows($tmpXlsx);
        assert_true(count($rows) === 4 && ($rows[0][0] ?? '') === 'type', 'BE-012: template XLSX round-trips cleanly');

        // Build XLSX with worksheet at xl/worksheets/sheet2.xml + rich-text inlineStr
        $zip = new ZipArchive();
        $zip->open($tmpXlsx, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Custom" sheetId="2" r:id="rId9"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId9" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet2.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="inlineStr"><is><r><t>สวัสดี</t></r><r><t>ไทย</t></r></is></c></row></sheetData></worksheet>');
        $zip->close();
        $richRows = read_xlsx_rows($tmpXlsx);
        assert_same('สวัสดีไทย', $richRows[0][0] ?? '', 'BE-012: resolves workbook.xml.rels target sheet2.xml and reads rich-text inlineStr');
    } finally {
        @unlink($tmpXlsx);
    }
}

// 6. ADM-010: SQL LIKE wildcard escaping
assert_same('100=%=_test==1', escape_like_pattern('100%_test=1'), 'ADM-010: escapes %, _, and = for SQL LIKE');

// 7. FE-004: Help Center seed has zero duplicate slugs
$seed = require __DIR__ . '/../includes/help_center_seed.php';
$catSlugs = array_column($seed['categories'], 'slug');
$entrySlugs = array_column($seed['entries'], 'slug');
assert_same(count($catSlugs), count(array_unique($catSlugs)), 'FE-004: help center category slugs are unique');
assert_same(count($entrySlugs), count(array_unique($entrySlugs)), 'FE-004: help center entry slugs are unique');

// 8. OPS-001, OPS-002, FE-002: Static repository invariants
$rootDir = dirname(__DIR__);
$rootHtaccess = is_file($rootDir . '/.htaccess') ? (string) file_get_contents($rootDir . '/.htaccess') : '';
$uploadsHtaccess = is_file($rootDir . '/storage/uploads/.htaccess') ? (string) file_get_contents($rootDir . '/storage/uploads/.htaccess') : '';
assert_true(str_contains($rootHtaccess, 'Options -Indexes') && str_contains($rootHtaccess, 'config|includes|sql'), 'OPS-001: root .htaccess blocks internal dirs and indexes');
assert_true(str_contains($uploadsHtaccess, 'php_flag engine off') && str_contains($uploadsHtaccess, 'nosniff'), 'OPS-001: storage/uploads/.htaccess disables PHP and enforces nosniff');
$strayDebug = glob($rootDir . '/test_*.php') ?: [];
assert_same([], $strayDebug, 'OPS-002: zero stray test_*.php scripts in webroot');
$sitemapXml = (string) file_get_contents($rootDir . '/sitemap.xml');
assert_true(str_contains($sitemapXml, '<loc>https://'), 'FE-002: sitemap.xml uses absolute HTTPS URLs');

// 9. Certificate Designer: free decimal positioning & accessible Save structure
$freePos = clean_certificate_positions(json_encode([
    'background' => ['x' => 47.23, 'y' => 51.87, 'w' => 1023, 'h' => 724, 'rotate' => 0],
    'title' => ['x' => 49.14, 'y' => 24.63, 'fontSize' => 35, 'color' => '#0f172a', 'fontFamily' => 'Sarabun', 'fontWeight' => '800', 'textAlign' => 'center'],
]));
assert_same(47.23, $freePos['background']['x'] ?? null, 'CERT: clean_certificate_positions preserves free decimal X');
assert_same(51.87, $freePos['background']['y'] ?? null, 'CERT: clean_certificate_positions preserves free decimal Y');
assert_true(str_contains(cert_item_style($freePos['background']), 'left:47.23%;top:51.87%'), 'CERT: cert_item_style renders arbitrary decimal coordinates');
$certDesignerPhp = (string) file_get_contents($rootDir . '/admin/certificate_settings.php');
assert_true(!str_contains($certDesignerPhp, 'step="0.5"'), 'CERT: certificate designer has no restrictive step="0.5"');
assert_true(
    strpos($certDesignerPhp, 'id="elem-x"') !== false
    && strpos($certDesignerPhp, 'id="settings-form"') !== false
    && strpos($certDesignerPhp, 'id="elem-x"') < strpos($certDesignerPhp, 'id="settings-form"'),
    'CERT: inspector coordinate inputs sit outside #settings-form'
);
assert_true(substr_count($certDesignerPhp, 'form="settings-form"') >= 2, 'CERT: sticky Save buttons target settings-form');

// 10. Certificate Designer: Canva-style text modes (wrap/proportional/squeeze/autofit) & handles
$modePos = clean_certificate_positions(json_encode([
    'body' => [
        'x' => 50,
        'y' => 51,
        'w' => 420,
        'fontSize' => 20,
        'baseFontSize' => 22,
        'textMode' => 'squeeze',
        'scaleX' => 0.812,
        'letterSpacing' => -0.35,
        'textAlign' => 'center',
    ],
    'title' => [
        'x' => 50,
        'y' => 25,
        'w' => 600,
        'fontSize' => 32,
        'textMode' => 'invalid_mode',
        'scaleX' => 0.1,
    ],
]));
assert_same('squeeze', $modePos['body']['textMode'] ?? null, 'CERT: clean_certificate_positions preserves valid textMode');
assert_same(0.812, $modePos['body']['scaleX'] ?? null, 'CERT: clean_certificate_positions preserves scaleX');
assert_same(-0.35, $modePos['body']['letterSpacing'] ?? null, 'CERT: clean_certificate_positions preserves letterSpacing');
assert_same(22.0, $modePos['body']['baseFontSize'] ?? null, 'CERT: clean_certificate_positions preserves baseFontSize');
assert_same(null, $modePos['title']['textMode'] ?? null, 'CERT: rejects invalid textMode');
assert_same(0.45, $modePos['title']['scaleX'] ?? null, 'CERT: clamps scaleX to safe minimum 0.45');
require_once $rootDir . '/includes/certificate_renderer.php';
$squeezeContentStyle = certificate_renderer_text_content_style($modePos['body']);
assert_true(str_contains($squeezeContentStyle, 'transform:scaleX(0.812)') && str_contains($squeezeContentStyle, 'white-space:pre'), 'CERT: renderer outputs scaleX and nowrap for squeeze mode');
assert_true(str_contains($certDesignerPhp, 'id="cert-snap-guides"') && str_contains($certDesignerPhp, 'id="cert-dim-tooltip"') && str_contains($certDesignerPhp, 'id="cert-quick-toolbar"'), 'CERT: studio includes snap guides, dimension tooltip, and quick toolbar overlays');
$certDesignerCss = (string) file_get_contents($rootDir . '/assets/css/certificate-designer.css');
assert_true(
    str_contains($certDesignerCss, '.cd-btn:where(:not(:disabled):not([aria-disabled="true"])):hover')
    && str_contains($certDesignerCss, '.cd-btn.cd-btn-primary:not(:disabled):not([aria-disabled="true"]):hover'),
    'CERT: primary button hover outranks base .cd-btn hover specificity'
);

// 11. Homepage Dashboard: overview trio sits above library & legacy default order upgrades cleanly
require_once $rootDir . '/includes/homepage.php';
$dashDefault = homepage_default_settings('dashboard');
assert_same(
    ['welcome', 'resume', 'stats', 'progress', 'categories', 'certificates', 'library'],
    array_column($dashDefault['sections'], 'id'),
    'HOME: default dashboard places progress, categories, certificates above library'
);
$legacyDash = homepage_clean_settings([
    'template' => 'dashboard',
    'sections' => array_map(
        static fn (string $id): array => ['id' => $id, 'enabled' => $id !== 'stats'],
        ['welcome', 'resume', 'stats', 'library', 'progress', 'categories', 'certificates']
    ),
]);
assert_same(
    ['welcome', 'resume', 'stats', 'progress', 'categories', 'certificates', 'library'],
    array_column($legacyDash['sections'], 'id'),
    'HOME: legacy default dashboard order upgrades overview trio above library'
);
assert_same(false, $legacyDash['sections'][2]['enabled'] ?? null, 'HOME: upgrade preserves disabled section flags');
$customDash = homepage_clean_settings([
    'template' => 'dashboard',
    'sections' => array_map(
        static fn (string $id): array => ['id' => $id, 'enabled' => true],
        ['welcome', 'library', 'resume', 'stats', 'progress', 'categories', 'certificates']
    ),
]);
assert_same(
    ['welcome', 'library', 'resume', 'stats', 'progress', 'categories', 'certificates'],
    array_column($customDash['sections'], 'id'),
    'HOME: custom admin dashboard section order is preserved'
);

// 12. Homepage Stats Hub: shows only latest item inline & opens native dialog with all items
require_once $rootDir . '/includes/homepage_view.php';
$mockHomeData = [
    'user' => null,
    'total' => 7,
    'matching' => [],
    'tracked' => [
        ['id' => 10, 'title' => 'วิชาล่าสุดหนึ่ง', 'percent' => 80, 'attempt' => ['id' => 1, 'access_token' => 'tok1', 'status' => 'learning']],
        ['id' => 11, 'title' => 'วิชาเก่าสอง', 'percent' => 40, 'attempt' => ['id' => 2, 'access_token' => 'tok2', 'status' => 'learning']],
    ],
    'resume' => null,
    'certificates' => [
        // Associatively keyed by course_id (matches uasort output in homepage_load_learning_data)
        42 => ['id' => 9, 'course_title' => 'เกียรติบัตรใบล่าสุด', 'access_token' => 'ct1', 'status' => 'passed', 'updated_at' => '2026-12-30 10:00:00'],
        15 => ['id' => 4, 'course_title' => 'เกียรติบัตรใบเก่า', 'access_token' => 'ct2', 'status' => 'passed', 'updated_at' => '2026-12-01 10:00:00'],
    ],
    'overall' => 58,
    'categories' => ['lifelong' => 'การเรียนรู้ตลอดชีวิต', 'self_development' => 'พัฒนาตนเอง'],
    'categoryCounts' => ['lifelong' => 5, 'self_development' => 2],
    'statusCounts' => ['not_started' => 0, 'learning' => 6, 'review' => 0, 'passed' => 1],
    'query' => '',
    'category' => '',
    'status' => '',
    'filters' => false,
];
ob_start();
homepage_render_stats($mockHomeData, ['progress', 'certificates', 'categories'], false);
$statsHtml = ob_get_clean();
assert_true(str_contains($statsHtml, 'วิชาล่าสุดหนึ่ง') && !str_contains($statsHtml, 'วิชาเก่าสอง'), 'HOME: stats hub shows only the latest tracked course inline');
assert_true(str_contains($statsHtml, 'เกียรติบัตรใบล่าสุด') && !str_contains($statsHtml, 'เกียรติบัตรใบเก่า'), 'HOME: stats hub shows only the latest certificate inline (assoc keys)');
assert_true(str_contains($statsHtml, 'data-hub-open="progress"') && str_contains($statsHtml, 'data-hub-open="certificates"') && str_contains($statsHtml, 'data-hub-open="categories"'), 'HOME: stats hub renders popup triggers for all embedded sections');

ob_start();
homepage_render_hub_dialog($mockHomeData, ['progress', 'certificates', 'categories'], ['welcome', 'resume', 'stats', 'library', 'progress', 'certificates', 'categories'], false);
$dialogHtml = ob_get_clean();
assert_true(str_contains($dialogHtml, '<dialog id="nh-hub-dialog"') && str_contains($dialogHtml, 'closedby="any"'), 'HOME: hub popup uses native <dialog closedby="any">');
assert_true(str_contains($dialogHtml, 'วิชาเก่าสอง') && str_contains($dialogHtml, 'เกียรติบัตรใบเก่า'), 'HOME: hub popup contains all items for full viewing');

$mockResumeData = $mockHomeData;
$mockResumeData['resume'] = [
    'id' => 10,
    'title' => 'วิชาล่าสุดหนึ่ง',
    'description' => 'คำอธิบายหลักสูตร',
    'cover_url' => '',
    'category' => 'lifelong',
    'lessons' => 5,
    'questions' => 10,
    'video_duration_seconds' => 900,
    'status' => 'learning',
    'percent' => 80,
    'attempt' => ['id' => 1, 'access_token' => 'tok1', 'status' => 'learning', 'updated_at' => '2026-12-30 12:00:00'],
];
$mockResumeData['tracked'] = [
    $mockResumeData['resume'],
    ['id' => 11, 'title' => 'วิชาค้างสอง', 'status' => 'learning', 'percent' => 40, 'attempt' => ['id' => 2, 'access_token' => 'tok2', 'status' => 'learning']],
];
ob_start();
homepage_render_resume($mockResumeData, ['welcome', 'resume', 'stats', 'library'], false);
$resumeHtml = ob_get_clean();
assert_true(str_contains($resumeHtml, '5 บทเรียน') && str_contains($resumeHtml, '10 ข้อสอบ'), 'HOME: featured resume card renders lesson and question metadata');
assert_true(str_contains($resumeHtml, 'เรียนค้างไว้อื่น ๆ') && str_contains($resumeHtml, 'วิชาค้างสอง'), 'HOME: featured resume card renders other in-progress quick chips');

echo "\nSummary: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
