(() => {
    const coverPanel = document.querySelector<HTMLElement>('.course-editor-cover');
    const urlInput = document.querySelector<HTMLInputElement>('#cover_url');
    const fileInput = document.querySelector<HTMLInputElement>('#cover_image');
    const preview = document.querySelector<HTMLImageElement>('#course-cover-preview-image');
    const placeholder = document.querySelector<HTMLElement>('#course-cover-placeholder');
    const status = document.querySelector<HTMLElement>('#course-cover-preview-status');
    const clear = document.querySelector<HTMLButtonElement>('#course-cover-clear');
    if (!coverPanel || !urlInput || !fileInput || !preview || !placeholder || !status || !clear) return;

    const base = coverPanel.dataset.coverBase ?? '';
    const savedPath = coverPanel.dataset.savedPath ?? '';
    const supported = new Set(['image/jpeg', 'image/png', 'image/webp']);
    let revision = 0;
    let urlTimer = 0;
    let fileUrl: string | undefined;
    let pendingImage: HTMLImageElement | undefined;

    function showMessage(message: string, caption = 'มุมมองภาพปก 16:9'): void {
        preview!.hidden = true;
        preview!.removeAttribute('src');
        placeholder!.hidden = false;
        placeholder!.textContent = message;
        status!.textContent = caption;
    }

    function showImage(src: string, width: number, height: number, label: string): void {
        if (preview!.getAttribute('src') !== src) preview!.src = src;
        preview!.hidden = false;
        placeholder!.hidden = true;
        status!.textContent = `${label} · ${width} × ${height} พิกเซล`;
    }

    function updatePreview(): void {
        const version = ++revision;
        if (pendingImage) {
            pendingImage.onload = null;
            pendingImage.onerror = null;
            pendingImage = undefined;
        }
        if (fileUrl) {
            URL.revokeObjectURL(fileUrl);
            fileUrl = undefined;
        }

        const file = fileInput!.files?.[0];
        const path = urlInput!.value.trim();
        clear!.hidden = !file;
        let src: string;
        let label: string;
        if (file) {
            if (file.type && !supported.has(file.type)) {
                showMessage('รองรับไฟล์ JPG, PNG และ WebP', 'กรุณาเลือกไฟล์ภาพใหม่');
                return;
            }
            fileUrl = URL.createObjectURL(file);
            src = fileUrl;
            label = 'ไฟล์ที่เลือก';
        } else if (path) {
            src = /^https?:\/\//i.test(path) ? path : base + '/' + path.replace(/^\/+/, '');
            label = path === savedPath ? 'ภาพปกปัจจุบัน' : 'ภาพจาก URL';
        } else {
            showMessage('ยังไม่มีภาพปก');
            return;
        }

        showMessage('กำลังโหลดตัวอย่าง');
        const candidate = new Image();
        candidate.referrerPolicy = 'no-referrer';
        pendingImage = candidate;
        candidate.onload = () => {
            if (revision !== version) return;
            pendingImage = undefined;
            showImage(src, candidate.naturalWidth, candidate.naturalHeight, label);
        };
        candidate.onerror = () => {
            if (revision !== version) return;
            pendingImage = undefined;
            showMessage('เปิดตัวอย่างภาพไม่ได้', file ? 'ตรวจสอบไฟล์ภาพที่เลือก' : 'ตรวจสอบลิงก์ตรงของไฟล์ภาพ');
        };
        candidate.src = src;
    }

    function updateImmediately(): void {
        window.clearTimeout(urlTimer);
        updatePreview();
    }

    fileInput.addEventListener('change', updateImmediately);
    urlInput.addEventListener('input', () => {
        if (fileInput.files?.length) return;
        window.clearTimeout(urlTimer);
        urlTimer = window.setTimeout(updatePreview, 350);
    });
    clear.addEventListener('click', () => {
        fileInput.value = '';
        updateImmediately();
        fileInput.focus();
    });

    const existing = preview.getAttribute('src');
    if (existing) {
        const version = revision;
        const readSavedImage = () => {
            if (revision !== version) return;
            if (preview.naturalWidth) {
                const label = urlInput.value.trim() === savedPath ? 'ภาพปกปัจจุบัน' : 'ภาพจาก URL';
                showImage(existing, preview.naturalWidth, preview.naturalHeight, label);
            } else {
                showMessage('เปิดตัวอย่างภาพไม่ได้', 'ตรวจสอบลิงก์ตรงของไฟล์ภาพ');
            }
        };
        if (preview.complete) {
            readSavedImage();
        } else {
            preview.addEventListener('load', readSavedImage, { once: true });
            preview.addEventListener('error', readSavedImage, { once: true });
        }
    }
})();
