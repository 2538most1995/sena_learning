<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/helpers.php';

$action = $argv[1] ?? '';
$identifier = $argv[2] ?? '';
if ($argc !== 3 || !in_array($action, ['grant', 'reset-legacy'], true)) {
    fwrite(STDERR, "php scripts/admin-role.php grant user@example.com\n");
    fwrite(STDERR, "php scripts/admin-role.php reset-legacy username < password-file\n");
    exit(1);
}

try {
    if ($action === 'grant') {
        grant_admin_role($identifier);
        echo "Granted the administrator role.\n";
        exit;
    }

    migrate_legacy_admin_accounts();
    $stmt = db()->prepare("SELECT id FROM users WHERE username = ? AND role = 'admin'");
    $stmt->execute([mb_strtolower(trim($identifier), 'UTF-8')]);
    $userId = (int) $stmt->fetchColumn();
    if ($userId === 0) {
        throw new RuntimeException('Legacy administrator account not found.');
    }
    if (stream_isatty(STDIN)) {
        throw new RuntimeException('Provide the new password on standard input through a pipe or private file.');
    }
    $password = rtrim((string) fgets(STDIN), "\r\n");
    update_general_user_password($userId, $password);
    echo "Updated the password for the migrated administrator.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
