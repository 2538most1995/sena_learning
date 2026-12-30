<?php
declare(strict_types=1);

function ensure_tambon_admin_schema(): void
{
    ensure_users_table();
    ensure_database_migration('tambon-admin-v1', 'migrate_tambon_admin_storage');
}

function migrate_tambon_admin_storage(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS tambon_areas (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            UNIQUE KEY tambon_areas_name_unique (name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $roleColumn = $pdo->query("SHOW COLUMNS FROM users WHERE Field = 'role'")->fetch();
    if (!str_contains((string) $roleColumn['Type'], "'tambon_admin'")) {
        $pdo->exec("ALTER TABLE users MODIFY role ENUM('learner','admin','tambon_admin') NOT NULL DEFAULT 'learner'");
    }
    foreach (['users', 'courses'] as $table) {
        if (database_column_exists($table, 'tambon_id')) {
            continue;
        }
        try {
            $pdo->exec("ALTER TABLE {$table} ADD COLUMN tambon_id INT UNSIGNED NULL,
                ADD CONSTRAINT {$table}_tambon_fk FOREIGN KEY (tambon_id) REFERENCES tambon_areas(id)");
        } catch (PDOException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) !== 1060 || !database_column_exists($table, 'tambon_id')) {
                throw $exception;
            }
        }
    }

}

function course_manager_dashboard(?array $user): ?string
{
    if (($user['role'] ?? '') === 'admin') {
        return 'index.php';
    }

    return ($user['role'] ?? '') === 'tambon_admin' && (int) ($user['tambon_id'] ?? 0) > 0
        ? 'tambon_courses.php'
        : null;
}

function require_course_manager(): array
{
    $user = current_user();
    if (!$user) {
        $_SESSION['login_admin_requested'] = true;
        redirect(app_base_url() . '/auth/login.php');
    }
    if (course_manager_dashboard($user) === null) {
        http_response_code(403);
        exit('คุณไม่มีสิทธิ์เข้าถึงระบบจัดการหลักสูตร');
    }

    return $user;
}

function tambon_areas(): array
{
    ensure_tambon_admin_schema();

    return db()->query('SELECT id, name FROM tambon_areas ORDER BY name, id')->fetchAll(PDO::FETCH_KEY_PAIR);
}

function create_tambon_area(string $name): void
{
    $name = trim($name);
    if ($name === '' || mb_strlen($name) > 120) {
        throw new RuntimeException('กรุณาระบุชื่อตำบลไม่เกิน 120 ตัวอักษร');
    }

    try {
        db()->prepare('INSERT INTO tambon_areas (name) VALUES (?)')->execute([$name]);
    } catch (PDOException $exception) {
        if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
            throw new RuntimeException('มีชื่อตำบลนี้อยู่แล้ว');
        }
        throw $exception;
    }
}

function grant_tambon_admin_role(string $email, int $areaId): void
{
    $email = mb_strtolower(trim($email), 'UTF-8');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('กรุณากรอกอีเมลของบัญชีผู้ใช้');
    }

    $stmt = db()->prepare('SELECT id FROM tambon_areas WHERE id = ?');
    $stmt->execute([$areaId]);
    if (!$stmt->fetchColumn()) {
        throw new RuntimeException('กรุณาเลือกตำบล');
    }

    $stmt = db()->prepare(
        "UPDATE users SET role = 'tambon_admin', tambon_id = ?, session_version = session_version + 1
         WHERE email = ? AND user_type = 'general' AND role = 'learner'
           AND (password_hash IS NOT NULL OR google_id IS NOT NULL OR line_id IS NOT NULL)"
    );
    $stmt->execute([$areaId, $email]);
    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException('กรุณาเลือกบัญชีประชาชนทั่วไปที่เข้าสู่ระบบได้และยังไม่มีสิทธิ์ผู้ดูแล');
    }
    if (function_exists('clear_current_user_cache')) {
        clear_current_user_cache();
    }
}

function revoke_tambon_admin_role(int $userId): void
{
    $stmt = db()->prepare("UPDATE users SET role = 'learner', tambon_id = NULL, session_version = session_version + 1 WHERE id = ? AND role = 'tambon_admin'");
    $stmt->execute([$userId]);
    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException('ไม่พบบัญชีผู้ดูแลตำบลที่ต้องการถอนสิทธิ์');
    }
    if (function_exists('clear_current_user_cache')) {
        clear_current_user_cache();
    }
}
