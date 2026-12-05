<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

function ensure_help_center_tables(): void
{
    ensure_database_migration('help-center-v1', static function (PDO $pdo): void {
        $existing = $pdo->query(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
             AND TABLE_NAME IN ('help_center_categories', 'help_center_entries', 'help_center_assets', 'help_center_revisions')"
        )->fetchColumn();
        if ((int) $existing !== 4) {
            $migration = file_get_contents(__DIR__ . '/../sql/help_center.sql');
            if ($migration === false) {
                throw new RuntimeException('ระบบไม่พบไฟล์ติดตั้งศูนย์ช่วยเหลือ');
            }
            foreach (explode(';', $migration) as $statement) {
                if (trim($statement) !== '') {
                    $pdo->exec($statement);
                }
            }
        }

        help_seed_defaults($pdo);
    });
}

function help_audiences(): array
{
    return [
        'public' => 'ทุกคน',
        'student' => 'นักศึกษาที่เข้าสู่ระบบ',
        'general' => 'ประชาชนทั่วไปที่เข้าสู่ระบบ',
        'tambon_admin' => 'ครู / ผู้ดูแลระดับตำบล',
        'admin' => 'ผู้ดูแลเว็บไซต์',
    ];
}

function help_read_scope(string $alias, ?array $user, bool $includeDrafts): array
{
    if (($user['role'] ?? '') === 'admin') {
        return [$alias . ($includeDrafts ? ".status <> 'deleted'" : ".status = 'published'"), []];
    }

    $audiences = ['public'];
    if (in_array($user['user_type'] ?? '', ['general', 'student'], true)) {
        $audiences[] = $user['user_type'];
    }
    if (($user['role'] ?? '') === 'tambon_admin' && (int) ($user['tambon_id'] ?? 0) > 0) {
        $audiences[] = 'tambon_admin';
    }
    $placeholders = implode(', ', array_fill(0, count($audiences), '?'));

    return ["$alias.status = 'published' AND $alias.audience IN ($placeholders)", $audiences];
}

function help_categories(?array $user, bool $includeDrafts = false): array
{
    ensure_help_center_tables();
    [$scope, $params] = help_read_scope('hc', $user, $includeDrafts);
    $stmt = db()->prepare("SELECT hc.* FROM help_center_categories hc WHERE $scope ORDER BY hc.sort_order, hc.id");
    $stmt->execute($params);

    return $stmt->fetchAll();
}

function help_entry_scope(?array $user, bool $includeDrafts): array
{
    [$entryScope, $entryParams] = help_read_scope('he', $user, $includeDrafts);
    [$categoryScope, $categoryParams] = help_read_scope('hc', $user, $includeDrafts);

    return ["$entryScope AND $categoryScope", array_merge($entryParams, $categoryParams)];
}

function help_entry_page(?array $user, string $search, int $categoryId, string $kind, int $page, bool $includeDrafts = false): array
{
    ensure_help_center_tables();
    [$scope, $params] = help_entry_scope($user, $includeDrafts);
    if ($categoryId > 0) {
        $scope .= ' AND he.category_id = ?';
        $params[] = $categoryId;
    }
    if (in_array($kind, ['article', 'faq'], true)) {
        $scope .= ' AND he.kind = ?';
        $params[] = $kind;
    }
    $search = mb_substr(trim($search), 0, 160);
    if ($search !== '') {
        $term = '%' . strtr($search, ['=' => '==', '%' => '=%', '_' => '=_']) . '%';
        $scope .= " AND (he.title LIKE ? ESCAPE '=' OR he.summary LIKE ? ESCAPE '='
                    OR he.body_search LIKE ? ESCAPE '=' OR hc.title LIKE ? ESCAPE '=')";
        array_push($params, $term, $term, $term, $term);
    }

    $pageSize = $includeDrafts ? 24 : 32;
    $offset = (max(1, min($page, intdiv(PHP_INT_MAX, $pageSize))) - 1) * $pageSize;
    $faqBody = $includeDrafts ? '' : ", CASE WHEN he.kind = 'faq' THEN he.body_html END AS body_html";
    $stmt = db()->prepare(
        "SELECT he.id, he.slug, he.kind, he.title, he.summary, he.status, he.sort_order, hc.title AS category_title$faqBody
         FROM (
             SELECT he.id, hc.id AS category_id, hc.sort_order AS category_order, he.sort_order
             FROM help_center_entries he JOIN help_center_categories hc ON hc.id = he.category_id
             WHERE $scope ORDER BY hc.sort_order, hc.id, he.sort_order, he.id LIMIT ? OFFSET ?
         ) page_rows
         JOIN help_center_entries he ON he.id = page_rows.id
         JOIN help_center_categories hc ON hc.id = page_rows.category_id
         ORDER BY page_rows.category_order, page_rows.category_id, page_rows.sort_order, page_rows.id"
    );
    array_push($params, $pageSize + 1, $offset);
    foreach ($params as $index => $value) {
        $stmt->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();

    $rows = $stmt->fetchAll();
    $hasNext = count($rows) > $pageSize;
    if ($hasNext) {
        array_pop($rows);
    }

    return ['rows' => $rows, 'has_next' => $hasNext];
}

