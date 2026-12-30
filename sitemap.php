<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');

$urls = [
    ['loc' => app_absolute_url('index.php'), 'changefreq' => 'weekly', 'priority' => '1.0'],
    ['loc' => app_absolute_url('help.php'), 'changefreq' => 'monthly', 'priority' => '0.7'],
];

if (database_ready()) {
    try {
        $stmt = db()->query(
            "SELECT slug, updated_at
             FROM help_center_entries
             WHERE status = 'published' AND audience = 'public'
             ORDER BY sort_order ASC, id ASC"
        );
        foreach ($stmt->fetchAll() as $entry) {
            $slug = trim((string) ($entry['slug'] ?? ''));
            if ($slug === '') {
                continue;
            }
            $item = [
                'loc' => app_absolute_url('help.php?article=' . rawurlencode($slug)),
                'changefreq' => 'monthly',
                'priority' => '0.6',
            ];
            $updated = strtotime((string) ($entry['updated_at'] ?? ''));
            if ($updated !== false) {
                $item['lastmod'] = date('Y-m-d', $updated);
            }
            $urls[] = $item;
        }
    } catch (Throwable $e) {
        // Help center table may not be initialized yet; keep baseline public URLs.
    }
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $u) {
    echo "  <url>\n";
    echo '    <loc>' . htmlspecialchars($u['loc'], ENT_XML1 | ENT_COMPAT, 'UTF-8') . "</loc>\n";
    if (!empty($u['lastmod'])) {
        echo '    <lastmod>' . htmlspecialchars($u['lastmod'], ENT_XML1 | ENT_COMPAT, 'UTF-8') . "</lastmod>\n";
    }
    echo '    <changefreq>' . htmlspecialchars($u['changefreq'], ENT_XML1 | ENT_COMPAT, 'UTF-8') . "</changefreq>\n";
    echo '    <priority>' . htmlspecialchars($u['priority'], ENT_XML1 | ENT_COMPAT, 'UTF-8') . "</priority>\n";
    echo "  </url>\n";
}
echo "</urlset>\n";
