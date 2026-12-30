<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/xlsx.php';
require_once __DIR__ . '/student_login_guard.php';
require_once __DIR__ . '/tambon_admin.php';

function app_request_is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);
}

function send_security_headers(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }

    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-Frame-Options: SAMEORIGIN');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    if (app_request_is_https()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
    $csp = implode('; ', [
        "default-src 'self'",
        "base-uri 'self'",
        "object-src 'none'",
        "frame-ancestors 'self'",
        "img-src 'self' data: blob: https:",
        "font-src 'self' data: https://fonts.gstatic.com",
        "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
        "script-src 'self' 'unsafe-inline' https://www.youtube.com https://s.ytimg.com https://cdn.jsdelivr.net https://cdnjs.cloudflare.com",
        "frame-src 'self' https://www.youtube.com https://www.youtube-nocookie.com https://player.vimeo.com https://drive.google.com https://docs.google.com https://www.canva.com https://www.loom.com https://padlet.com https://view.genially.com https://view.genial.ly https://kahoot.it https://wordwall.net https://www.slideshare.net https://onedrive.live.com",
        "connect-src 'self'",
        "media-src 'self' https: blob:",
    ]);
    header('Content-Security-Policy: ' . $csp);
}

function private_no_referrer_active(?bool $set = null): bool
{
    static $active = false;
    if ($set !== null) {
        $active = $set;
    }
    return $active;
}

function send_private_no_referrer_headers(): void
{
    private_no_referrer_active(true);
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    header('Referrer-Policy: no-referrer');
    header('Cache-Control: no-store, private');
}

function app_log(string $context, string $message, array $meta = []): void
{
    $cleanContext = preg_replace('/[\r\n\t]+/', ' ', trim($context)) ?? 'app';
    $cleanMessage = preg_replace('/[\r\n]+/', ' ', trim($message)) ?? '';
    $suffix = '';
    if ($meta !== []) {
        $safeMeta = [];
        foreach ($meta as $k => $v) {
            $safeKey = preg_replace('/[^A-Za-z0-9_.-]/', '_', (string) $k) ?? 'k';
            if (is_string($v)) {
                $safeMeta[$safeKey] = preg_replace('/[\r\n]+/', ' ', $v) ?? '';
            } elseif (is_scalar($v) || $v === null) {
                $safeMeta[$safeKey] = $v;
            }
        }
        $encoded = json_encode($safeMeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_string($encoded)) {
            $suffix = ' ' . $encoded;
        }
    }
    error_log('[SENA:' . $cleanContext . '] ' . $cleanMessage . $suffix);
}

function escape_like_pattern(string $value): string
{
    return str_replace(['=', '%', '_'], ['==', '=%', '=_'], $value);
}

function flash_old_input(string $bag, array $data): void
{
    if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
        session_start();
    }
    $_SESSION['sena_old_input'][$bag] = $data;
}

function pull_old_input(string $bag): array
{
    if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
        session_start();
    }
    $data = $_SESSION['sena_old_input'][$bag] ?? [];
    unset($_SESSION['sena_old_input'][$bag]);
    return is_array($data) ? $data : [];
}

function request_exceeded_post_max_size(): bool
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return false;
    }
    $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    return $contentLength > 0 && empty($_POST) && empty($_FILES);
}

send_security_headers();

function normalize_lesson_link_url(string $url): string
{
    $trimmed = trim($url);
    if ($trimmed === '' || preg_match('#^https?://#i', $trimmed) !== 1) {
        return '';
    }

    $validated = filter_var($trimmed, FILTER_VALIDATE_URL);
    return is_string($validated) ? $validated : '';
}

function sanitize_lesson_url_value(string $value, bool $isSrc): ?string
{
    $val = trim(preg_replace('/[\x00-\x1F\x7F]+/', '', $value) ?? '');
    if ($val === '' || str_starts_with($val, '//')) {
        return null;
    }
    if ($isSrc) {
        if (preg_match('#^(?:https?://|/(?!/)|assets/|storage/uploads/|data:image/(?:png|jpeg|webp|gif);base64,)#i', $val) === 1) {
            return $val;
        }
        return null;
    }
    if (preg_match('#^(?:https?://|mailto:|tel:|/(?!/)|\#)#i', $val) === 1) {
        return $val;
    }
    return null;
}

function sanitize_lesson_html(string $html): string
{
    $html = trim($html);
    if ($html === '') {
        return '';
    }

    if (!class_exists('DOMDocument')) {
        return nl2br(e(strip_tags($html)));
    }

    $allowedTags = [
        'p', 'br', 'hr', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'strong', 'b', 'em', 'i', 'u', 's', 'mark', 'small', 'sub', 'sup', 'code', 'pre', 'blockquote',
        'ul', 'ol', 'li', 'dl', 'dt', 'dd',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption', 'colgroup', 'col',
        'div', 'span', 'section', 'article', 'aside', 'header', 'footer', 'figure', 'figcaption', 'details', 'summary',
        'a', 'img',
        // Safe non-submitting interactive workshop controls (no <form>, no formaction, no on*)
        'button', 'input', 'textarea', 'select', 'option', 'label', 'fieldset', 'legend',
    ];
    $dropContentTags = [
        'script', 'style', 'svg', 'math', 'template', 'noscript',
        'iframe', 'object', 'embed', 'applet', 'form', 'meta', 'link', 'base', 'frame', 'frameset',
    ];
    $allowedAttrs = [
        '*' => ['class', 'id', 'title', 'lang', 'dir', 'hidden', 'role', 'aria-label', 'aria-labelledby', 'aria-describedby', 'aria-hidden', 'aria-live', 'aria-pressed', 'aria-expanded', 'aria-controls', 'tabindex'],
        'a' => ['href', 'target', 'rel'],
        'img' => ['src', 'alt', 'width', 'height', 'loading', 'decoding'],
        'th' => ['colspan', 'rowspan', 'scope'],
        'td' => ['colspan', 'rowspan'],
        'col' => ['span'],
        'colgroup' => ['span'],
        'ol' => ['start', 'type'],
        'details' => ['open'],
        'button' => ['type', 'disabled'],
        'input' => ['type', 'name', 'value', 'placeholder', 'maxlength', 'min', 'max', 'step', 'checked', 'disabled', 'readonly'],
        'textarea' => ['name', 'rows', 'cols', 'placeholder', 'maxlength', 'disabled', 'readonly'],
        'select' => ['name', 'disabled'],
        'option' => ['value', 'selected', 'disabled'],
        'label' => ['for'],
    ];
    $allowedInputTypes = ['text', 'number', 'radio', 'checkbox'];

    $sourceDoc = new DOMDocument('1.0', 'UTF-8');
    $previousErrors = libxml_use_internal_errors(true);
    $sourceDoc->loadHTML(
        '<?xml encoding="UTF-8"><div id="sena-lesson-sanitize-root">' . $html . '</div>',
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
    );
    libxml_clear_errors();
    libxml_use_internal_errors($previousErrors);

    $sourceRoot = $sourceDoc->getElementById('sena-lesson-sanitize-root');
    if (!$sourceRoot) {
        return '';
    }

    // Rebuild into a brand-new DOMDocument to eliminate mXSS mutations.
    $cleanDoc = new DOMDocument('1.0', 'UTF-8');
    $cleanRoot = $cleanDoc->createElement('div');
    $cleanDoc->appendChild($cleanRoot);

    $rebuild = static function (DOMNode $srcParent, DOMNode $dstParent) use (&$rebuild, $cleanDoc, $allowedTags, $dropContentTags, $allowedAttrs, $allowedInputTypes): void {
        foreach ($srcParent->childNodes as $child) {
            if ($child instanceof DOMText) {
                $dstParent->appendChild($cleanDoc->createTextNode($child->wholeText));
                continue;
            }
            if (!($child instanceof DOMElement)) {
                continue;
            }

            $tag = strtolower($child->tagName);
            if (in_array($tag, $dropContentTags, true)) {
                continue;
            }
            if (!in_array($tag, $allowedTags, true)) {
                $rebuild($child, $dstParent);
                continue;
            }

            $newEl = $cleanDoc->createElement($tag);
            $tagAllowed = array_merge($allowedAttrs['*'], $allowedAttrs[$tag] ?? []);

            if ($child->hasAttributes()) {
                foreach ($child->attributes as $attr) {
                    $name = strtolower($attr->name);
                    $isSafeDataAttr = preg_match('/^data-(?:ac3-[a-z0-9-]+|swot-quiz|strength-presets|career-presets|q|ans|choice|fb|preset|career|label|step|tab|key|index|group|category|type|quadrant|value|target|action|score)$/', $name) === 1;
                    if (str_starts_with($name, 'on') || $name === 'style' || (!$isSafeDataAttr && !in_array($name, $tagAllowed, true))) {
                        continue;
                    }
                    $val = $attr->value;
                    if ($name === 'href') {
                        $safeHref = sanitize_lesson_url_value($val, false);
                        if ($safeHref === null) {
                            continue;
                        }
                        $val = $safeHref;
                    } elseif ($name === 'src') {
                        $safeSrc = sanitize_lesson_url_value($val, true);
                        if ($safeSrc === null) {
                            continue;
                        }
                        $val = $safeSrc;
                    } elseif ($tag === 'button' && $name === 'type') {
                        $val = 'button';
                    } elseif ($tag === 'input' && $name === 'type') {
                        $lowerType = strtolower(trim($val));
                        $val = in_array($lowerType, $allowedInputTypes, true) ? $lowerType : 'text';
                    }
                    $newEl->setAttribute($name, $val);
                }
            }

            if ($tag === 'button') {
                $newEl->setAttribute('type', 'button');
            } elseif ($tag === 'input' && !$newEl->hasAttribute('type')) {
                $newEl->setAttribute('type', 'text');
            } elseif ($tag === 'a' && strtolower($newEl->getAttribute('target')) === '_blank') {
                $newEl->setAttribute('rel', 'noopener noreferrer');
            } elseif ($tag === 'img' && !$newEl->hasAttribute('loading')) {
                $newEl->setAttribute('loading', 'lazy');
            }

            $dstParent->appendChild($newEl);
            $rebuild($child, $newEl);
        }
    };

    $rebuild($sourceRoot, $cleanRoot);
    $out = '';
    foreach ($cleanRoot->childNodes as $child) {
        $out .= $cleanDoc->saveHTML($child);
    }

    return $out;
}

function allowed_lesson_embed_hosts(): array
{
    return [
        'youtube.com',
        'www.youtube.com',
        'youtube-nocookie.com',
        'www.youtube-nocookie.com',
        'player.vimeo.com',
        'vimeo.com',
        'drive.google.com',
        'docs.google.com',
        'canva.com',
        'www.canva.com',
        'loom.com',
        'www.loom.com',
        'padlet.com',
        'view.genially.com',
        'view.genial.ly',
        'kahoot.it',
        'wordwall.net',
        'www.slideshare.net',
        'onedrive.live.com',
    ];
}

function sanitize_lesson_embed(string $embedHtml): string
{
    $embedHtml = trim($embedHtml);
    if ($embedHtml === '') {
        return '';
    }

    if (!class_exists('DOMDocument')) {
        return '';
    }

    $doc = new DOMDocument('1.0', 'UTF-8');
    $previousErrors = libxml_use_internal_errors(true);
    $doc->loadHTML(
        '<?xml encoding="UTF-8"><div id="sena-embed-root">' . $embedHtml . '</div>',
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
    );
    libxml_clear_errors();
    libxml_use_internal_errors($previousErrors);

    $root = $doc->getElementById('sena-embed-root');
    if (!$root) {
        return '';
    }

    $iframes = $root->getElementsByTagName('iframe');
    if ($iframes->length === 0) {
        return sanitize_lesson_html($embedHtml);
    }

    $allowedHosts = allowed_lesson_embed_hosts();
    $fixedAllow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; fullscreen';
    $out = [];
    foreach ($iframes as $iframe) {
        $src = trim($iframe->getAttribute('src'));
        if ($src === '' || preg_match('#^https://#i', $src) !== 1 || filter_var($src, FILTER_VALIDATE_URL) === false) {
            continue;
        }
        $host = strtolower((string) (parse_url($src, PHP_URL_HOST) ?: ''));
        if ($host === '' || !in_array($host, $allowedHosts, true)) {
            continue;
        }
        $title = trim($iframe->getAttribute('title')) ?: 'สื่อฝังประกอบบทเรียน';
        $out[] = '<iframe src="' . e($src) . '" title="' . e($title) . '" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" sandbox="allow-scripts allow-same-origin allow-presentation allow-popups allow-forms" allow="' . $fixedAllow . '" allowfullscreen></iframe>';
    }

    return implode("\n", $out);
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function app_base_url(): string
{
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $dir = dirname($scriptName);
    $dir = preg_replace('#/(?:admin|auth)$#', '', $dir) ?: '';
    $dir = rtrim($dir, '/');

    return $dir === '' || $dir === '.' ? '' : $dir;
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function flash(?string $message = null, string $type = 'success'): ?array
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if ($message !== null) {
        $_SESSION['flash'] = ['message' => $message, 'type' => $type];
        return null;
    }

    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

function post(string $key, mixed $default = ''): mixed
{
    return $_POST[$key] ?? $default;
}

function get_int(string $key, int $default = 0): int
{
    return isset($_GET[$key]) ? (int) $_GET[$key] : $default;
}

function generate_token(int $bytes = 16): string
{
    return bin2hex(random_bytes($bytes));
}

function ensure_user_role_columns(): void
{
    if (!database_column_exists('users', 'role')) {
        try {
            db()->exec("ALTER TABLE users ADD role ENUM('learner','admin','tambon_admin') NOT NULL DEFAULT 'learner'");
        } catch (PDOException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) !== 1060) {
                throw $exception;
            }
        }
    }
    if (!database_column_exists('users', 'username')) {
        try {
            db()->exec('ALTER TABLE users ADD username VARCHAR(100) NULL, ADD UNIQUE KEY users_username_unique (username)');
        } catch (PDOException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) !== 1060) {
                throw $exception;
            }
        }
    }
}

function migrate_legacy_admin_accounts(): void
{
    static $checked = false;
    if ($checked) {
        return;
    }

    ensure_users_table();
    $pdo = db();
    $legacyTable = $pdo->query(
        "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admin_users'"
    )->fetchColumn();
    if (!$legacyTable) {
        $checked = true;
        return;
    }

    if (!database_column_exists('admin_users', 'migrated_at')) {
        try {
            $pdo->exec('ALTER TABLE admin_users ADD migrated_at TIMESTAMP NULL');
        } catch (PDOException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) !== 1060) {
                throw $exception;
            }
        }
    }

    if (!$pdo->query('SELECT 1 FROM admin_users WHERE migrated_at IS NULL LIMIT 1')->fetchColumn()) {
        $checked = true;
        return;
    }

    $pdo->beginTransaction();
    try {
        $legacyAdmins = $pdo->query('SELECT * FROM admin_users WHERE migrated_at IS NULL ORDER BY id FOR UPDATE')->fetchAll();
        $insert = $pdo->prepare(
            "INSERT INTO users (username, role, password_hash, display_name, last_login_at, created_at, updated_at)
             VALUES (?, 'admin', ?, ?, ?, ?, ?)"
        );
        $markMigrated = $pdo->prepare('UPDATE admin_users SET migrated_at = NOW() WHERE id = ?');
        foreach ($legacyAdmins as $legacyAdmin) {
            $passwordHash = (string) $legacyAdmin['password_hash'];
            // Disable the password supplied by the old default installer.
            $hash = password_verify('123456', $passwordHash) ? null : $passwordHash;
            $insert->execute([
                $legacyAdmin['username'], $hash, $legacyAdmin['display_name'],
                $legacyAdmin['last_login_at'], $legacyAdmin['created_at'], $legacyAdmin['updated_at'],
            ]);
            $markMigrated->execute([(int) $legacyAdmin['id']]);
        }
        $pdo->commit();
        $checked = true;
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
}

function current_admin_user(): ?array
{
    $user = current_user();

    return ($user['role'] ?? '') === 'admin' ? $user : null;
}

function current_admin(): bool
{
    return current_admin_user() !== null;
}

function require_admin(): void
{
    $user = current_user();
    if (!$user) {
        $_SESSION['login_admin_requested'] = true;
        redirect(app_base_url() . '/auth/login.php');
    }
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        exit('คุณไม่มีสิทธิ์เข้าถึงระบบจัดการเว็บไซต์');
    }
}

function grant_admin_role(string $email): void
{
    migrate_legacy_admin_accounts();
    ensure_security_and_audit_tables();
    $email = mb_strtolower(trim($email), 'UTF-8');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('กรุณากรอกอีเมลของบัญชีผู้ใช้');
    }

    $stmt = db()->prepare(
        "UPDATE users SET role = 'admin', session_version = session_version + 1
         WHERE email = ? AND user_type = 'general' AND role = 'learner'
           AND (password_hash IS NOT NULL OR google_id IS NOT NULL OR line_id IS NOT NULL)"
    );
    $stmt->execute([$email]);
    if ($stmt->rowCount() === 0) {
        throw new RuntimeException('กรุณาเลือกบัญชีประชาชนทั่วไปที่เข้าสู่ระบบได้และยังไม่มีสิทธิ์ผู้ดูแล');
    }
    clear_current_user_cache();
}

function revoke_admin_role(int $adminId, int $currentAdminId): void
{
    if ($adminId <= 0 || $adminId === $currentAdminId) {
        throw new RuntimeException('ไม่สามารถถอนสิทธิ์ผู้ดูแลที่กำลังใช้งานอยู่');
    }

    ensure_security_and_audit_tables();
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $activeAdmins = $pdo->query(
            "SELECT id FROM users
             WHERE role = 'admin' AND (password_hash IS NOT NULL OR google_id IS NOT NULL OR line_id IS NOT NULL)
             ORDER BY id FOR UPDATE"
        )->fetchAll(PDO::FETCH_COLUMN);
        $otherAdmins = array_diff($activeAdmins, [$adminId]);
        if (!$otherAdmins) {
            throw new RuntimeException('ระบบต้องมีผู้ดูแลที่เข้าสู่ระบบได้อย่างน้อยหนึ่งบัญชี');
        }
        $stmt = $pdo->prepare("UPDATE users SET role = 'learner', session_version = session_version + 1 WHERE id = ? AND role = 'admin'");
        $stmt->execute([$adminId]);
        if ($stmt->rowCount() === 0) {
            throw new RuntimeException('ไม่พบบัญชีผู้ดูแลที่ต้องการถอนสิทธิ์');
        }
        $pdo->commit();
        clear_current_user_cache();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
}

function fetch_course(int $courseId): ?array
{
    ensure_learning_access_columns();
    $stmt = db()->prepare('SELECT * FROM courses WHERE id = ? AND is_published = 1');
    $stmt->execute([$courseId]);
    $course = $stmt->fetch();
    return $course ?: null;
}

function course_categories(): array
{
    return [
        'lifelong' => 'การเรียนรู้ตลอดชีวิต',
        'self_development' => 'การเรียนรู้เพื่อการพัฒนาตนเอง',
        'qualification_level' => 'การเรียนรู้เพื่อคุณวุฒิตามระดับ',
    ];
}

function default_course_category(): string
{
    return 'lifelong';
}

function normalize_course_category(?string $category): string
{
    $category = (string) $category;
    return array_key_exists($category, course_categories()) ? $category : default_course_category();
}

function course_category_label(?string $category): string
{
    $category = normalize_course_category($category);
    return course_categories()[$category];
}

function normalize_course_access_mode(?string $accessMode): string
{
    return $accessMode === 'public' ? 'public' : 'login_required';
}

function course_access_label(?string $accessMode): string
{
    return normalize_course_access_mode($accessMode) === 'public'
        ? 'สาธารณะ'
        : 'ต้องเข้าสู่ระบบ';
}

function course_is_public(array $course): bool
{
    return normalize_course_access_mode((string) ($course['access_mode'] ?? '')) === 'public';
}

function update_course_publish_status(int $courseId, bool $isPublished): string
{
    if ($courseId <= 0) {
        throw new RuntimeException('ไม่พบหลักสูตรที่ต้องการปรับสถานะ');
    }

    $stmt = db()->prepare('SELECT title FROM courses WHERE id = ?');
    $stmt->execute([$courseId]);
    $title = $stmt->fetchColumn();
    if ($title === false) {
        throw new RuntimeException('ไม่พบหลักสูตรที่ต้องการปรับสถานะ');
    }

    $update = db()->prepare('UPDATE courses SET is_published = ? WHERE id = ?');
    $update->execute([$isPublished ? 1 : 0, $courseId]);

    return (string) $title;
}

function normalize_pass_percent(mixed $raw, float $min = 0.0, float $max = 100.0): float
{
    if (!is_numeric($raw)) {
        throw new RuntimeException('เกณฑ์คะแนนผ่านต้องเป็นตัวเลขระหว่าง ' . (int) $min . ' ถึง ' . (int) $max . ' เปอร์เซ็นต์');
    }
    $value = (float) $raw;
    if (!is_finite($value) || $value < $min || $value > $max) {
        throw new RuntimeException('เกณฑ์คะแนนผ่านต้องอยู่ระหว่าง ' . (int) $min . ' ถึง ' . (int) $max . ' เปอร์เซ็นต์');
    }
    return round($value, 2);
}

function delete_course(int $courseId): string
{
    if ($courseId <= 0) {
        throw new RuntimeException('ไม่พบหลักสูตรที่ต้องการลบ');
    }

    $stmt = db()->prepare('SELECT title FROM courses WHERE id = ?');
    $stmt->execute([$courseId]);
    $title = $stmt->fetchColumn();
    if ($title === false) {
        throw new RuntimeException('ไม่พบหลักสูตรที่ต้องการลบ');
    }

    $sharedQuizSets = db()->prepare(
        'SELECT COUNT(DISTINCT qs.id)
         FROM quiz_sets qs
         INNER JOIN curriculum_items ci ON ci.quiz_set_id = qs.id
         WHERE qs.course_id = ? AND ci.course_id <> ?'
    );
    $sharedQuizSets->execute([$courseId, $courseId]);
    if ((int) $sharedQuizSets->fetchColumn() > 0) {
        throw new RuntimeException('หลักสูตรนี้มีชุดข้อสอบที่ถูกใช้อยู่ในคอร์สอื่น กรุณานำชุดข้อสอบออกจากคอร์สอื่นก่อนลบ');
    }

    ensure_public_quiz_sharing_tables();
    $publicShares = db()->prepare(
        'SELECT COUNT(DISTINCT pqs.id)
         FROM quiz_sets qs
         INNER JOIN public_quiz_shares pqs ON pqs.quiz_set_id = qs.id
         LEFT JOIN public_quiz_attempts pqa ON pqa.share_id = pqs.id AND pqa.certificate_code IS NOT NULL
         WHERE qs.course_id = ? AND (pqs.is_active = 1 OR pqa.id IS NOT NULL)'
    );
    $publicShares->execute([$courseId]);
    if ((int) $publicShares->fetchColumn() > 0) {
        throw new RuntimeException('ไม่สามารถลบหลักสูตรได้ เนื่องจากมีลิงก์แบบทดสอบสาธารณะที่เปิดใช้งานหรือมีเกียรติบัตรสาธารณะที่ออกไปแล้ว กรุณาปิดหรือจัดการลิงก์แบบทดสอบสาธารณะก่อน');
    }

    $delete = db()->prepare('DELETE FROM courses WHERE id = ?');
    $delete->execute([$courseId]);
    if ($delete->rowCount() === 0) {
        throw new RuntimeException('ไม่พบหลักสูตรที่ต้องการลบ');
    }

    return (string) $title;
}

function course_stats(int $courseId): array
{
    ensure_lesson_video_settings_columns();
    $pdo = db();
    $lessons = $pdo->prepare('SELECT COUNT(*), COALESCE(SUM(video_duration_seconds), 0) FROM lessons WHERE course_id = ?');
    $lessons->execute([$courseId]);
    $lessonStats = $lessons->fetch(PDO::FETCH_NUM);

    $pre = $pdo->prepare("SELECT COUNT(*) FROM questions WHERE course_id = ? AND quiz_type = 'pre'");
    $pre->execute([$courseId]);

    $post = $pdo->prepare("SELECT COUNT(*) FROM questions WHERE course_id = ? AND quiz_type = 'post'");
    $post->execute([$courseId]);
    $questions = $pdo->prepare('SELECT COUNT(*) FROM questions WHERE course_id = ?');
    $questions->execute([$courseId]);

    return [
        'lessons' => (int) ($lessonStats[0] ?? 0),
        'video_duration_seconds' => (int) ($lessonStats[1] ?? 0),
        'pre_questions' => (int) $pre->fetchColumn(),
        'post_questions' => (int) $post->fetchColumn(),
        'questions' => (int) $questions->fetchColumn(),
    ];
}

function format_learning_duration(?int $seconds): string
{
    if (($seconds ?? 0) <= 0) {
        return '';
    }

    $minutes = max(1, (int) ceil($seconds / 60));
    $hours = intdiv($minutes, 60);
    $remainingMinutes = $minutes % 60;
    if ($hours === 0) {
        return $minutes . ' นาที';
    }
    if ($remainingMinutes === 0) {
        return $hours . ' ชม.';
    }

    return $hours . ' ชม. ' . $remainingMinutes . ' นาที';
}

function get_attempt(int $attemptId): ?array
{
    ensure_learning_access_columns();
    $stmt = db()->prepare(
        'SELECT a.*, c.title AS course_title, c.pass_percent, c.certificate_title, c.allow_retake
         FROM attempts a
         INNER JOIN courses c ON c.id = a.course_id
         WHERE a.id = ?'
    );
    $stmt->execute([$attemptId]);
    $attempt = $stmt->fetch();
    return $attempt ?: null;
}

function require_attempt(): array
{
    $attemptId = get_int('attempt');
    $token = (string) ($_GET['token'] ?? '');

    if ($attemptId <= 0 || $token === '') {
        flash('ไม่พบข้อมูลการเข้าเรียน กรุณาเริ่มจากหน้าแรก', 'error');
        redirect('index.php');
    }

    $stmt = db()->prepare(
        'SELECT a.*, c.title AS course_title, c.description AS course_description, c.pass_percent, c.certificate_title, c.allow_retake, c.access_mode
         FROM attempts a
         INNER JOIN courses c ON c.id = a.course_id
         WHERE a.id = ? AND a.access_token = ?'
    );
    $stmt->execute([$attemptId, $token]);
    $attempt = $stmt->fetch();

    if ($attempt && $attempt['user_id'] !== null) {
        $user = current_user();
        if (!$user || (int) $attempt['user_id'] !== (int) $user['id']) {
            $attempt = false;
        }
    } elseif ($attempt) {
        if (!course_is_public($attempt) || !guest_attempt_is_remembered($attemptId, $token)) {
            $attempt = false;
        }
    }

    if (!$attempt) {
        flash('ลิงก์การเข้าเรียนไม่ถูกต้องหรือหมดอายุ', 'error');
        redirect('index.php');
    }

    return $attempt;
}

