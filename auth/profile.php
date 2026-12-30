<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';

$user = current_user();
if (!$user) {
    flash('กรุณาเข้าสู่ระบบก่อนเปิดโปรไฟล์', 'error');
    redirect('login.php');
}
if ($user['user_type'] !== 'general') {
    flash('บัญชีนักศึกษาไม่สามารถแก้ไขชื่อหรือเปลี่ยนรหัสผ่านในระบบนี้ได้', 'error');
    redirect('../index.php');
}

$isFirstSetup = (int) ($user['name_confirmed'] ?? 1) === 0 || ($_GET['setup'] ?? '') === '1';
$old = $_SESSION['profile_old'] ?? [];
$errorField = (string) ($_SESSION['profile_error_field'] ?? '');
unset($_SESSION['profile_old'], $_SESSION['profile_error_field']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) post('action', 'change_password');
    $setupFlag = (string) post('setup') === '1';
    try {
        require_valid_csrf_token();
        if ($action === 'update_display_name') {
            $displayName = (string) post('display_name');
            try {
                update_user_display_name((int) $user['id'], $displayName, true);
            } catch (Throwable $exception) {
                $_SESSION['profile_old'] = ['display_name' => $displayName];
                $_SESSION['profile_error_field'] = 'display_name';
                throw $exception;
            }
            $savedName = normalize_user_display_name($displayName);
            if ($setupFlag) {
                flash('บันทึกชื่อ-นามสกุลเรียบร้อยแล้ว ยินดีต้อนรับ ' . $savedName);
                redirect(post_login_redirect_path('../index.php'));
            }
            flash('บันทึกชื่อผู้ใช้เรียบร้อยแล้ว');
            redirect('profile.php');
        }

        $currentPassword = (string) post('current_password');
        $newPassword = (string) post('new_password');
        $confirmPassword = (string) post('confirm_password');
        if ($newPassword !== $confirmPassword) {
            $_SESSION['profile_error_field'] = 'confirm_password';
            throw new RuntimeException('รหัสผ่านใหม่ทั้งสองช่องไม่ตรงกัน');
        }
        try {
            change_general_user_password((int) $user['id'], $currentPassword, $newPassword);
        } catch (Throwable $exception) {
            $_SESSION['profile_error_field'] = 'new_password';
            throw $exception;
        }
        flash('เปลี่ยนรหัสผ่านเรียบร้อยแล้ว');
        redirect($setupFlag ? 'profile.php?setup=1' : 'profile.php');
    } catch (RuntimeException $exception) {
        flash($exception->getMessage(), 'error');
        redirect($setupFlag ? 'profile.php?setup=1' : 'profile.php');
    } catch (Throwable $exception) {
        app_log('profile', 'Profile update failed', ['error' => $exception->getMessage()]);
        flash('ไม่สามารถบันทึกข้อมูลโปรไฟล์ได้ในขณะนี้ กรุณาลองใหม่อีกครั้ง', 'error');
        redirect($setupFlag ? 'profile.php?setup=1' : 'profile.php');
    }
}

$hasPassword = !empty($user['password_hash']);
$minPasswordLength = $user['role'] === 'learner' ? 8 : 12;
$displayNameValue = array_key_exists('display_name', $old) ? (string) $old['display_name'] : (string) $user['display_name'];