function help_entry(int $id, ?array $user, bool $includeDrafts = false): ?array
{
    return help_find_entry($id, $user, $includeDrafts);
}

function help_entry_by_slug(string $slug, ?array $user, bool $includeDrafts = false): ?array
{
    return help_find_entry($slug, $user, $includeDrafts);
}

function help_find_entry(int|string $key, ?array $user, bool $includeDrafts): ?array
{
    ensure_help_center_tables();
    [$scope, $params] = help_entry_scope($user, $includeDrafts);
    $condition = is_int($key) ? 'he.id = ?' : 'he.slug = ?';
    $params[] = $key;
    $stmt = db()->prepare(
        "SELECT he.id, he.category_id, he.slug, he.kind, he.title, he.summary, he.body_html, he.video_url,
                he.audience, he.status, he.sort_order, he.version, he.created_at, he.updated_at,
                hc.slug AS category_slug, hc.title AS category_title
         FROM help_center_entries he JOIN help_center_categories hc ON hc.id = he.category_id
         WHERE $scope AND $condition"
    );
    $stmt->execute($params);

    return $stmt->fetch() ?: null;
}

function help_assets(int $entryId, ?array $user, bool $includeDrafts = false): array
{
    ensure_help_center_tables();
    [$scope, $params] = help_entry_scope($user, $includeDrafts);
    $params[] = $entryId;
    $stmt = db()->prepare(
        "SELECT ha.id, ha.entry_id, ha.kind, ha.label, ha.file_name, ha.mime, ha.byte_size, ha.created_at
         FROM help_center_assets ha JOIN help_center_entries he ON he.id = ha.entry_id
         JOIN help_center_categories hc ON hc.id = he.category_id
         WHERE $scope AND he.id = ? ORDER BY ha.id"
    );
    $stmt->execute($params);

    return $stmt->fetchAll();
}

function help_asset(int $id, ?array $user, bool $includeDrafts = false): ?array
{
    ensure_help_center_tables();
    [$scope, $params] = help_entry_scope($user, $includeDrafts);
    $params[] = $id;
    $stmt = db()->prepare(
        "SELECT ha.kind, ha.file_name, ha.mime, ha.data FROM help_center_assets ha
         JOIN help_center_entries he ON he.id = ha.entry_id
         JOIN help_center_categories hc ON hc.id = he.category_id
         WHERE $scope AND ha.id = ?"
    );
    $stmt->execute($params);

    return $stmt->fetch() ?: null;
}

function help_video_embed_url(string $url): ?string
{
    $url = trim($url);
    if (strlen($url) > 2048 || filter_var($url, FILTER_VALIDATE_URL) === false || str_contains($url, '\\')) {
        return null;
    }
    $parts = parse_url($url);
    if (strtolower($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])
        || ($parts['port'] ?? 443) !== 443) {
        return null;
    }

    $host = strtolower($parts['host'] ?? '');
    if ($host === 'drive.google.com') {
        return google_drive_preview_url($url);
    }
    if (!in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com', 'youtu.be'], true)) {
        return null;
    }
    parse_str($parts['query'] ?? '', $query);
    if (isset($query['v']) && !is_string($query['v'])) {
        return null;
    }

    $youtube = youtube_embed_url($url);
    return $youtube !== null ? str_replace('www.youtube.com', 'www.youtube-nocookie.com', $youtube) : null;
}

