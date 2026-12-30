<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/help_links.php';

ensure_users_table();

if (current_user()) {
    redirect(post_login_redirect_path());
}

$error = flash();
$old   = $_SESSION['register_old'] ?? [];
unset($_SESSION['register_old']);

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        require_valid_csrf_token();
    } catch (RuntimeException $e) {
        flash($e->getMessage(), 'error');
        redirect('register.php');
    }
    $name     = trim((string) post('display_name'));
    $email    = trim((string) post('email'));
    $password = (string) post('password');
    $confirm  = (string) post('confirm_password');

    if ($password !== $confirm) {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['register_old'] = ['display_name' => $name, 'email' => $email];
        flash('รหัสผ่านทั้งสองช่องไม่ตรงกัน', 'error');
        redirect('register.php');
    }

    try {
        $user = register_general_user($email, $password, $name);
        login_user($user);
        flash('สมัครสมาชิกและเข้าสู่ระบบสำเร็จ ยินดีต้อนรับ ' . $user['display_name']);
        redirect(post_login_redirect_path());
    } catch (RuntimeException $e) {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['register_old'] = ['display_name' => $name, 'email' => $email];
        flash($e->getMessage(), 'error');
        redirect('register.php');
    } catch (Throwable $e) {
        app_log('register', 'Registration failed', ['error' => $e->getMessage()]);
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['register_old'] = ['display_name' => $name, 'email' => $email];
        flash('ไม่สามารถสมัครสมาชิกได้ในขณะนี้ กรุณาลองใหม่อีกครั้ง', 'error');
        redirect('register.php');
    }
}

$base = app_base_url();
$googleEnabled = GOOGLE_CLIENT_ID !== '' && GOOGLE_CLIENT_SECRET !== '';
$lineEnabled = LINE_CHANNEL_ID !== '' && LINE_CHANNEL_SECRET !== '';
$socialLoginEnabled = $googleEnabled || $lineEnabled;
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="referrer" content="same-origin">
    <meta name="robots" content="noindex, nofollow">
    <title>สมัครสมาชิก | <?= APP_NAME ?></title>
    <link rel="icon" href="<?= e($base) ?>/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= e($base) ?>/assets/images/favicon-32x32.png">
    <link rel="apple-touch-icon" href="<?= e($base) ?>/assets/images/apple-touch-icon.png">
    <link rel="stylesheet" href="<?= e($base) ?>/assets/css/tokens.css?v=<?= filemtime(__DIR__ . '/../assets/css/tokens.css') ?>">
    <link rel="stylesheet" href="<?= e($base) ?>/assets/css/type.css?v=<?= filemtime(__DIR__ . '/../assets/css/type.css') ?>">
    <link rel="stylesheet" href="<?= e($base) ?>/assets/css/sign-in.css?v=<?= filemtime(__DIR__ . '/../assets/css/sign-in.css') ?>">
    <?php help_load_view_assets(false); ?>
