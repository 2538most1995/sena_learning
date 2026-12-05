(() => {
    const dialog = document.querySelector<HTMLDialogElement>('[data-help-tour]');
    if (!dialog || typeof dialog.showModal !== 'function') return;

    const steps = Array.from(dialog.querySelectorAll<HTMLElement>('[data-tour-step]'));
    const dots = Array.from(dialog.querySelectorAll<HTMLElement>('[data-tour-dot]'));
    const next = dialog.querySelector<HTMLButtonElement>('[data-tour-next]');
    const back = dialog.querySelector<HTMLButtonElement>('[data-tour-back]');
    const skip = dialog.querySelector<HTMLButtonElement>('[data-tour-skip]');
    const progress = dialog.querySelector<HTMLElement>('[data-tour-progress]');
    if (!steps.length || !next || !back || !skip || !progress) return;

    const storageKey = 'sena-learning-tour-v1';
    let current = 0;
    let opener: HTMLElement | null = null;

    const update = (step: number, moveFocus = true) => {
        current = step;
        for (const [index, section] of steps.entries()) {
            const heading = section.querySelector('h2');
            const description = section.querySelector('p');
            if (!heading || !description) continue;
            section.hidden = index !== current;
            heading.id = 'help-tour-title-' + (index + 1);
            description.id = 'help-tour-description-' + (index + 1);
        }
        dots.forEach((dot, index) => dot.classList.toggle('is-active', index === current));
        dialog.setAttribute('aria-labelledby', 'help-tour-title-' + (current + 1));
        dialog.setAttribute('aria-describedby', 'help-tour-description-' + (current + 1));
        progress.textContent = 'ขั้นตอน ' + (current + 1) + ' / ' + steps.length;
        back.disabled = current === 0;
        next.textContent = current === steps.length - 1 ? 'เริ่มใช้งาน' : 'ถัดไป';
        if (moveFocus) steps[current].querySelector('h2')?.focus();
    };

    const open = (trigger: HTMLElement | null) => {
        if (dialog.open) return;
        opener = trigger;
        update(0, false);
        dialog.showModal();
        steps[0].querySelector('h2')?.focus();
    };

    dialog.addEventListener('close', () => {
        dialog.returnValue = '';
        try {
            localStorage.setItem(storageKey, 'seen');
        } catch {
            // Storage can be unavailable in a private browser session.
        }
        if (opener) {
            opener.focus();
            opener = null;
        } else {
            document.querySelector<HTMLElement>('[data-help-tour-fallback]')?.focus();
        }
    });

    // Click-outside light-dismiss fallback when closedby="any" is unsupported (e.g. Safari)
    if (!('closedBy' in HTMLDialogElement.prototype)) {
        const outside = (event: PointerEvent) => {
            const rect = dialog.getBoundingClientRect();
            return event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom;
        };
        let pressedOutside = false;
        dialog.addEventListener('pointerdown', (event) => {
            pressedOutside = outside(event);
        });
        dialog.addEventListener('pointerup', (event) => {
            if (pressedOutside && outside(event)) dialog.close();
        });
    }
    skip.addEventListener('click', () => dialog.close());
    back.addEventListener('click', () => {
        if (current > 0) update(current - 1);
    });
    next.addEventListener('click', () => {
        if (current === steps.length - 1) dialog.close();
        else update(current + 1);
    });
    for (const trigger of document.querySelectorAll<HTMLButtonElement>('[data-help-tour-trigger]')) {
        trigger.hidden = false;
        trigger.addEventListener('click', () => open(trigger));
    }

    if (dialog.hasAttribute('data-help-tour-auto')) {
        try {
            if (!localStorage.getItem(storageKey)) open(null);
        } catch {
            // The on-demand tour remains available from the Help Center.
        }
    }
})();

(() => {
    const toggleAll = document.querySelector<HTMLButtonElement>('[data-faq-toggle-all]');
    const accordion = document.querySelector<HTMLElement>('[data-faq-accordion]');
    if (!toggleAll || !accordion) return;
    const items = Array.from(accordion.querySelectorAll<HTMLDetailsElement>(':scope > details'));
    if (items.length < 2) return;

    const sync = () => {
        const allOpen = items.every(item => item.open);
        toggleAll.setAttribute('aria-expanded', String(allOpen));
    };

    toggleAll.hidden = false;
    toggleAll.addEventListener('click', () => {
        const expand = toggleAll.getAttribute('aria-expanded') !== 'true';
        items.forEach(item => {
            item.open = expand;
        });
        sync();
    });
    accordion.addEventListener('toggle', sync, { capture: true });
    sync();
})();

