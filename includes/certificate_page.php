<?php
declare(strict_types=1);

require_once __DIR__ . '/certificate_renderer.php';

function render_certificate_page(
    array $settings,
    array $certificate,
    string $backUrl,
    string $backLabel,
    ?string $publicType = null,
    bool $autoDownload = false
): void {
    $assets = app_base_url() . '/assets';
    $scriptVersion = filemtime(__DIR__ . '/../assets/js/certificate-export.js');
    ?>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700;800&amp;family=Charm:wght@400;700&amp;family=Mitr:wght@300;400;500;600&amp;family=Chakra+Petch:wght@300;400;500;600;700&amp;family=Sriracha&amp;display=swap" rel="stylesheet">
    <section class="certificate-page mx-auto max-w-5xl px-4 py-7 sm:px-6 sm:py-10 lg:px-8"
        data-certificate-page data-asset-root="<?= e($assets) ?>"
        data-certificate-name="<?= e((string) $certificate['learner_name']) ?>"
        data-auto-download="<?= $autoDownload ? 'true' : 'false' ?>">
        <div class="certificate-actions no-print">
            <a id="certificate-back-link" href="<?= e($backUrl) ?>" class="certificate-button certificate-button-neutral">
                <span aria-hidden="true">←</span> <?= e($backLabel) ?>
            </a>
            <div class="certificate-actions-downloads">
                <button type="button" class="certificate-button certificate-button-outline" data-certificate-export="png" disabled>บันทึกเป็นรูป PNG</button>
                <button type="button" class="certificate-button certificate-button-primary" data-certificate-export="pdf" disabled>ดาวน์โหลด PDF สำหรับพิมพ์</button>
            </div>
        </div>

        <?php if ($publicType !== null): ?>
            <div class="no-print mb-5 rounded-lg border border-slate-200 bg-white px-4 py-3">
                <p class="text-sm font-bold text-sea"><?= e($publicType) ?></p>
                <h1 class="mt-1 text-2xl font-extrabold text-ink"><?= e((string) $certificate['learner_name']) ?></h1>
                <p class="mt-1 text-sm text-slate-600"><?= e((string) $certificate['course_title']) ?></p>
            </div>
        <?php else: ?>
            <h1 class="sr-only no-print">เกียรติบัตร <?= e((string) $certificate['course_title']) ?></h1>
        <?php endif; ?>

        <p class="certificate-status no-print" data-certificate-status role="status" hidden></p>
        <noscript><p class="certificate-status no-print">เปิดใช้งาน JavaScript เพื่อบันทึกไฟล์ PNG หรือ PDF</p></noscript>

        <div class="certificate-preview-shell">
            <div class="certificate-sheet-frame">
                <div class="certificate-sheet-scale">
                    <?php render_certificate_canvas($settings, $certificate, [
                        'id' => 'certificate-output',
                        'canvas_classes' => 'certificate-output',
                    ]); ?>
                </div>
            </div>
        </div>

        <dialog class="certificate-file-dialog no-print" data-certificate-dialog
            aria-labelledby="certificate-file-title" aria-describedby="certificate-file-description">
            <form method="dialog" class="certificate-file-heading">
                <h2 id="certificate-file-title">บันทึกเกียรติบัตร</h2>
                <button type="submit" class="certificate-button certificate-button-neutral">ปิด</button>
            </form>
            <p id="certificate-file-description">บันทึกหรือแชร์ไฟล์ หากปุ่มดาวน์โหลดใช้ไม่ได้ ให้เปิดไฟล์แล้วบันทึกจากเบราว์เซอร์</p>
            <img data-certificate-file-image alt="รูปเกียรติบัตรสำหรับบันทึก" hidden>
            <div class="certificate-file-actions">
                <button type="button" class="certificate-button certificate-button-primary" data-certificate-share hidden>บันทึกลงเครื่อง / แชร์</button>
                <a class="certificate-button certificate-button-outline" data-certificate-file-download>ดาวน์โหลดไฟล์</a>
                <a class="certificate-button certificate-button-neutral" data-certificate-file-open target="_blank" rel="noopener">เปิดไฟล์ในแท็บใหม่</a>
            </div>
            <p class="certificate-status" data-certificate-dialog-status role="status" hidden></p>
        </dialog>
    </section>
    <script defer src="<?= e($assets) ?>/js/certificate-export.js?v=<?= $scriptVersion ?>"></script>
    <?php
}
