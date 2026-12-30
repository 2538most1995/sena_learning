<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

function certificate_renderer_element_style(array $position, array $styles = []): string
{
    $styles[] = cert_item_style($position);
    return implode(';', array_filter($styles));
}

function certificate_renderer_asset_url(?string $path): string
{
    if (!$path) {
        return '';
    }

    $trimmed = trim($path);
    if (preg_match('#^(?:data:image/(?:png|jpeg|jpg|webp);base64,|blob:|https?://)#i', $trimmed) === 1) {
        return $trimmed;
    }

    if (preg_match('#^(?:data:|javascript:|vbscript:)#i', $trimmed) === 1) {
        return '';
    }

    return public_upload_url($trimmed);
}

function certificate_renderer_text_style(
    array $position,
    string $defaultColor,
    string $defaultFontFamily,
    string $defaultFontWeight
): string {
    $color = clean_certificate_color($position['color'] ?? null) ?? $defaultColor;
    $fontFamily = clean_certificate_font_family($position['fontFamily'] ?? null) ?? $defaultFontFamily;
    $fontStack = in_array($fontFamily, ['sans-serif', 'serif'], true)
        ? $fontFamily
        : "'" . $fontFamily . "', 'Anuphan', sans-serif";
    $fontWeight = clean_certificate_font_weight($position['fontWeight'] ?? null) ?? $defaultFontWeight;
    return certificate_renderer_element_style($position, [
        'text-align:center',
        'color:' . $color,
        'font-family:' . $fontStack,
        'font-weight:' . $fontWeight,
    ]);
}

function render_certificate_editor_handles(?string $deleteId = null, bool $allowFreeResize = false): void
{
    ?>
    <div class="resize-handle handle-tl" data-handle="tl"></div>
    <div class="resize-handle handle-tr" data-handle="tr"></div>
    <div class="resize-handle handle-bl" data-handle="bl"></div>
    <div class="resize-handle handle-br" data-handle="br"></div>
    <?php if ($allowFreeResize): ?>
        <div class="resize-handle axis-resize-handle handle-top" data-handle="top" title="ย่อหรือขยายด้านบน"></div>
        <div class="resize-handle axis-resize-handle handle-right" data-handle="right" title="ย่อหรือขยายด้านขวา"></div>
        <div class="resize-handle axis-resize-handle handle-bottom" data-handle="bottom" title="ย่อหรือขยายด้านล่าง"></div>
        <div class="resize-handle axis-resize-handle handle-left" data-handle="left" title="ย่อหรือขยายด้านซ้าย"></div>
    <?php endif; ?>
    <div class="rotate-handle" data-handle="rotate"></div>
    <?php if ($deleteId !== null): ?>
        <button
            type="button"
            class="delete-badge"
            aria-label="ลบองค์ประกอบ"
            data-delete-element="<?= e($deleteId) ?>"
        >×</button>
    <?php endif; ?>
    <?php
}

function render_certificate_text_content(
    string $text,
    bool $interactive = false,
    ?string $syncTarget = null,
    string $ariaLabel = 'ข้อความบนเกียรติบัตร',
    ?string $templateText = null
): void {
    $className = 'certificate-content' . ($interactive ? ' editable-content' : '');
    ?>
    <span
        class="<?= e($className) ?>"
        <?= $interactive ? 'contenteditable="true" role="textbox" aria-multiline="true" aria-label="' . e($ariaLabel) . '"' : '' ?>
        <?= $syncTarget !== null ? 'data-sync="' . e($syncTarget) . '"' : '' ?>
        <?= $templateText !== null ? 'data-template-text="' . e($templateText) . '"' : '' ?>
    ><?= e($text) ?></span>
    <?php
}

function certificate_interactive_attrs(bool $interactive, string $label): string
{
    if (!$interactive) {
        return '';
    }

    // Use role="group" (not role="button") so nested contenteditable textbox and delete button
    // never violate WCAG 4.1.2 nested interactive control rules.
    return ' tabindex="0" role="group" aria-label="' . e('เลือกและปรับตำแหน่ง ' . $label . ' (ใช้ปุ่มลูกศรเพื่อขยับ)') . '"';
}