function help_safe_link(string $href): bool
{
    if ($href === '' || strlen($href) > 2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $href)) {
        return false;
    }
    if (str_starts_with($href, 'https://')) {
        return filter_var($href, FILTER_VALIDATE_URL) !== false && parse_url($href, PHP_URL_USER) === null;
    }

    // Article links use paths relative to the SENA Learning document root.
    $parts = parse_url($href);
    if ($parts === false || isset($parts['scheme']) || isset($parts['host'])) {
        return false;
    }
    return preg_match('~\A(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\.php\z~', $parts['path'] ?? '') === 1
        || (str_starts_with($href, '#') && strlen($href) > 1);
}

function help_sanitize_html(string $html): string
{
    if ($html === '' || !mb_check_encoding($html, 'UTF-8')) {
        return '';
    }
    $html = mb_strcut($html, 0, 180000, 'UTF-8');
    $document = new DOMDocument('1.0', 'UTF-8');
    $document->loadHTML(
        '<!doctype html><html><head><meta charset="UTF-8"></head><body>' . $html . '</body></html>',
        LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
    );
    $body = $document->getElementsByTagName('body')->item(0);

    return $body ? trim(help_render_html_children($body)) : '';
}

function help_render_html_children(DOMNode $parent): string
{
    $tags = ['p', 'div', 'h2', 'h3', 'h4', 'strong', 'em', 'u', 'ul', 'ol', 'li', 'br', 'blockquote',
        'pre', 'code', 'a', 'table', 'caption', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td'];
    $ignored = ['script', 'style', 'svg', 'math', 'iframe', 'object', 'form', 'textarea', 'template', 'xmp', 'noscript', 'head'];
    $html = '';
    foreach ($parent->childNodes as $node) {
        if ($node instanceof DOMText) {
            $html .= e($node->nodeValue);
            continue;
        }
        if (!$node instanceof DOMElement || in_array($node->tagName, $ignored, true)) {
            continue;
        }
        $tag = match ($node->tagName) {
            'b' => 'strong',
            'i' => 'em',
            default => $node->tagName,
        };
        if ($tag === 'br') {
            $html .= '<br>';
            continue;
        }
        $childHtml = help_render_html_children($node);
        if (!in_array($tag, $tags, true)) {
            $html .= $childHtml;
            continue;
        }
        if ($tag === 'a') {
            $href = trim($node->getAttribute('href'));
            if (help_safe_link($href)) {
                $attrs = str_starts_with($href, 'https://') ? ' target="_blank" rel="noopener noreferrer"' : '';
                $html .= '<a href="' . e($href) . '"' . $attrs . '>' . $childHtml . '</a>';
            } else {
                $html .= $childHtml;
            }
        } else {
            $html .= '<' . $tag . '>' . $childHtml . '</' . $tag . '>';
        }
    }

    return $html;
}

function help_search_text(string $html): string
{
    $blocks = preg_replace('~</(?:p|div|li|h[2-4]|blockquote|pre|tr|th|td)>|<br>~', ' ', $html);
    $text = html_entity_decode(strip_tags($blocks), ENT_QUOTES, 'UTF-8');

    return trim(preg_replace('/\s+/u', ' ', $text));
}

function help_editor_text(array $data, string $field, int $limit, string $label, bool $required = false): string
{
    $value = $data[$field] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        throw new RuntimeException('รูปแบบข้อมูล' . $label . 'ไม่ถูกต้อง');
    }
    $value = trim($value);
    if ($required && $value === '') {
        throw new RuntimeException('กรุณาระบุ' . $label);
    }
    if (mb_strlen($value) > $limit) {
        throw new RuntimeException($label . 'ต้องไม่เกิน ' . $limit . ' ตัวอักษร');
    }

    return $value;
}

function help_editor_order(mixed $value): int
{
    $order = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 999999]]);
    if ($order === false) {
        throw new RuntimeException('กรุณาระบุลำดับตั้งแต่ 0 ถึง 999999');
    }

    return $order;
}

function help_editor_settings(array $data): array
{
    $audience = $data['audience'] ?? 'public';
    $status = $data['status'] ?? 'draft';
    if (!is_string($audience) || !isset(help_audiences()[$audience]) || !in_array($status, ['draft', 'published'], true)) {
        throw new RuntimeException('กรุณาเลือกกลุ่มผู้ใช้งานและสถานะที่รองรับ');
    }

    return [$audience, $status, help_editor_order($data['sort_order'] ?? 100)];
}