function attempt_url(string $page, array $attempt, array $extra = []): string
{
    $query = array_merge([
        'attempt' => $attempt['id'],
        'token' => $attempt['access_token'],
    ], $extra);

    return $page . '?' . http_build_query($query);
}

function app_absolute_url(string $path = ''): string
{
    if ($path !== '' && preg_match('#^https?://#i', $path)) {
        return $path;
    }

    return rtrim(APP_URL, '/') . '/' . ltrim($path, '/');
}

function course_share_url(int $courseId): string
{
    return app_absolute_url('start.php?' . http_build_query(['course_id' => $courseId]));
}

function remember_login_course(int $courseId): void
{
    if ($courseId <= 0) {
        return;
    }
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $_SESSION['login_course_id'] = $courseId;
}

function post_login_redirect_path(string $default = '../index.php'): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $courseId = (int) ($_SESSION['login_course_id'] ?? 0);
    $adminRequested = !empty($_SESSION['login_admin_requested']);
    unset($_SESSION['login_course_id'], $_SESSION['login_admin_requested']);

    if ($adminRequested && ($dashboard = course_manager_dashboard(current_user())) !== null) {
        return '../admin/' . $dashboard;
    }

    return $courseId > 0
        ? '../start.php?' . http_build_query(['course_id' => $courseId])
        : $default;
}

function learning_export_api_key(): string
{
    return defined('LEARNING_EXPORT_API_KEY') ? trim((string) LEARNING_EXPORT_API_KEY) : '';
}

function request_api_key(): string
{
    $key = trim((string) ($_SERVER['HTTP_X_API_KEY'] ?? ''));
    if ($key !== '') {
        return $key;
    }

    $authorization = trim((string) (
        $_SERVER['HTTP_AUTHORIZATION']
        ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
        ?? ''
    ));
    if (preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)) {
        return trim((string) $matches[1]);
    }

    return '';
}

function send_api_no_store_headers(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    header('Cache-Control: no-store, private');
    header('Pragma: no-cache');
    header('Vary: X-API-Key, Authorization');
}

function api_request_is_secure(): bool
{
    if (PHP_SAPI === 'cli' || app_request_is_https()) {
        return true;
    }
    $host = strtolower(trim((string) ($_SERVER['SERVER_NAME'] ?? $_SERVER['HTTP_HOST'] ?? '')));
    $host = preg_replace('/:\d+$/', '', $host) ?? $host;
    return in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true);
}

function learning_export_api_authorized(): bool
{
    $expected = learning_export_api_key();
    $incoming = request_api_key();

    return $expected !== '' && $incoming !== '' && hash_equals($expected, $incoming);
}

function get_or_create_attempt(int $courseId, int $userId, string $learnerName): array
{
    ensure_learning_access_columns();
    $pdo = db();
    $startedTx = !$pdo->inTransaction();
    if ($startedTx) {
        $pdo->beginTransaction();
    }
    try {
        // Lock the user row to serialize concurrent attempt creations for the same learner+course.
        $lockUser = $pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
        $lockUser->execute([$userId]);

        $stmt = $pdo->prepare(
            'SELECT a.*, c.title AS course_title, c.pass_percent, c.certificate_title, c.allow_retake
             FROM attempts a
             INNER JOIN courses c ON c.id = a.course_id
             WHERE a.course_id = ? AND a.user_id = ?
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT 1
             FOR UPDATE'
        );
        $stmt->execute([$courseId, $userId]);
        $latest = $stmt->fetch();

        if ($latest && $latest['status'] !== 'passed') {
            if ($startedTx) {
                $pdo->commit();
            }
            return $latest;
        }
        if ($latest && (int) $latest['allow_retake'] !== 1) {
            throw new RuntimeException('หลักสูตรนี้ไม่เปิดให้เรียนซ้ำ คุณสามารถเปิดดูผลการเรียนเดิมได้');
        }

        $token = generate_token(16);
        $stmt = $pdo->prepare(
            'INSERT INTO attempts (course_id, user_id, learner_name, access_token, status)
             VALUES (?, ?, ?, ?, "registered")'
        );
        $stmt->execute([$courseId, $userId, trim($learnerName), $token]);
        $attemptId = (int) $pdo->lastInsertId();
        $attempt = get_attempt($attemptId);
        if (!$attempt) {
            throw new RuntimeException('ไม่สามารถสร้างรายการเข้าเรียนได้');
        }
        if ($startedTx) {
            $pdo->commit();
        }
        return $attempt;
    } catch (Throwable $exception) {
        if ($startedTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function remember_guest_attempt(array $attempt): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $attemptId = (int) ($attempt['id'] ?? 0);
    $token = (string) ($attempt['access_token'] ?? '');
    if ($attemptId > 0 && $token !== '') {
        $_SESSION['guest_attempt_tokens'][$attemptId] = $token;
    }
}

function guest_attempt_is_remembered(int $attemptId, string $token): bool
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $remembered = (string) ($_SESSION['guest_attempt_tokens'][$attemptId] ?? '');
    return $remembered !== '' && hash_equals($remembered, $token);
}

function session_guest_attempts(bool $certificatesOnly = false): array
{
    ensure_learning_access_columns();
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $tokens = $_SESSION['guest_attempt_tokens'] ?? [];
    if (!is_array($tokens) || $tokens === []) {
        return [];
    }

    $ids = array_values(array_filter(array_map('intval', array_keys($tokens)), static fn (int $id): bool => $id > 0));
    if ($ids === []) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $certificateSql = $certificatesOnly ? ' AND a.certificate_code IS NOT NULL' : '';
    $stmt = db()->prepare(
        "SELECT a.*, c.title AS course_title, c.pass_percent, c.certificate_title, c.allow_retake, c.access_mode
         FROM attempts a
         INNER JOIN courses c ON c.id = a.course_id
         WHERE a.user_id IS NULL AND c.access_mode = 'public' AND a.id IN ({$placeholders}){$certificateSql}
         ORDER BY a.created_at DESC, a.id DESC"
    );
    $stmt->execute($ids);

    $attempts = [];
    foreach ($stmt->fetchAll() as $attempt) {
        $attemptId = (int) $attempt['id'];
        $rememberedToken = (string) ($tokens[$attemptId] ?? '');
        if ($rememberedToken === '' || !hash_equals($rememberedToken, (string) $attempt['access_token'])) {
            continue;
        }
        $courseId = (int) $attempt['course_id'];
        if (!isset($attempts[$courseId])) {
            $attempts[$courseId] = $attempt;
        }
    }

    return $attempts;
}

function get_or_create_guest_attempt(int $courseId, string $learnerName): array
{
    ensure_learning_access_columns();
    $course = fetch_course($courseId);
    if (!$course || !course_is_public($course)) {
        throw new RuntimeException('หลักสูตรนี้ต้องเข้าสู่ระบบก่อนเริ่มเรียน');
    }

    $learnerName = preg_replace('/\s+/u', ' ', trim($learnerName)) ?: '';
    if (mb_strlen($learnerName, 'UTF-8') < 3 || mb_strlen($learnerName, 'UTF-8') > 255 || !preg_match('/\S+\s+\S+/u', $learnerName)) {
        throw new RuntimeException('กรุณากรอกชื่อและนามสกุลให้ครบถ้วน เพื่อใช้ออกเกียรติบัตร');
    }

    $latest = session_guest_attempts()[$courseId] ?? null;
    if ($latest && trim((string) $latest['learner_name']) === $learnerName) {
        if ($latest['status'] !== 'passed') {
            return $latest;
        }
        if ((int) $latest['allow_retake'] !== 1) {
            throw new RuntimeException('หลักสูตรนี้ไม่เปิดให้เรียนซ้ำ คุณสามารถเปิดดูผลการเรียนเดิมได้');
        }
    }

    $token = generate_token(12);
    $stmt = db()->prepare(
        'INSERT INTO attempts (course_id, user_id, learner_name, access_token, status)
         VALUES (?, NULL, ?, ?, "registered")'
    );
    $stmt->execute([$courseId, $learnerName, $token]);
    $attempt = get_attempt((int) db()->lastInsertId());
    if (!$attempt) {
        throw new RuntimeException('ไม่สามารถสร้างรายการเข้าเรียนได้');
    }
    remember_guest_attempt($attempt);

    return $attempt;
}

function latest_user_attempts_by_course(int $userId): array
{
    return select_user_attempts_by_course($userId, false);
}

function user_certificate_attempts_by_course(int $userId): array
{
    return select_user_attempts_by_course($userId, true);
}

function select_user_attempts_by_course(int $userId, bool $certificatesOnly): array
{
    ensure_learning_access_columns();
    $pdo = db();
    if (!$pdo->inTransaction()) {
        ensure_database_migration('attempts-user-course-created-v1', static function (PDO $pdo): void {
            if (!database_index_exists('attempts', 'attempts_user_course_created')) {
                $pdo->exec('ALTER TABLE attempts ADD INDEX attempts_user_course_created (user_id, course_id, created_at, id)');
            }
        });
    }
    $direction = $certificatesOnly ? 'ASC' : 'DESC';
    $certificateFilter = $certificatesOnly ? ' AND candidate.certificate_code IS NOT NULL' : '';
    $stmt = $pdo->prepare(
        "SELECT a.*, c.title AS course_title, c.pass_percent, c.certificate_title, c.allow_retake
         FROM (SELECT DISTINCT course_id FROM attempts WHERE user_id = ?) enrolled
         INNER JOIN attempts a ON a.id = (
             SELECT candidate.id FROM attempts candidate
             WHERE candidate.user_id = ? AND candidate.course_id = enrolled.course_id{$certificateFilter}
             ORDER BY candidate.created_at {$direction}, candidate.id {$direction} LIMIT 1
         )
         INNER JOIN courses c ON c.id = a.course_id
         ORDER BY a.created_at {$direction}, a.id {$direction}"
    );
    $stmt->execute([$userId, $userId]);
    $attempts = [];
    while ($attempt = $stmt->fetch()) {
        $attempts[(int) $attempt['course_id']] = $attempt;
    }

    return $attempts;
}

function session_guest_certificate_for_learner(int $courseId, string $learnerName): ?array
{
    ensure_learning_access_columns();
    if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
        session_start();
    }

    $tokens = $_SESSION['guest_attempt_tokens'] ?? [];
    if (!is_array($tokens) || $tokens === []) {
        return null;
    }

    $normalizedTarget = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $learnerName) ?? $learnerName), 'UTF-8');
    if ($normalizedTarget === '') {
        return null;
    }

    $ids = array_values(array_filter(array_map('intval', array_keys($tokens)), static fn (int $id): bool => $id > 0));
    if ($ids === []) {
        return null;
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare(
        "SELECT a.*, c.title AS course_title, c.pass_percent, c.certificate_title, c.allow_retake, c.access_mode
         FROM attempts a
         INNER JOIN courses c ON c.id = a.course_id
         WHERE a.user_id IS NULL
           AND a.course_id = ?
           AND c.access_mode = 'public'
           AND a.status = 'passed'
           AND a.certificate_code IS NOT NULL
           AND a.id IN ({$placeholders})
         ORDER BY a.created_at ASC, a.id ASC"
    );
    $stmt->execute(array_merge([$courseId], $ids));
    foreach ($stmt->fetchAll() as $candidate) {
        $attemptId = (int) $candidate['id'];
        $rememberedToken = (string) ($tokens[$attemptId] ?? '');
        if ($rememberedToken === '' || !hash_equals($rememberedToken, (string) $candidate['access_token'])) {
            continue;
        }
        $candidateName = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $candidate['learner_name']) ?? (string) $candidate['learner_name']), 'UTF-8');
        if ($candidateName === $normalizedTarget) {
            return $candidate;
        }
    }

    return null;
}

function certificate_attempt_for_attempt(array $attempt): ?array
{
    if (!empty($attempt['certificate_code'])) {
        return $attempt;
    }
    if (empty($attempt['course_id'])) {
        return null;
    }

    if (empty($attempt['user_id'])) {
        // Isolate shared-browser guest certificates by course + normalized learner name
        // so a second learner on the same computer gets their own certificate.
        return session_guest_certificate_for_learner(
            (int) $attempt['course_id'],
            (string) ($attempt['learner_name'] ?? '')
        );
    }

    $attempts = user_certificate_attempts_by_course((int) $attempt['user_id']);
    return $attempts[(int) $attempt['course_id']] ?? null;
}

function certificate_attempt_by_code(string $certificateCode): ?array
{
    ensure_learning_access_columns();
    $certificateCode = trim($certificateCode);
    if ($certificateCode === '') {
        return null;
    }

    $stmt = db()->prepare(
        'SELECT a.*,
                c.title AS course_title,
                c.description AS course_description,
                c.category AS course_category,
                c.cover_url AS course_cover_url,
                c.pass_percent,
                c.certificate_title,
                c.allow_retake,
                "course" AS certificate_source
         FROM attempts a
         INNER JOIN courses c ON c.id = a.course_id
         WHERE a.certificate_code = ? AND a.status = "passed"
         LIMIT 1'
    );
    $stmt->execute([$certificateCode]);
    $attempt = $stmt->fetch();
    if ($attempt) {
        return $attempt;
    }

    ensure_public_quiz_sharing_tables();
    $stmt = db()->prepare(
        'SELECT pqa.*,
                qs.course_id,
                pqs.public_title AS course_title,
                pqs.welcome_message AS course_description,
                c.category AS course_category,
                c.cover_url AS course_cover_url,
                pqs.pass_percent,
                pqs.certificate_mode,
                c.certificate_title,
                1 AS allow_retake,
                pqa.submitted_at AS issued_at,
                "public_quiz" AS certificate_source
         FROM public_quiz_attempts pqa
         INNER JOIN public_quiz_shares pqs ON pqs.id = pqa.share_id
         INNER JOIN quiz_sets qs ON qs.id = pqs.quiz_set_id
         INNER JOIN courses c ON c.id = qs.course_id
         WHERE pqa.certificate_code = ? AND pqa.status = "passed"
         LIMIT 1'
    );
    $stmt->execute([$certificateCode]);
    $attempt = $stmt->fetch();

    return $attempt ?: null;
}

function generate_unique_certificate_code(string $prefix = 'SENA', string $table = 'attempts'): string
{
    $allowedTables = ['attempts', 'public_quiz_attempts'];
    $safeTable = in_array($table, $allowedTables, true) ? $table : 'attempts';
    $check = db()->prepare("SELECT 1 FROM `{$safeTable}` WHERE certificate_code = ? LIMIT 1");
    for ($attempt = 0; $attempt < 5; $attempt++) {
        // 64-bit random hex suffix (16 uppercase hex characters).
        $code = $prefix . '-' . date('Ymd') . '-' . strtoupper(generate_token(8));
        $check->execute([$code]);
        if (!$check->fetchColumn()) {
            return $code;
        }
    }
    return $prefix . '-' . date('Ymd') . '-' . strtoupper(generate_token(10));
}

function certificate_code_for_attempt(array $attempt): ?string
{
    $certificateAttempt = certificate_attempt_for_attempt($attempt);
    if ($certificateAttempt) {
        return null;
    }

    return generate_unique_certificate_code('SENA', 'attempts');
}

function attempt_progress_percent(array $attempt, ?array $counts = null): int
{
    if (($attempt['status'] ?? '') === 'passed') {
        return 100;
    }

    $counts ??= curriculum_summary($attempt);
    if ((int) $counts['required'] === 0) {
        return 0;
    }

    return (int) round(((int) $counts['completed'] / (int) $counts['required']) * 100);
}

function answer_to_text(array $answer): string
{
    if (isset($answer['value'])) {
        return trim((string) $answer['value']);
    }

    if (isset($answer['values']) && is_array($answer['values'])) {
        $values = array_map('strval', $answer['values']);
        sort($values);
        return implode('|', $values);
    }

    return '';
}

function normalize_answer(string $value): string
{
    // Strip zero-width & BOM characters
    $value = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $value) ?? $value;
    // Normalize Thai Sara Am (nikhahit + sara aa -> sara am) and NFC when intl is available
    $value = str_replace("\u{0E4D}\u{0E32}", "\u{0E33}", $value);
    if (class_exists('Normalizer')) {
        $nfc = Normalizer::normalize($value, Normalizer::FORM_C);
        if (is_string($nfc)) {
            $value = $nfc;
        }
    }
    // Collapse all Unicode whitespace before trimming & case-folding
    $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
    return mb_strtolower(trim($value), 'UTF-8');
}

function normalize_submitted_quiz_answer(array $question, mixed $given): string|array
{
    if (($question['question_type'] ?? '') === 'multiple_choice') {
        if (!is_array($given)) {
            return [];
        }
        $clean = [];
        foreach ($given as $item) {
            if (!is_scalar($item)) {
                continue;
            }
            $text = trim((string) $item);
            if ($text !== '') {
                $clean[] = $text;
            }
        }
        return array_values(array_unique($clean));
    }

    if (is_array($given)) {
        return '';
    }
    return is_scalar($given) ? trim((string) $given) : '';
}

function submitted_quiz_answer_is_empty(array $question, mixed $given): bool
{
    $normalized = normalize_submitted_quiz_answer($question, $given);
    return is_array($normalized) ? $normalized === [] : $normalized === '';
}

function score_quiz(int $courseId, string $quizType, array $submitted): array
{
    $stmt = db()->prepare(
        'SELECT * FROM questions
         WHERE course_id = ? AND quiz_type = ?
         ORDER BY sort_order, id'
    );
    $stmt->execute([$courseId, $quizType]);
    $questions = $stmt->fetchAll();
    $total = count($questions);
    $correct = 0;
    $details = [];

    foreach ($questions as $question) {
        $qid = (string) $question['id'];
        $given = $submitted[$qid] ?? null;
        $correctAnswers = json_decode($question['correct_answers'], true) ?: [];
        $isCorrect = false;

        if ($question['question_type'] === 'multiple_choice') {
            $givenValues = normalize_submitted_quiz_answer($question, $given);
            sort($givenValues);
            $expected = array_values(array_unique(array_map(static fn ($v): string => trim((string) $v), $correctAnswers)));
            sort($expected);
            $isCorrect = $givenValues !== [] && $givenValues === $expected;
        } else {
            $givenText = normalize_answer((string) normalize_submitted_quiz_answer($question, $given));
            foreach ($correctAnswers as $answer) {
                if ($givenText !== '' && $givenText === normalize_answer((string) $answer)) {
                    $isCorrect = true;
                    break;
                }
            }
        }

        if ($isCorrect) {
            $correct++;
        }

        $details[] = [
            'question_id' => (int) $question['id'],
            'prompt' => $question['prompt'],
            'given' => $given,
            'correct_answers' => $correctAnswers,
            'is_correct' => $isCorrect,
        ];
    }

    $percent = $total > 0 ? round(($correct / $total) * 100, 2) : 0;

    return compact('total', 'correct', 'percent', 'details');
}

function ensure_course_quiz_shuffle_columns(): void
{
    ensure_database_migration('course-quiz-shuffle-v1', static function (PDO $pdo): void {
        $columns = [
            'shuffle_pre_choices' => "ALTER TABLE courses ADD shuffle_pre_choices TINYINT(1) NOT NULL DEFAULT 0 AFTER pass_percent",
            'shuffle_post_choices' => "ALTER TABLE courses ADD shuffle_post_choices TINYINT(1) NOT NULL DEFAULT 0 AFTER shuffle_pre_choices",
        ];

        foreach ($columns as $column => $sql) {
            if (!database_column_exists('courses', $column)) {
                $pdo->exec($sql);
            }
        }
    });
}

function save_course_quiz_shuffle_settings(int $courseId, bool $shufflePreChoices, bool $shufflePostChoices): void
{
    ensure_course_quiz_shuffle_columns();
    $stmt = db()->prepare(
        'UPDATE courses
         SET shuffle_pre_choices = ?, shuffle_post_choices = ?
         WHERE id = ?'
    );
    $stmt->execute([$shufflePreChoices ? 1 : 0, $shufflePostChoices ? 1 : 0, $courseId]);
}

function quiz_choices_should_shuffle(int $courseId, string $quizType): bool
{
    ensure_course_quiz_shuffle_columns();
    $column = $quizType === 'post' ? 'shuffle_post_choices' : 'shuffle_pre_choices';
    $stmt = db()->prepare("SELECT {$column} FROM courses WHERE id = ?");
    $stmt->execute([$courseId]);

    return (int) $stmt->fetchColumn() === 1;
}

function shuffle_quiz_choices(array $choices, bool $enabled): array
{
    if ($enabled && count($choices) > 1) {
        shuffle($choices);
    }

    return $choices;
}

function save_score(int $attemptId, string $quizType, array $result): void
{
    $pdo = db();
    $columnScore = $quizType === 'pre' ? 'pre_score' : 'post_score';
    $columnTotal = $quizType === 'pre' ? 'pre_total' : 'post_total';
    $status = $quizType === 'pre' ? 'pretest_done' : 'posttest_done';

    $stmt = $pdo->prepare(
        "UPDATE attempts
         SET {$columnScore} = ?, {$columnTotal} = ?, status = ?, updated_at = NOW()
         WHERE id = ?"
    );
    $stmt->execute([$result['correct'], $result['total'], $status, $attemptId]);

    if ($quizType === 'post') {
        $attempt = get_attempt($attemptId);
        $passed = $attempt && $result['percent'] >= (float) $attempt['pass_percent'];
        $status = $passed ? 'passed' : 'posttest_done';
        $certCode = $passed && $attempt ? certificate_code_for_attempt($attempt) : null;
        $stmt = $pdo->prepare(
            'UPDATE attempts
             SET status = ?, certificate_code = COALESCE(certificate_code, ?), updated_at = NOW()
             WHERE id = ?'
        );
        $stmt->execute([$status, $certCode, $attemptId]);
    }
}

function format_score(?int $score, ?int $total): string
{
    if ($score === null || $total === null) {
        return '-';
    }

    return $score . '/' . $total;
}

function default_certificate_positions(): array
{
    return [
        'background' => ['x' => 50, 'y' => 50, 'w' => 1024, 'h' => 724],
        'logo' => ['x' => 50, 'y' => 12],
        'title' => ['x' => 50, 'y' => 25],
        'name' => ['x' => 50, 'y' => 37],
        'body' => ['x' => 50, 'y' => 51],
        'course' => ['x' => 50, 'y' => 64],
        'signature_image' => ['x' => 50, 'y' => 75],
        'signature' => ['x' => 50, 'y' => 78],
        'issuer' => ['x' => 50, 'y' => 84.5],
        'code' => ['x' => 50, 'y' => 91],
    ];
}

function get_certificate_settings(int $courseId): array
{
    $stmt = db()->prepare('SELECT * FROM certificate_settings WHERE course_id = ?');
    $stmt->execute([$courseId]);
    $settings = $stmt->fetch() ?: [];

    $settings['issuer_name'] = $settings['issuer_name'] ?? CERTIFICATE_ISSUER;
    $settings['signature_name'] = $settings['signature_name'] ?? CERTIFICATE_SIGNATURE;
    $settings['title_text'] = $settings['title_text'] ?? 'เกียรติบัตรการผ่านหลักสูตร';
    $settings['body_text'] = $settings['body_text'] ?? 'เพื่อแสดงว่าได้ผ่านการเรียนรู้ในหลักสูตร {{course}} โดยผ่านแบบทดสอบหลังเรียนตามเกณฑ์ที่กำหนด';
    $settings['positions'] = clean_certificate_positions((string) ($settings['positions'] ?? ''));
    $settings['positions']['logo'] = normalize_certificate_image_position(
        $settings['positions']['logo'],
        $settings['logo_image'] ?? null
    );
    $settings['positions']['signature_image'] = normalize_certificate_image_position(
        $settings['positions']['signature_image'],
        $settings['signature_image'] ?? null
    );

    return $settings;
}

function normalize_certificate_image_position(array $position, ?string $path): array
{
    if (empty($position['w']) || !$path) {
        return $position;
    }

    $imagePath = __DIR__ . '/../' . ltrim($path, '/');
    if (!is_file($imagePath)) {
        return $position;
    }

    $size = @getimagesize($imagePath);
    if (!$size || empty($size[0]) || empty($size[1])) {
        return $position;
    }

    $position['h'] = round(((float) $position['w'] * (float) $size[1]) / (float) $size[0], 2);
    return $position;
}

function public_upload_url(?string $path): string
{
    if (!$path) {
        return '';
    }

    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }

    return app_base_url() . '/' . ltrim($path, '/');
}

function validate_uploaded_image_file(string $field, int $maxBytes, string $label): ?array
{
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
        return null;
    }

    $errorCode = (int) ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errorCode === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($errorCode === UPLOAD_ERR_INI_SIZE || $errorCode === UPLOAD_ERR_FORM_SIZE) {
        $maxMb = max(1, (int) round($maxBytes / (1024 * 1024)));
        throw new RuntimeException('ขนาดไฟล์ ' . $label . ' เกินขีดจำกัด (ไม่เกิน ' . $maxMb . ' MB)');
    }
    if ($errorCode !== UPLOAD_ERR_OK) {
        throw new RuntimeException('อัปโหลดไฟล์ ' . $label . ' ไม่สมบูรณ์ กรุณาลองใหม่');
    }

    $tmpName = (string) ($_FILES[$field]['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        throw new RuntimeException('ไม่พบไฟล์ ' . $label . ' ที่อัปโหลด');
    }

    $fileSize = (int) ($_FILES[$field]['size'] ?? 0);
    if ($fileSize <= 0 || $fileSize > $maxBytes) {
        $maxMb = max(1, (int) round($maxBytes / (1024 * 1024)));
        throw new RuntimeException('ขนาดไฟล์ ' . $label . ' ต้องไม่เกิน ' . $maxMb . ' MB');
    }

    $allowed = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
    $mime = mime_content_type($tmpName) ?: '';
    if (!isset($allowed[$mime])) {
        throw new RuntimeException($label . ' ต้องเป็นไฟล์ PNG, JPG หรือ WEBP เท่านั้น');
    }

    // Check pixel dimensions BEFORE GD decode to block image-decompression OOM bombs.
    $info = @getimagesize($tmpName);
    if (!is_array($info) || empty($info[0]) || empty($info[1])) {
        throw new RuntimeException('ไฟล์ ' . $label . ' เสียหายหรือไม่ใช่รูปภาพที่ถูกต้อง');
    }
    $width = (int) $info[0];
    $height = (int) $info[1];
    $maxEdge = 8000;
    $maxPixels = 32_000_000;
    if ($width > $maxEdge || $height > $maxEdge || ($width * $height) > $maxPixels) {
        throw new RuntimeException('ความละเอียดของ ' . $label . ' สูงเกินกำหนด (ไม่เกิน 8000x8000 พิกเซล)');
    }

    return [
        'tmp_name' => $tmpName,
        'mime' => $mime,
        'ext' => $allowed[$mime],
        'width' => $width,
        'height' => $height,
        'size' => $fileSize,
    ];
}

