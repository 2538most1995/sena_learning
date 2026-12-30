<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/help_center.php';

if (database_ready()) {
    http_response_code(403);
    render_header('ปิดการเข้าถึงหน้าติดตั้ง', 'learn', '', ['noindex' => true]);
    ?>
    <section class="mx-auto max-w-3xl px-4 py-16 sm:px-6">
        <div class="rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-soft">
            <p class="text-sm font-bold text-sea">การติดตั้งระบบ</p>
            <h1 class="mt-3 text-3xl font-bold text-ink">ระบบติดตั้งเรียบร้อยแล้ว</h1>
            <p class="mt-3 text-slate-600">หน้าติดตั้งถูกปิดใช้งานอัตโนมัติเพื่อความปลอดภัยของฐานข้อมูล</p>
            <div class="mt-6 flex flex-wrap justify-center gap-3">
                <a href="index.php" class="inline-flex min-h-[44px] items-center justify-center rounded-lg bg-sea px-5 py-2.5 text-sm font-bold text-white hover:bg-teal-700">ไปหน้าเรียน</a>
                <a href="auth/login.php" class="inline-flex min-h-[44px] items-center justify-center rounded-lg border border-slate-400 px-5 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-50">เข้าสู่ระบบ</a>
            </div>
        </div>
    </section>
    <?php
    render_footer();
    exit;
}

$installed = false;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        require_valid_csrf_token();
        $schemaSql = file_get_contents(__DIR__ . '/sql/schema.sql');
        if ($schemaSql === false) {
            throw new RuntimeException('ไม่พบไฟล์โครงสร้างฐานข้อมูล');
        }
        db(false)->exec($schemaSql);
        record_baseline_schema_migrations();
        ensure_help_center_tables();

        $installed = true;
    } catch (Throwable $e) {
        error_log('[SENA Learning install.php] ' . $e->getMessage());
        $error = $e instanceof RuntimeException
            ? $e->getMessage()
            : 'ติดตั้งฐานข้อมูลไม่สำเร็จ กรุณาตรวจสอบการเชื่อมต่อฐานข้อมูลในเซิร์ฟเวอร์';
    }
}

render_header('ติดตั้งระบบ', 'learn', '', ['noindex' => true]);
?>
<section class="mx-auto max-w-4xl px-4 py-12 sm:px-6 lg:px-8">
    <div class="rounded-lg border border-slate-200 bg-white p-6 shadow-soft sm:p-8">
        <h1 class="text-3xl font-bold">ติดตั้ง SENA Learning</h1>
        <p class="mt-3 text-slate-600">ระบบจะสร้างฐานข้อมูลและตารางที่จำเป็นตามการตั้งค่าของเซิร์ฟเวอร์</p>

        <?php if ($installed): ?>
            <div role="status" class="mt-6 rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-emerald-800">
                ติดตั้งเรียบร้อยแล้ว พร้อมเริ่มใช้งาน
            </div>
            <div class="mt-6 flex flex-wrap gap-3">
                <a href="index.php" class="inline-flex min-h-[44px] items-center justify-center rounded-lg bg-sea px-5 py-3 text-sm font-bold text-white hover:bg-teal-700">ไปหน้าเรียน</a>
                <a href="admin/index.php" class="inline-flex min-h-[44px] items-center justify-center rounded-lg border border-slate-400 px-5 py-3 text-sm font-bold text-slate-700 hover:bg-slate-50">ไปหลังบ้าน</a>
            </div>
        <?php else: ?>
            <?php if ($error): ?>
                <div role="alert" class="mt-6 rounded-lg border border-red-200 bg-red-50 p-4 text-sm font-semibold text-red-700"><?= e($error) ?></div>
            <?php endif; ?>
            <form method="post" class="mt-8" data-disable-on-submit>
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <button type="submit" class="inline-flex min-h-[44px] items-center justify-center rounded-lg bg-sea px-5 py-3 text-sm font-bold text-white hover:bg-teal-700">สร้างฐานข้อมูล</button>
            </form>
        <?php endif; ?>
    </div>
</section>
<?php render_footer(); ?>