function help_slug(mixed $value, string $prefix): string
{
    if ($value === '') {
        return $prefix . '-' . bin2hex(random_bytes(8));
    }
    if (!is_string($value) || preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $value) !== 1 || strlen($value) > 100) {
        throw new RuntimeException('ชื่ออ้างอิงต้องใช้ตัวอักษรอังกฤษพิมพ์เล็ก ตัวเลข หรือขีดกลาง และยาวไม่เกิน 100 ตัวอักษร');
    }

    return $value;
}

function help_editor_actor(int $actorId): array
{
    $actor = current_admin_user();
    if ($actor === null || (int) $actor['id'] !== $actorId) {
        throw new RuntimeException('คุณไม่มีสิทธิ์จัดการศูนย์ช่วยเหลือ');
    }

    return $actor;
}

function help_editor_version(array $row, mixed $version): void
{
    if ($row['status'] === 'deleted' || (int) $row['version'] !== filter_var($version, FILTER_VALIDATE_INT)) {
        throw new RuntimeException('รายการนี้มีการเปลี่ยนแปลงแล้ว กรุณาเปิดรายการล่าสุดก่อนบันทึก');
    }
}

function help_record_revision(PDO $pdo, string $kind, array $row, string $action, ?array $actor): void
{
    unset($row['body_search']);
    $stmt = $pdo->prepare(
        'INSERT INTO help_center_revisions (entity_kind, entity_id, version, action, actor_id, actor_name, snapshot)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $kind, (int) $row['id'], (int) $row['version'], $action, $actor['id'] ?? null, $actor['display_name'] ?? null,
        json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
    ]);
}

function help_save_category(int $id, array $data, int $actorId): int
{
    ensure_help_center_tables();
    $actor = help_editor_actor($actorId);
    $title = help_editor_text($data, 'title', 160, 'ชื่อหมวดหมู่', true);
    $description = help_editor_text($data, 'description', 1000, 'คำอธิบาย');
    [$audience, $status, $sortOrder] = help_editor_settings($data);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $old = null;
        $select = $pdo->prepare('SELECT * FROM help_center_categories WHERE id = ? FOR UPDATE');
        if ($id > 0) {
            $select->execute([$id]);
            $old = $select->fetch();
            if (!$old) {
                throw new RuntimeException('ไม่พบหมวดหมู่');
            }
            help_editor_version($old, $data['version'] ?? null);
            $stmt = $pdo->prepare(
                'UPDATE help_center_categories SET title = ?, description = ?, audience = ?, status = ?, sort_order = ?, version = version + 1 WHERE id = ?'
            );
            $stmt->execute([$title, $description, $audience, $status, $sortOrder, $id]);
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO help_center_categories (title, description, audience, status, sort_order, slug) VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$title, $description, $audience, $status, $sortOrder, help_slug($data['slug'] ?? '', 'category')]);
            $id = (int) $pdo->lastInsertId();
        }
        $select->execute([$id]);
        $row = $select->fetch();
        help_record_revision($pdo, 'category', $row, help_save_action($old['status'] ?? null, $status), $actor);
        $pdo->commit();

        return $id;
    } catch (Throwable $error) {
        $pdo->rollBack();
        if ($error instanceof PDOException && (int) ($error->errorInfo[1] ?? 0) === 1062) {
            throw new RuntimeException('ชื่ออ้างอิงนี้ถูกใช้แล้ว กรุณาใช้ชื่ออื่น', 0, $error);
        }
        throw $error;
    }
}

function help_save_action(?string $previous, string $status): string
{
    if ($previous === $status) {
        return 'update';
    }
    if ($status === 'published') {
        return 'publish';
    }

    return $previous === null ? 'create' : 'unpublish';
}

