<?php
declare(strict_types=1);

require_once __DIR__ . '/certificate_renderer.php';

function certificate_fonts_head_html(): string
{
    return '<link rel="preconnect" href="https://fonts.googleapis.com">' . "\n"
        . '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n"
        . '<link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700;800&amp;family=Charm:wght@400;700&amp;family=Mitr:wght@300;400;500;600&amp;family=Chakra+Petch:wght@300;400;500;600;700&amp;family=Sriracha&amp;display=swap" rel="stylesheet">';
}

function certificate_action_icon(string $action): string
{
    $path = match ($action) {
        'image' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="9" r="1.5"/><path d="m3 17 5-5 4 4 3-3 6 5"/>',
        'pdf' => '<path d="M13 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-9L13 3Zm0 0v7h7M8 14h8m-8 3h5"/>',
        'back' => '<path d="M19 12H5m6-6-6 6 6 6"/>',
        'external' => '<path d="M12 5H5v14h14v-7M13 5h6v6m0-6-9 9"/>',
    };
    return '<svg class="certificate-action-icon" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $path . '</svg>';
}

function render_certificate_page(
    array $settings,
    array $certificate,
    string $backUrl,
    string $backLabel,
    ?string $publicType = null,
    bool $autoDownload = false
): void {
    $base = app_base_url();
    $assets = $base . '/assets';
    $scriptVersion = filemtime(__DIR__ . '/../assets/js/certificate-export.js');
    $inLine = preg_match('/\bLINE(?=[\/\s;)]|$)/i', (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')) === 1;
    // The existing verification route identifies only the issued certificate, without an attempt token or session.
    $externalUrl = $base . '/certificate_view.php?' . http_build_query([
        'code' => (string) $certificate['certificate_code'],
        'openExternalBrowser' => '1',
    ], '', '&', PHP_QUERY_RFC3986);
    ?>
    <section class="certificate-page mx-auto max-w-5xl px-4 py-7 sm:px-6 sm:py-10 lg:px-8"
        data-certificate-page data-asset-root="<?= e($assets) ?>"
        data-certificate-name="<?= e((string) $certificate['learner_name']) ?>"
        data-auto-download="<?= $autoDownload ? 'true' : 'false' ?>">
        <div class="certificate-actions no-print">
            <a id="certificate-back-link" href="<?= e($backUrl) ?>" class="certificate-button certificate-button-neutral">
                <?= certificate_action_icon('back') ?><span><?= e($backLabel) ?></span>
            </a>
            <div class="certificate-actions-downloads">
                <button type="button" class="certificate-button certificate-button-outline" data-certificate-export="png" disabled>
                    <?= certificate_action_icon('image') ?><span>บันทึก PNG</span>
                </button>
                <button type="button" class="certificate-button certificate-button-primary" data-certificate-export="pdf" <?= $inLine ? 'hidden' : '' ?> disabled>
                    <?= certificate_action_icon('pdf') ?><span>ดาวน์โหลด PDF</span>
                </button>
                <a class="certificate-button certificate-button-primary" data-certificate-line-pdf href="<?= e($externalUrl) ?>"
                    rel="noreferrer" aria-label="PDF ในเบราว์เซอร์ เปิดเกียรติบัตรเพื่อดาวน์โหลด" <?= $inLine ? '' : 'hidden' ?>>
                    <?= certificate_action_icon('pdf') ?><span>PDF ในเบราว์เซอร์</span>
                </a>
            </div>
        </div>

        <aside class="certificate-line-notice no-print" data-certificate-line-notice aria-label="บันทึกเกียรติบัตรจาก LINE" <?= $inLine ? '' : 'hidden' ?>>
            <p class="certificate-line-description">กดบันทึก PNG แล้วแตะค้างที่รูป หรือเปิดใน Safari / Chrome เพื่อบันทึกไฟล์</p>
            <div class="certificate-line-actions">
                <a class="certificate-button certificate-button-outline" data-certificate-line-open href="<?= e($externalUrl) ?>" rel="noreferrer">
                    <?= certificate_action_icon('external') ?><span>เปิดใน Safari / Chrome</span>
                </a>
                <button type="button" class="certificate-button certificate-button-neutral" data-certificate-copy-link hidden>คัดลอกลิงก์</button>
            </div>
            <input class="certificate-line-copy-field" type="url" aria-label="ลิงก์เกียรติบัตรสำหรับคัดลอก" data-certificate-copy-field readonly hidden>
            <p class="certificate-line-status" data-certificate-line-status role="status" hidden></p>
        </aside>

        <?php if ($publicType !== null): ?>
            <div class="certificate-view-summary no-print mb-5 rounded-lg border border-slate-200 bg-white px-4 py-3">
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

        <dialog class="certificate-file-dialog no-print" closedby="any" data-certificate-dialog
            aria-labelledby="certificate-file-title" aria-describedby="certificate-file-description">
            <form method="dialog" class="certificate-file-heading">
                <h2 id="certificate-file-title">บันทึกเกียรติบัตร</h2>
                <button type="submit" class="certificate-button certificate-button-neutral">ปิด</button>
            </form>
            <p id="certificate-file-description">บันทึกหรือแชร์ไฟล์ หากปุ่มดาวน์โหลดใช้ไม่ได้ ให้เปิดไฟล์แล้วบันทึกจากเบราว์เซอร์</p>
            <img data-certificate-file-image width="1024" height="724" alt="รูปเกียรติบัตรสำหรับบันทึก" hidden>
            <div class="certificate-file-actions">
                <button type="button" class="certificate-button certificate-button-primary" data-certificate-share hidden>บันทึกลงเครื่อง / แชร์</button>
                <a class="certificate-button certificate-button-outline" data-certificate-file-download>ดาวน์โหลดไฟล์</a>
                <a class="certificate-button certificate-button-neutral" data-certificate-file-open target="_blank" rel="noopener noreferrer">เปิดไฟล์ในแท็บใหม่</a>
                <a class="certificate-button certificate-button-outline" data-certificate-file-external href="<?= e($externalUrl) ?>" rel="noreferrer" hidden>
                    <?= certificate_action_icon('external') ?><span>เปิดใน Safari / Chrome</span>
                </a>
            </div>
            <p class="certificate-status" data-certificate-dialog-status role="status" hidden></p>
        </dialog>
    </section>
    <script defer src="<?= e($assets) ?>/js/certificate-export.js?v=<?= $scriptVersion ?>"></script>
    <?php
}