</head>
<body class="sign-in-page">
<a class="sign-in-skip" href="#main-content">ข้ามไปยังเนื้อหา</a>
<main id="main-content" class="sign-in-shell" tabindex="-1">
    <div class="sign-in-brand">
        <a href="<?= e($base) ?>/index.php" class="sign-in-brand-link">
            <img src="<?= e($base) ?>/assets/images/sena-learning-logo.png" width="76" height="76" alt="">
            <span>
                <strong><?= APP_NAME ?></strong>
                <span><?= APP_TAGLINE ?></span>
            </span>
        </a>
        <p>สร้างบัญชีฟรี<br>เรียนพร้อมเกียรติบัตร</p>
    </div>

    <div class="sign-in-panel">
        <header>
            <h1>สมัครสมาชิก</h1>
            <p>สำหรับประชาชนทั่วไป</p>
        </header>

        <?php if ($error): ?>
        <div role="<?= $error['type'] === 'error' ? 'alert' : 'status' ?>" class="sign-in-message <?= $error['type'] === 'error' ? 'is-error' : '' ?>">
            <?= e($error['message']) ?>
        </div>
        <?php endif; ?>

        <div class="sign-in-method">
            <form id="register-form" method="post" class="sign-in-fields">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <div>
                    <label for="reg-name">
                        ชื่อ-นามสกุล <span class="sign-in-required" aria-hidden="true">*</span>
                    </label>
                    <input id="reg-name" name="display_name" type="text" required maxlength="150"
                           class="input-field"
                           autocomplete="name" aria-describedby="reg-name-help"
                           placeholder="เช่น นางสาวอารีย์ รักการเรียน"
                           value="<?= e((string) ($old['display_name'] ?? '')) ?>">
                    <p id="reg-name-help" class="sign-in-field-help">ชื่อที่จะแสดงในเกียรติบัตร</p>
                </div>
                <div>
                    <label for="reg-email">
                        อีเมล <span class="sign-in-required" aria-hidden="true">*</span>
                    </label>
                    <input id="reg-email" name="email" type="email" required maxlength="255"
                           class="input-field" placeholder="your@email.com"
                           value="<?= e((string) ($old['email'] ?? '')) ?>"
                           autocomplete="email" autocapitalize="none" spellcheck="false">
                </div>
                <div>
                    <label for="reg-password">
                        รหัสผ่าน <span class="sign-in-required" aria-hidden="true">*</span>
                    </label>
                    <div class="password-field">
                        <input id="reg-password" name="password" type="password" required
                               class="input-field" placeholder="อย่างน้อย 8 ตัวอักษร"
                               autocomplete="new-password" minlength="8" aria-describedby="reg-password-help strength-text"
                               oninput="checkStrength(this.value)">
                        <button type="button" class="password-toggle" data-password-toggle="reg-password" aria-label="แสดงรหัสผ่าน" aria-pressed="false">
                            <svg class="password-eye password-eye-open" viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="password-eye password-eye-closed" viewBox="0 0 24 24" aria-hidden="true"><path d="m3 3 18 18"/><path d="M10.7 5.2A10.4 10.4 0 0 1 12 5c6 0 9.5 7 9.5 7a17.8 17.8 0 0 1-2.5 3.5"/><path d="M6.3 6.3C3.8 8 2.5 12 2.5 12s3.5 7 9.5 7c1.6 0 3-.4 4.2-1"/></svg>
                        </button>
                    </div>
                    <p id="reg-password-help" class="sign-in-field-help">ตั้งอย่างน้อย 8 ตัวอักษร แนะนำให้ผสมตัวอักษรพิมพ์ใหญ่ ตัวเลข หรือสัญลักษณ์</p>
                    <div class="sign-in-strength-bars" aria-hidden="true">
                        <div id="s1" class="sign-in-strength-bar"></div>
                        <div id="s2" class="sign-in-strength-bar"></div>
                        <div id="s3" class="sign-in-strength-bar"></div>
                    </div>
                    <p id="strength-text" class="sign-in-strength-text" aria-live="polite"></p>
                </div>
                <div>
                    <label for="reg-confirm">
                        ยืนยันรหัสผ่าน <span class="sign-in-required" aria-hidden="true">*</span>
                    </label>
                    <div class="password-field">
                        <input id="reg-confirm" name="confirm_password" type="password" required minlength="8"
                               class="input-field" placeholder="พิมพ์รหัสผ่านอีกครั้ง"
                               autocomplete="new-password" aria-describedby="confirm-help">
                        <button type="button" class="password-toggle" data-password-toggle="reg-confirm" aria-label="แสดงรหัสผ่านยืนยัน" aria-pressed="false">
                            <svg class="password-eye password-eye-open" viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="password-eye password-eye-closed" viewBox="0 0 24 24" aria-hidden="true"><path d="m3 3 18 18"/><path d="M10.7 5.2A10.4 10.4 0 0 1 12 5c6 0 9.5 7 9.5 7a17.8 17.8 0 0 1-2.5 3.5"/><path d="M6.3 6.3C3.8 8 2.5 12 2.5 12s3.5 7 9.5 7c1.6 0 3-.4 4.2-1"/></svg>
                        </button>
                    </div>
                    <p id="confirm-help" class="sign-in-strength-text" aria-live="polite"></p>
                </div>
                <button type="submit" class="sign-in-submit">สมัครสมาชิก</button>
            </form>

            <?php if ($socialLoginEnabled): ?>
            <div class="sign-in-divider">หรือ</div>
            <div class="sign-in-social-grid">
                <?php if ($googleEnabled): ?>
                <a href="google_start.php" class="btn-social btn-google" aria-label="สมัครหรือเข้าสู่ระบบด้วย Google">
                    <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/><path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/><path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l3.66-2.84z"/><path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/></svg>
                    <span>ดำเนินการต่อด้วย Google</span>
                </a>
                <?php endif; ?>
                <?php if ($lineEnabled): ?>
                <a href="line_start.php" class="btn-social btn-line" aria-label="สมัครหรือเข้าสู่ระบบด้วย LINE">
                    <span class="line-bubble" aria-hidden="true">LINE</span>
                    <span>ดำเนินการต่อด้วย LINE</span>
                </a>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <p class="sign-in-note">
                มีบัญชีแล้ว?
                <a href="login.php" class="sign-in-link">เข้าสู่ระบบ</a>
            </p>
        </div>

        <a href="<?= e(help_url(['article' => 'general-account'])) ?>" class="hc-auth-help">
            <?= help_icon('help') ?> วิธีสมัครสมาชิกและศูนย์ช่วยเหลือ
        </a>
        <a href="<?= e($base) ?>/index.php" class="sign-in-home sign-in-link">กลับหน้าหลัก</a>
        <p class="hc-auth-credit">ผู้พัฒนาระบบ <?= e(SENA_DEVELOPER_CREDIT) ?></p>
    </div>