function help_save_entry(int $id, array $data, int $actorId, array $files = []): int
{
    ensure_help_center_tables();
    $actor = help_editor_actor($actorId);
    $categoryId = filter_var($data['category_id'] ?? null, FILTER_VALIDATE_INT);
    $kind = $data['kind'] ?? 'article';
    if (!$categoryId || !in_array($kind, ['article', 'faq'], true)) {
        throw new RuntimeException('กรุณาเลือกหมวดหมู่และชนิดเนื้อหา');
    }
    $title = help_editor_text($data, 'title', 220, 'ชื่อเนื้อหา', true);
    $summary = help_editor_text($data, 'summary', 1000, 'คำอธิบายย่อ');
    [$audience, $status, $sortOrder] = help_editor_settings($data);
    $input = $data['body_html'] ?? '';
    if (!is_string($input) || strlen($input) > 180000 || !mb_check_encoding($input, 'UTF-8')) {
        throw new RuntimeException('เนื้อหาต้องเป็นข้อความ UTF-8 และมีขนาดไม่เกิน 180 KB');
    }
    $body = help_sanitize_html($input);
    $searchText = help_search_text($body);
    if ($searchText === '') {
        throw new RuntimeException('กรุณากรอกเนื้อหาคู่มือหรือคำตอบ');
    }
    $video = help_editor_text($data, 'video_url', 2048, 'ลิงก์วิดีโอ');
    $videoUrl = $video !== '' ? help_video_embed_url($video) : null;
    if ($video !== '' && $videoUrl === null) {
        throw new RuntimeException('กรุณาใช้ลิงก์ YouTube หรือไฟล์ Google Drive ที่รองรับ');
    }

    $image = help_prepare_upload($files['image_file'] ?? [], 'image', $data);
    $attachment = help_prepare_upload($files['attachment_file'] ?? [], 'attachment', $data);

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $category = $pdo->prepare("SELECT id FROM help_center_categories WHERE id = ? AND status <> 'deleted' FOR UPDATE");
        $category->execute([$categoryId]);
        if (!$category->fetchColumn()) {
            throw new RuntimeException('ไม่พบหมวดหมู่ที่เลือก');
        }
        $old = null;
        $select = $pdo->prepare('SELECT * FROM help_center_entries WHERE id = ? FOR UPDATE');
        $values = [$categoryId, $kind, $title, $summary, $body, $searchText, $videoUrl, $audience, $status, $sortOrder];
        if ($id > 0) {
            $select->execute([$id]);
            $old = $select->fetch();
            if (!$old) {
                throw new RuntimeException('ไม่พบเนื้อหาที่ต้องการแก้ไข');
            }
            help_editor_version($old, $data['version'] ?? null);
            $stmt = $pdo->prepare(
                'UPDATE help_center_entries SET category_id = ?, kind = ?, title = ?, summary = ?, body_html = ?, body_search = ?,
                 video_url = ?, audience = ?, status = ?, sort_order = ?, version = version + 1 WHERE id = ?'
            );
            $stmt->execute([...$values, $id]);
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO help_center_entries (category_id, kind, title, summary, body_html, body_search, video_url,
                 audience, status, sort_order, slug) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([...$values, help_slug($data['slug'] ?? '', 'guide')]);
            $id = (int) $pdo->lastInsertId();
        }
        help_update_entry_assets($pdo, $id, $data['remove_asset_ids'] ?? [], [$image, $attachment]);
        $select->execute([$id]);
        $row = $select->fetch();
        $row['assets'] = help_asset_snapshot($pdo, $id);
        help_record_revision($pdo, 'entry', $row, help_save_action($old['status'] ?? null, $status), $actor);
        $pdo->commit();

        return $id;
    } catch (Throwable $error) {
        $pdo->rollBack();
        if ($error instanceof PDOException && (int) ($error->errorInfo[1] ?? 0) === 1062) {
            throw new RuntimeException('ชื่ออ้างอิงนี้ถูกใช้แล้ว กรุณาใช้ชื่ออื่น', 0, $error);
        }
        throw $error;
    }
}

