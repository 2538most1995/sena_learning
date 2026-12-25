<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/help_links.php';

ensure_users_table();

$user = current_user();
if ($user) {
    redirect(post_login_redirect_path());
}

$tab = ($_GET['tab'] ?? '') === 'student' ? 'student' : 'general';
$error = flash();
$googleEnabled = GOOGLE_CLIENT_ID !== '' && GOOGLE_CLIENT_SECRET !== '';
$lineEnabled = LINE_CHANNEL_ID !== '' && LINE_CHANNEL_SECRET !== '';
$socialLoginEnabled = $googleEnabled || $lineEnabled;
$base = app_base_url();
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="referrer" content="same-origin">
    <meta name="robots" content="noindex, nofollow">
    <title>เข้าสู่ระบบ | <?= APP_NAME ?></title>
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
        <p>ทุกการเรียนรู้<br>เริ่มต้นที่นี่</p>
    </div>

    <div class="sign-in-panel">
        <header>
            <h1>เข้าสู่ระบบ</h1>
            <p>เข้าสู่ระบบด้วยบัญชีของคุณ</p>
        </header>

        <nav class="sign-in-tabs" aria-label="วิธีเข้าสู่ระบบ">
            <a href="?tab=general"
               id="tab-general"
               <?= $tab === 'general' ? 'aria-current="page"' : '' ?>
               class="sign-in-tab">
                อีเมล / ชื่อผู้ใช้
            </a>
            <a href="?tab=student"
               id="tab-student"
               <?= $tab === 'student' ? 'aria-current="page"' : '' ?>
               class="sign-in-tab">
                นักศึกษา ศกร.
            </a>
        </nav>

        <?php if ($error): ?>
        <div role="<?= $error['type'] === 'error' ? 'alert' : 'status' ?>" class="sign-in-message <?= $error['type'] === 'error' ? 'is-error' : '' ?>">
            <?= e($error['message']) ?>
        </div>
        <?php endif; ?>

        <?php if ($tab === 'general'): ?>
        <div class="sign-in-method">

            <form id="general-login-form" method="post" action="do_login.php" class="sign-in-fields">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <div>
                    <label for="identifier">อีเมลหรือชื่อผู้ใช้</label>
                    <input id="identifier" name="identifier" type="text" required maxlength="255"
                           class="input-field" placeholder="กรอกอีเมลหรือชื่อผู้ใช้"
                           autocomplete="username" autocapitalize="none" spellcheck="false">
                </div>
                <div>
                    <label for="password">รหัสผ่าน</label>
                    <div class="password-field">
                        <input id="password" name="password" type="password" required
                               class="input-field" placeholder="••••••••"
                               autocomplete="current-password">
                        <button type="button" class="password-toggle" data-password-toggle="password" aria-label="แสดงรหัสผ่าน" aria-pressed="false">
                            <svg class="password-eye password-eye-open" viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="password-eye password-eye-closed" viewBox="0 0 24 24" aria-hidden="true"><path d="m3 3 18 18"/><path d="M10.7 5.2A10.4 10.4 0 0 1 12 5c6 0 9.5 7 9.5 7a17.8 17.8 0 0 1-2.5 3.5"/><path d="M6.3 6.3C3.8 8 2.5 12 2.5 12s3.5 7 9.5 7c1.6 0 3-.4 4.2-1"/></svg>
                        </button>
                    </div>
                </div>
                <button type="submit" class="sign-in-submit">เข้าสู่ระบบ</button>
            </form>

            <?php if ($socialLoginEnabled): ?>
            <div class="sign-in-divider">หรือ</div>
            <div class="sign-in-social-grid">
                <?php if ($googleEnabled): ?>
                <a href="google_start.php" class="btn-social btn-google" aria-label="เข้าสู่ระบบด้วย Google">
                    <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/><path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/><path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l3.66-2.84z"/><path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/></svg>
                    <span>เข้าสู่ระบบด้วย Google</span>
                </a>
                <?php endif; ?>
                <?php if ($lineEnabled): ?>
                <a href="line_start.php" class="btn-social btn-line" aria-label="เข้าสู่ระบบด้วย LINE">
                    <span class="line-bubble" aria-hidden="true">LINE</span>
                    <span>เข้าสู่ระบบด้วย LINE</span>
                </a>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <p class="sign-in-note">
                ยังไม่มีบัญชี?
                <a href="register.php" class="sign-in-link">สมัครสมาชิก</a>
            </p>
        </div>

        <?php else: ?>
        <div class="sign-in-method">
            <form id="student-login-form" method="post" action="skr_login.php" class="sign-in-fields">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <div>
                    <label for="citizen_id">เลขบัตรประชาชน / รหัส G (13 หลัก)</label>
                    <input id="citizen_id" name="citizen_id" type="text" required
                           class="input-field" placeholder="1234567890123 หรือ G123456789012"
                           autocomplete="username" autocapitalize="characters" spellcheck="false"
                           maxlength="13" minlength="13"
                           pattern="([0-9]{13}|[Gg][0-9]{12})" aria-describedby="citizen-id-help student-login-status"
                           oninput="var v=this.value.toUpperCase().replace(/[^0-9G]/g,'');this.value=(v.startsWith('G')?'G'+v.slice(1).replace(/\D/g,''):v.replace(/\D/g,'')).slice(0,13)">
                    <p id="citizen-id-help" class="sign-in-field-help">กรอกตัวเลข 13 หลัก หรือรหัสขึ้นต้นด้วย G ตามด้วยตัวเลข 12 หลัก โดยไม่ต้องใส่ขีด</p>
                </div>
                <button type="submit" class="sign-in-submit">เข้าสู่ระบบ</button>
                <p id="student-login-status" role="status" aria-live="polite" tabindex="-1" class="sign-in-field-help"></p>
            </form>

            <p class="sign-in-note">
                ข้อมูลจะถูกดึงจากระบบ ศกร. — หากไม่พบข้อมูลกรุณาติดต่อครูผู้สอน
            </p>
        </div>
        <?php endif; ?>

        <a href="<?= e(help_url(['article' => $tab === 'student' ? 'student-sign-in' : 'general-account'])) ?>" class="hc-auth-help">
            <?= help_icon('help') ?> วิธีเข้าสู่ระบบและศูนย์ช่วยเหลือ
        </a>
        <a href="<?= e($base) ?>/index.php" class="sign-in-home sign-in-link">กลับหน้าหลัก</a>
        <p class="hc-auth-credit">ผู้พัฒนาระบบ <?= e(SENA_DEVELOPER_CREDIT) ?></p>
    </div>