render_header(
    $isFirstSetup ? 'ตั้งชื่อ-นามสกุลสำหรับเกียรติบัตร' : 'โปรไฟล์ผู้ใช้',
    'learn',
    '',
    ['noindex' => true]
);
?>
<section class="mx-auto max-w-2xl px-4 py-10 sm:px-6 lg:px-8">
    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        <a href="../index.php" class="inline-flex min-h-[44px] items-center gap-1.5 text-sm font-bold text-sea hover:underline">← กลับหน้าเรียน</a>
        <h1 class="mt-2 text-3xl font-extrabold text-ink"><?= $isFirstSetup ? 'ตั้งชื่อ-นามสกุลก่อนเริ่มใช้งาน' : 'โปรไฟล์ผู้ใช้' ?></h1>

        <?php if ($isFirstSetup): ?>
            <div class="mt-5 rounded-xl border border-teal-200 bg-teal-50/80 p-4 text-sm text-teal-900" role="status">
                <p class="font-bold">ยินดีต้อนรับสู่ <?= APP_NAME ?></p>
                <p class="mt-1 leading-relaxed text-teal-800">
                    คุณเข้าสู่ระบบด้วย Google เป็นครั้งแรก กรุณาตรวจสอบและกรอก <strong>คำนำหน้า ชื่อ และนามสกุล</strong> ให้ถูกต้อง
                    เพื่อใช้แสดงบนเกียรติบัตรและประวัติการเรียน (สามารถกลับมาแก้ไขภายหลังได้ตลอดเวลา)
                </p>
            </div>
        <?php endif; ?>

        <dl class="mt-5 grid gap-3 rounded-xl border border-slate-100 bg-slate-50 p-4 text-sm sm:grid-cols-2">
            <div>
                <dt class="font-bold text-slate-600">ชื่อผู้ใช้ปัจจุบัน</dt>
                <dd class="mt-1 font-semibold text-slate-900"><?= e((string) $user['display_name']) ?></dd>
            </div>
            <div>
                <dt class="font-bold text-slate-600"><?= empty($user['email']) && !empty($user['username']) ? 'ชื่อผู้ใช้สำหรับเข้าสู่ระบบ' : 'อีเมล' ?></dt>
                <dd class="mt-1 text-slate-900 break-all"><?= e((string) ($user['email'] ?? $user['username'] ?? '-')) ?></dd>
            </div>
        </dl>

        <form method="post" class="mt-7 space-y-4" data-disable-on-submit>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="update_display_name">
            <?php if ($isFirstSetup): ?>
                <input type="hidden" name="setup" value="1">
            <?php endif; ?>
            <div>
                <h2 class="text-xl font-extrabold text-ink">ชื่อผู้ใช้ (ชื่อ-นามสกุลสำหรับเกียรติบัตร)</h2>
                <p class="mt-1 text-sm text-slate-600">
                    กรอกคำนำหน้า ชื่อ และนามสกุลให้ถูกต้อง เช่น <span class="font-semibold text-slate-700">นายสมชาย ใจดี</span> หรือ <span class="font-semibold text-slate-700">นางสาวอารีย์ รักการเรียน</span>
                </p>
            </div>
            <div>
                <label class="block text-sm font-bold text-slate-700" for="display_name">ชื่อ-นามสกุล</label>
                <input id="display_name"
                       name="display_name"
                       type="text"
                       required
                       maxlength="255"
                       autocomplete="name"
                       placeholder="เช่น นายสมชาย ใจดี"
                       value="<?= e($displayNameValue) ?>"
                       <?= $errorField === 'display_name' ? 'aria-invalid="true"' : '' ?>
                       aria-describedby="display-name-help"
                       class="mt-2 w-full rounded-lg border border-slate-400 px-3 py-3 text-sm">
                <p id="display-name-help" class="mt-1.5 text-xs text-slate-600">
                    เมื่อบันทึกแล้ว ระบบจะใช้ชื่อนี้แสดงบนเกียรติบัตรและประวัติการเรียนของคุณโดยไม่ถูกชื่อจาก Google เขียนทับ
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <button type="submit" class="inline-flex min-h-[44px] items-center rounded-lg bg-sea px-5 py-3 text-sm font-bold text-white hover:bg-teal-700">
                    <?= $isFirstSetup ? 'บันทึกชื่อ-นามสกุลและเริ่มใช้งาน' : 'บันทึกชื่อผู้ใช้' ?>
                </button>
                <?php if ($isFirstSetup): ?>
                    <a href="../index.php" class="inline-flex min-h-[44px] items-center rounded-lg border border-slate-400 px-4 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        ข้ามไปก่อน
                    </a>
                <?php endif; ?>
            </div>
        </form>

        <hr class="my-8 border-slate-200">

        <form method="post" class="space-y-4" data-disable-on-submit>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="change_password">
            <?php if ($isFirstSetup): ?>
                <input type="hidden" name="setup" value="1">
            <?php endif; ?>
            <div>
                <h2 class="text-xl font-extrabold text-ink">เปลี่ยนรหัสผ่าน</h2>
                <p class="mt-1 text-sm text-slate-600">
                    <?= $hasPassword ? 'กรอกรหัสผ่านเดิมเพื่อยืนยันตัวตน' : 'บัญชีนี้ยังไม่มีรหัสผ่าน คุณสามารถตั้งรหัสผ่านสำหรับเข้าสู่ระบบด้วยอีเมลได้ (ไม่บังคับ)' ?>
                </p>
            </div>
            <?php if ($hasPassword): ?>
            <div>
                <label class="block text-sm font-bold text-slate-700" for="current_password">รหัสผ่านเดิม</label>
                <input id="current_password" name="current_password" type="password" required autocomplete="current-password" class="mt-2 w-full rounded-lg border border-slate-400 px-3 py-3 text-sm">
            </div>
            <?php endif; ?>
            <div>
                <label class="block text-sm font-bold text-slate-700" for="new_password">รหัสผ่านใหม่</label>
                <input id="new_password" name="new_password" type="password" required minlength="<?= $minPasswordLength ?>" autocomplete="new-password" aria-describedby="new-password-help" <?= $errorField === 'new_password' ? 'aria-invalid="true"' : '' ?> class="mt-2 w-full rounded-lg border border-slate-400 px-3 py-3 text-sm">
                <p id="new-password-help" class="mt-1.5 text-xs text-slate-600">รหัสผ่านต้องมีอย่างน้อย <?= $minPasswordLength ?> ตัวอักษร</p>
            </div>
            <div>
                <label class="block text-sm font-bold text-slate-700" for="confirm_password">ยืนยันรหัสผ่านใหม่</label>
                <input id="confirm_password" name="confirm_password" type="password" required minlength="<?= $minPasswordLength ?>" autocomplete="new-password" <?= $errorField === 'confirm_password' ? 'aria-invalid="true"' : '' ?> class="mt-2 w-full rounded-lg border border-slate-400 px-3 py-3 text-sm">
            </div>
            <button type="submit" class="inline-flex min-h-[44px] items-center rounded-lg bg-sea px-5 py-3 text-sm font-bold text-white hover:bg-teal-700">บันทึกรหัสผ่านใหม่</button>
        </form>
    </div>
</section>
<?php render_footer(); ?>
