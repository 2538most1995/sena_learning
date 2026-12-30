<?php
declare(strict_types=1);

function student_login_count(PDO $pdo, string $key, int $limit, ?int $now = null): bool
{
    $window = intdiv($now ?? time(), 60);
    $stmt = $pdo->prepare(
        'INSERT INTO student_login_limits (rate_key, window_start, attempts)
         VALUES (?, ?, LAST_INSERT_ID(1))
         ON DUPLICATE KEY UPDATE attempts = LAST_INSERT_ID(attempts + 1)'
    );
    $stmt->execute([$key, $window]);
    return (int) $pdo->query('SELECT LAST_INSERT_ID()')->fetchColumn() <= $limit;
}

function ensure_student_login_limits_table(): void
{
    ensure_database_migration('student-login-limits-v1', static function (PDO $pdo): void {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS student_login_limits (
                rate_key CHAR(64) NOT NULL,
                window_start BIGINT UNSIGNED NOT NULL,
                attempts INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (rate_key, window_start),
                KEY login_limits_window (window_start)
            ) ENGINE=InnoDB'
        );
    });
}

function student_login_admit(string $citizenId)
{
    if (PHP_SAPI === 'cli') {
        return null;
    }

    // Check DB rate limits BEFORE reserving one of the 3 outbound flock slots
    // so abusive traffic cannot starve legitimate student sign-ins (HTTP 503).
    ensure_student_login_limits_table();
    $pdo = db();
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $hmacSecret = defined('SDL_STUDENT_AUTH_TOKEN') && SDL_STUDENT_AUTH_TOKEN !== ''
        ? SDL_STUDENT_AUTH_TOKEN
        : hash('sha256', DB_NAME . ':student_login_limits');
    $clientIp = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $keys = [
        'session:' . session_id() => 10,
        'identity:' . $citizenId => 5,
        'ip:' . $clientIp => 60,
    ];
    foreach ($keys as $value => $limit) {
        if (!student_login_count($pdo, hash_hmac('sha256', $value, $hmacSecret), $limit)) {
            throw new RuntimeException('Student login rate limited', 429);
        }
    }
    if (random_int(1, 100) === 1) {
        $stmt = $pdo->prepare('DELETE FROM student_login_limits WHERE window_start < ? LIMIT 1000');
        $stmt->execute([intdiv(time(), 60) - 2]);
    }
    // Release session lock before acquiring outbound slot / making HTTP request.
    session_write_close();

    $dir = __DIR__ . '/../storage/runtime/login';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Student login admission unavailable');
    }
    $lock = null;
    // Reserve workers for the SDL HTTP request in the same hosting pool.
    for ($i = 0; $i < 3; $i++) {
        $candidate = fopen($dir . '/slot-' . $i, 'c');
        if ($candidate !== false && flock($candidate, LOCK_EX | LOCK_NB)) {
            $lock = $candidate;
            break;
        }
        if (is_resource($candidate)) {
            fclose($candidate);
        }
    }
    if ($lock === null) {
        throw new RuntimeException('Student login busy', 503);
    }

    return $lock;
}
