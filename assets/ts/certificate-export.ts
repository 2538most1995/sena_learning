(() => {
    type ExportKind = 'png' | 'pdf';
    type CaptureOptions = {
        scale: number;
        width: number;
        height: number;
        windowWidth: number;
        scrollX: number;
        scrollY: number;
        useCORS: boolean;
        imageTimeout: number;
        logging: boolean;
        backgroundColor: string;
        onclone: (document: Document) => void;
    };
    type PdfDocument = {
        internal: { pageSize: { getWidth(): number; getHeight(): number } };
        addImage(image: string, format: 'JPEG', x: number, y: number, width: number, height: number): void;
        output(type: 'blob'): Blob;
    };
    const libraries = window as Window & {
        html2canvas?: (element: HTMLElement, options: CaptureOptions) => Promise<HTMLCanvasElement>;
        jspdf?: {
            jsPDF: new (options: { orientation: 'landscape'; unit: 'mm'; format: 'a4'; compress: boolean }) => PdfDocument;
        };
    };

    const page = document.querySelector<HTMLElement>('[data-certificate-page]');
    const sheet = document.getElementById('certificate-output');
    const frame = page?.querySelector<HTMLElement>('.certificate-sheet-frame');
    const status = page?.querySelector<HTMLElement>('[data-certificate-status]');
    if (!page || !sheet || !frame || !status) return;

    const buttons = Array.from(page.querySelectorAll<HTMLButtonElement>('[data-certificate-export]'));
    const dialog = page.querySelector<HTMLDialogElement>('[data-certificate-dialog]');
    const fileImage = dialog?.querySelector<HTMLImageElement>('[data-certificate-file-image]');
    const fileDownload = dialog?.querySelector<HTMLAnchorElement>('[data-certificate-file-download]');
    const fileOpen = dialog?.querySelector<HTMLAnchorElement>('[data-certificate-file-open]');
    const fileExternal = dialog?.querySelector<HTMLAnchorElement>('[data-certificate-file-external]');
    const fileDescription = dialog?.querySelector<HTMLElement>('#certificate-file-description');
    const share = dialog?.querySelector<HTMLButtonElement>('[data-certificate-share]');
    const dialogStatus = dialog?.querySelector<HTMLElement>('[data-certificate-dialog-status]');
    const lineNotice = page.querySelector<HTMLElement>('[data-certificate-line-notice]');
    const linePdf = page.querySelector<HTMLAnchorElement>('[data-certificate-line-pdf]');
    const lineOpen = page.querySelector<HTMLAnchorElement>('[data-certificate-line-open]');
    const copyLink = page.querySelector<HTMLButtonElement>('[data-certificate-copy-link]');
    const copyField = page.querySelector<HTMLInputElement>('[data-certificate-copy-field]');
    const lineStatus = page.querySelector<HTMLElement>('[data-certificate-line-status]');
    const safeName = (page.dataset.certificateName || '').replace(/[<>:"/\\|?*\u0000-\u001f]/g, ' ').trim();
    const assetRoot = page.dataset.assetRoot || '';
    const inLine = /\bLine(?=\/|[\s;)]|$)/i.test(navigator.userAgent);
    const inAppBrowser = inLine || /FBAN|FBAV|FB_IAB|FBIOS/i.test(navigator.userAgent);
    const hasDialog = !!dialog && typeof dialog.showModal === 'function';
    const linePdfShare = inLine && hasDialog && canShare(newFile(new Blob(['%PDF-1.4'], {
        type: 'application/pdf',
    }), 'certificate.pdf'));
    let busy = false;
    let offeredFile: File | null = null;
    let offeredUrl: string | null = null;
    let opener: HTMLElement | null = null;

    // The stylesheet handles current browsers, so the sheet is visible even without JavaScript.
    if (typeof CSS === 'undefined' || !CSS.supports('transform', 'scale(tan(atan2(100cqw, 1024px)))')) {
        const fit = () => {
            const scale = frame.clientWidth / sheet.offsetWidth;
            frame.style.setProperty('--certificate-display-scale', String(scale));
            frame.style.height = sheet.offsetHeight * scale + 'px';
            frame.style.overflow = 'hidden';
        };
        fit();
        if (typeof ResizeObserver !== 'undefined') new ResizeObserver(fit).observe(frame);
        else window.addEventListener('resize', fit);
    }

    const showStatus = (element: HTMLElement, text: string, error = false) => {
        element.textContent = text;
        element.classList.toggle('is-error', error);
        element.hidden = text === '';
    };

    async function within<T>(task: Promise<T>, deadline: number, message: string): Promise<T> {
        let timer = 0;
        try {
            const timeout = new Promise<never>((_, reject) => {
                timer = window.setTimeout(() => reject(new Error(message)), Math.max(0, deadline - Date.now()));
            });
            return await Promise.race([task, timeout]);
        } finally {
            window.clearTimeout(timer);
        }
    }

    async function loadVendor(path: string, available: () => boolean, deadline: number): Promise<void> {
        if (available()) return;
        const script = document.createElement('script');
        script.src = assetRoot + '/vendor/' + path;
        const failure = 'โหลดเครื่องมือสร้างไฟล์ไม่สำเร็จ กรุณาลองอีกครั้ง';
        const loaded = new Promise<void>((resolve, reject) => {
            script.onload = () => available() ? resolve() : reject(new Error(failure));
            script.onerror = () => reject(new Error(failure));
        });
        document.head.append(script);
        try {
            await within(loaded, deadline, failure);
        } finally {
            script.remove();
        }
    }

    async function loadSheetImages(canvasSheet: HTMLElement): Promise<void> {
        const message = 'โหลดภาพโลโก้ พื้นหลัง หรือลายเซ็นไม่สำเร็จ กรุณาลองอีกครั้ง';
        try {
            await Promise.all(Array.from(canvasSheet.querySelectorAll('img')).map(async (image) => {
                await image.decode();
                const src = new URL(image.currentSrc || image.src, window.location.href);
                if ((src.protocol === 'http:' || src.protocol === 'https:') && src.origin !== window.location.origin) {
                    // html2canvas can omit external images when the source does not permit capture.
                    const captureImage = new Image();
                    captureImage.crossOrigin = 'anonymous';
                    captureImage.src = src.href;
                    await captureImage.decode();
                }
            }));
        } catch {
            throw new Error(message);
        }
    }

    function getPng(canvas: HTMLCanvasElement): Promise<Blob> {
        return new Promise((resolve, reject) => {
            canvas.toBlob((blob) => {
                if (blob) resolve(blob);
                else reject(new Error('สร้างไฟล์ PNG ไม่สำเร็จ กรุณาลองอีกครั้ง'));
            }, 'image/png');
        });
    }

    function getPdf(canvas: HTMLCanvasElement): Blob {
        const Pdf = libraries.jspdf?.jsPDF;
        if (!Pdf) throw new Error('โหลดเครื่องมือสร้าง PDF ไม่สำเร็จ กรุณาลองอีกครั้ง');

        const scaled = document.createElement('canvas');
        const context = scaled.getContext('2d');
        if (!context) throw new Error('สร้างไฟล์ PDF ไม่สำเร็จ กรุณาลองอีกครั้ง');

        try {
            const variants = [[2560, .82], [2304, .78], [2048, .76], [1800, .72], [1600, .68], [1440, .64], [1280, .60]];
            let smallest: Blob | null = null;
            for (const [width, quality] of variants) {
                scaled.width = Math.min(canvas.width, width);
                scaled.height = Math.round(scaled.width * canvas.height / canvas.width);
                context.imageSmoothingQuality = 'high';
                context.drawImage(canvas, 0, 0, scaled.width, scaled.height);
                const pdf = new Pdf({ orientation: 'landscape', unit: 'mm', format: 'a4', compress: true });
                const pageWidth = pdf.internal.pageSize.getWidth();
                const pageHeight = pdf.internal.pageSize.getHeight();
                const scale = Math.min(pageWidth / canvas.width, pageHeight / canvas.height);
                const drawWidth = canvas.width * scale;
                const drawHeight = canvas.height * scale;
                pdf.addImage(scaled.toDataURL('image/jpeg', quality), 'JPEG',
                    (pageWidth - drawWidth) / 2, (pageHeight - drawHeight) / 2, drawWidth, drawHeight);
                const blob = pdf.output('blob');
                if (!smallest || blob.size < smallest.size) smallest = blob;
                if (blob.size <= 1_000_000) return blob;
            }
            if (smallest) return smallest;
        } finally {
            scaled.width = 0;
            scaled.height = 0;
        }
        throw new Error('สร้างไฟล์ PDF ไม่สำเร็จ กรุณาบันทึกเป็นรูป PNG');
    }

    async function generate(kind: ExportKind, canvasSheet: HTMLElement): Promise<Blob> {
        const deadline = Date.now() + 22_000;
        await Promise.all([
            loadVendor('html2canvas-1.4.1.min.js', () => !!libraries.html2canvas, deadline),
            kind === 'pdf' ? loadVendor('jspdf-2.5.1.umd.min.js', () => !!libraries.jspdf?.jsPDF, deadline) : undefined,
            within(loadSheetImages(canvasSheet), deadline, 'รอโหลดภาพประกอบเกียรติบัตรนานเกินไป กรุณาลองอีกครั้ง'),
            within(document.fonts?.ready ?? Promise.resolve(), deadline, 'รอโหลดตัวอักษรนานเกินไป กรุณาลองอีกครั้ง'),
        ]);

        const capture = libraries.html2canvas;
        if (!capture) throw new Error('โหลดเครื่องมือสร้างไฟล์ไม่สำเร็จ กรุณาลองอีกครั้ง');

        const width = canvasSheet.offsetWidth;
        const height = canvasSheet.offsetHeight;
        const canvas = await within(capture(canvasSheet, {
            scale: kind === 'png' ? 4 : 3,
            width,
            height,
            windowWidth: Math.max(width, window.innerWidth),
            scrollX: 0,
            scrollY: 0,
            logging: false,
            useCORS: true,
            imageTimeout: 6000,
            backgroundColor: '#ffffff',
            onclone: (clonedDocument) => {
                const clone = clonedDocument.getElementById(canvasSheet.id);
                if (!clone) throw new Error('ไม่พบเกียรติบัตรสำหรับสร้างไฟล์');
                // Detach from the responsive frame before capture; keep the stored geometry.
                clonedDocument.body.append(clone);
                Object.assign(clone.style, { position: 'absolute', top: '0', left: '0', margin: '0', transform: 'none' });
            },
        }), deadline, 'สร้างภาพเกียรติบัตรนานเกินไป กรุณาลองอีกครั้ง');

        try {
            return kind === 'png'
                ? await within(getPng(canvas), deadline, 'สร้างไฟล์ PNG นานเกินไป กรุณาลองอีกครั้ง')
                : getPdf(canvas);
        } finally {
            canvas.width = 0;
            canvas.height = 0;
        }
    }

    const releaseUrl = (url: string) => window.setTimeout(() => URL.revokeObjectURL(url), 30000);

    function download(blob: Blob, filename: string) {
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = filename;
        document.body.append(link);
        link.click();
        link.remove();
        releaseUrl(link.href);
    }

    function newFile(blob: Blob, filename: string): File | null {
        try {
            return new File([blob], filename, { type: blob.type });
        } catch {
            return null;
        }
    }

    function canShare(file: File | null): boolean {
        if (!file || typeof navigator.share !== 'function' || typeof navigator.canShare !== 'function') return false;
        try {
            return navigator.canShare({ files: [file] });
        } catch {
            return false;
        }
    }

    function readImage(blob: Blob): Promise<string> {
        return new Promise((resolve, reject) => {
            const reader = new FileReader();
            const fail = () => reject(new Error('เปิดรูปเกียรติบัตรใน LINE ไม่สำเร็จ'));
            reader.onload = () => typeof reader.result === 'string' ? resolve(reader.result) : fail();
            reader.onerror = fail;
            reader.readAsDataURL(blob);
        });
    }

    async function offerFile(blob: Blob, filename: string, kind: ExportKind): Promise<boolean> {
        if (!dialog || !hasDialog || !fileDownload || !fileOpen || !fileImage || !share) return false;

        const file = newFile(blob, filename);
        const shareable = canShare(file);
        if (!inAppBrowser && !(window.matchMedia('(pointer: coarse)').matches && shareable)) return false;

        // A data URI keeps the generated PNG accessible to LINE's image context menu.
        const lineImage = inLine && kind === 'png'
            ? await within(readImage(blob), Date.now() + 5000, 'เปิดรูปเกียรติบัตรใน LINE นานเกินไป')
            : null;

        offeredFile = file;
        fileDownload.hidden = inLine;
        fileOpen.hidden = inLine;
        if (fileExternal) fileExternal.hidden = !inLine;
        if (inLine) {
            if (lineImage) fileImage.src = lineImage;
            if (fileDescription) {
                if (kind === 'png') {
                    fileDescription.textContent = 'แตะค้างที่รูปแล้วเลือกบันทึกรูปภาพ หรือเปิดใน Safari หรือ Chrome เพื่อดาวน์โหลด';
                } else {
                    fileDescription.textContent = shareable
                        ? 'แตะปุ่มแชร์เพื่อบันทึก PDF ลงเครื่อง หรือเปิดใน Safari หรือ Chrome เพื่อดาวน์โหลด'
                        : 'เปิดใน Safari หรือ Chrome เพื่อดาวน์โหลด PDF';
                }
            }
        } else {
            offeredUrl = URL.createObjectURL(blob);
            fileDownload.href = offeredUrl;
            fileDownload.download = filename;
            fileOpen.href = offeredUrl;
            if (kind === 'png') fileImage.src = offeredUrl;
        }
        fileImage.hidden = kind !== 'png';
        share.hidden = !shareable;
        if (dialogStatus) showStatus(dialogStatus, '');
        dialog.showModal();
        return true;
    }

    async function exportFile(kind: ExportKind, trigger: HTMLElement | null) {
        if (busy || dialog?.open) return;
        if (inLine && (!hasDialog || (kind === 'pdf' && !linePdfShare))) {
            showStatus(status!, 'เปิดเกียรติบัตรใน Safari หรือ Chrome เพื่อดาวน์โหลดไฟล์');
            return;
        }
        busy = true;
        opener = trigger;
        buttons.forEach((button) => { button.disabled = true; });
        showStatus(status!, kind === 'png' ? 'กำลังสร้างไฟล์ PNG…' : 'กำลังสร้างไฟล์ PDF…');
        try {
            const blob = await generate(kind, sheet!);
            const filename = 'เกียรติบัตร' + (safeName ? '-' + safeName : '') + '.' + kind;
            if (await offerFile(blob, filename, kind)) {
                showStatus(status!, '');
            } else if (inLine) {
                showStatus(status!, 'เปิดเกียรติบัตรใน Safari หรือ Chrome เพื่อดาวน์โหลดไฟล์');
            } else {
                download(blob, filename);
                showStatus(status!, 'ส่งไฟล์ ' + kind.toUpperCase() + ' ให้เบราว์เซอร์แล้ว');
            }
        } catch (error) {
            const message = error instanceof Error && error.message ? error.message : 'สร้างไฟล์เกียรติบัตรไม่สำเร็จ';
            showStatus(status!, message, true);
        } finally {
            busy = false;
            buttons.forEach((button) => { button.disabled = false; });
        }
    }

    if (lineNotice) lineNotice.hidden = !inLine;
    if (linePdf) linePdf.hidden = !inLine || linePdfShare;

    for (const button of buttons) {
        if (button.dataset.certificateExport === 'pdf' && linePdf) {
            button.hidden = inLine && !linePdfShare;
        }
        button.disabled = false;
        button.addEventListener('click', () => {
            void exportFile(button.dataset.certificateExport === 'pdf' ? 'pdf' : 'png', button);
        });
    }

    if (inLine && lineOpen?.hasAttribute('href') && copyLink && copyField && lineStatus) {
        copyLink.hidden = false;
        copyLink.addEventListener('click', async () => {
            const url = lineOpen.href;
            try {
                await navigator.clipboard.writeText(url);
                copyField.hidden = true;
                showStatus(lineStatus, 'คัดลอกลิงก์แล้ว นำไปวางใน Safari หรือ Chrome ได้เลย');
            } catch {
                copyField.value = url;
                copyField.hidden = false;
                copyField.focus();
                copyField.select();
                showStatus(lineStatus, 'แตะค้างที่ลิงก์แล้วเลือกคัดลอก จากนั้นนำไปเปิดใน Safari หรือ Chrome');
            }
        });
    }

    share?.addEventListener('click', async () => {
        if (!offeredFile || !canShare(offeredFile)) {
            if (inLine && dialogStatus) showStatus(dialogStatus, 'เปิดใน Safari หรือ Chrome เพื่อบันทึกไฟล์', true);
            return;
        }
        try {
            await navigator.share({ files: [offeredFile], title: 'เกียรติบัตร' });
        } catch (error) {
            if (dialogStatus && (!(error instanceof DOMException) || error.name !== 'AbortError')) {
                showStatus(dialogStatus, inLine
                    ? 'เปิดเมนูแชร์ไม่สำเร็จ ลองใช้ปุ่มเปิดใน Safari หรือ Chrome'
                    : 'เปิดเมนูแชร์ไม่สำเร็จ ลองใช้ปุ่มดาวน์โหลดไฟล์', true);
            }
        }
    });

    if (dialog && hasDialog && !('closedBy' in HTMLDialogElement.prototype)) {
        const outside = (event: PointerEvent) => {
            const rect = dialog.getBoundingClientRect();
            return event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom;
        };
        let pressedOutside = false;
        dialog.addEventListener('pointerdown', (event) => {
            pressedOutside = outside(event);
        });
        dialog.addEventListener('pointercancel', () => {
            pressedOutside = false;
        });
        dialog.addEventListener('pointerup', (event) => {
            const shouldClose = pressedOutside && outside(event);
            pressedOutside = false;
            if (shouldClose) dialog.close();
        });
    }

    dialog?.addEventListener('close', () => {
        fileImage?.removeAttribute('src');
        fileDownload?.removeAttribute('href');
        fileOpen?.removeAttribute('href');
        if (offeredUrl) releaseUrl(offeredUrl);
        offeredUrl = null;
        offeredFile = null;
        (opener ?? buttons[0])?.focus();
        opener = null;
    });

    if (page.dataset.autoDownload === 'true') void exportFile('pdf', buttons.find((b) => b.dataset.certificateExport === 'pdf') ?? null);
})();