function save_course_cover_upload(int $courseId): ?string
{
    $upload = validate_uploaded_image_file('cover_image', 5 * 1024 * 1024, 'ภาพปกหลักสูตร');
    if ($upload === null) {
        return null;
    }

    $dir = __DIR__ . '/../storage/uploads/course-covers';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('สร้างโฟลเดอร์เก็บภาพปกหลักสูตรไม่สำเร็จ');
    }

    $baseName = 'course-' . $courseId . '-cover-' . time() . '-' . generate_token(6);
    $optimizedPath = optimize_uploaded_cover_image($upload['tmp_name'], $dir . '/' . $baseName);
    if ($optimizedPath !== null) {
        return 'storage/uploads/course-covers/' . basename($optimizedPath);
    }

    // Fail closed when GD is available but decode/re-encode fails (corrupt/polyglot image).
    if (function_exists('imagecreatefromstring') && function_exists('imagecreatetruecolor')) {
        throw new RuntimeException('ไม่สามารถประมวลผลไฟล์ภาพปกหลักสูตรได้ กรุณาเลือกไฟล์ PNG, JPG หรือ WEBP ที่สมบูรณ์');
    }

    $filename = $baseName . '.' . $upload['ext'];
    $target = $dir . '/' . $filename;
    if (!move_uploaded_file($upload['tmp_name'], $target)) {
        throw new RuntimeException('อัปโหลดภาพปกหลักสูตรไม่สำเร็จ');
    }

    return 'storage/uploads/course-covers/' . $filename;
}

function optimize_uploaded_cover_image(string $tmpFile, string $targetBasePath): ?string
{
    if (!function_exists('imagecreatefromstring') || !function_exists('imagecreatetruecolor')) {
        return null;
    }

    $raw = @file_get_contents($tmpFile);
    if ($raw === false) {
        return null;
    }

    $src = @imagecreatefromstring($raw);
    if (!$src) {
        return null;
    }

    $srcW = imagesx($src);
    $srcH = imagesy($src);
    if ($srcW <= 0 || $srcH <= 0) {
        if (PHP_VERSION_ID < 80000) {
            imagedestroy($src);
        }
        return null;
    }

    $maxW = 960;
    $maxH = 540;
    $scale = min(1.0, $maxW / $srcW, $maxH / $srcH);
    $dstW = max(1, (int) round($srcW * $scale));
    $dstH = max(1, (int) round($srcH * $scale));

    $dst = imagecreatetruecolor($dstW, $dstH);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    $transparent = imagecolorallocatealpha($dst, 255, 255, 255, 127);
    imagefilledrectangle($dst, 0, 0, $dstW, $dstH, $transparent);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
    if (PHP_VERSION_ID < 80000) {
        imagedestroy($src);
    }

    $outPath = null;
    if (function_exists('imagewebp')) {
        $candidate = $targetBasePath . '.webp';
        if (@imagewebp($dst, $candidate, 82) && is_file($candidate)) {
            $outPath = $candidate;
        }
    }
    if ($outPath === null && function_exists('imagepng')) {
        $candidate = $targetBasePath . '.png';
        if (@imagepng($dst, $candidate, 6) && is_file($candidate)) {
            $outPath = $candidate;
        }
    }
    if ($outPath === null && function_exists('imagejpeg')) {
        $candidate = $targetBasePath . '.jpg';
        if (@imagejpeg($dst, $candidate, 85) && is_file($candidate)) {
            $outPath = $candidate;
        }
    }
    if (PHP_VERSION_ID < 80000) {
        imagedestroy($dst);
    }

    return $outPath;
}

function save_certificate_upload(string $field, int $courseId): ?string
{
    $upload = validate_uploaded_image_file($field, 8 * 1024 * 1024, 'ภาพเกียรติบัตร (' . $field . ')');
    if ($upload === null) {
        return null;
    }

    $dir = __DIR__ . '/../storage/uploads/certificates';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('สร้างโฟลเดอร์เก็บภาพเกียรติบัตรไม่สำเร็จ');
    }

    $filename = 'course-' . $courseId . '-' . $field . '-' . time() . '-' . generate_token(4) . '.' . $upload['ext'];
    $target = $dir . '/' . $filename;
    if (!move_uploaded_file($upload['tmp_name'], $target)) {
        throw new RuntimeException('อัปโหลดไฟล์เกียรติบัตรไม่สำเร็จ');
    }

    return 'storage/uploads/certificates/' . $filename;
}

function certificate_library_image_type(string $path): ?string
{
    if (preg_match('~\Astorage/uploads/certificates/(?:course-\d+|quiz-share-\d+)-(background_image|logo_image|signature_image)-\d+(?:-[a-f0-9]+)?\.(?:png|jpe?g|webp)\z~i', $path, $matches) !== 1) {
        return null;
    }

    $file = __DIR__ . '/../' . $path;
    return is_file($file) && !is_link($file) ? strtolower($matches[1]) : null;
}

function selected_certificate_library_images(array $data, array $current): array
{
    $images = [];
    foreach (['background_image', 'logo_image', 'signature_image'] as $field) {
        $stored = $current[$field] ?? null;
        $key = 'existing_' . $field;
        if (!array_key_exists($key, $data)) {
            $images[$field] = $stored;
            continue;
        }

        $selection = $data[$key];
        if (!is_string($selection) || ($selection !== '' && $selection !== $stored && certificate_library_image_type($selection) !== $field)) {
            throw new RuntimeException('กรุณาเลือกรูปจากคลังภาพตามประเภทที่กำหนด');
        }
        $images[$field] = $selection === '' ? null : $selection;
    }

    return $images;
}

function clean_certificate_color(mixed $value): ?string
{
    if (!is_string($value)) {
        return null;
    }
    $trimmed = trim($value);
    return preg_match('/^#[0-9a-fA-F]{3,8}$/', $trimmed) === 1 ? strtolower($trimmed) : null;
}

function clean_certificate_font_family(mixed $value): ?string
{
    if (!is_string($value)) {
        return null;
    }
    $allowed = ['Sarabun', 'Charm', 'Mitr', 'Chakra Petch', 'Sriracha', 'Anuphan', 'Noto Sans Thai', 'sans-serif', 'serif'];
    $trimmed = trim($value, " \t\n\r\0\x0B'\"");
    return in_array($trimmed, $allowed, true) ? $trimmed : null;
}

function clean_certificate_font_weight(mixed $value): ?string
{
    if (!is_string($value) && !is_int($value)) {
        return null;
    }
    $trimmed = strtolower(trim((string) $value));
    $allowed = ['300', '400', '500', '600', '700', '800', '900', 'normal', 'bold'];
    return in_array($trimmed, $allowed, true) ? $trimmed : null;
}

function clean_certificate_text_align(mixed $value): ?string
{
    if (!is_string($value)) {
        return null;
    }
    $trimmed = strtolower(trim($value));
    return in_array($trimmed, ['left', 'center', 'right'], true) ? $trimmed : null;
}

function clean_certificate_text_mode(mixed $value): ?string
{
    if (!is_string($value)) {
        return null;
    }
    $trimmed = strtolower(trim($value));
    return in_array($trimmed, ['wrap', 'proportional', 'squeeze', 'autofit'], true) ? $trimmed : null;
}

function clean_certificate_asset_src(mixed $value): ?string
{
    if (!is_string($value)) {
        return null;
    }
    $trimmed = trim($value);
    if ($trimmed === '') {
        return null;
    }
    if (preg_match('#^data:image/(?:png|jpeg|jpg|webp);base64,[A-Za-z0-9+/=\s]+$#i', $trimmed) === 1) {
        return $trimmed;
    }
    if (preg_match('#^https?://#i', $trimmed) === 1 && filter_var($trimmed, FILTER_VALIDATE_URL) !== false) {
        return $trimmed;
    }
    if (preg_match('#^storage/uploads/certificates/[A-Za-z0-9._-]+$#', $trimmed) === 1) {
        return $trimmed;
    }
    return null;
}

function clean_certificate_positions(string $json): array
{
    $incoming = json_decode($json, true);
    if (!is_array($incoming)) {
        return default_certificate_positions();
    }

    $positions = default_certificate_positions();
    foreach ($incoming as $key => $item) {
        if (!is_array($item) || !is_string($key)) {
            continue;
        }
        if (!isset($positions[$key]) && preg_match('/^custom_(?:text|image)_[A-Za-z0-9_-]{1,64}$/', $key) !== 1) {
            continue;
        }

        $defaultX = isset($positions[$key]['x']) ? $positions[$key]['x'] : 50.0;
        $defaultY = isset($positions[$key]['y']) ? $positions[$key]['y'] : 50.0;
        $x = max(0, min(100, (float) ($item['x'] ?? $defaultX)));
        $y = max(0, min(100, (float) ($item['y'] ?? $defaultY)));
        $fontSize = isset($item['fontSize']) && is_numeric($item['fontSize'])
            ? round(max(8, min(160, (float) $item['fontSize'])), 2)
            : null;
        $rotate = isset($item['rotate']) && is_numeric($item['rotate'])
            ? round(max(-360, min(360, (float) $item['rotate'])), 2)
            : null;

        $cleanSrc = clean_certificate_asset_src($item['src'] ?? null);
        if (str_starts_with($key, 'custom_image_') && $cleanSrc === null) {
            continue;
        }

        $textMode = clean_certificate_text_mode($item['textMode'] ?? null);
        $scaleX = isset($item['scaleX']) && is_numeric($item['scaleX'])
            ? round(max(0.45, min(1.0, (float) $item['scaleX'])), 3)
            : null;
        if ($scaleX !== null && $scaleX >= 0.999) {
            $scaleX = null;
        }
        $letterSpacing = isset($item['letterSpacing']) && is_numeric($item['letterSpacing'])
            ? round(max(-2.0, min(20.0, (float) $item['letterSpacing'])), 2)
            : null;
        if ($letterSpacing !== null && abs($letterSpacing) < 0.01) {
            $letterSpacing = null;
        }
        $baseFontSize = isset($item['baseFontSize']) && is_numeric($item['baseFontSize'])
            ? round(max(8, min(160, (float) $item['baseFontSize'])), 2)
            : null;

        $positions[$key] = [
            'x' => round($x, 2),
            'y' => round($y, 2),
            'w' => clean_certificate_dimension($item['w'] ?? null),
            'h' => clean_certificate_dimension($item['h'] ?? null),
            'fontSize' => $fontSize,
            'baseFontSize' => $baseFontSize,
            'rotate' => $rotate,
            'text' => isset($item['text']) ? mb_substr((string) $item['text'], 0, 500, 'UTF-8') : null,
            'color' => clean_certificate_color($item['color'] ?? null),
            'fontFamily' => clean_certificate_font_family($item['fontFamily'] ?? null),
            'fontWeight' => clean_certificate_font_weight($item['fontWeight'] ?? null),
            'textAlign' => clean_certificate_text_align($item['textAlign'] ?? null),
            'textMode' => $textMode,
            'scaleX' => $scaleX,
            'letterSpacing' => $letterSpacing,
            'src' => $cleanSrc,
        ];
    }

    return $positions;
}

function clean_certificate_dimension($value): ?float
{
    if ($value === null || $value === '' || !is_numeric($value)) {
        return null;
    }

    return round(max(10, min(1500, (float) $value)), 2);
}

function save_certificate_settings(int $courseId, array $data): void
{
    $current = get_certificate_settings($courseId);
    $uploads = selected_certificate_library_images($data, $current);

    foreach ($uploads as $field => $selected) {
        $uploads[$field] = save_certificate_upload($field, $courseId) ?? $selected;
    }

    $positions = clean_certificate_positions((string) ($data['positions'] ?? ''));
    $stmt = db()->prepare(
        'INSERT INTO certificate_settings
            (course_id, background_image, logo_image, signature_image, issuer_name, signature_name, title_text, body_text, positions)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            background_image = VALUES(background_image),
            logo_image = VALUES(logo_image),
            signature_image = VALUES(signature_image),
            issuer_name = VALUES(issuer_name),
            signature_name = VALUES(signature_name),
            title_text = VALUES(title_text),
            body_text = VALUES(body_text),
            positions = VALUES(positions),
            updated_at = NOW()'
    );
    $stmt->execute([
        $courseId,
        $uploads['background_image'],
        $uploads['logo_image'],
        $uploads['signature_image'],
        trim((string) ($data['issuer_name'] ?? CERTIFICATE_ISSUER)) ?: CERTIFICATE_ISSUER,
        trim((string) ($data['signature_name'] ?? CERTIFICATE_SIGNATURE)) ?: CERTIFICATE_SIGNATURE,
        trim((string) ($data['title_text'] ?? 'เกียรติบัตรการผ่านหลักสูตร')) ?: 'เกียรติบัตรการผ่านหลักสูตร',
        trim((string) ($data['body_text'] ?? '')),
        json_encode($positions, JSON_UNESCAPED_UNICODE),
    ]);
}

function copy_certificate_layout_positions(int $sourceCourseId, int $targetCourseId, bool $includeCustomElements = false): void
{
    if ($sourceCourseId <= 0 || $sourceCourseId === $targetCourseId) {
        throw new RuntimeException('กรุณาเลือกหลักสูตรต้นแบบที่แตกต่างจากหลักสูตรปัจจุบัน');
    }

    $stmt = db()->prepare('SELECT positions FROM certificate_settings WHERE course_id = ?');
    $stmt->execute([$sourceCourseId]);
    $sourcePositions = $stmt->fetchColumn();
    if (!$sourcePositions) {
        throw new RuntimeException('หลักสูตรต้นแบบนี้ยังไม่มีการตั้งค่าตำแหน่งเกียรติบัตร');
    }

    $sourceSettings = get_certificate_settings($sourceCourseId);
    $targetSettings = get_certificate_settings($targetCourseId);
    $positions = clean_certificate_positions(json_encode($sourceSettings['positions'], JSON_UNESCAPED_UNICODE));

    if (!$includeCustomElements) {
        // Strip source course's custom_* badges/labels so course-specific seals do not leak.
        foreach (array_keys($positions) as $key) {
            if (str_starts_with((string) $key, 'custom_')) {
                unset($positions[$key]);
            }
        }
        // Preserve any custom_* elements that already belong to the target course.
        foreach (($targetSettings['positions'] ?? []) as $key => $item) {
            if (str_starts_with((string) $key, 'custom_') && is_array($item)) {
                $positions[$key] = $item;
            }
        }
    }

    $stmt = db()->prepare(
        'INSERT INTO certificate_settings (course_id, positions)
         VALUES (?, ?)
         ON DUPLICATE KEY UPDATE
            positions = VALUES(positions),
            updated_at = NOW()'
    );
    $stmt->execute([
        $targetCourseId,
        json_encode($positions, JSON_UNESCAPED_UNICODE),
    ]);
}

function get_public_quiz_certificate_settings(int $shareId): array
{
    ensure_public_quiz_sharing_tables();
    $stmt = db()->prepare('SELECT * FROM public_quiz_certificate_settings WHERE share_id = ?');
    $stmt->execute([$shareId]);
    $settings = $stmt->fetch() ?: [];

    $settings['issuer_name'] = $settings['issuer_name'] ?? CERTIFICATE_ISSUER;
    $settings['signature_name'] = $settings['signature_name'] ?? 'ผู้รับรองผลการทดสอบ';
    $settings['title_text'] = $settings['title_text'] ?? 'เกียรติบัตรการผ่านแบบทดสอบ';
    $settings['body_text'] = $settings['body_text'] ?? 'เพื่อแสดงว่า {{name}} ได้ผ่านแบบทดสอบ {{course}} ตามเกณฑ์คะแนนที่กำหนด';
    $settings['schema_version'] = (int) ($settings['schema_version'] ?? 1);
    $settings['positions'] = clean_certificate_positions((string) ($settings['positions'] ?? ''));
    $settings['positions']['logo'] = normalize_certificate_image_position(
        $settings['positions']['logo'],
        $settings['logo_image'] ?? null
    );
    $settings['positions']['signature_image'] = normalize_certificate_image_position(
        $settings['positions']['signature_image'],
        $settings['signature_image'] ?? null
    );

    return $settings;
}

function save_public_quiz_certificate_upload(string $field, int $shareId): ?string
{
    $upload = validate_uploaded_image_file($field, 8 * 1024 * 1024, 'ภาพเกียรติบัตรแบบทดสอบ (' . $field . ')');
    if ($upload === null) {
        return null;
    }

    $dir = __DIR__ . '/../storage/uploads/certificates';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('สร้างโฟลเดอร์เก็บภาพเกียรติบัตรไม่สำเร็จ');
    }
    $filename = 'quiz-share-' . $shareId . '-' . $field . '-' . time() . '-' . substr(generate_token(4), 0, 8) . '.' . $upload['ext'];
    if (!move_uploaded_file($upload['tmp_name'], $dir . '/' . $filename)) {
        throw new RuntimeException('อัปโหลดไฟล์ไม่สำเร็จ');
    }

    return 'storage/uploads/certificates/' . $filename;
}

function save_public_quiz_certificate_settings(int $shareId, array $data): void
{
    $share = public_quiz_share_by_id($shareId);
    if (!$share) {
        throw new RuntimeException('ไม่พบลิงก์แบบทดสอบที่ต้องการออกแบบเกียรติบัตร');
    }
    $current = get_public_quiz_certificate_settings($shareId);
    $uploads = selected_certificate_library_images($data, $current);
    foreach ($uploads as $field => $selected) {
        $uploads[$field] = save_public_quiz_certificate_upload($field, $shareId) ?? $selected;
    }

    $positions = clean_certificate_positions((string) ($data['positions'] ?? ''));
    $stmt = db()->prepare(
        'INSERT INTO public_quiz_certificate_settings
            (share_id, background_image, logo_image, signature_image, issuer_name, signature_name, title_text, body_text, positions, schema_version)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
         ON DUPLICATE KEY UPDATE
            background_image = VALUES(background_image),
            logo_image = VALUES(logo_image),
            signature_image = VALUES(signature_image),
            issuer_name = VALUES(issuer_name),
            signature_name = VALUES(signature_name),
            title_text = VALUES(title_text),
            body_text = VALUES(body_text),
            positions = VALUES(positions),
            schema_version = 1,
            updated_at = NOW()'
    );
    $stmt->execute([
        $shareId,
        $uploads['background_image'],
        $uploads['logo_image'],
        $uploads['signature_image'],
        trim((string) ($data['issuer_name'] ?? CERTIFICATE_ISSUER)) ?: CERTIFICATE_ISSUER,
        trim((string) ($data['signature_name'] ?? 'ผู้รับรองผลการทดสอบ')) ?: 'ผู้รับรองผลการทดสอบ',
        trim((string) ($data['title_text'] ?? 'เกียรติบัตรการผ่านแบบทดสอบ')) ?: 'เกียรติบัตรการผ่านแบบทดสอบ',
        trim((string) ($data['body_text'] ?? '')),
        json_encode($positions, JSON_UNESCAPED_UNICODE),
    ]);
}

function copy_course_certificate_to_public_quiz(int $sourceCourseId, int $targetShareId): void
{
    if ($sourceCourseId <= 0 || !public_quiz_share_by_id($targetShareId)) {
        throw new RuntimeException('กรุณาเลือกหลักสูตรต้นแบบที่ถูกต้อง');
    }
    $stmt = db()->prepare('SELECT COUNT(*) FROM certificate_settings WHERE course_id = ?');
    $stmt->execute([$sourceCourseId]);
    if ((int) $stmt->fetchColumn() === 0) {
        throw new RuntimeException('หลักสูตรต้นแบบนี้ยังไม่มีแม่แบบเกียรติบัตร');
    }

    $source = get_certificate_settings($sourceCourseId);
    $target = get_public_quiz_certificate_settings($targetShareId);
    $stmt = db()->prepare(
        'INSERT INTO public_quiz_certificate_settings
            (share_id, background_image, logo_image, signature_image, issuer_name, signature_name, title_text, body_text, positions, schema_version)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
         ON DUPLICATE KEY UPDATE
            background_image = VALUES(background_image),
            logo_image = VALUES(logo_image),
            signature_image = VALUES(signature_image),
            issuer_name = VALUES(issuer_name),
            signature_name = VALUES(signature_name),
            positions = VALUES(positions),
            schema_version = 1,
            updated_at = NOW()'
    );
    $stmt->execute([
        $targetShareId,
        $source['background_image'] ?? null,
        $source['logo_image'] ?? null,
        $source['signature_image'] ?? null,
        $source['issuer_name'],
        $source['signature_name'],
        $target['title_text'],
        $target['body_text'],
        json_encode(clean_certificate_positions(json_encode($source['positions'], JSON_UNESCAPED_UNICODE)), JSON_UNESCAPED_UNICODE),
    ]);
}

function certificate_issue_date(array $attempt): string
{
    $raw = trim((string) ($attempt['issued_at'] ?? $attempt['updated_at'] ?? ''));
    $timestamp = $raw !== '' ? strtotime($raw) : false;
    return date('d/m/Y', $timestamp !== false ? $timestamp : time());
}

function certificate_text(string $template, array $attempt, ?string $issueDate = null): string
{
    $date = $issueDate !== null && $issueDate !== '' ? $issueDate : certificate_issue_date($attempt);
    $replacements = [
        '{{name}}' => (string) $attempt['learner_name'],
        '{{course}}' => (string) $attempt['course_title'],
        '{{code}}' => (string) ($attempt['certificate_code'] ?? ''),
        '{{date}}' => $date,
    ];

    return strtr($template, $replacements);
}

function ensure_lesson_progress_completion_source(): void
{
    ensure_database_migration('lesson-progress-completion-source-v1', static function (PDO $pdo): void {
        if (!database_column_exists('lesson_progress', 'completion_source')) {
            $pdo->exec("ALTER TABLE lesson_progress ADD completion_source VARCHAR(20) NOT NULL DEFAULT 'legacy' AFTER completed_at");
        }
    });
}

function ensure_lesson_video_settings_columns(): void
{
    ensure_database_migration('lesson-video-settings-v1', static function (PDO $pdo): void {
        if (!database_column_exists('lessons', 'allow_seek')) {
            $pdo->exec('ALTER TABLE lessons ADD allow_seek TINYINT(1) NOT NULL DEFAULT 1 AFTER content');
        }
        if (!database_column_exists('lessons', 'video_duration_seconds')) {
            $pdo->exec('ALTER TABLE lessons ADD video_duration_seconds INT UNSIGNED NULL AFTER allow_seek');
        }
    });
}

function ensure_lesson_google_drive_type(): void
{
    ensure_database_migration('lesson-google-drive-type-v1', static function (PDO $pdo): void {
        $column = $pdo->query("SHOW COLUMNS FROM lessons WHERE Field = 'content_type'")->fetch();
        if ($column && !str_contains((string) $column['Type'], "'google_drive'")) {
            $pdo->exec("ALTER TABLE lessons MODIFY content_type ENUM('html','video','embed','link','google_drive') NOT NULL DEFAULT 'html'");
        }
    });
}

function mark_lesson_completed(int $attemptId, int $lessonId, string $source = 'manual'): void
{
    ensure_lesson_progress_completion_source();
    $stmt = db()->prepare(
        'INSERT INTO lesson_progress (attempt_id, lesson_id, completed_at, completion_source)
         VALUES (?, ?, NOW(), ?)
         ON DUPLICATE KEY UPDATE completed_at = NOW(), completion_source = VALUES(completion_source), updated_at = NOW()'
    );
    $stmt->execute([$attemptId, $lessonId, $source]);
}

function video_watch_session_key(int $attemptId, int $lessonId): string
{
    return $attemptId . ':' . $lessonId;
}

function video_watch_session_ttl(): int
{
    $configured = (int) ini_get('session.gc_maxlifetime');
    return $configured >= 60 ? $configured : 1440;
}

function video_watch_session_is_expired(array $watchSession, ?float $now = null): bool
{
    $timestamp = $now ?? microtime(true);
    $lastActive = (float) ($watchSession['updated_at'] ?? $watchSession['last_synced_at'] ?? $watchSession['started_at_precise'] ?? $watchSession['started_at'] ?? 0);
    if ($lastActive <= 0.0) {
        return true;
    }

    return ($timestamp - $lastActive) > (float) video_watch_session_ttl();
}

function normalize_video_seconds(float $value): float
{
    if (!is_finite($value) || $value < 0.0) {
        return 0.0;
    }

    return round($value, 2);
}

function start_video_watch_session(int $attemptId, int $lessonId, int $requiredDurationSeconds = 0): string
{
    return (string) video_watch_session_state($attemptId, $lessonId, $requiredDurationSeconds)['token'];
}

