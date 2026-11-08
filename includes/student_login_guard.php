<?php
declare(strict_types=1);

function student_login_count(PDO $pdo, string $key, int $limit, ?int $now = null): bool
{
    $window = intdiv($now ?? time(), 60);
    $stmt = $pdo->prepare('INSERT INTO student_login_limits (rate_key, window_start, attempts) VALUES (?, ?, LAST_INSERT_ID(1)) ON DUPLICATE KEY UPDATE attempts = LAST_INSERT_ID(attempts + 1)');
    $stmt->execute([$key, $window]);
    return (int) $pdo->query('SELECT LAST_INSERT_ID()')->fetchColumn() <= $limit;
}

function student_login_admit(string $citizenId)
{
    if (PHP_SAPI === 'cli') { return null; }
    $dir = __DIR__ . '/../storage/runtime/login';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Student login admission unavailable');
    }
    $lock = null;
    // Reserve workers for the SDL HTTP request in the same hosting pool.
    for ($i = 0; $i < 3; $i++) {
        $candidate = fopen($dir . '/slot-' . $i, 'c');
        if ($candidate !== false && flock($candidate, LOCK_EX | LOCK_NB)) { $lock = $candidate; break; }
        if (is_resource($candidate)) { fclose($candidate); }
    }
    if ($lock === null) { throw new RuntimeException('Student login busy', 503); }
    try {
        $pdo = db();
        $pdo->exec('CREATE TABLE IF NOT EXISTS student_login_limits (rate_key CHAR(64) NOT NULL, window_start BIGINT UNSIGNED NOT NULL, attempts INT UNSIGNED NOT NULL DEFAULT 0, PRIMARY KEY (rate_key, window_start), KEY login_limits_window (window_start)) ENGINE=InnoDB');
        if (session_status() === PHP_SESSION_NONE) { session_start(); }
        $keys = [
            'session:' . session_id() => 10,
            'identity:' . $citizenId => 5,
            'ip:' . (string) ($_SERVER['REMOTE_ADDR'] ?? '') => 1500,
        ];
        foreach ($keys as $value => $limit) {
            if (!student_login_count($pdo, hash_hmac('sha256', $value, SDL_STUDENT_AUTH_TOKEN), $limit)) {
                throw new RuntimeException('Student login rate limited', 429);
            }
        }
        if (random_int(1, 100) === 1) {
            $stmt = $pdo->prepare('DELETE FROM student_login_limits WHERE window_start < ? LIMIT 1000');
            $stmt->execute([intdiv(time(), 60) - 2]);
        }
        // No DB transaction or session lock is held across the HTTP call.
        session_write_close();
        return $lock;
    } catch (Throwable $e) {
        flock($lock, LOCK_UN); fclose($lock); throw $e;
    }
}