function render_certificate_canvas(array $settings, array $attempt, array $options = []): void
{
    $interactive = !empty($options['interactive']);
    $showPlaceholders = !empty($options['show_placeholders']);
    $canvasId = (string) ($options['id'] ?? 'certificate-preview');
    $canvasClasses = trim(
        'certificate-designer certificate-layout-canvas certificate-render-canvas relative overflow-hidden bg-white border border-slate-300 '
        . (string) ($options['canvas_classes'] ?? '')
    );
    $elementClasses = 'certificate-element' . ($interactive ? ' interactive-element' : '');
    $positions = $settings['positions'] ?? default_certificate_positions();
    $backgroundUrl = certificate_renderer_asset_url($settings['background_image'] ?? null);
    $logoUrl = certificate_renderer_asset_url($settings['logo_image'] ?? null);
    $signatureUrl = certificate_renderer_asset_url($settings['signature_image'] ?? null);
    $issueDate = certificate_issue_date($attempt);
    $rawBodyTemplate = (string) ($settings['body_text'] ?? '');
    $bodyText = certificate_text($rawBodyTemplate, $attempt, $issueDate);
    ?>
    <div id="<?= e($canvasId) ?>" class="<?= e($canvasClasses) ?>" style="background-color:#ffffff;"
         data-sample-name="<?= e((string) ($attempt['learner_name'] ?? 'นายสมชาย เรียนรู้ดี')) ?>"
         data-sample-course="<?= e((string) ($attempt['course_title'] ?? 'ชื่อหลักสูตร')) ?>"
         data-sample-code="<?= e((string) ($attempt['certificate_code'] ?? 'DEMO')) ?>"
         data-sample-date="<?= e($issueDate) ?>">
        <?php if ($backgroundUrl !== '' || $interactive): ?>
            <div
                class="<?= e($elementClasses) ?> cert-background"
                data-id="background"<?= certificate_interactive_attrs($interactive, 'พื้นหลังเกียรติบัตร') ?>
                style="<?= e(certificate_renderer_element_style($positions['background'], [
                    'z-index:1',
                    $backgroundUrl === '' ? 'display:none' : '',
                ])) ?>"
            >
                <?php if ($backgroundUrl !== ''): ?>
                    <img src="<?= e($backgroundUrl) ?>" alt="" width="1024" height="724" draggable="false">
                <?php endif; ?>
                <?php if ($interactive): ?>
                    <?php render_certificate_editor_handles(null, true); ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($logoUrl !== '' || $interactive || $showPlaceholders): ?>
            <div
                class="<?= e($elementClasses) ?> cert-logo"
                data-id="logo"<?= certificate_interactive_attrs($interactive, 'โลโก้') ?>
                style="<?= e(certificate_renderer_element_style($positions['logo'], [
                    $logoUrl === '' && !$showPlaceholders ? 'display:none' : '',
                ])) ?>"
            >
                <?php if ($logoUrl !== ''): ?>
                    <img src="<?= e($logoUrl) ?>" alt="โลโก้" width="<?= (int) ($positions['logo']['w'] ?? 180) ?>" height="<?= (int) ($positions['logo']['h'] ?? 70) ?>" draggable="false">
                <?php elseif ($showPlaceholders): ?>
                    <span>โลโก้</span>
                <?php endif; ?>
                <?php if ($interactive): ?>
                    <?php render_certificate_editor_handles(); ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div
            class="<?= e($elementClasses) ?> cert-title"
            data-id="title"<?= certificate_interactive_attrs($interactive, 'หัวข้อเกียรติบัตร') ?>
            style="<?= e(certificate_renderer_text_style($positions['title'], '#92400e', 'Sarabun', '800')) ?>"
        >
            <?php render_certificate_text_content((string) ($settings['title_text'] ?? ''), $interactive, 'title_text', 'หัวข้อเกียรติบัตร'); ?>
            <?php if ($interactive): ?>
                <?php render_certificate_editor_handles(); ?>
            <?php endif; ?>
        </div>

        <div
            class="<?= e($elementClasses) ?> cert-name"
            data-id="name"<?= certificate_interactive_attrs($interactive, 'ชื่อผู้รับเกียรติบัตร') ?>
            style="<?= e(certificate_renderer_text_style($positions['name'], '#0f766e', 'Sarabun', '900')) ?>"
        >
            <?php render_certificate_text_content((string) ($attempt['learner_name'] ?? 'นายสมชาย เรียนรู้ดี')); ?>
            <?php if ($interactive): ?>
                <?php render_certificate_editor_handles(); ?>
            <?php endif; ?>
        </div>

        <div
            class="<?= e($elementClasses) ?> cert-body"
            data-id="body"<?= certificate_interactive_attrs($interactive, 'ข้อความรับรอง') ?>
            style="<?= e(certificate_renderer_element_style($positions['body'], [
                'text-align:center',
                'color:' . (clean_certificate_color($positions['body']['color'] ?? null) ?? '#475569'),
                'font-family:' . "'" . (clean_certificate_font_family($positions['body']['fontFamily'] ?? null) ?? 'Sarabun') . "', 'Anuphan', sans-serif",
                'font-weight:' . (clean_certificate_font_weight($positions['body']['fontWeight'] ?? null) ?? 'normal'),
                'line-height:1.6',
            ])) ?>"
        >
            <?php render_certificate_text_content($bodyText, $interactive, 'body_text', 'ข้อความรับรอง', $interactive ? $rawBodyTemplate : null); ?>
            <?php if ($interactive): ?>
                <?php render_certificate_editor_handles(); ?>
            <?php endif; ?>
        </div>

        <div
            class="<?= e($elementClasses) ?> cert-course"
            data-id="course"<?= certificate_interactive_attrs($interactive, 'ชื่อหลักสูตร') ?>
            style="<?= e(certificate_renderer_text_style($positions['course'], '#0f172a', 'Sarabun', '800')) ?>"
        >
            <?php render_certificate_text_content((string) ($attempt['course_title'] ?? 'ชื่อหลักสูตร')); ?>
            <?php if ($interactive): ?>
                <?php render_certificate_editor_handles(); ?>
            <?php endif; ?>
        </div>

        <?php if ($signatureUrl !== '' || $interactive || $showPlaceholders): ?>
            <div
                class="<?= e($elementClasses) ?> cert-signature-image"
                data-id="signature_image"<?= certificate_interactive_attrs($interactive, 'รูปลายเซ็น') ?>
                style="<?= e(certificate_renderer_element_style($positions['signature_image'], [
                    $signatureUrl === '' && !$showPlaceholders ? 'display:none' : '',
                ])) ?>"
            >
                <?php if ($signatureUrl !== ''): ?>
                    <img src="<?= e($signatureUrl) ?>" alt="ลายเซ็น" width="<?= (int) ($positions['signature_image']['w'] ?? 230) ?>" height="<?= (int) ($positions['signature_image']['h'] ?? 82) ?>" draggable="false">
                <?php elseif ($showPlaceholders): ?>
                    <span>ลายเซ็น</span>
                <?php endif; ?>
                <?php if ($interactive): ?>
                    <?php render_certificate_editor_handles(); ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div
            class="<?= e($elementClasses) ?> cert-signature"
            data-id="signature"<?= certificate_interactive_attrs($interactive, 'ชื่อผู้ลงนาม') ?>
            style="<?= e(certificate_renderer_text_style($positions['signature'], '#0f172a', 'Sarabun', 'bold')) ?>"
        >
            <?php render_certificate_text_content((string) ($settings['signature_name'] ?? ''), $interactive, 'signature_name', 'ชื่อผู้ลงนาม'); ?>
            <?php if ($interactive): ?>
                <?php render_certificate_editor_handles(); ?>
            <?php endif; ?>
        </div>

        <div
            class="<?= e($elementClasses) ?> cert-issuer"
            data-id="issuer"<?= certificate_interactive_attrs($interactive, 'หน่วยงานผู้ออก') ?>
            style="<?= e(certificate_renderer_text_style($positions['issuer'], '#475569', 'Sarabun', 'bold')) ?>"
        >
            <?php render_certificate_text_content((string) ($settings['issuer_name'] ?? ''), $interactive, 'issuer_name', 'หน่วยงานผู้ออก'); ?>
            <?php if ($interactive): ?>
                <?php render_certificate_editor_handles(); ?>
            <?php endif; ?>
        </div>

        <div
            class="<?= e($elementClasses) ?> cert-code"
            data-id="code"<?= certificate_interactive_attrs($interactive, 'รหัสและวันที่ออกเกียรติบัตร') ?>
            style="<?= e(certificate_renderer_text_style($positions['code'], '#475569', 'Sarabun', '500')) ?>"
        >
            <?php render_certificate_text_content('รหัส ' . (string) ($attempt['certificate_code'] ?? 'DEMO') . ' | วันที่ออก ' . $issueDate); ?>
            <?php if ($interactive): ?>
                <?php render_certificate_editor_handles(); ?>
            <?php endif; ?>
        </div>

        <?php foreach ($positions as $itemId => $item): ?>
            <?php if (strpos((string) $itemId, 'custom_text_') === 0): ?>
                <div
                    class="<?= e($elementClasses) ?> certificate-text-item cert-custom-text"
                    data-id="<?= e((string) $itemId) ?>"<?= certificate_interactive_attrs($interactive, 'ข้อความเพิ่มเติม') ?>
                    style="<?= e(certificate_renderer_text_style($item, '#0f172a', 'Sarabun', '400')) ?>"
                >
                    <?php render_certificate_text_content((string) ($item['text'] ?? ''), $interactive, null, 'ข้อความเพิ่มเติม'); ?>
                    <?php if ($interactive): ?>
                        <?php render_certificate_editor_handles((string) $itemId); ?>
                    <?php endif; ?>
                </div>
            <?php elseif (strpos((string) $itemId, 'custom_image_') === 0): ?>
                <?php $imageUrl = certificate_renderer_asset_url($item['src'] ?? null); ?>
                <div
                    class="<?= e($elementClasses) ?> cert-custom-image"
                    data-id="<?= e((string) $itemId) ?>"<?= certificate_interactive_attrs($interactive, 'รูปภาพเพิ่มเติม') ?>
                    style="<?= e(certificate_renderer_element_style($item)) ?>"
                >
                    <?php if ($imageUrl !== ''): ?>
                        <img src="<?= e($imageUrl) ?>" alt="" width="<?= (int) ($item['w'] ?? 150) ?>" height="<?= (int) ($item['h'] ?? 150) ?>" draggable="false">
                    <?php else: ?>
                        <span>รูปภาพ</span>
                    <?php endif; ?>
                    <?php if ($interactive): ?>
                        <?php render_certificate_editor_handles((string) $itemId); ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
    <?php
}