function video_watch_session_state(int $attemptId, int $lessonId, int $requiredDurationSeconds = 0): array
{
    if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
        session_start();
    }

    $now = microtime(true);
    $key = video_watch_session_key($attemptId, $lessonId);
    $existing = $_SESSION['video_watch_sessions'][$key] ?? null;

    if (!is_array($existing) || video_watch_session_is_expired($existing, $now)) {
        $_SESSION['video_watch_sessions'][$key] = [
            'token' => generate_token(16),
            'started_at' => (int) floor($now),
            'started_at_precise' => $now,
            'updated_at' => $now,
            'last_synced_at' => $now,
            'required_duration_seconds' => max(0, $requiredDurationSeconds),
            'duration_seconds' => (float) max(0, $requiredDurationSeconds),
            'current_position' => 0.0,
            'max_position' => 0.0,
            'watched_seconds' => 0.0,
        ];
    } else {
        $existing['required_duration_seconds'] = max(
            (int) ($existing['required_duration_seconds'] ?? 0),
            max(0, $requiredDurationSeconds)
        );
        $existing['duration_seconds'] = max(
            (float) ($existing['duration_seconds'] ?? 0.0),
            (float) $existing['required_duration_seconds']
        );
        $existing['started_at_precise'] = (float) ($existing['started_at_precise'] ?? ($existing['started_at'] ?? $now));
        $existing['updated_at'] = $now;
        $existing['last_synced_at'] = $now;
        $existing['current_position'] = normalize_video_seconds((float) ($existing['current_position'] ?? 0.0));
        $existing['max_position'] = max(
            $existing['current_position'],
            normalize_video_seconds((float) ($existing['max_position'] ?? 0.0))
        );
        $existing['watched_seconds'] = normalize_video_seconds((float) ($existing['watched_seconds'] ?? 0.0));
        $_SESSION['video_watch_sessions'][$key] = $existing;
    }

    $session = $_SESSION['video_watch_sessions'][$key];

    return [
        'token' => (string) $session['token'],
        'current_position' => normalize_video_seconds((float) ($session['current_position'] ?? 0.0)),
        'max_position' => normalize_video_seconds((float) ($session['max_position'] ?? 0.0)),
        'watched_seconds' => normalize_video_seconds((float) ($session['watched_seconds'] ?? 0.0)),
        'duration_seconds' => normalize_video_seconds((float) ($session['duration_seconds'] ?? 0.0)),
        'ttl_seconds' => video_watch_session_ttl(),
    ];
}

function update_video_watch_progress(
    array $attempt,
    array $lesson,
    string $watchToken,
    float $currentPosition,
    float $maxPosition,
    float $watchedSeconds,
    float $durationSeconds = 0.0,
    bool $allowFreeSeek = false
): array {
    if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
        session_start();
    }

    $attemptId = (int) $attempt['id'];
    $lessonId = (int) $lesson['id'];
    $key = video_watch_session_key($attemptId, $lessonId);
    $now = microtime(true);
    $watchSession = $_SESSION['video_watch_sessions'][$key] ?? null;

    if (
        !is_array($watchSession)
        || video_watch_session_is_expired($watchSession, $now)
        || $watchToken === ''
        || !hash_equals((string) ($watchSession['token'] ?? ''), $watchToken)
    ) {
        unset($_SESSION['video_watch_sessions'][$key]);
        throw new RuntimeException('เซสชันการรับชมหมดอายุแล้ว กรุณารีเฟรชหน้าเพื่อเริ่มรับชมใหม่', 409);
    }

    $postedCurrent = normalize_video_seconds($currentPosition);
    $postedMax = max($postedCurrent, normalize_video_seconds($maxPosition));
    $postedWatched = normalize_video_seconds($watchedSeconds);
    $postedDuration = normalize_video_seconds($durationSeconds);

    $serverDuration = max(
        (int) ($lesson['video_duration_seconds'] ?? 0),
        (int) ($watchSession['required_duration_seconds'] ?? 0)
    );
    $knownDuration = max((float) $serverDuration, (float) ($watchSession['duration_seconds'] ?? 0.0));
    if ($serverDuration > 0) {
        // Server-configured duration is authoritative and can never be lowered by client input.
        $knownDuration = (float) $serverDuration;
    } elseif ($postedDuration >= 1.0) {
        $knownDuration = max($knownDuration, $postedDuration);
    }

    $prevMax = normalize_video_seconds((float) ($watchSession['max_position'] ?? 0.0));
    $prevWatched = normalize_video_seconds((float) ($watchSession['watched_seconds'] ?? 0.0));
    $allowSeek = $allowFreeSeek || (int) ($lesson['allow_seek'] ?? 1) === 1;

    if ($allowSeek) {
        $nextCurrent = $knownDuration > 0.0 ? min($postedCurrent, $knownDuration) : $postedCurrent;
        $nextMax = max($prevMax, $postedMax, $nextCurrent);
        $nextWatched = max($prevWatched, $postedWatched);
        if ($knownDuration > 0.0) {
            $nextMax = min($nextMax, $knownDuration);
            $nextWatched = min($nextWatched, $knownDuration);
        }
    } else {
        $startedAt = (float) ($watchSession['started_at_precise'] ?? (float) ($watchSession['started_at'] ?? $now));
        $lastSyncedAt = (float) ($watchSession['last_synced_at'] ?? $startedAt);
        $elapsedSinceStart = max(0.0, $now - $startedAt);
        $elapsedSinceSync = max(0.0, $now - $lastSyncedAt);

        $deltaBudget = ($elapsedSinceSync * 1.35) + 3.0;
        $totalBudget = ($elapsedSinceStart * 1.25) + 5.0;

        $nextMax = max($prevMax, min($postedMax, $prevMax + $deltaBudget, $totalBudget));
        $nextWatched = max($prevWatched, min($postedWatched, $prevWatched + $deltaBudget, $totalBudget));
        if ($knownDuration > 0.0) {
            $nextMax = min($nextMax, $knownDuration);
            $nextWatched = min($nextWatched, $knownDuration);
        }
        $nextCurrent = max(0.0, min($postedCurrent, $nextMax));
    }

    if ($knownDuration > 3.0 && $nextCurrent >= ($knownDuration - 1.5)) {
        $nextCurrent = max(0.0, $knownDuration - 2.0);
    }

    $watchSession['current_position'] = normalize_video_seconds($nextCurrent);
    $watchSession['max_position'] = normalize_video_seconds($nextMax);
    $watchSession['watched_seconds'] = normalize_video_seconds($nextWatched);
    $watchSession['duration_seconds'] = normalize_video_seconds($knownDuration);
    $watchSession['updated_at'] = $now;
    $watchSession['last_synced_at'] = $now;
    $_SESSION['video_watch_sessions'][$key] = $watchSession;

    return [
        'token' => (string) $watchSession['token'],
        'current_position' => $watchSession['current_position'],
        'max_position' => $watchSession['max_position'],
        'watched_seconds' => $watchSession['watched_seconds'],
        'duration_seconds' => $watchSession['duration_seconds'],
        'ttl_seconds' => video_watch_session_ttl(),
    ];
}

function forget_video_watch_session(int $attemptId, int $lessonId): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    unset($_SESSION['video_watch_sessions'][video_watch_session_key($attemptId, $lessonId)]);
}

function require_video_completion_evidence(array $attempt, array $lesson, bool $alreadyCompleted = false): void
{
    if ($alreadyCompleted || !lesson_requires_video_completion($lesson) || (int) ($lesson['allow_seek'] ?? 1) === 1) {
        return;
    }

    if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
        session_start();
    }

    $attemptId = (int) $attempt['id'];
    $lessonId = (int) $lesson['id'];
    $key = video_watch_session_key($attemptId, $lessonId);
    $watchSession = $_SESSION['video_watch_sessions'][$key] ?? null;
    if (!is_array($watchSession) || !hash_equals((string) ($watchSession['token'] ?? ''), (string) post('watch_token'))) {
        throw new RuntimeException('กรุณาเปิดบทเรียนวิดีโอจากหน้าเรียนก่อน');
    }
    if (video_watch_session_is_expired($watchSession)) {
        unset($_SESSION['video_watch_sessions'][$key]);
        throw new RuntimeException('เซสชันการรับชมหมดอายุแล้ว กรุณารีเฟรชหน้าเพื่อเริ่มรับชมใหม่');
    }

    $serverDuration = max((int) ($lesson['video_duration_seconds'] ?? 0), (int) ($watchSession['required_duration_seconds'] ?? 0));
    $postedDuration = normalize_video_seconds((float) post('duration_seconds', 0));
    $sessionDuration = normalize_video_seconds((float) ($watchSession['duration_seconds'] ?? 0.0));
    if ($serverDuration > 0) {
        // Authoritative server duration cannot be reduced by client-supplied duration_seconds.
        $duration = (float) $serverDuration;
    } else {
        $duration = max($postedDuration, $sessionDuration);
    }
    if ($duration <= 0.0) {
        throw new RuntimeException('ไม่สามารถยืนยันความยาววิดีโอได้ กรุณารอให้วิดีโอโหลดและดูให้ครบก่อน');
    }

    $now = microtime(true);
    $startedAtPrecise = (float) ($watchSession['started_at_precise'] ?? (float) ($watchSession['started_at'] ?? $now));
    $elapsedSeconds = max(0.0, $now - $startedAtPrecise);
    $wallClockCap = ($elapsedSeconds * 1.25) + 5.0;

    // Never allow client-posted watched_seconds/max_position to exceed elapsed wall-clock budget.
    $postedWatched = min(normalize_video_seconds((float) post('watched_seconds', 0)), $wallClockCap);
    $postedMaxPos = min(normalize_video_seconds((float) post('max_position', 0)), $wallClockCap);
    $watchedSeconds = max($postedWatched, normalize_video_seconds((float) ($watchSession['watched_seconds'] ?? 0.0)));
    $maxPosition = max($postedMaxPos, normalize_video_seconds((float) ($watchSession['max_position'] ?? 0.0)));

    $requiredSeconds = max(1.0, $duration * 0.85);
    $graceSeconds = min(8.0, max(2.0, $duration * 0.05));

    if (
        $watchedSeconds + $graceSeconds < $requiredSeconds
        || $maxPosition + $graceSeconds < $requiredSeconds
        || $elapsedSeconds + $graceSeconds < $requiredSeconds
    ) {
        throw new RuntimeException('กรุณาดูวิดีโอให้ครบก่อน ระบบยังไม่บันทึกการเรียนจบ');
    }
}

function database_migration_applied(PDO $pdo, string $key): bool
{
    try {
        $stmt = $pdo->prepare('SELECT 1 FROM sena_schema_migrations WHERE migration_key = ?');
        $stmt->execute([$key]);
        return (bool) $stmt->fetchColumn();
    } catch (PDOException $exception) {
        if ((int) ($exception->errorInfo[1] ?? 0) !== 1146) {
            throw $exception;
        }
        return false;
    }
}

function ensure_database_migration(string $key, callable $migrate): void
{
    static $applied = [];
    if (isset($applied[$key])) {
        return;
    }

    $pdo = db();
    if (database_migration_applied($pdo, $key)) {
        $applied[$key] = true;
        return;
    }
    if ($pdo->inTransaction()) {
        throw new LogicException('Run database migrations before starting a transaction');
    }

    // One worker performs the upgrade even if several PHP requests start together.
    $lockName = 'sena:migration:' . substr(hash('sha256', DB_NAME . ':' . $key), 0, 40);
    $lock = $pdo->prepare('SELECT GET_LOCK(?, 10)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new RuntimeException('กำลังปรับปรุงฐานข้อมูล กรุณาลองใหม่อีกครั้ง');
    }

    try {
        if (!database_migration_applied($pdo, $key)) {
            $pdo->exec(
                'CREATE TABLE IF NOT EXISTS sena_schema_migrations (
                    migration_key VARCHAR(96) CHARACTER SET ascii PRIMARY KEY,
                    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB'
            );
            $migrate($pdo);
            $pdo->prepare('INSERT INTO sena_schema_migrations (migration_key) VALUES (?)')->execute([$key]);
        }
        $applied[$key] = true;
    } finally {
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
    }
}

