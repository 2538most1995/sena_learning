(() => {
    const editor = document.querySelector<HTMLFormElement>('#homepage-editor');
    const sectionList = document.querySelector<HTMLOListElement>('#builder-sections');
    const resetOrder = document.querySelector<HTMLButtonElement>('#builder-reset-order');
    const orderFor = editor?.querySelector<HTMLInputElement>('input[name="order_for"]');
    const announcement = document.querySelector<HTMLElement>('#section-announcement');
    const editStatus = document.querySelector<HTMLElement>('#builder-edit-status');
    const previewSubmit = document.querySelector<HTMLButtonElement>('#builder-preview-submit');
    const previewFrame = document.querySelector<HTMLIFrameElement>('#builder-preview-frame');
    const previewStage = document.querySelector<HTMLElement>('.builder-preview-stage');
    const frameBox = document.querySelector<HTMLElement>('.builder-frame-box');
    const deviceControls = document.querySelector<HTMLElement>('.builder-device-controls');
    const deviceSizeLabel = document.querySelector<HTMLElement>('#builder-device-size');

    if (editor && sectionList && resetOrder && orderFor && announcement && editStatus && previewSubmit) {
        const rows = Array.from(sectionList.querySelectorAll<HTMLLIElement>('li[data-section]'));
        let previewTimer: number | undefined;
        let isDirty = false;

        function requestPreview(): void {
            window.clearTimeout(previewTimer);
            previewTimer = window.setTimeout(() => {
                if (!editor!.checkValidity()) return;
                if (typeof editor!.requestSubmit === 'function') {
                    editor!.requestSubmit(previewSubmit);
                } else {
                    previewSubmit!.click();
                }
            }, 300);
        }

        function updateEditor(): void {
            isDirty = true;
            editStatus!.textContent = 'มีการเปลี่ยนแปลงที่ยังไม่บันทึก';
            requestPreview();
        }

        function updateMoveButtons(): void {
            Array.from(sectionList!.children).forEach((row, index) => {
                const buttons = row.querySelectorAll<HTMLButtonElement>('button[data-move]');
                buttons[0]?.setAttribute('aria-disabled', String(index === 0));
                buttons[1]?.setAttribute('aria-disabled', String(index === rows.length - 1));
            });
        }

        function reportMove(row: HTMLLIElement): void {
            updateMoveButtons();
            const position = Array.from(sectionList!.children).indexOf(row) + 1;
            announcement!.textContent = row.dataset.label + ' อยู่ลำดับ ' + position + ' จาก ' + rows.length;
            updateEditor();
        }

        function applyTemplateOrder(): void {
            const template = editor!.querySelector<HTMLInputElement>('input[name="template"]:checked');
            if (!template) return;
            for (const id of (template.dataset.sectionOrder ?? '').split(' ')) {
                const row = rows.find((candidate) => candidate.dataset.section === id);
                if (row) sectionList!.append(row);
            }
            orderFor!.value = template.value;
            updateMoveButtons();
        }

        editor.addEventListener('submit', (event) => {
            const submitter = (event as SubmitEvent).submitter;
            if (submitter !== previewSubmit) {
                window.clearTimeout(previewTimer);
                isDirty = false;
            }
        });

        window.addEventListener('beforeunload', (event) => {
            if (!isDirty) return;
            event.preventDefault();
            event.returnValue = '';
        });

        editor.addEventListener('change', (event) => {
            const changed = event.target;
            if (changed instanceof HTMLInputElement && changed.name === 'template') {
                applyTemplateOrder();
                announcement.textContent = 'จัดลำดับตามเทมเพลตที่เลือกแล้ว';
            }
            updateEditor();
        });

        resetOrder.hidden = false;
        resetOrder.addEventListener('click', () => {
            applyTemplateOrder();
            announcement.textContent = 'จัดลำดับตามเทมเพลตที่เลือกแล้ว';
            updateEditor();
        });

        for (const row of rows) {
            const move = row.querySelector<HTMLElement>('.builder-move');
            if (move) move.hidden = false;
            for (const button of row.querySelectorAll<HTMLButtonElement>('button[data-move]')) {
                button.addEventListener('click', () => {
                    if (button.getAttribute('aria-disabled') === 'true') return;
                    if (button.dataset.move === '-1') {
                        row.previousElementSibling?.before(row);
                    } else {
                        row.nextElementSibling?.after(row);
                    }
                    button.focus();
                    reportMove(row);
                });
            }

            const handle = row.querySelector<HTMLElement>('.builder-drag');
            if (!handle) continue;
            handle.hidden = false;

            let pointer: number | null = null;
            let originalPosition = -1;
            handle.addEventListener('pointerdown', (event) => {
                if (event.button !== 0 || !event.isPrimary) return;
                event.preventDefault();
                pointer = event.pointerId;
                originalPosition = Array.from(sectionList.children).indexOf(row);
                try {
                    handle.setPointerCapture(pointer);
                } catch {
                    // Some environments disallow pointer capture on synthetic pointers.
                }
                row.classList.add('is-dragging');
            });
            handle.addEventListener('pointermove', (event) => {
                if (event.pointerId !== pointer) return;
                const target = document.elementFromPoint(event.clientX, event.clientY)?.closest<HTMLLIElement>('li[data-section]');
                if (!target || target === row || target.parentElement !== sectionList) return;
                const bounds = target.getBoundingClientRect();
                const fromAbove = Boolean(row.compareDocumentPosition(target) & Node.DOCUMENT_POSITION_FOLLOWING);
                const crossedCenter = fromAbove ? event.clientY > bounds.top + bounds.height / 2 : event.clientY < bounds.top + bounds.height / 2;
                if (!crossedCenter) return;
                if (fromAbove) {
                    target.after(row);
                } else {
                    target.before(row);
                }
                try {
                    handle.setPointerCapture(event.pointerId);
                } catch {
                    // Pointer capture can already be released during reorder.
                }
            });
            const finish = (event: PointerEvent): void => {
                if (event.pointerId !== pointer) return;
                pointer = null;
                row.classList.remove('is-dragging');
                if (Array.from(sectionList.children).indexOf(row) !== originalPosition) reportMove(row);
            };
            handle.addEventListener('pointerup', finish);
            handle.addEventListener('pointercancel', finish);
        }
        updateMoveButtons();
    }

    if (previewFrame && previewStage && frameBox && deviceControls && deviceSizeLabel) {
        const devices = Array.from(deviceControls.querySelectorAll<HTMLButtonElement>('button[data-preview-width]'));
        let chosenWidth = Number(devices[0]?.dataset.previewWidth) || 1440;
        let chosenHeight = Number(devices[0]?.dataset.previewHeight) || 900;

        function fitPreview(): void {
            const scale = Math.min(1, previewStage!.clientWidth / chosenWidth);
            previewFrame!.width = String(chosenWidth);
            previewFrame!.height = String(chosenHeight);
            previewFrame!.style.transform = 'scale(' + scale + ')';
            frameBox!.style.width = Math.floor(chosenWidth * scale) + 'px';
            frameBox!.style.height = Math.floor(chosenHeight * scale) + 'px';
            deviceSizeLabel!.textContent = chosenWidth + ' px';
        }

        for (const device of devices) {
            device.addEventListener('click', () => {
                chosenWidth = Number(device.dataset.previewWidth) || 1440;
                chosenHeight = Number(device.dataset.previewHeight) || 900;
                devices.forEach((item) => item.setAttribute('aria-pressed', String(item === device)));
                fitPreview();
            });
        }

        if (window.matchMedia('(max-width: 650px)').matches) devices[2]?.click();
        deviceControls.hidden = false;
        fitPreview();
        if (typeof ResizeObserver !== 'undefined') {
            new ResizeObserver(fitPreview).observe(previewStage);
        } else {
            window.addEventListener('resize', fitPreview);
        }

        document.querySelectorAll<HTMLAnchorElement>('.builder-history-preview').forEach((link) => {
            link.addEventListener('click', () => {
                previewStage.scrollIntoView({ block: 'nearest' });
            });
        });
    }
})();