</main>

<script>
function checkStrength(val) {
    const bars = [document.getElementById('s1'), document.getElementById('s2'), document.getElementById('s3')];
    const text = document.getElementById('strength-text');
    const len = val.length;
    if (len === 0) {
        bars.forEach((b) => { if (b) b.className = 'sign-in-strength-bar'; });
        if (text) {
            text.textContent = '';
            text.className = 'sign-in-strength-text';
        }
        return;
    }
    if (len < 8) {
        bars.forEach((b, i) => { if (b) b.className = 'sign-in-strength-bar' + (i === 0 ? ' is-weak' : ''); });
        if (text) {
            text.textContent = 'ต้องมีอย่างน้อย 8 ตัวอักษร';
            text.className = 'sign-in-strength-text is-weak';
        }
        return;
    }
    let classes = 0;
    if (/[a-z]/.test(val)) classes++;
    if (/[A-Z]/.test(val)) classes++;
    if (/\d/.test(val)) classes++;
    if (/[^a-zA-Z0-9]/.test(val)) classes++;

    let level = 1;
    if (len >= 10 && classes >= 3) {
        level = 3;
    } else if (len >= 8 && classes >= 2) {
        level = 2;
    }
    const tones = ['', 'is-weak', 'is-medium', 'is-strong'];
    const labels = ['', 'ความปลอดภัยระดับอ่อน', 'ความปลอดภัยระดับปานกลาง', 'ความปลอดภัยระดับแข็งแรง'];
    bars.forEach((b, i) => {
        if (b) b.className = 'sign-in-strength-bar' + (i < level ? ' ' + tones[level] : '');
    });
    if (text) {
        text.textContent = labels[level];
        text.className = 'sign-in-strength-text ' + tones[level];
    }
}

const regForm = document.getElementById('register-form');
const regPass = document.getElementById('reg-password');
const regConfirm = document.getElementById('reg-confirm');
const confirmHelp = document.getElementById('confirm-help');

function syncConfirmValidation() {
    if (!regPass || !regConfirm || !confirmHelp) return true;
    const mismatch = regConfirm.value.length > 0 && regConfirm.value !== regPass.value;
    regConfirm.setAttribute('aria-invalid', mismatch ? 'true' : 'false');
    confirmHelp.textContent = mismatch ? 'รหัสผ่านทั้งสองช่องยังไม่ตรงกัน' : '';
    confirmHelp.className = mismatch ? 'sign-in-strength-text is-weak' : 'sign-in-strength-text';
    return !mismatch;
}

if (regPass && regConfirm) {
    regPass.addEventListener('input', syncConfirmValidation);
    regConfirm.addEventListener('input', syncConfirmValidation);
}

if (regForm) {
    regForm.addEventListener('submit', (event) => {
        if (!syncConfirmValidation()) {
            event.preventDefault();
            if (regConfirm) regConfirm.focus();
            return;
        }
        const button = regForm.querySelector('button[type="submit"]');
        if (button && !button.disabled) {
            button.disabled = true;
            button.textContent = 'กำลังสมัครสมาชิก...';
        }
    });
}

document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.passwordToggle || '');
        if (!input) return;
        const isHidden = input.type === 'password';
        input.type = isHidden ? 'text' : 'password';
        button.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
        const isConfirm = input.id === 'reg-confirm';
        button.setAttribute('aria-label', isHidden ? (isConfirm ? 'ซ่อนรหัสผ่านยืนยัน' : 'ซ่อนรหัสผ่าน') : (isConfirm ? 'แสดงรหัสผ่านยืนยัน' : 'แสดงรหัสผ่าน'));
    });
});
</script>
</body>
</html>