function ensure_security_and_audit_tables(): void
{
    ensure_users_table();
    ensure_database_migration('security-audit-v1', static function (PDO $pdo): void {
        if (!database_column_exists('users', 'session_version')) {
            try {
                $pdo->exec('ALTER TABLE users ADD session_version INT UNSIGNED NOT NULL DEFAULT 1 AFTER password_hash');
            } catch (PDOException $exception) {
                if ((int) ($exception->errorInfo[1] ?? 0) !== 1060) {
                    throw $exception;
                }
            }
        }

        if (!database_index_exists('attempts', 'attempts_certificate_code_unique')) {
            $dup = $pdo->query(
                'SELECT certificate_code FROM attempts WHERE certificate_code IS NOT NULL GROUP BY certificate_code HAVING COUNT(*) > 1 LIMIT 1'
            )->fetchColumn();
            if ($dup === false) {
                try {
                    $pdo->exec('ALTER TABLE attempts ADD UNIQUE KEY attempts_certificate_code_unique (certificate_code)');
                } catch (PDOException $exception) {
                    if ((int) ($exception->errorInfo[1] ?? 0) !== 1061) {
                        throw $exception;
                    }
                }
            } else {
                add_database_index_if_missing('attempts', 'attempts_certificate_code_lookup', 'certificate_code');
            }
        }

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS login_rate_limits (
                rate_key CHAR(64) NOT NULL,
                window_start BIGINT UNSIGNED NOT NULL,
                attempts INT UNSIGNED NOT NULL DEFAULT 0,
                locked_until BIGINT UNSIGNED NULL,
                PRIMARY KEY (rate_key, window_start),
                KEY login_rate_limits_window (window_start)
            ) ENGINE=InnoDB'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS admin_audit_logs (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                actor_user_id INT UNSIGNED NULL,
                actor_name VARCHAR(255) NOT NULL DEFAULT "",
                actor_role VARCHAR(32) NOT NULL DEFAULT "",
                action VARCHAR(80) NOT NULL,
                target_type VARCHAR(60) NOT NULL,
                target_id INT UNSIGNED NULL,
                summary VARCHAR(500) NOT NULL,
                metadata JSON NULL,
                ip_address VARCHAR(45) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY admin_audit_created (created_at, id),
                KEY admin_audit_target (target_type, target_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    });
}

function record_baseline_schema_migrations(): void
{
    $pdo = db();
    $keys = [
        'learning-users-v1',
        'learning-access-columns-v1',
        'course-quiz-shuffle-v1',
        'lesson-progress-completion-source-v1',
        'lesson-video-settings-v1',
        'lesson-google-drive-type-v1',
        'curriculum-storage-v1',
        'public-quiz-storage-v1',
        'attempts-user-course-created-v1',
        'tambon-admin-v1',
        'student-login-limits-v1',
        'security-audit-v1',
    ];
    $stmt = $pdo->prepare('INSERT IGNORE INTO sena_schema_migrations (migration_key) VALUES (?)');
    foreach ($keys as $key) {
        $stmt->execute([$key]);
    }
}

function ensure_curriculum_tables(): void
{
    static $checked = false;
    if ($checked) {
        return;
    }

    ensure_database_migration('curriculum-storage-v1', static function (PDO $pdo): void {
        migrate_curriculum_storage($pdo);
        sync_pending_curricula(database_column_exists('curriculum_items', 'question_id'));
        // Existing answers can be matched to their placements after legacy sets are rebuilt.
        $uniquePlacement = curriculum_unique_question_placement_sql();
        $pdo->exec(
            "UPDATE IGNORE question_progress qp
             INNER JOIN attempts a ON a.id = qp.attempt_id
             INNER JOIN quiz_set_questions qsq ON qsq.question_id = qp.question_id
             INNER JOIN curriculum_items ci ON ci.quiz_set_id = qsq.quiz_set_id AND ci.course_id = a.course_id
                AND ci.item_type = 'quiz_set'
             LEFT JOIN question_progress positioned ON positioned.attempt_id = a.id
                AND positioned.curriculum_item_id = ci.id AND positioned.question_id = qsq.question_id
             LEFT JOIN question_progress newer ON newer.attempt_id = a.id
                AND newer.curriculum_item_id IS NULL AND newer.question_id = qsq.question_id
                AND (newer.completed_at > qp.completed_at OR (newer.completed_at = qp.completed_at AND newer.id > qp.id))
             SET qp.curriculum_item_id = ci.id, qp.updated_at = qp.updated_at
             WHERE qp.curriculum_item_id IS NULL AND qp.completed_at IS NOT NULL
                AND positioned.id IS NULL AND newer.id IS NULL AND $uniquePlacement"
        );
    });
    $checked = true;
}

function migrate_curriculum_storage(PDO $pdo): void
{
    ensure_lesson_video_settings_columns();
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS quiz_sets (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            course_id INT UNSIGNED NOT NULL,
            title VARCHAR(255) NOT NULL,
            description TEXT NULL,
            shuffle_questions TINYINT(1) NOT NULL DEFAULT 0,
            shuffle_choices TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT quiz_sets_course_fk FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS quiz_set_questions (
            quiz_set_id INT UNSIGNED NOT NULL,
            question_id INT UNSIGNED NOT NULL,
            sort_order INT NOT NULL DEFAULT 1,
            PRIMARY KEY (quiz_set_id, question_id),
            KEY quiz_set_question_lookup (question_id),
            CONSTRAINT quiz_set_questions_set_fk FOREIGN KEY (quiz_set_id) REFERENCES quiz_sets(id) ON DELETE CASCADE,
            CONSTRAINT quiz_set_questions_question_fk FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS curriculum_sections (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            course_id INT UNSIGNED NOT NULL,
            title VARCHAR(255) NOT NULL,
            description TEXT NULL,
            sort_order INT NOT NULL DEFAULT 10,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY curriculum_sections_course_order (course_id, sort_order, id),
            CONSTRAINT curriculum_sections_course_fk FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS curriculum_items (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            course_id INT UNSIGNED NOT NULL,
            section_id INT UNSIGNED NULL,
            item_type ENUM('lesson','quiz_set') NOT NULL,
            lesson_id INT UNSIGNED NULL,
            quiz_set_id INT UNSIGNED NULL,
            sort_order INT NOT NULL DEFAULT 10,
            requires_previous TINYINT(1) NOT NULL DEFAULT 1,
            quiz_role ENUM('auto','pre','post') NOT NULL DEFAULT 'auto',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY curriculum_lesson_unique (lesson_id),
            KEY curriculum_quiz_set_lookup (quiz_set_id),
            KEY curriculum_course_order (course_id, sort_order, id),
            CONSTRAINT curriculum_course_fk FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
            CONSTRAINT curriculum_lesson_fk FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE,
            CONSTRAINT curriculum_quiz_set_fk FOREIGN KEY (quiz_set_id) REFERENCES quiz_sets(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS question_progress (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            attempt_id INT UNSIGNED NOT NULL,
            curriculum_item_id INT UNSIGNED NULL,
            question_id INT UNSIGNED NOT NULL,
            submitted_answers JSON NULL,
            is_correct TINYINT(1) NOT NULL DEFAULT 0,
            completed_at TIMESTAMP NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY question_progress_item_unique (attempt_id, curriculum_item_id, question_id),
            KEY question_progress_attempt_lookup (attempt_id),
            KEY question_progress_item_lookup (curriculum_item_id),
            KEY question_progress_question_lookup (question_id),
            CONSTRAINT question_progress_attempt_fk FOREIGN KEY (attempt_id) REFERENCES attempts(id) ON DELETE CASCADE,
            CONSTRAINT question_progress_item_fk FOREIGN KEY (curriculum_item_id) REFERENCES curriculum_items(id) ON DELETE CASCADE,
            CONSTRAINT question_progress_question_fk FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    if (!database_column_exists('curriculum_items', 'section_id')) {
        db()->exec('ALTER TABLE curriculum_items ADD section_id INT UNSIGNED NULL AFTER course_id');
    }
    if (!database_column_exists('curriculum_items', 'quiz_set_id')) {
        db()->exec('ALTER TABLE curriculum_items ADD quiz_set_id INT UNSIGNED NULL AFTER lesson_id');
    }
    if (!database_column_exists('curriculum_items', 'quiz_role')) {
        db()->exec("ALTER TABLE curriculum_items ADD quiz_role ENUM('auto','pre','post') NOT NULL DEFAULT 'auto' AFTER requires_previous");
    }
    if (!database_column_exists('quiz_sets', 'shuffle_questions')) {
        db()->exec('ALTER TABLE quiz_sets ADD shuffle_questions TINYINT(1) NOT NULL DEFAULT 0 AFTER description');
    }
    if (!database_column_exists('question_progress', 'curriculum_item_id')) {
        db()->exec('ALTER TABLE question_progress ADD curriculum_item_id INT UNSIGNED NULL AFTER attempt_id');
    }
    add_database_index_if_missing('quiz_set_questions', 'quiz_set_question_lookup', 'question_id');
    add_database_index_if_missing('curriculum_items', 'curriculum_quiz_set_lookup', 'quiz_set_id');
    add_database_index_if_missing('question_progress', 'question_progress_attempt_lookup', 'attempt_id');
    add_database_index_if_missing('question_progress', 'question_progress_item_lookup', 'curriculum_item_id');
    add_database_index_if_missing('question_progress', 'question_progress_question_lookup', 'question_id');
    drop_database_index_if_exists('quiz_set_questions', 'quiz_set_question_unique');
    drop_database_index_if_exists('curriculum_items', 'curriculum_quiz_set_unique');
    drop_database_index_if_exists('question_progress', 'question_progress_unique');
    if (!database_index_exists('question_progress', 'question_progress_item_unique')) {
        db()->exec('ALTER TABLE question_progress ADD UNIQUE KEY question_progress_item_unique (attempt_id, curriculum_item_id, question_id)');
    }
    $itemType = $pdo->query("SHOW COLUMNS FROM curriculum_items WHERE Field = 'item_type'")->fetchColumn(1);
    if (!str_contains((string) $itemType, "'quiz_set'")) {
        $pdo->exec("ALTER TABLE curriculum_items MODIFY item_type ENUM('lesson','question','quiz_set') NOT NULL");
    }
}

function sync_pending_curricula(bool $includeLegacyQuestions = false): void
{
    $legacyCourses = $includeLegacyQuestions ? " UNION SELECT course_id FROM curriculum_items WHERE item_type = 'question'" : '';
    $courseIds = db()->query(
        'SELECT c.id AS course_id FROM courses c
         WHERE NOT EXISTS (SELECT 1 FROM curriculum_sections cs WHERE cs.course_id = c.id)
         UNION SELECT course_id FROM curriculum_items WHERE section_id IS NULL
         UNION SELECT l.course_id FROM lessons l
         LEFT JOIN curriculum_items ci ON ci.lesson_id = l.id WHERE ci.id IS NULL'
        . $legacyCourses . ' ORDER BY course_id'
    )->fetchAll(PDO::FETCH_COLUMN);

    foreach ($courseIds as $courseId) {
        sync_course_curriculum((int) $courseId, $includeLegacyQuestions);
    }
}

function database_column_exists(string $table, string $column): bool
{
    $stmt = db()->query('SHOW COLUMNS FROM `' . $table . '` LIKE ' . db()->quote($column));
    return (bool) $stmt->fetch();
}

function database_index_exists(string $table, string $index): bool
{
    $stmt = db()->query('SHOW INDEX FROM `' . $table . '` WHERE Key_name = ' . db()->quote($index));
    return (bool) $stmt->fetch();
}

function drop_database_index_if_exists(string $table, string $index): void
{
    if (database_index_exists($table, $index)) {
        db()->exec('ALTER TABLE `' . $table . '` DROP INDEX `' . $index . '`');
    }
}

function add_database_index_if_missing(string $table, string $index, string $column): void
{
    if (!database_index_exists($table, $index)) {
        db()->exec('ALTER TABLE `' . $table . '` ADD INDEX `' . $index . '` (`' . $column . '`)');
    }
}

function default_curriculum_section_id(int $courseId): int
{
    $stmt = db()->prepare('SELECT id FROM curriculum_sections WHERE course_id = ? ORDER BY sort_order, id LIMIT 1');
    $stmt->execute([$courseId]);
    $id = (int) $stmt->fetchColumn();
    if ($id > 0) {
        return $id;
    }

    $stmt = db()->prepare('INSERT INTO curriculum_sections (course_id, title, sort_order) VALUES (?, ?, 10)');
    $stmt->execute([$courseId, 'ส่วนที่ 1 เนื้อหาหลัก']);
    return (int) db()->lastInsertId();
}

function sync_course_curriculum(int $courseId, bool $includeLegacyQuestions): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $course = $pdo->prepare('SELECT id FROM courses WHERE id = ? FOR UPDATE');
        $course->execute([$courseId]);
        if ($course->fetchColumn()) {
            $section = $pdo->prepare('SELECT id FROM curriculum_sections WHERE course_id = ? ORDER BY sort_order, id LIMIT 1');
            $section->execute([$courseId]);
            // A section signals that the path has already been initialized, even if it is empty.
            $previousSectionId = (int) $section->fetchColumn();
            $sectionId = $previousSectionId ?: default_curriculum_section_id($courseId);
            $pdo->prepare('UPDATE curriculum_items SET section_id = ? WHERE course_id = ? AND section_id IS NULL')
                ->execute([$sectionId, $courseId]);
            if ($includeLegacyQuestions) {
                migrate_legacy_curriculum_questions($courseId, $sectionId);
            }
            if ($previousSectionId === 0) {
                seed_empty_curriculum($courseId, $sectionId);
                sync_unassigned_questions_to_bank($courseId);
            }
            sync_missing_curriculum_items($courseId, $sectionId);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
}

function curriculum_sections(int $courseId): array
{
    ensure_curriculum_tables();
    $stmt = db()->prepare('SELECT * FROM curriculum_sections WHERE course_id = ? ORDER BY sort_order, id');
    $stmt->execute([$courseId]);
    return $stmt->fetchAll();
}

function create_quiz_set_from_questions(int $courseId, string $title, array $questionIds): int
{
    $questionIds = array_values(array_unique(array_map('intval', $questionIds)));
    if (!$questionIds) {
        return 0;
    }

    $stmt = db()->prepare('INSERT INTO quiz_sets (course_id, title) VALUES (?, ?)');
    $stmt->execute([$courseId, $title]);
    $quizSetId = (int) db()->lastInsertId();
    $insert = db()->prepare('INSERT IGNORE INTO quiz_set_questions (quiz_set_id, question_id, sort_order) VALUES (?, ?, ?)');
    foreach ($questionIds as $index => $questionId) {
        $insert->execute([$quizSetId, $questionId, $index + 1]);
    }
    return $quizSetId;
}

function migrate_legacy_curriculum_questions(int $courseId, int $sectionId): void
{
    $stmt = db()->prepare('SELECT id, item_type, question_id, sort_order, requires_previous FROM curriculum_items WHERE course_id = ? ORDER BY sort_order, id');
    $stmt->execute([$courseId]);
    $groups = [];
    $current = [];
    foreach ($stmt->fetchAll() as $item) {
        if ($item['item_type'] === 'question' && !empty($item['question_id'])) {
            $current[] = $item;
            continue;
        }
        if ($current) {
            $groups[] = $current;
            $current = [];
        }
    }
    if ($current) {
        $groups[] = $current;
    }

    foreach ($groups as $index => $group) {
        $quizSetId = create_quiz_set_from_questions(
            $courseId,
            'ชุดข้อสอบเดิม ' . ($index + 1),
            array_column($group, 'question_id')
        );
        $first = $group[0];
        $stmt = db()->prepare(
            "UPDATE curriculum_items
             SET section_id = ?, item_type = 'quiz_set', lesson_id = NULL, quiz_set_id = ?, question_id = NULL
             WHERE id = ? AND course_id = ?"
        );
        $stmt->execute([$sectionId, $quizSetId, (int) $first['id'], $courseId]);
        $delete = db()->prepare('DELETE FROM curriculum_items WHERE id = ? AND course_id = ?');
        foreach (array_slice($group, 1) as $item) {
            $delete->execute([(int) $item['id'], $courseId]);
        }
    }
}

function seed_empty_curriculum(int $courseId, int $sectionId): void
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM curriculum_items WHERE course_id = ?');
    $stmt->execute([$courseId]);
    if ((int) $stmt->fetchColumn() > 0) {
        return;
    }

    $order = 0;
    foreach (['pre' => 'ชุดข้อสอบเริ่มต้น', 'post' => 'ชุดข้อสอบทบทวน'] as $legacyType => $title) {
        if ($legacyType === 'post') {
            $lessons = db()->prepare('SELECT id FROM lessons WHERE course_id = ? ORDER BY sort_order, id');
            $lessons->execute([$courseId]);
            foreach ($lessons->fetchAll() as $lesson) {
                $order += 10;
                insert_curriculum_item($courseId, $sectionId, 'lesson', (int) $lesson['id'], $order);
            }
        }
        $questions = db()->prepare(
            'SELECT q.id FROM questions q
             WHERE q.course_id = ? AND q.quiz_type = ?
               AND NOT EXISTS (SELECT 1 FROM quiz_set_questions qsq WHERE qsq.question_id = q.id)
             ORDER BY q.sort_order, q.id'
        );
        $questions->execute([$courseId, $legacyType]);
        $quizSetId = create_quiz_set_from_questions($courseId, $title, array_column($questions->fetchAll(), 'id'));
        if ($quizSetId > 0) {
            $order += 10;
            insert_curriculum_item($courseId, $sectionId, 'quiz_set', $quizSetId, $order);
        }
    }
}

function sync_unassigned_questions_to_bank(int $courseId): void
{
    $stmt = db()->prepare(
        'SELECT q.id FROM questions q
         WHERE q.course_id = ?
           AND NOT EXISTS (SELECT 1 FROM quiz_set_questions qsq WHERE qsq.question_id = q.id)
         ORDER BY q.sort_order, q.id'
    );
    $stmt->execute([$courseId]);
    $ids = array_column($stmt->fetchAll(), 'id');
    if ($ids) {
        create_quiz_set_from_questions($courseId, 'คลังข้อสอบเดิม', $ids);
    }
}

function sync_missing_curriculum_items(int $courseId, int $sectionId): void
{
    $stmt = db()->prepare(
        'SELECT l.id FROM lessons l
         WHERE l.course_id = ?
           AND NOT EXISTS (SELECT 1 FROM curriculum_items ci WHERE ci.lesson_id = l.id)
         ORDER BY l.sort_order, l.id'
    );
    $stmt->execute([$courseId]);
    $lessons = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if (!$lessons) {
        return;
    }
    $max = db()->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM curriculum_items WHERE course_id = ? AND section_id = ?');
    $max->execute([$courseId, $sectionId]);
    $order = (int) $max->fetchColumn();
    foreach ($lessons as $lessonId) {
        $order += 10;
        insert_curriculum_item($courseId, $sectionId, 'lesson', (int) $lessonId, $order);
    }
}

function insert_curriculum_item(int $courseId, int $sectionId, string $itemType, int $sourceId, int $sortOrder, bool $requiresPrevious = true): int
{
    $stmt = db()->prepare(
        'INSERT INTO curriculum_items (course_id, section_id, item_type, lesson_id, quiz_set_id, sort_order, requires_previous)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $courseId,
        $sectionId,
        $itemType,
        $itemType === 'lesson' ? $sourceId : null,
        $itemType === 'quiz_set' ? $sourceId : null,
        $sortOrder,
        $requiresPrevious ? 1 : 0,
    ]);
    return (int) db()->lastInsertId();
}

function sync_curriculum_item(int $courseId, string $itemType, int $sourceId, ?int $sectionId = null): int
{
    ensure_curriculum_tables();
    $column = $itemType === 'quiz_set' ? 'quiz_set_id' : 'lesson_id';
    if ($itemType !== 'quiz_set') {
        $stmt = db()->prepare("SELECT id FROM curriculum_items WHERE {$column} = ?");
        $stmt->execute([$sourceId]);
        $id = (int) $stmt->fetchColumn();
        if ($id > 0) {
            return $id;
        }
    }
    $stmt = db()->prepare('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM curriculum_items WHERE course_id = ? AND section_id = ?');
    $sectionId = $sectionId ?: default_curriculum_section_id($courseId);
    $stmt->execute([$courseId, $sectionId]);
    return insert_curriculum_item($courseId, $sectionId, $itemType, $sourceId, (int) $stmt->fetchColumn());
}

function quiz_sets(?int $courseId = null): array
{
    ensure_curriculum_tables();
    $sql = 'SELECT qs.*, c.title AS course_title, COUNT(DISTINCT qsq.question_id) AS question_count,
            EXISTS(SELECT 1 FROM curriculum_items ci WHERE ci.quiz_set_id = qs.id) AS is_used,
            COUNT(DISTINCT ci.id) AS usage_count,
            MAX(ci.course_id = ?) AS is_used_in_current_course
         FROM quiz_sets qs
         LEFT JOIN courses c ON c.id = qs.course_id
         LEFT JOIN quiz_set_questions qsq ON qsq.quiz_set_id = qs.id
         LEFT JOIN curriculum_items ci ON ci.quiz_set_id = qs.id
         GROUP BY qs.id
         ORDER BY (qs.course_id = ?) DESC, qs.created_at, qs.id';
    $stmt = db()->prepare($sql);
    $currentCourseId = $courseId ?? 0;
    $stmt->execute([$currentCourseId, $currentCourseId]);
    return $stmt->fetchAll();
}

function quiz_set_questions(int $quizSetId): array
{
    $stmt = db()->prepare(
        'SELECT q.*, qsq.sort_order AS set_sort_order
         FROM quiz_set_questions qsq
         INNER JOIN questions q ON q.id = qsq.question_id
         WHERE qsq.quiz_set_id = ?
         ORDER BY qsq.sort_order, q.id'
    );
    $stmt->execute([$quizSetId]);
    return $stmt->fetchAll();
}

function public_quiz_themes(): array
{
    return [
        'ocean' => ['label' => 'ทะเลเสนา', 'description' => 'ฟ้าอมเขียว สุภาพ อ่านง่าย'],
        'sunrise' => ['label' => 'แสงอรุณ', 'description' => 'ส้มอุ่น สดใส เป็นกันเอง'],
        'forest' => ['label' => 'สวนเรียนรู้', 'description' => 'เขียวธรรมชาติ สงบ มีสมาธิ'],
        'orchid' => ['label' => 'กล้วยไม้', 'description' => 'ม่วงนุ่มนวล ดูสร้างสรรค์'],
        'festival' => ['label' => 'งานวัด', 'description' => 'ชมพู–ทอง สนุกและมีพลัง'],
    ];
}

function normalize_public_quiz_theme(?string $theme): string
{
    $theme = trim((string) $theme);
    return array_key_exists($theme, public_quiz_themes()) ? $theme : 'ocean';
}

function normalize_public_quiz_certificate_mode(?string $mode): string
{
    $mode = trim((string) $mode);
    return in_array($mode, ['none', 'course', 'custom'], true) ? $mode : 'course';
}

function ensure_public_quiz_sharing_tables(): void
{
    ensure_curriculum_tables();
    ensure_database_migration('public-quiz-storage-v1', 'migrate_public_quiz_storage');
}

function migrate_public_quiz_storage(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS public_quiz_shares (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            quiz_set_id INT UNSIGNED NOT NULL UNIQUE,
            share_token VARCHAR(64) NOT NULL UNIQUE,
            public_title VARCHAR(255) NOT NULL,
            welcome_message TEXT NULL,
            pass_percent DECIMAL(5,2) NOT NULL DEFAULT 80,
            certificate_enabled TINYINT(1) NOT NULL DEFAULT 1,
            certificate_mode VARCHAR(20) NOT NULL DEFAULT 'course',
            theme VARCHAR(30) NOT NULL DEFAULT 'ocean',
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT public_quiz_shares_set_fk FOREIGN KEY (quiz_set_id) REFERENCES quiz_sets(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    db()->exec(
        "CREATE TABLE IF NOT EXISTS public_quiz_attempts (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            share_id INT UNSIGNED NOT NULL,
            learner_name VARCHAR(255) NOT NULL,
            access_token VARCHAR(64) NOT NULL UNIQUE,
            score INT NULL,
            total INT NULL,
            percent DECIMAL(5,2) NULL,
            status ENUM('started','submitted','passed') NOT NULL DEFAULT 'started',
            certificate_code VARCHAR(80) NULL UNIQUE,
            certificate_template_mode VARCHAR(20) NULL,
            started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            submitted_at TIMESTAMP NULL,
            KEY public_quiz_attempts_share_lookup (share_id, started_at),
            CONSTRAINT public_quiz_attempts_share_fk FOREIGN KEY (share_id) REFERENCES public_quiz_shares(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    db()->exec(
        "CREATE TABLE IF NOT EXISTS public_quiz_answers (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            attempt_id INT UNSIGNED NOT NULL,
            question_id INT UNSIGNED NOT NULL,
            submitted_answers JSON NULL,
            is_correct TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY public_quiz_answer_unique (attempt_id, question_id),
            KEY public_quiz_answer_question_lookup (question_id),
            CONSTRAINT public_quiz_answers_attempt_fk FOREIGN KEY (attempt_id) REFERENCES public_quiz_attempts(id) ON DELETE CASCADE,
            CONSTRAINT public_quiz_answers_question_fk FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    db()->exec(
        "CREATE TABLE IF NOT EXISTS public_quiz_certificate_settings (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            share_id INT UNSIGNED NOT NULL UNIQUE,
            background_image VARCHAR(500) NULL,
            logo_image VARCHAR(500) NULL,
            signature_image VARCHAR(500) NULL,
            issuer_name VARCHAR(255) NOT NULL DEFAULT 'SENA Learning Center',
            signature_name VARCHAR(255) NOT NULL DEFAULT 'ผู้รับรองผลการทดสอบ',
            title_text VARCHAR(255) NOT NULL DEFAULT 'เกียรติบัตรการผ่านแบบทดสอบ',
            body_text TEXT NULL,
            positions JSON NULL,
            schema_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT public_quiz_certificate_settings_share_fk FOREIGN KEY (share_id) REFERENCES public_quiz_shares(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    if (!database_column_exists('public_quiz_shares', 'certificate_mode')) {
        db()->exec("ALTER TABLE public_quiz_shares ADD certificate_mode VARCHAR(20) NOT NULL DEFAULT 'course' AFTER certificate_enabled");
        db()->exec("UPDATE public_quiz_shares SET certificate_mode = 'none' WHERE certificate_enabled = 0");
    }
    if (!database_column_exists('public_quiz_attempts', 'certificate_template_mode')) {
        db()->exec('ALTER TABLE public_quiz_attempts ADD certificate_template_mode VARCHAR(20) NULL AFTER certificate_code');
        db()->exec(
            "UPDATE public_quiz_attempts
             SET certificate_template_mode = 'course'
             WHERE certificate_code IS NOT NULL AND certificate_template_mode IS NULL"
        );
    }

}

function public_quiz_share_for_set(int $quizSetId): ?array
{
    ensure_public_quiz_sharing_tables();
    $stmt = db()->prepare(
        'SELECT pqs.*, qs.title AS quiz_set_title, qs.description AS quiz_set_description,
                qs.shuffle_questions, qs.shuffle_choices, qs.course_id,
                c.title AS course_title,
                (SELECT COUNT(*) FROM quiz_set_questions qsq WHERE qsq.quiz_set_id = qs.id) AS question_count,
                (SELECT COUNT(*) FROM public_quiz_attempts pqa WHERE pqa.share_id = pqs.id AND pqa.status != "started") AS attempt_count,
                (SELECT COUNT(*) FROM public_quiz_attempts pqa WHERE pqa.share_id = pqs.id AND pqa.status = "passed") AS passed_count
         FROM public_quiz_shares pqs
         INNER JOIN quiz_sets qs ON qs.id = pqs.quiz_set_id
         INNER JOIN courses c ON c.id = qs.course_id
         WHERE pqs.quiz_set_id = ?'
    );
    $stmt->execute([$quizSetId]);
    $share = $stmt->fetch();
    return $share ?: null;
}

function public_quiz_share_by_id(int $shareId): ?array
{
    ensure_public_quiz_sharing_tables();
    if ($shareId <= 0) {
        return null;
    }
    $stmt = db()->prepare(
        'SELECT pqs.*, qs.title AS quiz_set_title, qs.description AS quiz_set_description,
                qs.shuffle_questions, qs.shuffle_choices, qs.course_id,
                c.title AS course_title,
                (SELECT COUNT(*) FROM quiz_set_questions qsq WHERE qsq.quiz_set_id = qs.id) AS question_count
         FROM public_quiz_shares pqs
         INNER JOIN quiz_sets qs ON qs.id = pqs.quiz_set_id
         INNER JOIN courses c ON c.id = qs.course_id
         WHERE pqs.id = ?
         LIMIT 1'
    );
    $stmt->execute([$shareId]);
    $share = $stmt->fetch();
    return $share ?: null;
}

function public_quiz_share_by_token(string $shareToken, bool $includeInactive = false): ?array
{
    ensure_public_quiz_sharing_tables();
    $shareToken = trim($shareToken);
    if ($shareToken === '' || preg_match('/^[a-f0-9]{48}$/', $shareToken) !== 1) {
        return null;
    }

    $sql = 'SELECT pqs.*, qs.title AS quiz_set_title, qs.description AS quiz_set_description,
                   qs.shuffle_questions, qs.shuffle_choices, qs.course_id,
                   c.title AS course_title,
                   (SELECT COUNT(*) FROM quiz_set_questions qsq WHERE qsq.quiz_set_id = qs.id) AS question_count
            FROM public_quiz_shares pqs
            INNER JOIN quiz_sets qs ON qs.id = pqs.quiz_set_id
            INNER JOIN courses c ON c.id = qs.course_id
            WHERE pqs.share_token = ?';
    if (!$includeInactive) {
        $sql .= ' AND pqs.is_active = 1';
    }
    $stmt = db()->prepare($sql . ' LIMIT 1');
    $stmt->execute([$shareToken]);
    $share = $stmt->fetch();
    return $share ?: null;
}

function save_public_quiz_share(int $quizSetId, array $data): array
{
    ensure_public_quiz_sharing_tables();
    $title = trim((string) ($data['public_title'] ?? ''));
    $welcomeMessage = trim((string) ($data['welcome_message'] ?? ''));
    $passPercent = (float) ($data['pass_percent'] ?? 80);
    if ($title === '' || mb_strlen($title, 'UTF-8') > 255) {
        throw new RuntimeException('กรุณากรอกชื่อแบบทดสอบไม่เกิน 255 ตัวอักษร');
    }
    if (mb_strlen($welcomeMessage, 'UTF-8') > 1000) {
        throw new RuntimeException('ข้อความต้อนรับต้องไม่เกิน 1,000 ตัวอักษร');
    }
    if ($passPercent < 1 || $passPercent > 100) {
        throw new RuntimeException('เกณฑ์ผ่านต้องอยู่ระหว่าง 1 ถึง 100 เปอร์เซ็นต์');
    }
    $stmt = db()->prepare('SELECT COUNT(*) FROM quiz_set_questions WHERE quiz_set_id = ?');
    $stmt->execute([$quizSetId]);
    if ((int) $stmt->fetchColumn() === 0) {
        throw new RuntimeException('กรุณาเพิ่มคำถามอย่างน้อย 1 ข้อก่อนสร้างลิงก์แชร์');
    }

    $current = public_quiz_share_for_set($quizSetId);
    $shareToken = (string) ($current['share_token'] ?? generate_token(24));
    $certificateMode = array_key_exists('certificate_mode', $data)
        ? normalize_public_quiz_certificate_mode((string) $data['certificate_mode'])
        : (!empty($data['certificate_enabled']) ? 'course' : 'none');
    $stmt = db()->prepare(
        'INSERT INTO public_quiz_shares
            (quiz_set_id, share_token, public_title, welcome_message, pass_percent, certificate_enabled, certificate_mode, theme, is_active)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            public_title = VALUES(public_title),
            welcome_message = VALUES(welcome_message),
            pass_percent = VALUES(pass_percent),
            certificate_enabled = VALUES(certificate_enabled),
            certificate_mode = VALUES(certificate_mode),
            theme = VALUES(theme),
            is_active = VALUES(is_active),
            updated_at = NOW()'
    );
    $stmt->execute([
        $quizSetId,
        $shareToken,
        $title,
        $welcomeMessage,
        round($passPercent, 2),
        $certificateMode === 'none' ? 0 : 1,
        $certificateMode,
        normalize_public_quiz_theme((string) ($data['theme'] ?? 'ocean')),
        !empty($data['is_active']) ? 1 : 0,
    ]);

    return (array) public_quiz_share_for_set($quizSetId);
}

function public_quiz_share_url(array $share): string
{
    return app_absolute_url('shared_quiz.php?share=' . rawurlencode((string) $share['share_token']));
}

function create_public_quiz_attempt(array $share, string $learnerName): array
{
    ensure_public_quiz_sharing_tables();
    $learnerName = trim(preg_replace('/\s+/u', ' ', $learnerName) ?? $learnerName);
    if ($learnerName === '' || mb_strlen($learnerName, 'UTF-8') > 255) {
        throw new RuntimeException('กรุณากรอกชื่อ–นามสกุลให้ถูกต้อง');
    }
    if ((int) ($share['is_active'] ?? 0) !== 1) {
        throw new RuntimeException('แบบทดสอบนี้ยังไม่เปิดให้ทำ');
    }

    $accessToken = generate_token(32);
    $stmt = db()->prepare(
        "INSERT INTO public_quiz_attempts (share_id, learner_name, access_token, status)
         VALUES (?, ?, ?, 'started')"
    );
    $stmt->execute([(int) $share['id'], $learnerName, $accessToken]);
    return (array) public_quiz_attempt((int) db()->lastInsertId(), $accessToken);
}

function public_quiz_attempt(int $attemptId, string $accessToken): ?array
{
    ensure_public_quiz_sharing_tables();
    if ($attemptId <= 0 || preg_match('/^[a-f0-9]{64}$/', $accessToken) !== 1) {
        return null;
    }
    $stmt = db()->prepare(
        'SELECT pqa.*, pqs.quiz_set_id, pqs.share_token, pqs.public_title, pqs.welcome_message,
                pqs.pass_percent, pqs.certificate_enabled, pqs.certificate_mode, pqs.theme, pqs.is_active,
                qs.course_id, qs.title AS quiz_set_title, qs.shuffle_questions, qs.shuffle_choices,
                c.title AS course_title
         FROM public_quiz_attempts pqa
         INNER JOIN public_quiz_shares pqs ON pqs.id = pqa.share_id
         INNER JOIN quiz_sets qs ON qs.id = pqs.quiz_set_id
         INNER JOIN courses c ON c.id = qs.course_id
         WHERE pqa.id = ? AND pqa.access_token = ?
         LIMIT 1'
    );
    $stmt->execute([$attemptId, $accessToken]);
    $attempt = $stmt->fetch();
    return $attempt ?: null;
}

function public_quiz_attempt_url(array $share, array $attempt): string
{
    return 'shared_quiz.php?' . http_build_query([
        'share' => $share['share_token'],
        'attempt' => $attempt['id'],
        'token' => $attempt['access_token'],
    ]);
}

function submit_public_quiz_attempt(array $attempt, array $share, array $submitted): array
{
    ensure_public_quiz_sharing_tables();
    $questions = quiz_set_questions((int) $share['quiz_set_id']);
    if (!$questions) {
        throw new RuntimeException('แบบทดสอบนี้ยังไม่มีคำถาม');
    }
    foreach ($questions as $question) {
        $given = $submitted[(string) $question['id']] ?? '';
        if (submitted_quiz_answer_is_empty($question, $given)) {
            throw new RuntimeException('กรุณาตอบคำถามให้ครบทุกข้อ');
        }
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare('SELECT status FROM public_quiz_attempts WHERE id = ? FOR UPDATE');
        $lock->execute([(int) $attempt['id']]);
        if ((string) $lock->fetchColumn() !== 'started') {
            throw new RuntimeException('แบบทดสอบนี้ถูกส่งคำตอบแล้ว');
        }

        $insert = $pdo->prepare(
            'INSERT INTO public_quiz_answers (attempt_id, question_id, submitted_answers, is_correct)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE submitted_answers = VALUES(submitted_answers), is_correct = VALUES(is_correct)'
        );
        $correct = 0;
        foreach ($questions as $question) {
            $given = normalize_submitted_quiz_answer($question, $submitted[(string) $question['id']] ?? '');
            $isCorrect = score_curriculum_question($question, $given);
            $insert->execute([
                (int) $attempt['id'],
                (int) $question['id'],
                json_encode($given, JSON_UNESCAPED_UNICODE),
                $isCorrect ? 1 : 0,
            ]);
            if ($isCorrect) {
                $correct++;
            }
        }
        $total = count($questions);
        $percent = round(($correct / $total) * 100, 2);
        $passed = $percent >= (float) $share['pass_percent'];
        $certificateMode = normalize_public_quiz_certificate_mode((string) ($share['certificate_mode'] ?? 'course'));
        $certificateCode = $passed && $certificateMode !== 'none'
            ? generate_unique_certificate_code('SENA-Q', 'public_quiz_attempts')
            : null;
        $update = $pdo->prepare(
            'UPDATE public_quiz_attempts
             SET score = ?, total = ?, percent = ?, status = ?, certificate_code = ?, certificate_template_mode = ?, submitted_at = NOW()
             WHERE id = ?'
        );
        $update->execute([
            $correct,
            $total,
            $percent,
            $passed ? 'passed' : 'submitted',
            $certificateCode,
            $certificateCode !== null ? $certificateMode : null,
            (int) $attempt['id'],
        ]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    $saved = public_quiz_attempt((int) $attempt['id'], (string) $attempt['access_token']);
    if (!$saved) {
        throw new RuntimeException('ไม่สามารถอ่านผลแบบทดสอบได้');
    }
    return $saved;
}

function normalize_curriculum_quiz_role(?string $role): string
{
    $value = strtolower(trim((string) $role));
    return in_array($value, ['pre', 'post'], true) ? $value : 'auto';
}

function curriculum_text_has_quiz_marker(string $text, string $role): bool
{
    $normalized = mb_strtolower(trim($text), 'UTF-8');
    if ($normalized === '') {
        return false;
    }

    if ($role === 'pre') {
        return preg_match('/(ก่อนเรียน|pre[\s\-_]*test|ชุดข้อสอบเริ่มต้น|ทดสอบก่อน|วัดความรู้ก่อน|ประเมินก่อน)/u', $normalized) === 1;
    }

    return preg_match('/(หลังเรียน|post[\s\-_]*test|ชุดข้อสอบทบทวน|ทดสอบหลัง|สอบวัดผล|ประเมินหลัง|ประเมินผลหลัง)/u', $normalized) === 1;
}

function resolve_curriculum_quiz_roles(array $items): array
{
    $quizIndexes = [];
    $firstLessonIndex = null;
    foreach ($items as $index => $item) {
        if (($item['item_type'] ?? '') === 'lesson' && $firstLessonIndex === null) {
            $firstLessonIndex = $index;
        }
        if (($item['item_type'] ?? '') === 'quiz_set') {
            $quizIndexes[] = $index;
        }
    }

    $hasQuizAfterLesson = false;
    if ($firstLessonIndex !== null) {
        foreach ($quizIndexes as $quizIndex) {
            if ($quizIndex > $firstLessonIndex) {
                $hasQuizAfterLesson = true;
                break;
            }
        }
    }

    $quizCount = count($quizIndexes);
    $autoQuizIndexes = [];
    $postCount = 0;

    foreach ($items as $index => &$item) {
        if (($item['item_type'] ?? '') !== 'quiz_set') {
            $item['quiz_role'] = 'auto';
            $item['effective_quiz_role'] = '';
            continue;
        }

        $configured = normalize_curriculum_quiz_role(isset($item['quiz_role']) ? (string) $item['quiz_role'] : 'auto');
        $item['quiz_role'] = $configured;

        if ($configured === 'pre' || $configured === 'post') {
            $effective = $configured;
        } elseif ($quizCount <= 1) {
            $effective = 'post';
        } else {
            $autoQuizIndexes[] = $index;
            $title = (string) ($item['title'] ?? $item['quiz_set_title'] ?? '');
            $sectionTitle = (string) ($item['section_title'] ?? '');
            $titlePre = curriculum_text_has_quiz_marker($title, 'pre');
            $titlePost = curriculum_text_has_quiz_marker($title, 'post');
            $sectionPre = curriculum_text_has_quiz_marker($sectionTitle, 'pre');
            $sectionPost = curriculum_text_has_quiz_marker($sectionTitle, 'post');

            if ($titlePre && !$titlePost) {
                $effective = 'pre';
            } elseif ($titlePost && !$titlePre) {
                $effective = 'post';
            } elseif ($sectionPre && !$sectionPost) {
                $effective = 'pre';
            } elseif ($sectionPost && !$sectionPre) {
                $effective = 'post';
            } elseif ($firstLessonIndex !== null && $hasQuizAfterLesson) {
                $effective = $index < $firstLessonIndex ? 'pre' : 'post';
            } else {
                $effective = 'post';
            }
        }

        $item['effective_quiz_role'] = $effective;
        if ($effective === 'post') {
            $postCount++;
        }
    }
    unset($item);

    if ($postCount === 0 && $autoQuizIndexes) {
        $lastAutoIndex = $autoQuizIndexes[count($autoQuizIndexes) - 1];
        $items[$lastAutoIndex]['effective_quiz_role'] = 'post';
    }

    return $items;
}

// Attribute legacy answers only to questions used in a single placement in the course.
function curriculum_unique_question_placement_sql(): string
{
    return "NOT EXISTS (
        SELECT 1 FROM quiz_set_questions reused
        INNER JOIN curriculum_items other_item ON other_item.quiz_set_id = reused.quiz_set_id
        WHERE reused.question_id = qsq.question_id AND other_item.course_id = ci.course_id
            AND other_item.item_type = 'quiz_set' AND other_item.id <> ci.id
    )";
}

// Use a single answer for each question, preferring the answer saved for this placement.
// The surrounding query supplies the attempt (a), placement (ci), and set question (qsq).
function curriculum_question_progress_id_sql(): string
{
    $uniquePlacement = curriculum_unique_question_placement_sql();
    return "COALESCE(
        (SELECT positioned.id FROM question_progress positioned
         WHERE positioned.attempt_id = a.id AND positioned.curriculum_item_id = ci.id
            AND positioned.question_id = qsq.question_id),
        (SELECT legacy.id FROM question_progress legacy
         WHERE legacy.attempt_id = a.id AND legacy.curriculum_item_id IS NULL
            AND legacy.question_id = qsq.question_id AND legacy.completed_at IS NOT NULL AND $uniquePlacement
         ORDER BY legacy.completed_at DESC, legacy.id DESC LIMIT 1)
    )";
}

function curriculum_items(int $courseId, ?int $attemptId = null): array
{
    ensure_curriculum_tables();
    $progressId = curriculum_question_progress_id_sql();
    $stmt = db()->prepare(
        "SELECT ci.*,
            cs.title AS section_title, cs.sort_order AS section_sort_order,
            l.title AS lesson_title, l.content_type, l.content, l.allow_seek, l.video_duration_seconds,
            qs.title AS quiz_set_title, qs.description AS quiz_set_description, qs.shuffle_questions, qs.shuffle_choices,
            (SELECT COUNT(*) FROM quiz_set_questions qsq WHERE qsq.quiz_set_id = ci.quiz_set_id) AS quiz_question_total,
            (SELECT COUNT(*) FROM quiz_set_questions qsq INNER JOIN question_progress qp ON qp.id = $progressId
             WHERE qsq.quiz_set_id = ci.quiz_set_id AND qp.completed_at IS NOT NULL) AS quiz_question_completed,
            (SELECT COUNT(*) FROM quiz_set_questions qsq INNER JOIN question_progress qp ON qp.id = $progressId
             WHERE qsq.quiz_set_id = ci.quiz_set_id AND qp.completed_at IS NOT NULL AND qp.is_correct = 1) AS quiz_question_correct,
            lp.completed_at AS lesson_completed_at, lp.completion_source
         FROM curriculum_items ci
         INNER JOIN curriculum_sections cs ON cs.id = ci.section_id
         LEFT JOIN attempts a ON a.id = ? AND a.course_id = ci.course_id
         LEFT JOIN lessons l ON l.id = ci.lesson_id
         LEFT JOIN quiz_sets qs ON qs.id = ci.quiz_set_id
         LEFT JOIN lesson_progress lp ON lp.lesson_id = ci.lesson_id AND lp.attempt_id = a.id
         WHERE ci.course_id = ?
         ORDER BY cs.sort_order, cs.id, ci.sort_order, ci.id"
    );
    $stmt->execute([$attemptId ?? 0, $courseId]);
    $items = $stmt->fetchAll();
    if ($items === [] && !db()->inTransaction()) {
        // Lazy single-course fallback only when a course has unlinked lessons or no section yet.
        $hasSection = db()->prepare('SELECT 1 FROM curriculum_sections WHERE course_id = ? LIMIT 1');
        $hasSection->execute([$courseId]);
        $hasUnlinkedLesson = db()->prepare(
            'SELECT 1 FROM lessons l LEFT JOIN curriculum_items ci ON ci.lesson_id = l.id WHERE l.course_id = ? AND ci.id IS NULL LIMIT 1'
        );
        $hasUnlinkedLesson->execute([$courseId]);
        if (!$hasSection->fetchColumn() || $hasUnlinkedLesson->fetchColumn()) {
            sync_course_curriculum($courseId, false);
            $stmt->execute([$attemptId ?? 0, $courseId]);
            $items = $stmt->fetchAll();
        }
    }
    $allPreviousCompleted = true;
    foreach ($items as &$item) {
        $item['title'] = $item['item_type'] === 'lesson'
            ? (string) $item['lesson_title']
            : (string) $item['quiz_set_title'];
        $isCompleted = curriculum_item_is_completed($item);
        $item['is_completed'] = $isCompleted ? 1 : 0;
        $item['is_locked'] = ((int) $item['requires_previous'] === 1 && !$allPreviousCompleted) ? 1 : 0;
        $item['is_accessible'] = (int) $item['is_locked'] === 0 ? 1 : 0;
        $allPreviousCompleted = $allPreviousCompleted && $isCompleted;
    }
    unset($item);

    return resolve_curriculum_quiz_roles($items);
}

function curriculum_item_is_completed(array $item): bool
{
    if ($item['item_type'] === 'quiz_set') {
        return (int) $item['quiz_question_total'] > 0 && (int) $item['quiz_question_completed'] === (int) $item['quiz_question_total'];
    }
    return !empty($item['lesson_completed_at'])
        && ($item['item_type'] !== 'lesson' || ($item['completion_source'] ?? '') === 'video' || !lesson_requires_video_completion($item));
}

// Pass at most one authorized attempt per requested course, keyed by course ID.
function curriculum_progress_counts(array $courseIds, array $attemptsByCourse): array
{
    if (!$courseIds) {
        return [];
    }

    ensure_curriculum_tables();
    $progressId = curriculum_question_progress_id_sql();
    $counts = array_fill_keys($courseIds, ['required' => 0, 'completed' => 0]);
    foreach (array_chunk(array_keys($counts), 250) as $batch) {
        $attemptIds = [];
        foreach ($batch as $courseId) {
            if (isset($attemptsByCourse[$courseId])) {
                $attemptIds[] = (int) $attemptsByCourse[$courseId]['id'];
            }
        }
        $attemptPlaceholders = implode(',', array_fill(0, max(1, count($attemptIds)), '?'));
        $coursePlaceholders = implode(',', array_fill(0, count($batch), '?'));
        $stmt = db()->prepare(
            "SELECT ci.course_id, ci.item_type, a.id AS attempt_id, l.content_type,
                    CASE WHEN lp.completed_at IS NOT NULL AND COALESCE(lp.completion_source, '') <> 'video'
                         AND l.content_type IN ('embed', 'video') THEN l.content END AS content,
                    lp.completed_at AS lesson_completed_at, lp.completion_source,
                    CASE WHEN a.id IS NOT NULL AND ci.item_type = 'quiz_set' THEN
                        (SELECT COUNT(*) FROM quiz_set_questions qsq WHERE qsq.quiz_set_id = ci.quiz_set_id)
                    END AS quiz_question_total,
                    CASE WHEN a.id IS NOT NULL AND ci.item_type = 'quiz_set' THEN
                        (SELECT COUNT(*) FROM quiz_set_questions qsq
                         INNER JOIN question_progress qp ON qp.id = $progressId
                         WHERE qsq.quiz_set_id = ci.quiz_set_id AND qp.completed_at IS NOT NULL)
                    END AS quiz_question_completed
             FROM curriculum_items ci
             INNER JOIN curriculum_sections cs ON cs.id = ci.section_id
             LEFT JOIN attempts a ON a.course_id = ci.course_id AND a.id IN ({$attemptPlaceholders})
             LEFT JOIN lessons l ON l.id = ci.lesson_id
             LEFT JOIN lesson_progress lp ON lp.lesson_id = ci.lesson_id AND lp.attempt_id = a.id
             WHERE ci.course_id IN ({$coursePlaceholders})"
        );
        $stmt->execute(array_merge($attemptIds ?: [0], $batch));
        while ($item = $stmt->fetch()) {
            $courseId = (int) $item['course_id'];
            $counts[$courseId]['required']++;
            if ($item['attempt_id'] !== null && curriculum_item_is_completed($item)) {
                $counts[$courseId]['completed']++;
            }
        }
    }

    return $counts;
}

function curriculum_item_for_attempt(array $attempt, int $itemId): ?array
{
    foreach (curriculum_items((int) $attempt['course_id'], (int) $attempt['id']) as $item) {
        if ((int) $item['id'] === $itemId) {
            return $item;
        }
    }

    return null;
}

function curriculum_summary(array $attempt): array
{
    $items = curriculum_items((int) $attempt['course_id'], (int) $attempt['id']);
    $completed = array_filter($items, fn ($item) => (int) $item['is_completed'] === 1);
    $preQuestionTotal = 0;
    $preQuestionCorrect = 0;
    $preQuizCount = 0;
    $preQuizCompletedCount = 0;
    $postQuestionTotal = 0;
    $postQuestionCorrect = 0;
    $postQuizCount = 0;
    $allQuestionTotal = 0;
    $allQuestionCorrect = 0;

    foreach ($items as $item) {
        if (($item['item_type'] ?? '') !== 'quiz_set') {
            continue;
        }
        $total = (int) ($item['quiz_question_total'] ?? 0);
        $correct = (int) ($item['quiz_question_correct'] ?? 0);
        $allQuestionTotal += $total;
        $allQuestionCorrect += $correct;
        if (($item['effective_quiz_role'] ?? 'post') === 'pre') {
            $preQuizCount++;
            if ((int) ($item['is_completed'] ?? 0) === 1) {
                $preQuizCompletedCount++;
            }
            $preQuestionTotal += $total;
            $preQuestionCorrect += $correct;
        } else {
            $postQuizCount++;
            $postQuestionTotal += $total;
            $postQuestionCorrect += $correct;
        }
    }

    $requiredCount = count($items);
    $completedCount = count($completed);
    $isReady = $requiredCount > 0 && $requiredCount === $completedCount;

    $percent = $requiredCount === 0
        ? 0.0
        : ($postQuestionTotal > 0
            ? round(($postQuestionCorrect / $postQuestionTotal) * 100, 2)
            : 100.0);
    $prePercent = $preQuestionTotal > 0
        ? round(($preQuestionCorrect / $preQuestionTotal) * 100, 2)
        : null;

    return [
        'items' => $items,
        'required' => $requiredCount,
        'completed' => $completedCount,
        'ready' => $isReady,
        'question_total' => $postQuestionTotal,
        'question_correct' => $postQuestionCorrect,
        'post_question_total' => $postQuestionTotal,
        'post_question_correct' => $postQuestionCorrect,
        'post_quiz_count' => $postQuizCount,
        'pre_question_total' => $preQuestionTotal,
        'pre_question_correct' => $preQuestionCorrect,
        'pre_quiz_count' => $preQuizCount,
        'pre_completed' => $preQuizCount > 0 && $preQuizCompletedCount === $preQuizCount,
        'pre_percent' => $prePercent,
        'all_question_total' => $allQuestionTotal,
        'all_question_correct' => $allQuestionCorrect,
        'percent' => $percent,
    ];
}

// Call only with an attempt authorized by the learner route. Never reveal a
// set's answers until every question at this curriculum placement is complete.
function curriculum_quiz_review(array $attempt, array $item): array
{
    if ($item['item_type'] !== 'quiz_set' || (int) $item['is_completed'] !== 1
        || (int) $item['course_id'] !== (int) $attempt['course_id']) {
        return [];
    }
    $progressId = curriculum_question_progress_id_sql();
    $stmt = db()->prepare(
        "SELECT q.*, qp.submitted_answers, qp.is_correct
         FROM curriculum_items ci
         INNER JOIN attempts a ON a.id = ? AND a.course_id = ci.course_id
         INNER JOIN quiz_set_questions qsq ON qsq.quiz_set_id = ci.quiz_set_id
         INNER JOIN questions q ON q.id = qsq.question_id
         INNER JOIN question_progress qp ON qp.id = $progressId
         WHERE ci.id = ? AND ci.quiz_set_id = ? AND qp.completed_at IS NOT NULL
         ORDER BY qsq.sort_order, qsq.question_id"
    );
    $stmt->execute([(int) $attempt['id'], (int) $item['id'], (int) $item['quiz_set_id']]);
    return $stmt->fetchAll();
}

function reset_curriculum_post_quiz_answers(array $attempt, array $postItemIds): void
{
    $pdo = db();
    $attemptId = (int) $attempt['id'];
    $placeholders = implode(',', array_fill(0, count($postItemIds), '?'));
    $uniquePlacement = curriculum_unique_question_placement_sql();
    $pdo->beginTransaction();
    try {
        $status = $pdo->prepare('SELECT status FROM attempts WHERE id = ? FOR UPDATE');
        $status->execute([$attemptId]);
        $currentStatus = $status->fetchColumn();
        if ($currentStatus !== false && $currentStatus !== 'passed') {
            $answers = $pdo->prepare(
                "DELETE qp FROM question_progress qp
                 WHERE qp.attempt_id = ? AND (
                     qp.curriculum_item_id IN ($placeholders)
                     OR (qp.curriculum_item_id IS NULL AND EXISTS (
                         SELECT 1 FROM curriculum_items ci
                         INNER JOIN quiz_set_questions qsq ON qsq.quiz_set_id = ci.quiz_set_id
                         WHERE ci.course_id = ? AND ci.id IN ($placeholders)
                            AND qsq.question_id = qp.question_id AND $uniquePlacement
                     ))
                 )"
            );
            $answers->execute([$attemptId, ...$postItemIds, (int) $attempt['course_id'], ...$postItemIds]);
            $pdo->prepare("UPDATE attempts SET status = 'learning', post_score = NULL, post_total = NULL, updated_at = NOW() WHERE id = ?")
                ->execute([$attemptId]);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
}

// Admin routes must call require_admin() before reading saved learner answers.
// Read progress directly so admins can also inspect legacy answers or answers
// whose question has since been removed from the current quiz set.
function admin_attempt_quiz_reviews(int $attemptId): array
{
    $stmt = db()->prepare(
        'SELECT q.*, qp.submitted_answers, qp.is_correct, qp.completed_at,
                qp.curriculum_item_id, qs.title AS quiz_set_title
         FROM question_progress qp
         INNER JOIN questions q ON q.id = qp.question_id
         LEFT JOIN curriculum_items ci ON ci.id = qp.curriculum_item_id
         LEFT JOIN curriculum_sections cs ON cs.id = ci.section_id
         LEFT JOIN quiz_sets qs ON qs.id = ci.quiz_set_id
         LEFT JOIN quiz_set_questions qsq ON qsq.quiz_set_id = ci.quiz_set_id AND qsq.question_id = q.id
         WHERE qp.attempt_id = ? AND qp.completed_at IS NOT NULL
         ORDER BY cs.sort_order, cs.id, ci.sort_order, ci.id,
                  COALESCE(qsq.sort_order, q.sort_order), q.id, qp.id'
    );
    $stmt->execute([$attemptId]);
    $groups = [];
    foreach ($stmt->fetchAll() as $question) {
        $itemId = (int) ($question['curriculum_item_id'] ?? 0);
        $key = $itemId > 0 ? 'item:' . $itemId : 'legacy:' . $question['quiz_type'];
        if (!isset($groups[$key])) {
            $groups[$key] = [
                'title' => $question['quiz_set_title']
                    ?? ($question['quiz_type'] === 'pre' ? 'แบบทดสอบก่อนเรียน (ข้อมูลเดิม)' : 'แบบทดสอบหลังเรียน (ข้อมูลเดิม)'),
                'questions' => [],
            ];
        }
        $groups[$key]['questions'][] = $question;
    }
    return array_values($groups);
}

// The public route validates the attempt token and its share before calling.
function public_quiz_review(array $attempt): array
{
    if (!in_array((string) $attempt['status'], ['submitted', 'passed'], true)) {
        return [];
    }
    $stmt = db()->prepare(
        'SELECT q.*, pqa.submitted_answers, pqa.is_correct
         FROM public_quiz_answers pqa
         INNER JOIN questions q ON q.id = pqa.question_id
         WHERE pqa.attempt_id = ? ORDER BY pqa.id'
    );
    $stmt->execute([(int) $attempt['id']]);
    return $stmt->fetchAll();
}

function score_curriculum_question(array $question, mixed $given): bool
{
    $correctAnswers = json_decode((string) ($question['correct_answers'] ?? '[]'), true) ?: [];
    if (($question['question_type'] ?? '') === 'multiple_choice') {
        $givenValues = normalize_submitted_quiz_answer($question, $given);
        $expected = array_values(array_unique(array_map(static fn ($v): string => trim((string) $v), $correctAnswers)));
        sort($givenValues);
        sort($expected);
        return $givenValues !== [] && $givenValues === $expected;
    }

    $givenText = normalize_answer((string) normalize_submitted_quiz_answer($question, $given));
    if ($givenText === '') {
        return false;
    }
    foreach ($correctAnswers as $answer) {
        if ($givenText === normalize_answer((string) $answer)) {
            return true;
        }
    }

    return false;
}

function save_curriculum_quiz_set_answers(int $attemptId, array $item, array $submitted): array
{
    if ($item['item_type'] !== 'quiz_set' || empty($item['quiz_set_id'])) {
        throw new RuntimeException('ไม่พบชุดข้อสอบในลำดับการเรียน');
    }

    $questions = quiz_set_questions((int) $item['quiz_set_id']);
    if ($questions === []) {
        throw new RuntimeException('ชุดข้อสอบนี้ยังไม่มีคำถาม กรุณาติดต่อผู้ดูแลหลักสูตร');
    }
    $curriculumItemId = (int) ($item['id'] ?? 0);
    if ($curriculumItemId <= 0) {
        throw new RuntimeException('ไม่พบตำแหน่งชุดข้อสอบในลำดับการเรียน');
    }

    $normalizedAnswers = [];
    foreach ($questions as $question) {
        $qid = (string) $question['id'];
        $given = $submitted[$qid] ?? '';
        if (submitted_quiz_answer_is_empty($question, $given)) {
            throw new RuntimeException('กรุณาตอบคำถามให้ครบทุกข้อ');
        }
        $normalizedAnswers[$qid] = normalize_submitted_quiz_answer($question, $given);
    }

    $pdo = db();
    $startedTx = !$pdo->inTransaction();
    if ($startedTx) {
        $pdo->beginTransaction();
    }
    try {
        $lock = $pdo->prepare('SELECT status FROM attempts WHERE id = ? FOR UPDATE');
        $lock->execute([$attemptId]);
        $currentStatus = $lock->fetchColumn();
        if ($currentStatus === false) {
            throw new RuntimeException('ไม่พบข้อมูลการเข้าเรียน');
        }
        if ((string) $currentStatus === 'passed') {
            throw new RuntimeException('รอบการเรียนนี้สอบผ่านและบันทึกผลทางการแล้ว ไม่สามารถส่งคำตอบทับได้');
        }

        $stmt = $pdo->prepare(
            'INSERT INTO question_progress (attempt_id, curriculum_item_id, question_id, submitted_answers, is_correct, completed_at)
             VALUES (?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE
                submitted_answers = VALUES(submitted_answers),
                is_correct = VALUES(is_correct),
                completed_at = NOW(),
                updated_at = NOW()'
        );
        $correct = 0;
        foreach ($questions as $question) {
            $qid = (string) $question['id'];
            $given = $normalizedAnswers[$qid];
            $isCorrect = score_curriculum_question($question, $given);
            $stmt->execute([
                $attemptId,
                $curriculumItemId,
                (int) $question['id'],
                json_encode($given, JSON_UNESCAPED_UNICODE),
                $isCorrect ? 1 : 0,
            ]);
            if ($isCorrect) {
                $correct++;
            }
        }
        if ($startedTx) {
            $pdo->commit();
        }
        return ['correct' => $correct, 'total' => count($questions)];
    } catch (Throwable $exception) {
        if ($startedTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function finalize_curriculum_attempt(int $attemptId): array
{
    $pdo = db();
    $startedTx = !$pdo->inTransaction();
    if ($startedTx) {
        $pdo->beginTransaction();
    }
    try {
        $lock = $pdo->prepare(
            'SELECT a.*, c.title AS course_title, c.pass_percent, c.certificate_title, c.allow_retake
             FROM attempts a
             INNER JOIN courses c ON c.id = a.course_id
             WHERE a.id = ?
             FOR UPDATE'
        );
        $lock->execute([$attemptId]);
        $attempt = $lock->fetch();
        if (!$attempt) {
            throw new RuntimeException('ไม่พบข้อมูลผู้เรียน');
        }

        $summary = curriculum_summary($attempt);
        // Never overwrite scores or demote an attempt that has already passed.
        if ((string) ($attempt['status'] ?? '') === 'passed') {
            $summary['passed'] = true;
            if ($startedTx) {
                $pdo->commit();
            }
            return $summary;
        }

        $preScore = !empty($summary['pre_completed']) && (int) $summary['pre_question_total'] > 0
            ? (int) $summary['pre_question_correct']
            : null;
        $preTotal = !empty($summary['pre_completed']) && (int) $summary['pre_question_total'] > 0
            ? (int) $summary['pre_question_total']
            : null;

        // Empty course (0 curriculum items) can never be finalized as passed or issue a certificate.
        if ((int) ($summary['required'] ?? 0) === 0 || !$summary['ready']) {
            if ($preTotal !== null) {
                $pdo->prepare("UPDATE attempts SET pre_score = ?, pre_total = ?, status = 'learning', updated_at = NOW() WHERE id = ?")
                    ->execute([$preScore, $preTotal, $attemptId]);
            } else {
                $pdo->prepare("UPDATE attempts SET status = 'learning', updated_at = NOW() WHERE id = ? AND status != 'passed'")
                    ->execute([$attemptId]);
            }
            $summary['passed'] = false;
            if ($startedTx) {
                $pdo->commit();
            }
            return $summary;
        }

        $postTotal = (int) $summary['post_question_total'];
        $postCorrect = (int) $summary['post_question_correct'];
        $percent = $postTotal > 0
            ? round(($postCorrect / $postTotal) * 100, 2)
            : 100.0;
        $passed = $percent >= (float) $attempt['pass_percent'];
        $certCode = $passed ? certificate_code_for_attempt($attempt) : null;
        $stmt = $pdo->prepare(
            'UPDATE attempts
             SET pre_score = COALESCE(?, pre_score),
                 pre_total = COALESCE(?, pre_total),
                 post_score = ?,
                 post_total = ?,
                 status = ?,
                 certificate_code = COALESCE(certificate_code, ?),
                 updated_at = NOW()
             WHERE id = ?'
        );
        $stmt->execute([
            $preScore,
            $preTotal,
            $postCorrect,
            $postTotal,
            $passed ? 'passed' : 'posttest_done',
            $certCode,
            $attemptId,
        ]);
        $summary['percent'] = $percent;
        $summary['passed'] = $passed;
        if ($startedTx) {
            $pdo->commit();
        }
        return $summary;
    } catch (Throwable $exception) {
        if ($startedTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function google_drive_preview_url(string $content): ?string
{
    $url = trim($content);
    if (strlen($url) > 4096 || filter_var($url, FILTER_VALIDATE_URL) === false) {
        return null;
    }

    $parts = parse_url($url);
    if (strtolower($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])
        || ($parts['port'] ?? 443) !== 443) {
        return null;
    }

    $host = strtolower($parts['host'] ?? '');
    $path = rtrim($parts['path'] ?? '', '/');
    parse_str($parts['query'] ?? '', $query);
    $idPattern = '[A-Za-z0-9_-]{1,256}';
    $previewQuery = [];
    if (isset($query['resourcekey'])) {
        if (!is_string($query['resourcekey']) || preg_match("~\A$idPattern\z~", $query['resourcekey']) !== 1) {
            return null;
        }
        $previewQuery['resourcekey'] = $query['resourcekey'];
    }

    if ($host === 'drive.google.com') {
        if (preg_match("~\A/file/(?:u/\d+/)?d/($idPattern)(?:/(?:view|preview))?\z~", $path, $matches) === 1) {
            $fileId = $matches[1];
        } elseif (in_array($path, ['/open', '/uc'], true) && is_string($query['id'] ?? null)
            && preg_match("~\A$idPattern\z~", $query['id']) === 1) {
            $fileId = $query['id'];
        } else {
            return null;
        }

        $previewPath = '/file/d/' . $fileId . '/preview';
    } elseif ($host === 'docs.google.com') {
        $editorPattern = '/(document|spreadsheets|presentation)/(?:u/\d+/)?d/';
        if (preg_match("~\A$editorPattern(e/)?($idPattern)/(?:pub|pubhtml|embed)\z~", $path, $matches) === 1) {
            $editor = $matches[1];
            $publishedPath = match ($editor) {
                'document' => 'pub',
                'spreadsheets' => 'pubhtml',
                'presentation' => 'embed',
            };
            $previewPath = '/' . $editor . '/d/' . $matches[2] . $matches[3] . '/' . $publishedPath;
            if ($editor === 'document') {
                $previewQuery['embedded'] = 'true';
            }
        } elseif (preg_match("~\A$editorPattern($idPattern)(?:/(?:edit|view|preview|htmlview))?\z~", $path, $matches) === 1) {
            $editor = $matches[1];
            $previewPath = '/' . $editor . '/d/' . $matches[2] . '/preview';
        } else {
            return null;
        }

        if ($editor === 'spreadsheets') {
            parse_str($parts['fragment'] ?? '', $fragment);
            $sheetId = $query['gid'] ?? $fragment['gid'] ?? '';
            if (is_string($sheetId) && preg_match('/\A[0-9]{1,20}\z/', $sheetId) === 1) {
                $previewQuery['gid'] = $sheetId;
            }
        }
    } else {
        return null;
    }

    return 'https://' . $host . $previewPath . ($previewQuery ? '?' . http_build_query($previewQuery) : '');
}

function is_youtube_content(?string $content): bool
{
    return preg_match('~(?:youtube(?:-nocookie)?\.com|youtu\.be)~i', (string) $content) === 1;
}

function is_google_drive_content(?string $content): bool
{
    return preg_match('~(?:drive|docs)\.google\.com~i', (string) $content) === 1;
}

function lesson_is_google_drive(array $lesson): bool
{
    $contentType = (string) ($lesson['content_type'] ?? '');
    $content = (string) ($lesson['content'] ?? '');
    if ($contentType === 'google_drive') {
        return true;
    }
    if ($contentType === 'video' && google_drive_preview_url($content) !== null) {
        return true;
    }

    return $contentType === 'embed' && is_google_drive_content($content);
}

function youtube_embed_url(?string $content): ?string
{
    $url = trim((string) $content);
    if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
        return null;
    }

    $parts = parse_url($url);
    $host = strtolower((string) ($parts['host'] ?? ''));
    $path = trim((string) ($parts['path'] ?? ''), '/');
    parse_str((string) ($parts['query'] ?? ''), $query);

    $videoId = '';
    if (preg_match('~(^|\.)youtu\.be$~i', $host) === 1) {
        $videoId = explode('/', $path)[0] ?? '';
    } elseif (preg_match('~(^|\.)youtube(?:-nocookie)?\.com$~i', $host) === 1) {
        $segments = explode('/', $path);
        if (($segments[0] ?? '') === 'watch') {
            $videoId = (string) ($query['v'] ?? '');
        } elseif (in_array($segments[0] ?? '', ['embed', 'shorts', 'live', 'v'], true)) {
            $videoId = (string) ($segments[1] ?? '');
        }
    }

    if (preg_match('~^[A-Za-z0-9_-]{6,}$~', $videoId) !== 1) {
        return null;
    }

    return 'https://www.youtube.com/embed/' . rawurlencode($videoId);
}

function lesson_uses_youtube_player(array $lesson): bool
{
    $contentType = (string) ($lesson['content_type'] ?? '');
    if ($contentType === 'video') {
        return youtube_embed_url($lesson['content'] ?? '') !== null;
    }

    return $contentType === 'embed' && is_youtube_content($lesson['content'] ?? '');
}

function lesson_requires_video_completion(array $lesson): bool
{
    if (lesson_is_google_drive($lesson)) {
        return false;
    }

    if (($lesson['content_type'] ?? '') === 'video') {
        return true;
    }

    return ($lesson['content_type'] ?? '') === 'embed' && is_youtube_content($lesson['content'] ?? '');
}

function complete_non_video_lessons(array $attempt): void
{
    $stmt = db()->prepare('SELECT id, content_type, content FROM lessons WHERE course_id = ?');
    $stmt->execute([(int) $attempt['course_id']]);
    foreach ($stmt->fetchAll() as $lesson) {
        if (!lesson_requires_video_completion($lesson)) {
            mark_lesson_completed((int) $attempt['id'], (int) $lesson['id'], 'auto');
        }
    }
}

function video_completion_status(array $attempt): array
{
    ensure_lesson_progress_completion_source();
    $stmt = db()->prepare(
        "SELECT l.id, l.title, l.content_type, l.content, lp.completed_at, lp.completion_source
         FROM lessons l
         LEFT JOIN lesson_progress lp
            ON lp.lesson_id = l.id AND lp.attempt_id = ?
         WHERE l.course_id = ?
         ORDER BY l.sort_order, l.id"
    );
    $stmt->execute([(int) $attempt['id'], (int) $attempt['course_id']]);
    $videos = array_values(array_filter(
        $stmt->fetchAll(),
        fn ($lesson) => lesson_requires_video_completion($lesson)
    ));
    foreach ($videos as &$video) {
        $hasCompletedAt = !empty($video['completed_at']);
        $isTrackedYoutube = lesson_uses_youtube_player($video);
        $hasVideoSource = ($video['completion_source'] ?? '') === 'video';
        $video['is_completed'] = $hasCompletedAt && (!$isTrackedYoutube || $hasVideoSource) ? 1 : 0;
    }
    unset($video);
    $completed = array_filter($videos, fn ($video) => (int) $video['is_completed'] === 1);

    return [
        'required' => count($videos),
        'completed' => count($completed),
        'videos' => $videos,
        'ready' => count($videos) === count($completed),
    ];
}

function post_test_unlocked(array $attempt): bool
{
    $status = video_completion_status($attempt);
    return $status['ready'];
}

function import_questions(int $courseId, string $quizType, string $json, ?int $quizSetId = null): int
{
    if (str_starts_with($json, "\xEF\xBB\xBF")) {
        $json = substr($json, 3);
    }
    $items = json_decode($json);
    if (!is_array($items) || !$items) {
        throw new RuntimeException('JSON ต้องเป็นรายการคำถามแบบ [ … ] และมีคำถามอย่างน้อย 1 ข้อ');
    }

    $allowed = ['single_choice', 'multiple_choice', 'true_false', 'short_answer'];
    $isAnswerText = static fn (mixed $value): bool =>
        (is_string($value) || is_int($value) || is_float($value)) && trim((string) $value) !== '';
    $rows = [];
    foreach ($items as $index => $item) {
        $questionLabel = 'คำถามข้อที่ ' . ($index + 1);
        if (!is_object($item) || !is_string($item->prompt ?? null) || trim($item->prompt) === '') {
            throw new RuntimeException($questionLabel . ' ต้องมีข้อความ prompt');
        }

        $type = $item->type ?? 'single_choice';
        if (!in_array($type, $allowed, true)) {
            throw new RuntimeException($questionLabel . ' ใช้ชนิดข้อสอบที่ไม่รองรับ');
        }

        $choices = $item->choices ?? [];
        if ($type === 'true_false' && $choices === []) {
            $choices = ['ถูก', 'ผิด'];
        }
        if (!is_array($choices) || ($type !== 'short_answer' && !$choices) || array_filter($choices, $isAnswerText) !== $choices) {
            throw new RuntimeException($questionLabel . ' ต้องมีตัวเลือกใน choices เป็นรายการข้อความหรือตัวเลข');
        }
        $answers = $item->answers ?? [];
        if (!is_array($answers)) {
            $answers = [$answers];
        }
        if (!$answers || array_filter($answers, $isAnswerText) !== $answers) {
            throw new RuntimeException($questionLabel . ' ต้องมีเฉลยใน answers');
        }

        $explanation = $item->explanation ?? '';
        $sortOrder = filter_var($item->sort_order ?? $index + 1, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => -2147483648, 'max_range' => 2147483647],
        ]);
        if (!is_string($explanation) || $sortOrder === false) {
            throw new RuntimeException($questionLabel . ' มีคำอธิบายหรือลำดับไม่ถูกต้อง');
        }

        $rows[] = [
            $courseId,
            $quizType,
            $type,
            $item->prompt,
            json_encode(array_map('strval', $choices), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            json_encode(array_map('strval', $answers), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            $explanation,
            $sortOrder,
        ];
    }

    $pdo = db();
    $insert = $pdo->prepare(
        'INSERT INTO questions (course_id, quiz_type, question_type, prompt, choices, correct_answers, explanation, sort_order)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );

    $pdo->beginTransaction();
    try {
        if ($quizSetId) {
            $lock = $pdo->prepare('SELECT id FROM quiz_sets WHERE id = ? AND course_id = ? FOR UPDATE');
            $lock->execute([$quizSetId, $courseId]);
            if (!$lock->fetchColumn()) {
                throw new RuntimeException('ไม่พบชุดข้อสอบปลายทาง');
            }
        }

        foreach ($rows as $row) {
            $insert->execute($row);
            if ($quizSetId) {
                add_question_to_quiz_set($quizSetId, (int) $pdo->lastInsertId());
            }
        }
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }

    return count($rows);
}

function import_questions_from_excel(int $courseId, string $defaultQuizType, string $path, ?int $quizSetId = null): int
{
    $rows = read_xlsx_rows($path);
    if (count($rows) < 2) {
        throw new RuntimeException('ไฟล์ Excel ไม่มีข้อมูลข้อสอบ');
    }

    $headers = array_map(fn ($value) => mb_strtolower(trim((string) $value), 'UTF-8'), $rows[0]);
    $required = ['quiz_type', 'type', 'prompt', 'choices', 'answers', 'explanation', 'sort_order'];
    $indexes = [];
    foreach ($required as $field) {
        $index = array_search($field, $headers, true);
        if ($index !== false) {
            $indexes[$field] = $index;
        }
    }

    if (!isset($indexes['prompt'], $indexes['answers'])) {
        throw new RuntimeException('ไฟล์ Excel ต้องมีคอลัมน์ prompt และ answers');
    }

    $items = [];
    foreach (array_slice($rows, 1) as $rowNumber => $row) {
        $prompt = trim((string) ($row[$indexes['prompt']] ?? ''));
        if ($prompt === '') {
            continue;
        }

        $type = trim((string) ($row[$indexes['type']] ?? 'single_choice'));
        $quiz = isset($indexes['quiz_type']) ? trim((string) ($row[$indexes['quiz_type']] ?? $defaultQuizType)) : $defaultQuizType;
        $choicesText = (string) ($row[$indexes['choices']] ?? '');
        $answersText = (string) ($row[$indexes['answers']] ?? '');

        $choices = array_values(array_filter(array_map('trim', explode('|', $choicesText)), fn ($value) => $value !== ''));
        $answers = array_values(array_filter(array_map('trim', explode('|', $answersText)), fn ($value) => $value !== ''));

        if (!in_array($quiz, ['pre', 'post'], true)) {
            $quiz = $defaultQuizType;
        }

        if (!in_array($type, ['single_choice', 'multiple_choice', 'true_false', 'short_answer'], true)) {
            throw new RuntimeException('ชนิดข้อสอบไม่ถูกต้องที่แถว ' . ($rowNumber + 2));
        }

        if ($type === 'true_false' && !$choices) {
            $choices = ['ถูก', 'ผิด'];
        }
        if ($type !== 'short_answer' && !$choices) {
            throw new RuntimeException('ข้อสอบปรนัยต้องมีตัวเลือกในคอลัมน์ choices ที่แถว ' . ($rowNumber + 2));
        }

        if (!$answers) {
            throw new RuntimeException('ยังไม่มีเฉลยที่แถว ' . ($rowNumber + 2));
        }

        $items[] = [
            'quiz' => $quiz,
            'type' => $type,
            'prompt' => $prompt,
            'choices' => $choices,
            'answers' => $answers,
            'explanation' => (string) ($row[$indexes['explanation']] ?? ''),
            'sort_order' => (int) ($row[$indexes['sort_order']] ?? ($rowNumber + 1)),
        ];
    }

    if (!$items) {
        throw new RuntimeException('ไฟล์ Excel ไม่มีข้อสอบที่นำเข้าได้');
    }

    $pdo = db();
    $insert = $pdo->prepare(
        'INSERT INTO questions (course_id, quiz_type, question_type, prompt, choices, correct_answers, explanation, sort_order)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );

    $pdo->beginTransaction();
    try {
        if ($quizSetId) {
            $lock = $pdo->prepare('SELECT id FROM quiz_sets WHERE id = ? AND course_id = ? FOR UPDATE');
            $lock->execute([$quizSetId, $courseId]);
            if (!$lock->fetchColumn()) {
                throw new RuntimeException('ไม่พบชุดข้อสอบปลายทาง');
            }
        }
        foreach ($items as $item) {
            $insert->execute([
                $courseId,
                $item['quiz'],
                $item['type'],
                $item['prompt'],
                json_encode($item['choices'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                json_encode($item['answers'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                $item['explanation'],
                $item['sort_order'],
            ]);
            if ($quizSetId) {
                add_question_to_quiz_set($quizSetId, (int) $pdo->lastInsertId());
            }
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    return count($items);
}

function add_question_to_quiz_set(int $quizSetId, int $questionId): void
{
    $stmt = db()->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM quiz_set_questions WHERE quiz_set_id = ?');
    $stmt->execute([$quizSetId]);
    $order = (int) $stmt->fetchColumn();
    db()->prepare('INSERT IGNORE INTO quiz_set_questions (quiz_set_id, question_id, sort_order) VALUES (?, ?, ?)')
        ->execute([$quizSetId, $questionId, $order]);
}

function cert_item_style(array $item): string
{
    $styles = [];
    $x = round(max(0, min(100, (float) ($item['x'] ?? 50))), 2);
    $y = round(max(0, min(100, (float) ($item['y'] ?? 50))), 2);
    $styles[] = "left:{$x}%";
    $styles[] = "top:{$y}%";
    if (!empty($item['w']) && is_numeric($item['w'])) {
        $w = round(max(10, min(1500, (float) $item['w'])), 2);
        $styles[] = "width:{$w}px";
    }
    if (!empty($item['h']) && is_numeric($item['h'])) {
        $h = round(max(10, min(1500, (float) $item['h'])), 2);
        $styles[] = "height:{$h}px";
    }
    if (!empty($item['fontSize']) && is_numeric($item['fontSize'])) {
        $fs = round(max(8, min(160, (float) $item['fontSize'])), 2);
        $styles[] = "font-size:{$fs}px";
    }
    $rotate = !empty($item['rotate']) && is_numeric($item['rotate'])
        ? round(max(-360, min(360, (float) $item['rotate'])), 2)
        : 0;
    $styles[] = "transform:translate(-50%, -50%) rotate({$rotate}deg)";
    $align = clean_certificate_text_align($item['textAlign'] ?? null);
    if ($align !== null) {
        $styles[] = "text-align:{$align}";
    }

    return implode(';', $styles);
}


// ─────────────────────────────────────────────────────────────────────────────
// User authentication helpers
// ─────────────────────────────────────────────────────────────────────────────

function ensure_users_table(): void
{
    ensure_database_migration('learning-users-v1', 'migrate_learning_users_storage');
}

function migrate_learning_users_storage(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS users (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_type ENUM('general','student') NOT NULL DEFAULT 'general',
            role ENUM('learner','admin','tambon_admin') NOT NULL DEFAULT 'learner',
            username VARCHAR(100) NULL,
            email VARCHAR(255) NULL,
            password_hash VARCHAR(255) NULL,
            google_id VARCHAR(100) NULL,
            line_id VARCHAR(100) NULL,
            student_id VARCHAR(20) NULL,
            citizen_id_masked VARCHAR(13) NULL,
            display_name VARCHAR(255) NOT NULL,
            name_confirmed TINYINT(1) NOT NULL DEFAULT 1,
            avatar_url VARCHAR(500) NULL,
            skr_group_code VARCHAR(20) NULL,
            skr_class_name VARCHAR(255) NULL,
            skr_district_id INT NULL,
            skr_district_name VARCHAR(100) NULL,
            skr_level VARCHAR(10) NULL,
            skr_level_name VARCHAR(100) NULL,
            last_login_at TIMESTAMP NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY users_username_unique (username),
            UNIQUE KEY users_email_unique (email),
            UNIQUE KEY users_google_id_unique (google_id),
            UNIQUE KEY users_line_id_unique (line_id),
            UNIQUE KEY users_student_id_unique (student_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    if (!database_column_exists('users', 'line_id')) {
        db()->exec('ALTER TABLE users ADD line_id VARCHAR(100) NULL AFTER google_id');
    }
    if (!database_index_exists('users', 'users_line_id_unique')) {
        db()->exec('ALTER TABLE users ADD UNIQUE KEY users_line_id_unique (line_id)');
    }
    if (!database_column_exists('users', 'name_confirmed')) {
        db()->exec('ALTER TABLE users ADD name_confirmed TINYINT(1) NOT NULL DEFAULT 1 AFTER display_name');
    }

    if (!database_column_exists('attempts', 'user_id')) {
        db()->exec('ALTER TABLE attempts ADD user_id INT UNSIGNED NULL AFTER course_id');
        try {
            db()->exec(
                'ALTER TABLE attempts ADD CONSTRAINT attempts_user_fk
                 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL'
            );
        } catch (Throwable $e) {
            // constraint may already exist
        }
    }

    ensure_user_role_columns();
}

function ensure_learning_access_columns(): void
{
    ensure_users_table();
    ensure_database_migration('learning-access-columns-v1', static function (PDO $pdo): void {
        if (!database_column_exists('courses', 'allow_retake')) {
            $pdo->exec('ALTER TABLE courses ADD allow_retake TINYINT(1) NOT NULL DEFAULT 0 AFTER pass_percent');
        }
        if (!database_column_exists('courses', 'category')) {
            $pdo->exec("ALTER TABLE courses ADD category VARCHAR(60) NOT NULL DEFAULT 'lifelong' AFTER description");
        }
        if (!database_column_exists('courses', 'access_mode')) {
            $pdo->exec("ALTER TABLE courses ADD access_mode VARCHAR(20) NOT NULL DEFAULT 'login_required' AFTER certificate_title");
        }
    });
}

function &current_user_request_cache(): array
{
    static $cache = ['loaded' => false, 'user_id' => 0, 'user' => null];
    return $cache;
}

function clear_current_user_cache(): void
{
    $cache = &current_user_request_cache();
    $cache = ['loaded' => false, 'user_id' => 0, 'user' => null];
}

function current_user(): ?array
{
    if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
        session_start();
    }
    $sessionUserId = (int) ($_SESSION['user_id'] ?? 0);
    if ($sessionUserId <= 0) {
        return null;
    }

    $cache = &current_user_request_cache();
    if ($cache['loaded'] && $cache['user_id'] === $sessionUserId) {
        return $cache['user'];
    }

    ensure_security_and_audit_tables();
    $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$sessionUserId]);
    $user = $stmt->fetch();
    if (!$user) {
        logout_user();
        return null;
    }

    // Enforce session_version invalidation (password reset/change or role change)
    // and idle/absolute session timeouts.
    $dbVersion = (int) ($user['session_version'] ?? 1);
    if (isset($_SESSION['user_session_version']) && (int) $_SESSION['user_session_version'] !== $dbVersion) {
        logout_user();
        return null;
    }
    if (!isset($_SESSION['user_session_version'])) {
        $_SESSION['user_session_version'] = $dbVersion;
    }

    $now = time();
    $isStaff = in_array((string) ($user['role'] ?? ''), ['admin', 'tambon_admin'], true);
    $idleLimit = $isStaff ? 1800 : 7200; // 30 min staff, 2 hours learner
    $absoluteLimit = 43200; // 12 hours
    $startedAt = (int) ($_SESSION['session_started_at'] ?? 0);
    $lastActive = (int) ($_SESSION['session_last_activity'] ?? 0);
    if (
        ($startedAt > 0 && ($now - $startedAt) > $absoluteLimit)
        || ($lastActive > 0 && ($now - $lastActive) > $idleLimit)
    ) {
        logout_user();
        return null;
    }
    if ($startedAt <= 0) {
        $_SESSION['session_started_at'] = $now;
    }
    $_SESSION['session_last_activity'] = $now;

    $normalizedName = normalize_user_display_name((string) $user['display_name']);
    if ($normalizedName !== (string) $user['display_name']) {
        update_user_display_name((int) $user['id'], $normalizedName);
        $user['display_name'] = $normalizedName;
    }

    $cache = ['loaded' => true, 'user_id' => $sessionUserId, 'user' => $user];
    return $user;
}

function require_user(): array
{
    $user = current_user();
    if (!$user) {
        flash('กรุณาเข้าสู่ระบบก่อนเข้าเรียน', 'error');
        redirect('auth/login.php');
    }

    return $user;
}

function rotate_csrf_token(): string
{
    if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
        session_start();
    }
    $_SESSION['csrf_token'] = generate_token(32);
    return $_SESSION['csrf_token'];
}

function login_user(array $user): void
{
    if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
        session_start();
    }
    if (PHP_SAPI !== 'cli') {
        session_regenerate_id(true);
    }
    unset($_SESSION['admin_user_id'], $_SESSION['admin_ok'], $_SESSION['video_watch_sessions']);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['user_session_version'] = (int) ($user['session_version'] ?? 1);
    $_SESSION['session_started_at'] = time();
    $_SESSION['session_last_activity'] = time();
    rotate_csrf_token();
    clear_current_user_cache();
    db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')
        ->execute([(int) $user['id']]);
}

function login_rate_limit_hmac(string $scope, string $value): string
{
    $secret = (defined('LEARNING_EXPORT_API_KEY') && LEARNING_EXPORT_API_KEY !== '')
        ? LEARNING_EXPORT_API_KEY
        : hash('sha256', DB_NAME . ':sena_login_rate_limit');
    return hash_hmac('sha256', $scope . ':' . $value, $secret);
}

function login_rate_limit_assert_allowed(string $identifier): void
{
    ensure_security_and_audit_tables();
    $pdo = db();
    $now = time();
    $window = intdiv($now, 900); // 15-minute window
    $normalizedId = mb_strtolower(trim($identifier), 'UTF-8');
    $clientIp = (string) ($_SERVER['REMOTE_ADDR'] ?? 'cli');

    $checks = [
        [login_rate_limit_hmac('id', $normalizedId), 5],
        [login_rate_limit_hmac('ip', $clientIp), 25],
    ];
    $stmt = $pdo->prepare('SELECT attempts, locked_until FROM login_rate_limits WHERE rate_key = ? AND window_start = ?');
    foreach ($checks as [$key, $limit]) {
        $stmt->execute([$key, $window]);
        $row = $stmt->fetch();
        if ($row) {
            $lockedUntil = (int) ($row['locked_until'] ?? 0);
            if ($lockedUntil > $now || (int) $row['attempts'] >= $limit) {
                throw new RuntimeException('พยายามเข้าสู่ระบบล้มเหลวหลายครั้ง กรุณารอสักครู่แล้วลองใหม่อีกครั้ง', 429);
            }
        }
    }
}

function login_rate_limit_record_failure(string $identifier): void
{
    ensure_security_and_audit_tables();
    $pdo = db();
    $now = time();
    $window = intdiv($now, 900);
    $normalizedId = mb_strtolower(trim($identifier), 'UTF-8');
    $clientIp = (string) ($_SERVER['REMOTE_ADDR'] ?? 'cli');
    $lockUntil = $now + 900;

    $keys = [
        [login_rate_limit_hmac('id', $normalizedId), 5],
        [login_rate_limit_hmac('ip', $clientIp), 25],
    ];
    $upsert = $pdo->prepare(
        'INSERT INTO login_rate_limits (rate_key, window_start, attempts, locked_until)
         VALUES (?, ?, 1, NULL)
         ON DUPLICATE KEY UPDATE
            attempts = attempts + 1,
            locked_until = IF(attempts + 1 >= ?, ?, locked_until)'
    );
    foreach ($keys as [$key, $limit]) {
        $upsert->execute([$key, $window, $limit, $lockUntil]);
    }
    if (random_int(1, 50) === 1) {
        $pdo->prepare('DELETE FROM login_rate_limits WHERE window_start < ? LIMIT 1000')->execute([$window - 2]);
    }
    app_log('auth_login_failed', 'Failed password login attempt', [
        'identifier_hash' => substr(hash('sha256', $normalizedId), 0, 12),
        'ip' => $clientIp,
    ]);
}

function login_rate_limit_clear(string $identifier): void
{
    ensure_security_and_audit_tables();
    $normalizedId = mb_strtolower(trim($identifier), 'UTF-8');
    $window = intdiv(time(), 900);
    db()->prepare('DELETE FROM login_rate_limits WHERE rate_key = ? AND window_start = ?')
        ->execute([login_rate_limit_hmac('id', $normalizedId), $window]);
}

function log_admin_action(string $action, string $targetType, ?int $targetId, string $summary, array $metadata = []): void
{
    try {
        ensure_security_and_audit_tables();
        $actor = current_user();
        $actorId = $actor ? (int) $actor['id'] : null;
        $actorName = $actor ? (string) ($actor['display_name'] ?? $actor['email'] ?? $actor['username'] ?? '') : 'system';
        $actorRole = $actor ? (string) ($actor['role'] ?? '') : 'system';
        $ip = isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : null;
        $metaJson = $metadata !== [] ? json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;

        db()->prepare(
            'INSERT INTO admin_audit_logs (actor_user_id, actor_name, actor_role, action, target_type, target_id, summary, metadata, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $actorId,
            mb_substr($actorName, 0, 255, 'UTF-8'),
            mb_substr($actorRole, 0, 32, 'UTF-8'),
            mb_substr($action, 0, 80, 'UTF-8'),
            mb_substr($targetType, 0, 60, 'UTF-8'),
            $targetId,
            mb_substr($summary, 0, 500, 'UTF-8'),
            $metaJson,
            $ip,
        ]);
    } catch (Throwable $exception) {
        app_log('audit_log_error', 'Failed writing admin audit log', ['action' => $action, 'error' => $exception->getMessage()]);
    }
}

function fetch_admin_audit_logs(int $limit = 100): array
{
    ensure_security_and_audit_tables();
    $safeLimit = max(1, min(500, $limit));
    $stmt = db()->prepare(
        "SELECT * FROM admin_audit_logs ORDER BY created_at DESC, id DESC LIMIT {$safeLimit}"
    );
    $stmt->execute();
    return $stmt->fetchAll();
}

function admin_dashboard_metrics(): array
{
    ensure_learning_access_columns();
    ensure_public_quiz_sharing_tables();
    $pdo = db();

    $courseCount = (int) $pdo->query('SELECT COUNT(*) FROM courses')->fetchColumn();
    $publishedCourseCount = (int) $pdo->query('SELECT COUNT(*) FROM courses WHERE is_published = 1')->fetchColumn();
    $attemptCount = (int) $pdo->query('SELECT COUNT(*) FROM attempts')->fetchColumn();
    $passedAttemptCount = (int) $pdo->query("SELECT COUNT(*) FROM attempts WHERE status = 'passed'")->fetchColumn();
    $courseCertificateCount = (int) $pdo->query("SELECT COUNT(*) FROM attempts WHERE status = 'passed' AND certificate_code IS NOT NULL")->fetchColumn();
    $publicQuizAttemptCount = (int) $pdo->query("SELECT COUNT(*) FROM public_quiz_attempts WHERE status != 'started'")->fetchColumn();
    $publicQuizCertificateCount = (int) $pdo->query("SELECT COUNT(*) FROM public_quiz_attempts WHERE status = 'passed' AND certificate_code IS NOT NULL")->fetchColumn();

    // Distinct passed learners across members (by user_id) and public guests (by course_id + trimmed learner_name).
    $passedMemberLearners = (int) $pdo->query(
        "SELECT COUNT(DISTINCT user_id) FROM attempts WHERE user_id IS NOT NULL AND status = 'passed'"
    )->fetchColumn();
    $passedGuestLearners = (int) $pdo->query(
        "SELECT COUNT(DISTINCT LOWER(TRIM(learner_name))) FROM attempts WHERE user_id IS NULL AND status = 'passed' AND TRIM(learner_name) <> ''"
    )->fetchColumn();

    return [
        'courses_total' => $courseCount,
        'courses_published' => $publishedCourseCount,
        'attempts_total' => $attemptCount,
        'attempts_passed' => $passedAttemptCount,
        'certificates_course' => $courseCertificateCount,
        'certificates_public_quiz' => $publicQuizCertificateCount,
        'certificates_total' => $courseCertificateCount + $publicQuizCertificateCount,
        'public_quiz_attempts' => $publicQuizAttemptCount,
        'passed_learners_distinct' => $passedMemberLearners + $passedGuestLearners,
        'passed_member_learners' => $passedMemberLearners,
        'passed_guest_learners' => $passedGuestLearners,
    ];
}

function csrf_token(): string
{
    if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
        session_start();
    }
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = generate_token(32);
    }

    return $_SESSION['csrf_token'];
}

function require_valid_csrf_token(): void
{
    if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
        session_start();
    }
    $submitted = trim((string) post('csrf_token'));
    if ($submitted === '' && isset($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        $submitted = trim((string) $_SERVER['HTTP_X_CSRF_TOKEN']);
    }
    $expected = (string) ($_SESSION['csrf_token'] ?? '');
    if ($submitted === '' || $expected === '' || !hash_equals($expected, $submitted)) {
        throw new RuntimeException('แบบฟอร์มหมดอายุ กรุณาลองอีกครั้ง');
    }
}

function begin_oauth_login(string $provider): array
{
    if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
        session_start();
    }
    if (!in_array($provider, ['google', 'line'], true)) {
        throw new InvalidArgumentException('Unsupported OAuth provider');
    }

    $codeVerifier = generate_token(32);
    $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');

    $transaction = [
        'state' => generate_token(32),
        'nonce' => generate_token(32),
        'code_verifier' => $codeVerifier,
        'code_challenge' => $codeChallenge,
        'created_at' => time(),
    ];
    $_SESSION['oauth_login'][$provider] = $transaction;

    return $transaction;
}

function consume_oauth_login(string $provider, string $returnedState, int $maxAgeSeconds = 600): ?array
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $transaction = $_SESSION['oauth_login'][$provider] ?? null;
    unset($_SESSION['oauth_login'][$provider]);

    if (!is_array($transaction) || $returnedState === '') {
        return null;
    }
    $savedState = (string) ($transaction['state'] ?? '');
    $createdAt = (int) ($transaction['created_at'] ?? 0);
    if ($savedState === '' || !hash_equals($savedState, $returnedState)) {
        return null;
    }
    if ($createdAt <= 0 || time() - $createdAt > $maxAgeSeconds) {
        return null;
    }

    return $transaction;
}

function logout_user(): void
{
    if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
        session_start();
    }
    unset(
        $_SESSION['user_id'], $_SESSION['user_session_version'],
        $_SESSION['session_started_at'], $_SESSION['session_last_activity'],
        $_SESSION['admin_user_id'], $_SESSION['admin_ok'],
        $_SESSION['last_attempt_id'], $_SESSION['last_attempt_token'], $_SESSION['login_admin_requested'],
        $_SESSION['csrf_token'], $_SESSION['video_watch_sessions']
    );
    clear_current_user_cache();
    if (PHP_SAPI !== 'cli') {
        session_regenerate_id(true);
    }
}

function normalize_user_display_name(string $displayName): string
{
    $displayName = trim(preg_replace('/\s+/u', ' ', $displayName) ?? $displayName);
    return preg_replace('/^(ด\.ช\.|ด\.ญ\.|น\.ส\.|เด็กชาย|เด็กหญิง|นางสาว|นาย|นาง)\s+/u', '$1', $displayName) ?? $displayName;
}

function update_user_display_name(int $userId, string $displayName, bool $confirmName = false): void
{
    ensure_users_table();
    $displayName = normalize_user_display_name($displayName);
    if ($userId <= 0 || $displayName === '') {
        throw new RuntimeException('กรุณากรอกชื่อ-นามสกุล');
    }
    if (mb_strlen($displayName, 'UTF-8') > 255) {
        throw new RuntimeException('ชื่อ-นามสกุลต้องไม่เกิน 255 ตัวอักษร');
    }

    $pdo = db();
    $sql = $confirmName
        ? 'UPDATE users SET display_name = ?, name_confirmed = 1, updated_at = NOW() WHERE id = ?'
        : 'UPDATE users SET display_name = ?, updated_at = NOW() WHERE id = ?';
    $pdo->prepare($sql)->execute([$displayName, $userId]);
    $pdo->prepare('UPDATE attempts SET learner_name = ?, updated_at = NOW() WHERE user_id = ?')
        ->execute([$displayName, $userId]);
}

function normalize_existing_user_display_names(): int
{
    ensure_users_table();
    $users = db()->query('SELECT id, display_name FROM users ORDER BY id')->fetchAll();
    $updated = 0;
    foreach ($users as $user) {
        $normalizedName = normalize_user_display_name((string) $user['display_name']);
        if ($normalizedName !== (string) $user['display_name']) {
            update_user_display_name((int) $user['id'], $normalizedName);
            $updated++;
        }
    }

    return $updated;
}

function register_general_user(string $email, string $password, string $displayName): array
{
    ensure_security_and_audit_tables();
    $email = mb_strtolower(trim($email), 'UTF-8');
    $displayName = normalize_user_display_name($displayName);

    if ($email === '' || $displayName === '' || mb_strlen($password, 'UTF-8') < 8) {
        throw new \RuntimeException('ข้อมูลไม่ครบถ้วนหรือรหัสผ่านสั้นเกินไป (ขั้นต่ำ 8 ตัวอักษร)');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new \RuntimeException('รูปแบบอีเมลไม่ถูกต้อง');
    }

    $stmt = db()->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        throw new \RuntimeException('อีเมลนี้มีบัญชีอยู่แล้ว กรุณาเข้าสู่ระบบ');
    }

    $hash = password_hash($password, PASSWORD_BCRYPT);
    $stmt = db()->prepare(
        "INSERT INTO users (user_type, email, password_hash, display_name) VALUES ('general', ?, ?, ?)"
    );
    $stmt->execute([$email, $hash, $displayName]);
    $id = (int) db()->lastInsertId();
    $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$id]);
    return (array) $stmt->fetch();
}

function login_general_user(string $identifier, string $password): ?array
{
    migrate_legacy_admin_accounts();
    ensure_security_and_audit_tables();
    $identifier = mb_strtolower(trim($identifier), 'UTF-8');

    // Legacy usernames are independent from email addresses.
    $field = str_contains($identifier, '@') ? 'email' : 'username';
    $stmt = db()->prepare("SELECT * FROM users WHERE {$field} = ? AND user_type = 'general'");
    $stmt->execute([$identifier]);
    $user = $stmt->fetch();

    if (!$user || empty($user['password_hash'])) {
        return null;
    }
    if (!password_verify($password, (string) $user['password_hash'])) {
        return null;
    }
    return (array) $user;
}

function update_general_user_password(int $userId, string $password): void
{
    ensure_security_and_audit_tables();
    $charLength = mb_strlen($password, 'UTF-8');
    if ($userId <= 0 || $charLength < 8) {
        throw new RuntimeException('รหัสผ่านใหม่ต้องมีอย่างน้อย 8 ตัวอักษร');
    }

    $stmt = db()->prepare(
        "UPDATE users
         SET password_hash = ?, session_version = session_version + 1, updated_at = NOW()
         WHERE id = ? AND user_type = 'general' AND (role = 'learner' OR ? >= 12)"
    );
    $stmt->execute([password_hash($password, PASSWORD_BCRYPT), $userId, $charLength]);
    if ($stmt->rowCount() === 0) {
        throw new RuntimeException('ไม่พบบัญชีที่แก้ไขได้ หรือรหัสผ่านผู้ดูแลต้องมีความยาวอย่างน้อย 12 ตัวอักษร');
    }

    // Keep the caller's own session alive if they changed their own password,
    // while invalidating every other active session for this account.
    if ((int) ($_SESSION['user_id'] ?? 0) === $userId) {
        $verStmt = db()->prepare('SELECT session_version FROM users WHERE id = ?');
        $verStmt->execute([$userId]);
        $_SESSION['user_session_version'] = (int) $verStmt->fetchColumn();
    }
    clear_current_user_cache();
}

function change_general_user_password(int $userId, string $currentPassword, string $newPassword): void
{
    ensure_users_table();
    $stmt = db()->prepare("SELECT user_type, password_hash FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    if (!$user || $user['user_type'] !== 'general') {
        throw new RuntimeException('บัญชีนักศึกษาไม่สามารถเปลี่ยนรหัสผ่านในระบบนี้ได้');
    }
    if (!empty($user['password_hash']) && !password_verify($currentPassword, (string) $user['password_hash'])) {
        throw new RuntimeException('รหัสผ่านเดิมไม่ถูกต้อง');
    }

    update_general_user_password($userId, $newPassword);
}

function delete_user_account(int $userId): void
{
    ensure_users_table();
    if ($userId <= 0) {
        throw new RuntimeException('ไม่พบบัญชีผู้ใช้ที่ต้องการลบ');
    }

    $stmt = db()->prepare("DELETE FROM users WHERE id = ? AND role = 'learner'");
    $stmt->execute([$userId]);
    if ($stmt->rowCount() === 0) {
        throw new RuntimeException('ไม่พบบัญชีผู้เรียนที่ลบได้ กรุณาถอนสิทธิ์ผู้ดูแลก่อนลบบัญชี');
    }
}

function upsert_google_user(array $profile): array
{
    ensure_users_table();
    $googleId = (string) ($profile['id'] ?? $profile['sub'] ?? '');
    $emailVerified = filter_var($profile['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $email = $emailVerified
        ? mb_strtolower(trim((string) ($profile['email'] ?? '')), 'UTF-8')
        : '';
    $name     = normalize_user_display_name((string) ($profile['name'] ?? $email));
    $avatar   = (string) ($profile['picture'] ?? '');

    if ($googleId === '') {
        throw new \RuntimeException('No Google ID');
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE google_id = ?');
    $stmt->execute([$googleId]);
    $user = $stmt->fetch();

    if ($user) {
        db()->prepare(
            "UPDATE users
             SET display_name = CASE WHEN TRIM(display_name) = '' THEN ? ELSE display_name END,
                 avatar_url = ?,
                 email = COALESCE(email, ?),
                 updated_at = NOW()
             WHERE google_id = ?"
        )->execute([$name, $avatar, $email ?: null, $googleId]);
    } else {
        $emailCol = $email !== '' ? $email : null;
        if ($emailCol !== null) {
            $stmt2 = db()->prepare('SELECT id, role, password_hash FROM users WHERE email = ?');
            $stmt2->execute([$emailCol]);
            if ($existing = $stmt2->fetch()) {
                // Prevent pre-account takeover: never silently link OAuth onto an existing
                // unverified password-registered account or privileged staff account.
                if (!empty($existing['password_hash']) || (string) ($existing['role'] ?? 'learner') !== 'learner') {
                    throw new RuntimeException('อีเมลนี้มีบัญชีที่ตั้งรหัสผ่านไว้แล้ว กรุณาเข้าสู่ระบบด้วยอีเมลและรหัสผ่านเดิม');
                }
                $link = db()->prepare(
                    "UPDATE users SET google_id = ?, avatar_url = ?, updated_at = NOW()
                     WHERE id = ? AND role = 'learner' AND password_hash IS NULL"
                );
                $link->execute([$googleId, $avatar, (int) $existing['id']]);
                if ($link->rowCount() !== 1) {
                    throw new RuntimeException('ไม่สามารถเชื่อมบัญชีนี้ด้วยอีเมลได้');
                }
                $stmt3 = db()->prepare('SELECT * FROM users WHERE id = ?');
                $stmt3->execute([(int) $existing['id']]);
                return (array) $stmt3->fetch();
            }
        }
        $stmt = db()->prepare(
            "INSERT INTO users (user_type, email, google_id, display_name, name_confirmed, avatar_url) VALUES ('general', ?, ?, ?, 0, ?)"
        );
        $stmt->execute([$emailCol, $googleId, $name, $avatar]);
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE google_id = ?');
    $stmt->execute([$googleId]);
    return (array) $stmt->fetch();
}

function upsert_line_user(array $profile): array
{
    ensure_security_and_audit_tables();
    $lineId = (string) ($profile['userId'] ?? $profile['sub'] ?? '');
    $emailVerified = filter_var($profile['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $email = $emailVerified
        ? mb_strtolower(trim((string) ($profile['email'] ?? '')), 'UTF-8')
        : '';
    $name = normalize_user_display_name((string) ($profile['displayName'] ?? $profile['name'] ?? $email));
    $avatar = (string) ($profile['pictureUrl'] ?? $profile['picture'] ?? '');

    if ($lineId === '') {
        throw new RuntimeException('ไม่พบ LINE user id');
    }
    if ($name === '') {
        $name = 'LINE User';
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE line_id = ?');
    $stmt->execute([$lineId]);
    $user = $stmt->fetch();

    if ($user) {
        $emailForUpdate = null;
        if ($email !== '' && empty($user['email'])) {
            $emailStmt = db()->prepare('SELECT id FROM users WHERE email = ? AND id <> ?');
            $emailStmt->execute([$email, (int) $user['id']]);
            if (!$emailStmt->fetch()) {
                $emailForUpdate = $email;
            }
        }
        db()->prepare(
            "UPDATE users
             SET display_name = CASE WHEN TRIM(display_name) = '' THEN ? ELSE display_name END,
                 avatar_url = ?,
                 email = COALESCE(email, ?),
                 updated_at = NOW()
             WHERE line_id = ?"
        )->execute([$name, $avatar, $emailForUpdate, $lineId]);
    } else {
        $emailCol = $email !== '' ? $email : null;
        if ($emailCol !== null) {
            $stmt2 = db()->prepare('SELECT id, role, password_hash FROM users WHERE email = ?');
            $stmt2->execute([$emailCol]);
            if ($existing = $stmt2->fetch()) {
                // Prevent pre-account takeover: never silently link OAuth onto an existing
                // unverified password-registered account or privileged staff account.
                if (!empty($existing['password_hash']) || (string) ($existing['role'] ?? 'learner') !== 'learner') {
                    throw new RuntimeException('อีเมลนี้มีบัญชีที่ตั้งรหัสผ่านไว้แล้ว กรุณาเข้าสู่ระบบด้วยอีเมลและรหัสผ่านเดิม');
                }
                $link = db()->prepare(
                    "UPDATE users SET line_id = ?, avatar_url = ?, updated_at = NOW()
                     WHERE id = ? AND role = 'learner' AND password_hash IS NULL"
                );
                $link->execute([$lineId, $avatar, (int) $existing['id']]);
                if ($link->rowCount() !== 1) {
                    throw new RuntimeException('ไม่สามารถเชื่อมบัญชีนี้ด้วยอีเมลได้');
                }
                $stmt3 = db()->prepare('SELECT * FROM users WHERE id = ?');
                $stmt3->execute([(int) $existing['id']]);
                return (array) $stmt3->fetch();
            }
        }
        $stmt = db()->prepare(
            "INSERT INTO users (user_type, email, line_id, display_name, avatar_url) VALUES ('general', ?, ?, ?, ?)"
        );
        $stmt->execute([$emailCol, $lineId, $name, $avatar]);
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE line_id = ?');
    $stmt->execute([$lineId]);
    return (array) $stmt->fetch();
}

function lookup_skr_student(string $studentId): ?array
{
    $studentId = trim($studentId);
    if ($studentId === '') {
        return null;
    }

    $apiKey = student_api_key();
    if ($apiKey === '') {
        throw new RuntimeException('ยังไม่ได้ตั้งค่า API key สำหรับระบบนักศึกษา ศกร.');
    }

    $query = http_build_query([
        'student_id'       => $studentId,
        'status'           => 'active',
        'limit'            => 10,
        'include_sensitive' => 1,
    ]);
    $lastError = '';
    $hasSuccessfulResponse = false;

    foreach (student_api_source_urls() as $sourceUrl) {
        if (!student_api_url_is_secure($sourceUrl)) {
            $lastError = 'Student API must use HTTPS outside localhost';
            continue;
        }

        $separator = str_contains($sourceUrl, '?') ? '&' : '?';
        [$raw, $httpCode, $error] = fetch_student_api_url(
            $sourceUrl . $separator . $query,
            $apiKey
        );
        if ($raw === false || trim($raw) === '') {
            $lastError = $error !== '' ? $error : 'empty response';
            continue;
        }

        $json = json_decode($raw, true);
        if (!is_array($json)) {
            $lastError = 'invalid JSON response';
            continue;
        }
        if ($httpCode < 200 || $httpCode >= 300 || empty($json['success'])) {
            $lastError = (string) ($json['message'] ?? ('HTTP ' . $httpCode));
            continue;
        }
        $hasSuccessfulResponse = true;

        foreach (($json['data'] ?? []) as $student) {
            if (!is_array($student)) {
                continue;
            }
            $apiStudentId = trim((string) ($student['student_id'] ?? ''));
            if ($apiStudentId !== '' && hash_equals($studentId, $apiStudentId)) {
                return $student;
            }
        }

        // A local development snapshot may be older than the next configured
        // source. Keep looking before reporting that the student is missing.
    }

    if ($hasSuccessfulResponse) {
        return null;
    }

    error_log('Student API lookup failed: ' . $lastError);
    throw new RuntimeException('ไม่สามารถเชื่อมต่อระบบข้อมูลนักศึกษา ศกร. ได้ในขณะนี้');
}

function lookup_skr_student_by_citizen_id(string $citizenId): ?array
{
    $citizenId = normalize_skr_citizen_id($citizenId);
    if (!is_valid_skr_citizen_id($citizenId)) {
        return null;
    }
    $url = SDL_STUDENT_AUTH_URL;
    $token = SDL_STUDENT_AUTH_TOKEN;
    if ($token === '' || preg_match('/[\r\n]/', $token) || !student_api_url_is_secure($url)) {
        throw new RuntimeException('Student authentication API is not configured securely');
    }
    $admission = student_login_admit($citizenId);
    try {
    $body = json_encode(['citizen_id' => $citizenId], JSON_THROW_ON_ERROR);
    // Some hosting proxies omit Authorization when forwarding to PHP-FPM.
    $headers = ['Authorization: Bearer ' . $token, 'X-Student-Data-Token: ' . $token,
        'Accept: application/json', 'Content-Type: application/json'];
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => $headers]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if (PHP_VERSION_ID < 80500) { curl_close($ch); }
    } else {
        $context = stream_context_create(['http' => ['method' => 'POST',
            'header' => implode("\r\n", $headers) . "\r\n", 'content' => $body,
            'timeout' => 10, 'ignore_errors' => true, 'follow_location' => 0, 'max_redirects' => 0]]);
        $raw = @file_get_contents($url, false, $context);
        $status = 0;
        $headersVariable = 'http_response_header';
        $responseHeaders = function_exists('http_get_last_response_headers')
            ? http_get_last_response_headers() : ($$headersVariable ?? []);
        if (!empty($responseHeaders) && preg_match('/\s(\d{3})\s/', $responseHeaders[0], $match)) {
            $status = (int) $match[1];
        }
    }
    if ($status === 404) { return null; }
    if ($status === 429) { throw new RuntimeException('Student API rate limited', 429); }
    $response = is_string($raw) ? json_decode($raw, true) : null;
    $student = is_array($response) ? ($response['data'] ?? null) : null;
    if ($status !== 200 || !is_array($student)
        || !is_string($student['student_id'] ?? null) || trim($student['student_id']) === ''
        || !is_string($student['full_name'] ?? null) || trim($student['full_name']) === '') {
        throw new RuntimeException('Student authentication API failed');
    }
    return $student;
    } finally {
        if (is_resource($admission)) { flock($admission, LOCK_UN); fclose($admission); }
    }
}

function normalize_skr_citizen_id(string $citizenId): string
{
    $citizenId = strtoupper(trim($citizenId));
    return preg_replace('/[^A-Z0-9]/', '', $citizenId) ?? '';
}

function is_valid_skr_citizen_id(string $citizenId): bool
{
    return preg_match('/^(?:\d{13}|G\d{12})$/', $citizenId) === 1;
}

function student_api_source_urls(): array
{
    $configuredUrl = trim((string) STUDENT_API_URL);
    if ($configuredUrl !== '') {
        return [$configuredUrl];
    }

    $origin = student_api_same_origin();
    if ($origin === '') {
        return [];
    }

    $host = (string) (parse_url($origin, PHP_URL_HOST) ?: '');
    $isLocal = in_array(strtolower($host), ['localhost', '127.0.0.1', '::1'], true);
    $urls = [];
    if ($isLocal) {
        $urls[] = STUDENT_API_LOCAL_URL;
        $urls[] = $origin . '/sena_care_school%203/api/students.php';
    }
    $urls[] = $origin . '/sena_care_school/api/students.php';
    $urls[] = $origin . '/sena_care_school_api/students.php';

    return array_values(array_unique($urls));
}

function student_api_key(): string
{
    $configuredKey = trim((string) STUDENT_API_KEY);
    if ($configuredKey !== '') {
        return $configuredKey;
    }

    $origin = student_api_same_origin();
    $host = strtolower((string) (parse_url($origin, PHP_URL_HOST) ?: ''));
    if (in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
        return STUDENT_API_LOCAL_KEY;
    }

    return '';
}

function student_api_same_origin(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
        ? 'https'
        : 'http';
    $host = normalize_student_api_host((string) ($_SERVER['SERVER_NAME'] ?? ''));
    $port = (int) ($_SERVER['SERVER_PORT'] ?? 0);

    if ($host === '') {
        $scheme = (string) (parse_url(APP_URL, PHP_URL_SCHEME) ?: 'http');
        $host = normalize_student_api_host((string) (parse_url(APP_URL, PHP_URL_HOST) ?: ''));
        $port = (int) (parse_url(APP_URL, PHP_URL_PORT) ?: 0);
    }
    if ($host === '') {
        return '';
    }

    $displayHost = str_contains($host, ':') ? '[' . $host . ']' : $host;
    $defaultPort = $scheme === 'https' ? 443 : 80;
    $portSuffix = $port > 0 && $port !== $defaultPort ? ':' . $port : '';

    return $scheme . '://' . $displayHost . $portSuffix;
}

function normalize_student_api_host(string $host): string
{
    $host = trim($host, " \t\n\r\0\x0B[]");
    if ($host === '') {
        return '';
    }
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        return strtolower($host);
    }
    if (!preg_match('/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/i', $host)) {
        return '';
    }

    return strtolower($host);
}

function student_api_url_is_secure(string $url): bool
{
    $scheme = strtolower((string) (parse_url($url, PHP_URL_SCHEME) ?: ''));
    $host = strtolower((string) (parse_url($url, PHP_URL_HOST) ?: ''));

    return $scheme === 'https'
        || ($scheme === 'http' && in_array($host, ['localhost', '127.0.0.1', '::1'], true));
}

function fetch_student_api_url(string $url, string $apiKey): array
{
    $headers = [
        'X-API-Key: ' . $apiKey,
        'Accept: application/json',
    ];
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        $raw = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        if (PHP_VERSION_ID < 80500) {
            curl_close($ch);
        }
        return [$raw, $httpCode, $error];
    }

    $context = stream_context_create([
        'http' => [
            'method'          => 'GET',
            'header'          => implode("\r\n", $headers) . "\r\n",
            'timeout'         => 10,
            'ignore_errors'   => true,
            'follow_location' => 0,
            'max_redirects'   => 0,
        ],
    ]);
    $raw = @file_get_contents($url, false, $context);
    $httpCode = 0;
    if (!empty($http_response_header) && preg_match('/\s(\d{3})\s/', $http_response_header[0] ?? '', $match)) {
        $httpCode = (int) $match[1];
    }

    return [$raw, $httpCode, $raw === false ? 'file_get_contents failed' : ''];
}

function upsert_skr_user(array $apiStudent): array
{
    ensure_users_table();
    $studentId   = (string) ($apiStudent['student_id'] ?? '');
    $prename     = trim((string) ($apiStudent['prename'] ?? ''));
    $firstName   = trim((string) ($apiStudent['first_name'] ?? ''));
    $lastName    = trim((string) ($apiStudent['last_name'] ?? ''));
    $displayName = $firstName !== ''
        ? $prename . $firstName . ($lastName !== '' ? ' ' . $lastName : '')
        : (string) ($apiStudent['full_name'] ?? '');
    $citizenId   = normalize_skr_citizen_id((string) ($apiStudent['citizen_id'] ?? ''));
    $displayName = normalize_user_display_name($displayName);

    $maskedCitizenId = $citizenId !== ''
        ? str_repeat('*', max(0, strlen($citizenId) - 4)) . substr($citizenId, -4)
        : null;

    $stmt = db()->prepare('SELECT * FROM users WHERE student_id = ?');
    $stmt->execute([$studentId]);
    $user = $stmt->fetch();

    if ($user) {
        db()->prepare(
            'UPDATE users
             SET display_name = ?, citizen_id_masked = ?,
                 skr_group_code = ?, skr_class_name = ?,
                 skr_district_id = ?, skr_district_name = ?,
                 skr_level = ?, skr_level_name = ?, updated_at = NOW()
             WHERE student_id = ?'
        )->execute([
            $displayName, $maskedCitizenId,
            $apiStudent['group_code'] ?? null, $apiStudent['class_name'] ?? null,
            isset($apiStudent['district_id']) ? (int) $apiStudent['district_id'] : null,
            $apiStudent['district_name'] ?? null,
            $apiStudent['level'] ?? null, $apiStudent['level_name'] ?? null,
            $studentId,
        ]);
    } else {
        $stmt = db()->prepare(
            "INSERT INTO users
                (user_type, student_id, citizen_id_masked, display_name,
                 skr_group_code, skr_class_name, skr_district_id, skr_district_name, skr_level, skr_level_name)
             VALUES ('student', ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $studentId, $maskedCitizenId, $displayName,
            $apiStudent['group_code'] ?? null, $apiStudent['class_name'] ?? null,
            isset($apiStudent['district_id']) ? (int) $apiStudent['district_id'] : null,
            $apiStudent['district_name'] ?? null,
            $apiStudent['level'] ?? null, $apiStudent['level_name'] ?? null,
        ]);
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE student_id = ?');
    $stmt->execute([$studentId]);
    $user = (array) $stmt->fetch();
    update_user_display_name((int) $user['id'], $displayName);
    $user['display_name'] = $displayName;
    return $user;
}

function link_attempt_to_user(int $attemptId, int $userId): void
{
    ensure_users_table();
    db()->prepare('UPDATE attempts SET user_id = ? WHERE id = ?')
        ->execute([$userId, $attemptId]);
}