(() => {
    const popovers = () => Array.from(document.querySelectorAll<HTMLDetailsElement>('details[data-hc-popover]'));
    document.addEventListener('click', (event) => {
        const target = event.target as Node | null;
        for (const popover of popovers()) {
            if (popover.open && target && !popover.contains(target)) {
                popover.open = false;
            }
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        for (const popover of popovers()) {
            if (popover.open) {
                popover.open = false;
                popover.querySelector<HTMLElement>('summary')?.focus();
            }
        }
    });
})();

(() => {
    const print = document.querySelector<HTMLButtonElement>('[data-help-print]');
    if (print) {
        print.hidden = false;
        print.addEventListener('click', () => window.print());
    }
    const button = document.querySelector<HTMLButtonElement>('[data-help-pdf]');
    const content = document.querySelector<HTMLElement>('[data-help-pdf-content]');
    const status = document.querySelector<HTMLElement>('[data-help-pdf-status]');
    if (!button || !content || !status) return;

    interface GuidePdf {
        addPage(): void;
        addImage(canvas: HTMLCanvasElement, format: string, x: number, y: number, width: number, height: number): void;
        setFontSize(size: number): void;
        text(text: string, x: number, y: number): void;
        save(filename: string): void;
    }

    const libraries = window as typeof window & {
        html2canvas?: (element: HTMLElement, options: {
            width: number;
            height: number;
            y: number;
            scale: number;
            logging: boolean;
            backgroundColor: string;
            imageTimeout: number;
        }) => Promise<HTMLCanvasElement>;
        jspdf?: { jsPDF: new (options: { orientation: string; unit: string; format: string; compress: boolean }) => GuidePdf };
    };

    const pageCuts = (element: HTMLElement, maxHeight: number): number[] => {
        const bounds = element.getBoundingClientRect();
        const intervals: Array<[number, number]> = [];
        const add = (rect: DOMRect) => {
            if (rect.height > 0 && rect.width > 0) {
                intervals.push([Math.floor(rect.top - bounds.top), Math.ceil(rect.bottom - bounds.top)]);
            }
        };
        const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
        const range = document.createRange();
        while (walker.nextNode()) {
            if (!walker.currentNode.textContent?.trim()) continue;
            range.selectNodeContents(walker.currentNode);
            Array.from(range.getClientRects()).forEach(add);
        }
        element.querySelectorAll('figure').forEach(figure => add(figure.getBoundingClientRect()));
        intervals.sort((a, b) => a[0] - b[0]);
        const breaks: number[] = [];
        let occupiedUntil = 0;
        for (const [top, bottom] of intervals) {
            if (top > occupiedUntil) breaks.push(Math.floor((top + occupiedUntil) / 2));
            occupiedUntil = Math.max(occupiedUntil, bottom);
        }

        const total = Math.ceil(bounds.height);
        const cuts = [0];
        for (let start = 0; start < total;) {
            const limit = Math.min(start + maxHeight, total);
            const safeCut = limit === total ? total : breaks.filter(at => at > start + 100 && at <= limit).pop();
            start = safeCut ?? limit;
            cuts.push(start);
        }
        return cuts;
    };

    button.hidden = false;
    button.addEventListener('click', async () => {
        const capture = libraries.html2canvas;
        const JsPdf = libraries.jspdf?.jsPDF;
        if (!capture || !JsPdf) {
            status.textContent = 'สร้างไฟล์ไม่สำเร็จ กรุณาใช้ฉบับสำหรับพิมพ์';
            return;
        }

        button.disabled = true;
        status.textContent = 'กำลังจัดหน้า PDF…';
        const printable = content.cloneNode(true) as HTMLElement;
        printable.classList.add('hc-pdf-capture');
        printable.setAttribute('aria-hidden', 'true');
        printable.inert = true;
        document.body.append(printable);

        try {
            await document.fonts.ready;
            await Promise.all(Array.from(printable.querySelectorAll('img'), image => image.decode().catch(() => undefined)));
            const width = printable.offsetWidth;
            const printWidth = 184;
            const pageHeight = Math.floor(264 * width / printWidth);
            const cuts = pageCuts(printable, pageHeight);
            const pdf = new JsPdf({ orientation: 'portrait', unit: 'mm', format: 'a4', compress: true });
            for (let index = 0; index < cuts.length - 1; index++) {
                const height = cuts[index + 1] - cuts[index];
                const canvas = await capture(printable, {
                    width,
                    height,
                    y: cuts[index],
                    scale: 1.6,
                    logging: false,
                    backgroundColor: '#ffffff',
                    imageTimeout: 8000,
                });
                if (index > 0) pdf.addPage();
                pdf.addImage(canvas, 'PNG', 13, 13, printWidth, height * printWidth / width);
                pdf.setFontSize(9);
                pdf.text('SENA Learning  |  ' + (index + 1) + ' / ' + (cuts.length - 1), 13, 285);
                canvas.width = 0;
                canvas.height = 0;
            }
            pdf.save((content.dataset.helpPdfFilename || 'sena-learning-guide') + '.pdf');
            status.textContent = 'สร้างไฟล์ PDF แล้ว';
        } catch {
            status.textContent = 'สร้างไฟล์ไม่สำเร็จ กรุณาใช้ฉบับสำหรับพิมพ์';
        } finally {
            printable.remove();
            button.disabled = false;
        }
    });
})();