function help_prepare_upload(array $file, string $kind, array $data): ?array
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $isImage = $kind === 'image';
    $limit = ($isImage ? 2 : 4) * 1024 * 1024;
    $friendlyLimit = $isImage ? '2 MB' : '4 MB';
    if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        throw new RuntimeException('ไฟล์มีขนาดเกินที่เซิร์ฟเวอร์รองรับ กรุณาลดขนาดไฟล์ก่อนอัปโหลด');
    }
    $path = $file['tmp_name'] ?? '';
    $originalName = $file['name'] ?? '';
    if ($error !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path) || !is_string($originalName)) {
        throw new RuntimeException('อัปโหลดไฟล์ไม่สำเร็จ กรุณาเลือกไฟล์อีกครั้ง');
    }
    $size = filesize($path);
    if (!$size || $size > $limit) {
        throw new RuntimeException('ไฟล์ต้องมีข้อมูลและขนาดไม่เกิน ' . $friendlyLimit);
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    $formats = $isImage
        ? ['image/png' => ['png'], 'image/jpeg' => ['jpg', 'jpeg'], 'image/webp' => ['webp']]
        : ['application/pdf' => ['pdf']];
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if (!isset($formats[$mime]) || !in_array($extension, $formats[$mime], true)
        || ($isImage && (getimagesize($path)['mime'] ?? '') !== $mime)) {
        throw new RuntimeException($isImage ? 'กรุณาเลือกไฟล์ภาพ PNG, JPG หรือ WEBP' : 'กรุณาเลือกเอกสาร PDF');
    }
    $base = basename(str_replace('\\', '/', $originalName));
    if (!mb_check_encoding($base, 'UTF-8')) {
        $base = 'sena-help.' . $extension;
    }
    $name = trim(preg_replace('/[\x00-\x1f\x7f"<>]/u', '', $base));
    if ($name === '' || mb_strlen($name) > 255) {
        $name = 'sena-help.' . $extension;
    }
    $label = help_editor_text($data, $isImage ? 'image_alt' : 'attachment_label', 200, $isImage ? 'คำอธิบายภาพ' : 'ชื่อเอกสาร', $isImage);
    $bytes = file_get_contents($path, false, null, 0, $limit + 1);
    if ($bytes === false || strlen($bytes) !== $size) {
        throw new RuntimeException('อ่านไฟล์ไม่สำเร็จ กรุณาเลือกไฟล์อีกครั้ง');
    }

    return [
        'kind' => $kind, 'label' => $label !== '' ? $label : mb_substr($name, 0, 200),
        'file_name' => $name, 'mime' => $mime, 'byte_size' => $size, 'data' => $bytes,
    ];
}

