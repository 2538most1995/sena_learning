<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

ensure_users_table();

if (current_user()) {
    redirect(post_login_redirect_path());
}

// Handle POST: email/password login
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        require_valid_csrf_token();
    } catch (RuntimeException $e) {
        flash($e->getMessage(), 'error');
        redirect('login.php?tab=general');
    }

    $identifier = trim((string) post('identifier', post('email')));
    $password = (string) post('password');

    try {
        login_rate_limit_assert_allowed($identifier);
        $user = login_general_user($identifier, $password);
    } catch (RuntimeException $e) {
        flash($e->getMessage(), 'error');
        redirect('login.php?tab=general');
    } catch (Throwable $e) {
        app_log('do_login', 'Login error', ['error' => $e->getMessage()]);
        flash('ไม่สามารถเข้าสู่ระบบได้ในขณะนี้ กรุณาลองใหม่อีกครั้ง', 'error');
        redirect('login.php?tab=general');
    }

    if (!$user) {
        login_rate_limit_record_failure($identifier);
        flash('อีเมล ชื่อผู้ใช้ หรือรหัสผ่านไม่ถูกต้อง', 'error');
        redirect('login.php?tab=general');
    }

    login_rate_limit_clear($identifier);
    login_user($user);
    flash('เข้าสู่ระบบสำเร็จ ยินดีต้อนรับ ' . $user['display_name']);
    redirect(post_login_redirect_path());
}

redirect('login.php');