</main>

<script>
const generalForm = document.getElementById('general-login-form');
if (generalForm) {
    generalForm.addEventListener('submit', () => {
        const button = generalForm.querySelector('button[type="submit"]');
        if (button && !button.disabled) {
            button.disabled = true;
            button.textContent = 'กำลังเข้าสู่ระบบ...';
        }
    });
}
const studentForm = document.getElementById('student-login-form');
if (studentForm && window.fetch) {
    studentForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = studentForm.querySelector('button[type="submit"]');
        const status = document.getElementById('student-login-status');
        if (!button || button.disabled) return;
        button.disabled = true;
        status.textContent = 'กำลังตรวจสอบข้อมูล กรุณารอสักครู่';
        const body = new FormData(studentForm);
        const deadline = Date.now() + 90000;
        try {
            while (true) {
                const response = await fetch(studentForm.action, {
                    method: 'POST', body, credentials: 'same-origin',
                    headers: {Accept: 'application/json'},
                    signal: typeof AbortSignal !== 'undefined' && typeof AbortSignal.timeout === 'function'
                        ? AbortSignal.timeout(15000) : undefined
                });
                const data = await response.json().catch(() => ({message: 'ระบบกำลังให้บริการผู้ใช้งานจำนวนมาก กรุณาลองใหม่'}));
                if (response.ok && data.redirect) {
                    window.location.assign(new URL(data.redirect, studentForm.action).href);
                    return;
                }
                if ([429, 502, 503, 504, 508].includes(response.status) && Date.now() < deadline) {
                    const wait = Math.max(1, Number(response.headers.get('Retry-After')) || 2) * 1000 + Math.random() * 3000;
                    if (Date.now() + wait >= deadline) throw new Error(data.message);
                    status.textContent = 'มีผู้เข้าสู่ระบบจำนวนมาก กำลังรอและลองใหม่ให้อัตโนมัติ';
                    await new Promise(resolve => setTimeout(resolve, wait));
                    continue;
                }
                throw new Error(data.message || 'เข้าสู่ระบบไม่สำเร็จ กรุณาลองใหม่');
            }
        } catch (error) {
            status.textContent = error && error.name === 'TimeoutError'
                ? 'การเชื่อมต่อใช้เวลานาน กรุณาลองใหม่อีกครั้ง'
                : (error instanceof Error ? error.message : 'การเชื่อมต่อขัดข้อง กรุณาลองใหม่');
            status.focus();
            button.disabled = false;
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
        button.setAttribute('aria-label', isHidden ? 'ซ่อนรหัสผ่าน' : 'แสดงรหัสผ่าน');
    });
});
</script>
</body>
</html>