function help_update_entry_assets(PDO $pdo, int $id, mixed $remove, array $uploads): void
{
    if (!is_array($remove)) {
        throw new RuntimeException('รายการไฟล์ที่ต้องการนำออกไม่ถูกต้อง');
    }
    $delete = $pdo->prepare('DELETE FROM help_center_assets WHERE entry_id = ? AND id = ?');
    foreach ($remove as $assetId) {
        if (!filter_var($assetId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
            throw new RuntimeException('รายการไฟล์ที่ต้องการนำออกไม่ถูกต้อง');
        }
        $delete->execute([$id, $assetId]);
    }
    $insert = $pdo->prepare(
        'INSERT INTO help_center_assets (entry_id, kind, label, file_name, mime, byte_size, data) VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($uploads as $file) {
        if ($file !== null) {
            $insert->execute([$id, $file['kind'], $file['label'], $file['file_name'], $file['mime'], $file['byte_size'], $file['data']]);
        }
    }
}

function help_asset_snapshot(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT id, kind, label, file_name, mime, byte_size FROM help_center_assets WHERE entry_id = ? ORDER BY id');
    $stmt->execute([$id]);

    return $stmt->fetchAll();
}

function help_delete_category(int $id, int $version, int $actorId): void
{
    help_delete_entity('category', $id, $version, $actorId);
}

function help_delete_entry(int $id, int $version, int $actorId): void
{
    help_delete_entity('entry', $id, $version, $actorId);
}

function help_delete_entity(string $kind, int $id, int $version, int $actorId): void
{
    ensure_help_center_tables();
    $actor = help_editor_actor($actorId);
    $table = match ($kind) {
        'category' => 'help_center_categories',
        'entry' => 'help_center_entries',
    };
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $select = $pdo->prepare("SELECT * FROM $table WHERE id = ? FOR UPDATE");
        $select->execute([$id]);
        $row = $select->fetch();
        if (!$row) {
            throw new RuntimeException('ไม่พบรายการที่ต้องการลบ');
        }
        help_editor_version($row, $version);
        if ($kind === 'category') {
            $entries = $pdo->prepare("SELECT id FROM help_center_entries WHERE category_id = ? AND status <> 'deleted' LIMIT 1");
            $entries->execute([$id]);
            if ($entries->fetchColumn()) {
                throw new RuntimeException('กรุณาย้ายหรือลบเนื้อหาที่อยู่ในหมวดหมู่นี้ก่อน');
            }
        }
        $pdo->prepare("UPDATE $table SET status = 'deleted', version = version + 1 WHERE id = ?")->execute([$id]);
        $select->execute([$id]);
        $row = $select->fetch();
        if ($kind === 'entry') {
            $row['assets'] = help_asset_snapshot($pdo, $id);
            $pdo->prepare('DELETE FROM help_center_assets WHERE entry_id = ?')->execute([$id]);
        }
        help_record_revision($pdo, $kind, $row, 'delete', $actor);
        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}

function help_revisions(string $kind, int $id): array
{
    ensure_help_center_tables();
    if (!current_admin() || !in_array($kind, ['entry', 'category'], true)) {
        return [];
    }
    $stmt = db()->prepare(
        'SELECT version, action, actor_name, created_at
         FROM help_center_revisions WHERE entity_kind = ? AND entity_id = ? ORDER BY version DESC LIMIT 50'
    );
    $stmt->execute([$kind, $id]);

    return $stmt->fetchAll();
}

function help_revision_snapshot(string $kind, int $id, int $version): array
{
    ensure_help_center_tables();
    if (!current_admin() || !in_array($kind, ['entry', 'category'], true)) {
        return [];
    }
    $stmt = db()->prepare('SELECT snapshot FROM help_center_revisions WHERE entity_kind = ? AND entity_id = ? AND version = ?');
    $stmt->execute([$kind, $id, $version]);
    $snapshot = json_decode((string) $stmt->fetchColumn(), true);

    return is_array($snapshot) ? $snapshot : [];
}

function help_recent_revisions(int $limit = 20): array
{
    ensure_help_center_tables();
    if (!current_admin()) {
        return [];
    }
    $stmt = db()->prepare(
        "SELECT entity_kind, entity_id, action, actor_name, created_at, JSON_UNQUOTE(JSON_EXTRACT(snapshot, '$.title')) AS title
         FROM help_center_revisions ORDER BY id DESC LIMIT ?"
    );
    $stmt->bindValue(1, max(1, min($limit, 50)), PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

function help_seed_defaults(PDO $pdo): void
{
    $seed = require __DIR__ . '/help_center_seed.php';
    $categories = $seed['categories'];
    $firstSlug = $categories[0]['slug'];
    $findCategory = $pdo->prepare('SELECT * FROM help_center_categories WHERE slug = ?');
    $findCategory->execute([$firstSlug]);
    if ($findCategory->fetch()) {
        return;
    }

    $pdo->beginTransaction();
    try {
        $category = $pdo->prepare(
            "INSERT IGNORE INTO help_center_categories (slug, title, description, audience, status, sort_order)
             VALUES (?, ?, ?, ?, 'published', ?)"
        );
        $categoryIds = [];
        foreach ($categories as $index => $row) {
            $category->execute([$row['slug'], $row['title'], $row['description'] ?? '', $row['audience'], $row['sort_order'] ?? 100]);
            if ($index === 0 && $category->rowCount() === 0) {
                // A concurrent request completed initialization after the first read.
                $pdo->commit();
                return;
            }
            $created = $category->rowCount() === 1;
            $findCategory->execute([$row['slug']]);
            $saved = $findCategory->fetch();
            $categoryIds[$row['slug']] = (int) $saved['id'];
            if ($created) {
                help_record_revision($pdo, 'category', $saved, 'seed', null);
            }
        }

        $entry = $pdo->prepare(
            "INSERT IGNORE INTO help_center_entries (category_id, slug, kind, title, summary, body_html, body_search, video_url, audience, status, sort_order)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'published', ?)"
        );
        $findEntry = $pdo->prepare('SELECT * FROM help_center_entries WHERE id = ?');
        foreach ($seed['entries'] as $row) {
            $body = help_sanitize_html($row['body_html']);
            $entry->execute([
                $categoryIds[$row['category_slug']], $row['slug'], $row['kind'], $row['title'], $row['summary'] ?? '',
                $body, help_search_text($body), help_video_embed_url($row['video_url'] ?? ''), $row['audience'], $row['sort_order'] ?? 100,
            ]);
            if ($entry->rowCount() === 1) {
                $findEntry->execute([(int) $pdo->lastInsertId()]);
                help_record_revision($pdo, 'entry', $findEntry->fetch(), 'seed', null);
            }
        }
        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}
