(() => {
    type PositionEntry = {
        x: number;
        y: number;
        w?: number | null;
        h?: number | null;
        fontSize?: number | null;
        rotate?: number | null;
        text?: string | null;
        color?: string | null;
        fontFamily?: string | null;
        fontWeight?: string | null;
        textAlign?: string | null;
        src?: string | null;
    };

    type DesignerSnapshot = {
        positions: Record<string, PositionEntry>;
        fields: Record<string, string>;
    };

    type DesignerConfig = {
        subjectTitle: string;
        sampleName: string;
        sampleCourse: string;
        sampleCode: string;
        sampleDate: string;
    };

    type DesignerWindow = Window & {
        html2canvas?: (element: HTMLElement, options: Record<string, unknown>) => Promise<HTMLCanvasElement>;
        jspdf?: {
            jsPDF: new (options: { orientation: 'landscape'; unit: 'mm'; format: 'a4'; compress: boolean }) => {
                internal: { pageSize: { getWidth(): number; getHeight(): number } };
                addImage(image: string, format: 'JPEG', x: number, y: number, width: number, height: number): void;
                output(type: 'blob'): Blob;
            };
        };
        undoCertificateChange?: () => void;
        setTextAlign?: (align: string) => void;
        addCustomTextBox?: () => void;
        triggerCustomImageUpload?: () => void;
        handleCustomImageUpload?: (event: Event) => void;
        deleteSelectedElement?: () => void;
        deleteElementDirectly?: (id: string) => void;
        exportAsPNG?: () => void;
        exportAsPDF?: () => void;
        syncCanvasText?: (dataId: string, fieldId: string, text: string) => void;
    };

    const win = window as DesignerWindow;
    const preview = document.getElementById('certificate-preview');
    const positionsInput = document.getElementById('positions') as HTMLInputElement | null;
    const settingsForm = document.getElementById('settings-form') as HTMLFormElement | null;
    const canvasContainer = document.getElementById('canvas-container');
    const canvasStage = document.getElementById('canvas-scale-stage');
    const canvasWrapper = document.getElementById('canvas-scale-wrapper');
    const undoBtn = document.getElementById('btn-undo-cert') as HTMLButtonElement | null;
    const deleteBtn = document.getElementById('btn-delete-elem') as HTMLButtonElement | null;
    const courseSelect = document.getElementById('course_id') as HTMLSelectElement | null;
    const configEl = document.getElementById('cert-designer-config');

    if (!preview || !positionsInput) return;

    const config: DesignerConfig = (() => {
        try {
            if (configEl?.textContent) {
                return JSON.parse(configEl.textContent) as DesignerConfig;
            }
        } catch {
            // fallback below
        }
        return {
            subjectTitle: preview.dataset.sampleCourse ?? 'เกียรติบัตร',
            sampleName: preview.dataset.sampleName ?? 'นายสมชาย เรียนรู้ดี',
            sampleCourse: preview.dataset.sampleCourse ?? 'ชื่อหลักสูตร',
            sampleCode: preview.dataset.sampleCode ?? 'SENA-DEMO',
            sampleDate: preview.dataset.sampleDate ?? '',
        };
    })();

    const CANVAS_WIDTH = 1024;
    const CANVAS_HEIGHT = 724;
    const MAX_IMAGE_WIDTH = 1500;
    const MAX_IMAGE_HEIGHT = 1500;
    const MAX_UNDO = 40;
    const SYNC_FIELD_IDS = ['title_text', 'body_text', 'signature_name', 'issuer_name'] as const;

    let positions: Record<string, PositionEntry> = (() => {
        try {
            return JSON.parse(positionsInput.value || '{}') as Record<string, PositionEntry>;
        } catch {
            return {};
        }
    })();

    let canvasScale = 1;
    let isDirty = false;
    const undoStack: string[] = [];

    const renderBodyTemplatePreview = (template: string): string => {
        return template
            .replace(/\{\{name\}\}/g, config.sampleName)
            .replace(/\{\{course\}\}/g, config.sampleCourse)
            .replace(/\{\{code\}\}/g, config.sampleCode)
            .replace(/\{\{date\}\}/g, config.sampleDate);
    };

    const getFieldInput = (fieldId: string): HTMLTextAreaElement | HTMLInputElement | null =>
        document.getElementById(fieldId) as HTMLTextAreaElement | HTMLInputElement | null;

    const readSidebarFields = (): Record<string, string> => {
        const result: Record<string, string> = {};
        SYNC_FIELD_IDS.forEach((fid) => {
            const el = getFieldInput(fid);
            if (el) result[fid] = el.value;
        });
        return result;
    };

    const fitCanvasViewport = (): void => {
        if (!canvasContainer || !canvasStage || !canvasWrapper) return;
        const style = window.getComputedStyle(canvasContainer);
        const padX = (parseFloat(style.paddingLeft) || 0) + (parseFloat(style.paddingRight) || 0);
        const availableWidth = Math.max(260, canvasContainer.clientWidth - padX);
        canvasScale = Math.min(1, availableWidth / CANVAS_WIDTH);
        canvasWrapper.style.transform = `scale(${canvasScale})`;
        canvasStage.style.width = `${Math.round(CANVAS_WIDTH * canvasScale)}px`;
        canvasStage.style.height = `${Math.round(CANVAS_HEIGHT * canvasScale)}px`;
    };
    fitCanvasViewport();
    if (canvasContainer && typeof ResizeObserver !== 'undefined') {
        new ResizeObserver(fitCanvasViewport).observe(canvasContainer);
    } else {
        window.addEventListener('resize', fitCanvasViewport);
    }

    const syncUndoButton = (): void => {
        if (undoBtn) undoBtn.disabled = undoStack.length === 0;
    };

    const pushUndoSnapshot = (): void => {
        const snapshot = JSON.stringify({
            positions,
            fields: readSidebarFields(),
        } satisfies DesignerSnapshot);
        if (undoStack.length && undoStack[undoStack.length - 1] === snapshot) return;
        undoStack.push(snapshot);
        if (undoStack.length > MAX_UNDO) undoStack.shift();
        syncUndoButton();
    };

    const markDirty = (): void => {
        isDirty = true;
    };

    settingsForm?.addEventListener('submit', () => {
        isDirty = false;
    });
    settingsForm?.addEventListener('input', (event) => {
        const target = event.target as HTMLElement | null;
        if (target && target.id !== 'course_id' && target.id !== 'layout_source_course_id') {
            markDirty();
        }
    });
    window.addEventListener('beforeunload', (event) => {
        if (!isDirty) return;
        event.preventDefault();
        event.returnValue = '';
    });

    if (courseSelect) {
        let previousCourseId = courseSelect.value;
        courseSelect.addEventListener('change', () => {
            if (isDirty && !window.confirm('มีการแก้ไขเกียรติบัตรที่ยังไม่บันทึก ต้องการเปลี่ยนหลักสูตรและทิ้งการแก้ไขนี้หรือไม่?')) {
                courseSelect.value = previousCourseId;
                return;
            }
            isDirty = false;
            previousCourseId = courseSelect.value;
            window.location.href = '?course_id=' + encodeURIComponent(courseSelect.value);
        });
    }

    let selectedElement: HTMLElement | null = null;
    let isInteracting = false;
    let interactionType: 'drag' | 'resize' | 'rotate' | null = null;
    let activeHandle: string | null = null;

    let startPointerX = 0;
    let startPointerY = 0;
    let startElemX = 0;
    let startElemY = 0;
    let startElemW = 0;
    let startElemH = 0;
    let startFontSize = 16;
    let startRotation = 0;
    let startDistance = 0;
    let startImageAspectRatio = 1;

    const saveAllPositions = (dirty = true): void => {
        positionsInput.value = JSON.stringify(positions);
        if (dirty) markDirty();
    };

    const isTextElement = (elem: HTMLElement): boolean =>
        Boolean(
            elem.querySelector('[contenteditable="true"]')
            || elem.classList.contains('cert-title')
            || elem.classList.contains('cert-name')
            || elem.classList.contains('cert-body')
            || elem.classList.contains('cert-course')
            || elem.classList.contains('cert-signature')
            || elem.classList.contains('cert-issuer')
            || elem.classList.contains('cert-code')
            || elem.classList.contains('cert-custom-text')
        );

    const rgbToHex = (rgb: string): string | null => {
        const result = rgb.match(/\d+/g);
        if (!result || result.length < 3) return null;
        return '#' + ((1 << 24) + (parseInt(result[0], 10) << 16) + (parseInt(result[1], 10) << 8) + parseInt(result[2], 10)).toString(16).slice(1);
    };

    const appendHandlesToElement = (elem: HTMLElement, id: string): void => {
        (['tl', 'tr', 'bl', 'br'] as const).forEach((dir) => {
            const h = document.createElement('div');
            h.className = `resize-handle handle-${dir}`;
            h.dataset.handle = dir;
            elem.appendChild(h);
        });
        const rot = document.createElement('div');
        rot.className = 'rotate-handle';
        rot.dataset.handle = 'rotate';
        elem.appendChild(rot);
        const del = document.createElement('button');
        del.type = 'button';
        del.className = 'delete-badge';
        del.dataset.deleteElement = id;
        del.setAttribute('aria-label', 'ลบองค์ประกอบนี้');
        del.textContent = '×';
        elem.appendChild(del);
    };

    const createCustomDomElement = (id: string, st: PositionEntry): HTMLElement | null => {
        if (id.startsWith('custom_text_')) {
            const elem = document.createElement('div');
            elem.className = 'certificate-element interactive-element certificate-text-item cert-custom-text';
            elem.dataset.id = id;
            elem.tabIndex = 0;
            elem.setAttribute('role', 'group');
            elem.setAttribute('aria-label', 'เลือกและปรับตำแหน่ง ข้อความเพิ่มเติม (ใช้ปุ่มลูกศรเพื่อขยับ)');
            elem.style.left = `${st.x ?? 50}%`;
            elem.style.top = `${st.y ?? 50}%`;
            elem.style.color = st.color ?? '#475569';
            elem.style.fontFamily = st.fontFamily ?? 'Sarabun';
            elem.style.fontSize = `${st.fontSize ?? 18}px`;
            elem.style.fontWeight = st.fontWeight ?? 'normal';
            elem.style.transform = `translate(-50%, -50%) rotate(${st.rotate ?? 0}deg)`;
            elem.style.whiteSpace = 'pre-wrap';

            const span = document.createElement('span');
            span.className = 'certificate-content editable-content';
            span.contentEditable = 'true';
            span.setAttribute('role', 'textbox');
            span.setAttribute('aria-multiline', 'true');
            span.setAttribute('aria-label', 'ข้อความเพิ่มเติม');
            span.textContent = st.text ?? '';
            elem.appendChild(span);
            appendHandlesToElement(elem, id);
            preview.appendChild(elem);
            initElementEvents(elem);
            return elem;
        }
        if (id.startsWith('custom_image_') && st.src) {
            const elem = document.createElement('div');
            elem.className = 'certificate-element interactive-element cert-custom-image';
            elem.dataset.id = id;
            elem.tabIndex = 0;
            elem.setAttribute('role', 'group');
            elem.setAttribute('aria-label', 'เลือกและปรับตำแหน่ง รูปภาพเพิ่มเติม (ใช้ปุ่มลูกศรเพื่อขยับ)');
            elem.style.left = `${st.x ?? 50}%`;
            elem.style.top = `${st.y ?? 50}%`;
            elem.style.width = `${st.w ?? 120}px`;
            elem.style.height = `${st.h ?? 120}px`;
            elem.style.transform = `translate(-50%, -50%) rotate(${st.rotate ?? 0}deg)`;

            const img = document.createElement('img');
            img.src = st.src;
            img.alt = 'รูปภาพเพิ่มเติมบนเกียรติบัตร';
            img.className = 'w-full h-full object-contain pointer-events-none';
            elem.appendChild(img);
            appendHandlesToElement(elem, id);
            preview.appendChild(elem);
            initElementEvents(elem);
            return elem;
        }
        return null;
    };

    const highlightAlignButton = (align: string): void => {
        document.querySelectorAll<HTMLButtonElement>('.align-btn').forEach((btn) => {
            const isMatch = btn.dataset.align === align;
            btn.setAttribute('aria-pressed', isMatch ? 'true' : 'false');
            if (isMatch) {
                btn.classList.remove('bg-slate-700');
                btn.classList.add('bg-teal-600', 'border-teal-500');
            } else {
                btn.classList.remove('bg-teal-600', 'border-teal-500');
                btn.classList.add('bg-slate-700');
            }
        });
    };

    const hideInspector = (): void => {
        document.getElementById('inspector-empty')?.classList.remove('hidden');
        document.getElementById('inspector-controls')?.classList.add('hidden');
    };

    const showInspector = (elem: HTMLElement): void => {
        const id = elem.dataset.id ?? '';
        const state: PositionEntry = positions[id] ?? { x: 50, y: 50, rotate: 0 };

        document.getElementById('inspector-empty')?.classList.add('hidden');
        document.getElementById('inspector-controls')?.classList.remove('hidden');

        const elemText = document.getElementById('elem-text') as HTMLTextAreaElement | HTMLInputElement | null;
        const elemSize = document.getElementById('elem-size') as HTMLInputElement | null;
        const elemSizeVal = document.getElementById('elem-size-val');
        const elemColor = document.getElementById('elem-color') as HTMLInputElement | null;
        const elemColorHex = document.getElementById('elem-color-hex') as HTMLInputElement | null;
        const elemFont = document.getElementById('elem-font') as HTMLSelectElement | null;
        const elemWeight = document.getElementById('elem-weight') as HTMLSelectElement | null;
        const sizeLabel = document.getElementById('size-label');

        if (isTextElement(elem)) {
            document.getElementById('control-background-height-group')?.classList.add('hidden');
            document.getElementById('control-text-group')?.classList.remove('hidden');
            document.getElementById('control-color-group')?.classList.remove('hidden');
            document.getElementById('control-font-group')?.classList.remove('hidden');
            document.getElementById('control-weight-group')?.classList.remove('hidden');
            document.getElementById('control-align-group')?.classList.remove('hidden');
            if (sizeLabel) sizeLabel.textContent = 'ขนาดตัวอักษร';

            const editableTextSpan = elem.querySelector<HTMLElement>('.editable-content') ?? elem.querySelector<HTMLElement>('span');
            if (elemText) {
                if (id === 'body') {
                    // Always expose raw template with {{name}}/{{course}} in Inspector (ADM-001).
                    const bodyField = getFieldInput('body_text');
                    elemText.value = bodyField ? bodyField.value : (editableTextSpan?.dataset.templateText ?? editableTextSpan?.innerText.trim() ?? '');
                } else {
                    elemText.value = editableTextSpan ? editableTextSpan.innerText.trim() : elem.innerText.trim();
                }
            }

            const currentFS = parseFloat(window.getComputedStyle(elem).fontSize) || 16;
            if (elemSize) {
                elemSize.min = '8';
                elemSize.max = '100';
                elemSize.value = String(state.fontSize ?? currentFS);
            }
            if (elemSizeVal) elemSizeVal.textContent = `${state.fontSize ?? Math.round(currentFS)}px`;

            const rgbColor = window.getComputedStyle(elem).color;
            const hexColor = rgbToHex(rgbColor) ?? '#475569';
            if (elemColor) elemColor.value = state.color ?? hexColor;
            if (elemColorHex) elemColorHex.value = state.color ?? hexColor;

            const fontFamily = (state.fontFamily ?? 'Sarabun').replace(/['"]/g, '');
            if (elemFont) elemFont.value = fontFamily;
            if (elemWeight) elemWeight.value = state.fontWeight ?? 'normal';

            const currentAlign = state.textAlign ?? elem.style.textAlign ?? 'center';
            highlightAlignButton(currentAlign);
        } else {
            document.getElementById('control-text-group')?.classList.add('hidden');
            document.getElementById('control-color-group')?.classList.add('hidden');
            document.getElementById('control-font-group')?.classList.add('hidden');
            document.getElementById('control-weight-group')?.classList.add('hidden');
            document.getElementById('control-align-group')?.classList.add('hidden');
            if (sizeLabel) sizeLabel.textContent = id === 'background' ? 'ความกว้างรูปพื้นหลัง' : 'ขนาดรูปภาพ (กว้าง)';

            const currentW = elem.offsetWidth;
            if (elemSize) {
                elemSize.min = '10';
                elemSize.max = String(MAX_IMAGE_WIDTH);
                elemSize.value = String(state.w ?? currentW);
            }
            if (elemSizeVal) elemSizeVal.textContent = `${state.w ?? currentW}px`;

            const backgroundHeightGroup = document.getElementById('control-background-height-group');
            const bgHeightInput = document.getElementById('elem-background-height') as HTMLInputElement | null;
            const bgHeightVal = document.getElementById('elem-background-height-val');
            if (id === 'background') {
                const currentH = elem.offsetHeight;
                backgroundHeightGroup?.classList.remove('hidden');
                if (bgHeightInput) {
                    bgHeightInput.max = String(MAX_IMAGE_HEIGHT);
                    bgHeightInput.value = String(state.h ?? currentH);
                }
                if (bgHeightVal) bgHeightVal.textContent = `${state.h ?? currentH}px`;
            } else {
                backgroundHeightGroup?.classList.add('hidden');
            }
        }

        const elemRotate = document.getElementById('elem-rotate') as HTMLInputElement | null;
        const elemRotateVal = document.getElementById('elem-rotate-val');
        if (elemRotate) elemRotate.value = String(state.rotate ?? 0);
        if (elemRotateVal) elemRotateVal.textContent = `${state.rotate ?? 0}°`;

        const elemXInput = document.getElementById('elem-x') as HTMLInputElement | null;
        const elemYInput = document.getElementById('elem-y') as HTMLInputElement | null;
        if (elemXInput) elemXInput.value = String(typeof state.x === 'number' ? state.x : (parseFloat(elem.style.left) || 50));
        if (elemYInput) elemYInput.value = String(typeof state.y === 'number' ? state.y : (parseFloat(elem.style.top) || 50));
    };

    const selectElement = (elem: HTMLElement | null): void => {
        if (selectedElement) {
            selectedElement.classList.remove('selected-active', 'is-editing-text');
        }
        selectedElement = elem;
        if (elem) {
            elem.classList.add('selected-active');
            deleteBtn?.removeAttribute('disabled');
            showInspector(elem);
        } else {
            deleteBtn?.setAttribute('disabled', 'true');
            hideInspector();
        }
    };

    const applyPositionsToDom = (fields?: Record<string, string>): void => {
        // 1. Remove any custom_* elements that no longer exist in the restored snapshot (ADM-008)
        preview.querySelectorAll<HTMLElement>('[data-id^="custom_"]').forEach((elem) => {
            const id = elem.dataset.id ?? '';
            if (id && !Object.prototype.hasOwnProperty.call(positions, id)) {
                elem.remove();
            }
        });

        // 2. Restore sidebar text inputs when snapshot includes them
        if (fields) {
            SYNC_FIELD_IDS.forEach((fid) => {
                const input = getFieldInput(fid);
                if (input && typeof fields[fid] === 'string') {
                    input.value = fields[fid];
                }
            });
        }

        // 3. Re-create missing custom_* elements & apply styles/text to all elements
        Object.entries(positions).forEach(([id, st]) => {
            if (!st || typeof st !== 'object') return;
            let elem = preview.querySelector<HTMLElement>(`[data-id="${CSS.escape(id)}"]`);
            if (!elem && id.startsWith('custom_')) {
                elem = createCustomDomElement(id, st);
            }
            if (!elem) return;
            if (typeof st.x === 'number') elem.style.left = `${st.x}%`;
            if (typeof st.y === 'number') elem.style.top = `${st.y}%`;
            if (typeof st.w === 'number') elem.style.width = `${st.w}px`;
            if (typeof st.h === 'number') elem.style.height = `${st.h}px`;
            if (typeof st.fontSize === 'number') elem.style.fontSize = `${st.fontSize}px`;
            if (typeof st.rotate === 'number') elem.style.transform = `translate(-50%, -50%) rotate(${st.rotate}deg)`;
            if (typeof st.color === 'string') elem.style.color = st.color;
            if (typeof st.fontFamily === 'string') elem.style.fontFamily = st.fontFamily;
            if (typeof st.fontWeight === 'string') elem.style.fontWeight = st.fontWeight;
            if (typeof st.textAlign === 'string') elem.style.textAlign = st.textAlign;

            const span = elem.querySelector<HTMLElement>('.editable-content') ?? elem.querySelector<HTMLElement>('span');
            if (span) {
                if (id === 'body') {
                    const rawBody = fields?.body_text ?? getFieldInput('body_text')?.value ?? st.text ?? '';
                    span.dataset.templateText = rawBody;
                    span.textContent = renderBodyTemplatePreview(rawBody);
                } else if (typeof st.text === 'string') {
                    span.textContent = st.text;
                }
            }
        });

        // Also ensure core synced elements reflect restored sidebar values
        if (fields) {
            (['title', 'signature', 'issuer'] as const).forEach((dataId) => {
                const fieldMap: Record<string, string> = {
                    title: 'title_text',
                    signature: 'signature_name',
                    issuer: 'issuer_name',
                };
                const val = fields[fieldMap[dataId]];
                if (typeof val === 'string') {
                    const elem = preview.querySelector<HTMLElement>(`[data-id="${dataId}"]`);
                    const span = elem?.querySelector<HTMLElement>('.editable-content') ?? elem?.querySelector<HTMLElement>('span');
                    if (span) span.textContent = val;
                }
            });
        }

        if (selectedElement && preview.contains(selectedElement)) {
            showInspector(selectedElement);
        } else {
            selectElement(null);
        }
    };

    win.undoCertificateChange = () => {
        if (!undoStack.length) return;
        const snapshotRaw = undoStack.pop();
        if (!snapshotRaw) return;
        try {
            const parsed = JSON.parse(snapshotRaw) as DesignerSnapshot;
            positions = parsed.positions ?? {};
            positionsInput.value = JSON.stringify(positions);
            applyPositionsToDom(parsed.fields);
            syncUndoButton();
        } catch {
            // ignore malformed snapshot
        }
    };

    document.addEventListener('keydown', (event) => {
        if ((event.metaKey || event.ctrlKey) && !event.shiftKey && event.key.toLowerCase() === 'z') {
            const active = document.activeElement as HTMLElement | null;
            if (active && (active.tagName === 'INPUT' || active.tagName === 'TEXTAREA' || active.isContentEditable)) return;
            if (undoStack.length) {
                event.preventDefault();
                win.undoCertificateChange?.();
            }
        }
    });

    const setElementPositionState = (
        id: string,
        x: number,
        y: number,
        w: number | null = null,
        h: number | null = null,
        fontSize: number | null = null,
        rotate: number | null = null,
        extraProps: Partial<PositionEntry> = {}
    ): void => {
        if (!positions[id]) positions[id] = { x: 50, y: 50 };
        positions[id].x = Math.round(x * 100) / 100;
        positions[id].y = Math.round(y * 100) / 100;
        if (w !== null) positions[id].w = Math.round(w);
        if (h !== null) positions[id].h = Math.round(h);
        if (fontSize !== null) positions[id].fontSize = Math.round(fontSize);
        if (rotate !== null) positions[id].rotate = Math.round(rotate);
        Object.assign(positions[id], extraProps);
        saveAllPositions();
    };

    const getImageAspectRatio = (elem: HTMLElement): number => {
        const img = elem.querySelector('img');
        if (img && img.naturalWidth && img.naturalHeight) {
            return img.naturalWidth / img.naturalHeight;
        }
        const width = elem.offsetWidth;
        const height = elem.offsetHeight;
        return width > 0 && height > 0 ? width / height : 1;
    };

    const resizeImageElement = (elem: HTMLElement, width: number, aspectRatio: number | null = null): { width: number; height: number } => {
        const safeWidth = Math.max(10, Math.min(MAX_IMAGE_WIDTH, width));
        const ratio = aspectRatio || getImageAspectRatio(elem);
        const safeHeight = Math.max(10, Math.round(safeWidth / (ratio || 1)));
        elem.style.width = `${safeWidth}px`;
        elem.style.height = `${safeHeight}px`;
        return { width: safeWidth, height: safeHeight };
    };

    const resizeBackgroundElement = (elem: HTMLElement, width: number, height: number): { width: number; height: number } => {
        const safeWidth = Math.max(10, Math.min(MAX_IMAGE_WIDTH, width));
        const safeHeight = Math.max(10, Math.min(MAX_IMAGE_HEIGHT, height));
        elem.style.width = `${safeWidth}px`;
        elem.style.height = `${safeHeight}px`;
        return { width: safeWidth, height: safeHeight };
    };

    // Inspector control listeners
    document.getElementById('elem-text')?.addEventListener('input', (e) => {
        if (!selectedElement) return;
        const rawText = (e.target as HTMLTextAreaElement | HTMLInputElement).value;
        const targetSpan = selectedElement.querySelector<HTMLElement>('.editable-content')
            ?? selectedElement.querySelector<HTMLElement>('span')
            ?? selectedElement;
        const id = selectedElement.dataset.id ?? '';
        if (!positions[id]) positions[id] = { x: 50, y: 50 };

        if (id === 'body') {
            // Keep raw template ({{name}}/{{course}}) in #body_text & positions, render substituted preview on canvas (ADM-001).
            positions[id].text = rawText;
            targetSpan.dataset.templateText = rawText;
            targetSpan.textContent = renderBodyTemplatePreview(rawText);
            const bodyField = getFieldInput('body_text');
            if (bodyField) bodyField.value = rawText;
        } else {
            targetSpan.textContent = rawText;
            positions[id].text = rawText;
            const syncId = targetSpan.dataset.sync;
            if (syncId) {
                const formInput = getFieldInput(syncId);
                if (formInput) formInput.value = rawText;
            }
        }
        saveAllPositions();
    });

    document.getElementById('elem-size')?.addEventListener('input', (e) => {
        if (!selectedElement) return;
        const val = parseInt((e.target as HTMLInputElement).value, 10);
        const sizeVal = document.getElementById('elem-size-val');
        if (sizeVal) sizeVal.textContent = `${val}px`;
        const id = selectedElement.dataset.id ?? '';

        if (isTextElement(selectedElement)) {
            selectedElement.style.fontSize = `${val}px`;
            if (!positions[id]) positions[id] = { x: 50, y: 50 };
            positions[id].fontSize = val;
        } else if (id === 'background') {
            const state = positions.background ?? { x: 50, y: 50 };
            const size = resizeBackgroundElement(selectedElement, val, state.h ?? selectedElement.offsetHeight);
            positions.background = { ...state, w: size.width, h: size.height };
        } else {
            const size = resizeImageElement(selectedElement, val);
            if (!positions[id]) positions[id] = { x: 50, y: 50 };
            positions[id].w = size.width;
            positions[id].h = size.height;
        }
        saveAllPositions();
    });

    document.getElementById('elem-background-height')?.addEventListener('input', (e) => {
        if (!selectedElement || selectedElement.dataset.id !== 'background') return;
        const height = Math.max(10, Math.min(MAX_IMAGE_HEIGHT, parseInt((e.target as HTMLInputElement).value, 10)));
        const state = positions.background ?? { x: 50, y: 50, w: selectedElement.offsetWidth };
        selectedElement.style.height = `${height}px`;
        positions.background = { ...state, h: height };
        const valEl = document.getElementById('elem-background-height-val');
        if (valEl) valEl.textContent = `${height}px`;
        saveAllPositions();
    });

    document.getElementById('elem-rotate')?.addEventListener('input', (e) => {
        if (!selectedElement) return;
        const val = parseInt((e.target as HTMLInputElement).value, 10);
        const valEl = document.getElementById('elem-rotate-val');
        if (valEl) valEl.textContent = `${val}°`;
        const id = selectedElement.dataset.id ?? '';
        if (!positions[id]) positions[id] = { x: 50, y: 50 };
        positions[id].rotate = val;
        selectedElement.style.transform = `translate(-50%, -50%) rotate(${val}deg)`;
        saveAllPositions();
    });

    document.getElementById('elem-color')?.addEventListener('input', (e) => {
        if (!selectedElement) return;
        const color = (e.target as HTMLInputElement).value;
        const hexInput = document.getElementById('elem-color-hex') as HTMLInputElement | null;
        if (hexInput) hexInput.value = color;
        selectedElement.style.color = color;
        const id = selectedElement.dataset.id ?? '';
        if (!positions[id]) positions[id] = { x: 50, y: 50 };
        positions[id].color = color;
        saveAllPositions();
    });

    document.getElementById('elem-color-hex')?.addEventListener('input', (e) => {
        if (!selectedElement) return;
        const color = (e.target as HTMLInputElement).value;
        if (/^#[0-9A-F]{6}$/i.test(color)) {
            const picker = document.getElementById('elem-color') as HTMLInputElement | null;
            if (picker) picker.value = color;
            selectedElement.style.color = color;
            const id = selectedElement.dataset.id ?? '';
            if (!positions[id]) positions[id] = { x: 50, y: 50 };
            positions[id].color = color;
            saveAllPositions();
        }
    });

    document.getElementById('elem-font')?.addEventListener('change', (e) => {
        if (!selectedElement) return;
        const font = (e.target as HTMLSelectElement).value;
        selectedElement.style.fontFamily = font;
        const id = selectedElement.dataset.id ?? '';
        if (!positions[id]) positions[id] = { x: 50, y: 50 };
        positions[id].fontFamily = font;
        saveAllPositions();
    });

    document.getElementById('elem-weight')?.addEventListener('change', (e) => {
        if (!selectedElement) return;
        const weight = (e.target as HTMLSelectElement).value;
        selectedElement.style.fontWeight = weight;
        const id = selectedElement.dataset.id ?? '';
        if (!positions[id]) positions[id] = { x: 50, y: 50 };
        positions[id].fontWeight = weight;
        saveAllPositions();
    });

    document.getElementById('elem-x')?.addEventListener('input', (e) => {
        if (!selectedElement) return;
        const val = Math.max(0, Math.min(100, parseFloat((e.target as HTMLInputElement).value) || 0));
        const id = selectedElement.dataset.id ?? '';
        const state = positions[id] ?? { x: 50, y: 50 };
        selectedElement.style.left = `${val}%`;
        setElementPositionState(id, val, state.y ?? 50, state.w ?? null, state.h ?? null, state.fontSize ?? null, state.rotate ?? null);
    });

    document.getElementById('elem-y')?.addEventListener('input', (e) => {
        if (!selectedElement) return;
        const val = Math.max(0, Math.min(100, parseFloat((e.target as HTMLInputElement).value) || 0));
        const id = selectedElement.dataset.id ?? '';
        const state = positions[id] ?? { x: 50, y: 50 };
        selectedElement.style.top = `${val}%`;
        setElementPositionState(id, state.x ?? 50, val, state.w ?? null, state.h ?? null, state.fontSize ?? null, state.rotate ?? null);
    });

    win.setTextAlign = (align: string) => {
        if (!selectedElement) return;
        pushUndoSnapshot();
        selectedElement.style.textAlign = align;
        const id = selectedElement.dataset.id ?? '';
        if (!positions[id]) positions[id] = { x: 50, y: 50 };
        positions[id].textAlign = align;
        saveAllPositions();
        highlightAlignButton(align);
    };

    const initElementEvents = (elem: HTMLElement): void => {
        elem.addEventListener('keydown', (e) => {
            const target = e.target as HTMLElement | null;
            if (elem.classList.contains('is-editing-text') && target?.closest('[contenteditable="true"]')) {
                return;
            }
            const id = elem.dataset.id ?? '';
            const state: PositionEntry = positions[id] ?? {
                x: parseFloat(elem.style.left) || 50,
                y: parseFloat(elem.style.top) || 50,
                rotate: 0,
            };
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                if (selectedElement === elem && e.key === 'Enter') {
                    const editable = elem.querySelector<HTMLElement>('[contenteditable="true"]');
                    if (editable) {
                        elem.classList.add('is-editing-text');
                        editable.focus();
                    }
                } else {
                    selectElement(elem);
                }
                return;
            }
            if (['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(e.key)) {
                e.preventDefault();
                selectElement(elem);
                pushUndoSnapshot();
                const step = e.shiftKey ? 2 : 0.5;
                let newX = typeof state.x === 'number' ? state.x : (parseFloat(elem.style.left) || 50);
                let newY = typeof state.y === 'number' ? state.y : (parseFloat(elem.style.top) || 50);
                if (e.key === 'ArrowLeft') newX = Math.max(0, newX - step);
                if (e.key === 'ArrowRight') newX = Math.min(100, newX + step);
                if (e.key === 'ArrowUp') newY = Math.max(0, newY - step);
                if (e.key === 'ArrowDown') newY = Math.min(100, newY + step);
                elem.style.left = `${newX}%`;
                elem.style.top = `${newY}%`;
                setElementPositionState(id, newX, newY, state.w ?? null, state.h ?? null, state.fontSize ?? null, state.rotate ?? null);
                showInspector(elem);
                return;
            }
            if ((e.key === 'Delete' || e.key === 'Backspace') && id.startsWith('custom_')) {
                e.preventDefault();
                if (window.confirm('ยืนยันลบองค์ประกอบนี้หรือไม่?')) {
                    win.deleteElementDirectly?.(id);
                }
            }
        });

        elem.addEventListener('pointerdown', (e) => {
            const target = e.target as HTMLElement | null;
            if (target?.closest('[data-delete-element], .delete-badge')) return;
            if (elem.classList.contains('is-editing-text') && target?.closest('[contenteditable="true"]')) return;

            e.preventDefault();
            pushUndoSnapshot();
            selectElement(elem);
            isInteracting = true;
            try { elem.setPointerCapture(e.pointerId); } catch { /* ignore */ }

            const rect = elem.getBoundingClientRect();
            const id = elem.dataset.id ?? '';
            const state = positions[id] ?? { x: 50, y: 50, rotate: 0 };

            startPointerX = e.clientX;
            startPointerY = e.clientY;
            startElemX = parseFloat(elem.style.left) || 50;
            startElemY = parseFloat(elem.style.top) || 50;
            startElemW = elem.offsetWidth;
            startElemH = elem.offsetHeight;
            startRotation = state.rotate ?? 0;
            startImageAspectRatio = getImageAspectRatio(elem);

            const handle = target?.closest<HTMLElement>('.resize-handle');
            const rotateH = target?.closest<HTMLElement>('.rotate-handle');

            if (handle) {
                interactionType = 'resize';
                activeHandle = handle.dataset.handle ?? null;
                startFontSize = parseFloat(window.getComputedStyle(elem).fontSize) || 16;
                const centerX = rect.left + rect.width / 2;
                const centerY = rect.top + rect.height / 2;
                startDistance = Math.hypot(e.clientX - centerX, e.clientY - centerY);
            } else if (rotateH) {
                interactionType = 'rotate';
            } else {
                interactionType = 'drag';
                elem.style.cursor = 'grabbing';
            }
        });

        elem.addEventListener('pointermove', (e) => {
            if (!isInteracting || selectedElement !== elem) return;
            e.preventDefault();

            const canvasRect = preview.getBoundingClientRect();
            const id = elem.dataset.id ?? '';
            const state = positions[id] ?? { x: 50, y: 50, rotate: 0 };

            if (interactionType === 'drag') {
                const deltaX = ((e.clientX - startPointerX) / canvasRect.width) * 100;
                const deltaY = ((e.clientY - startPointerY) / canvasRect.height) * 100;
                const newX = Math.max(0, Math.min(100, startElemX + deltaX));
                const newY = Math.max(0, Math.min(100, startElemY + deltaY));

                elem.style.left = `${newX}%`;
                elem.style.top = `${newY}%`;
                setElementPositionState(id, newX, newY, state.w ?? null, state.h ?? null, state.fontSize ?? null, state.rotate ?? null);
                const elemXInput = document.getElementById('elem-x') as HTMLInputElement | null;
                const elemYInput = document.getElementById('elem-y') as HTMLInputElement | null;
                if (elemXInput) elemXInput.value = String(Math.round(newX * 100) / 100);
                if (elemYInput) elemYInput.value = String(Math.round(newY * 100) / 100);
            } else if (interactionType === 'resize') {
                if (id === 'background') {
                    const rotationRadians = (startRotation * Math.PI) / 180;
                    const scale = canvasScale || 1;
                    const pointerDeltaX = (e.clientX - startPointerX) / scale;
                    const pointerDeltaY = (e.clientY - startPointerY) / scale;
                    const localDeltaX = pointerDeltaX * Math.cos(rotationRadians) + pointerDeltaY * Math.sin(rotationRadians);
                    const localDeltaY = -pointerDeltaX * Math.sin(rotationRadians) + pointerDeltaY * Math.cos(rotationRadians);
                    const resizeLeft = activeHandle === 'left' || activeHandle === 'tl' || activeHandle === 'bl';
                    const resizeRight = activeHandle === 'right' || activeHandle === 'tr' || activeHandle === 'br';
                    const resizeTop = activeHandle === 'top' || activeHandle === 'tl' || activeHandle === 'tr';
                    const resizeBottom = activeHandle === 'bottom' || activeHandle === 'bl' || activeHandle === 'br';
                    const widthDirection = resizeLeft ? -1 : (resizeRight ? 1 : 0);
                    const heightDirection = resizeTop ? -1 : (resizeBottom ? 1 : 0);
                    const size = resizeBackgroundElement(
                        elem,
                        startElemW + widthDirection * localDeltaX,
                        startElemH + heightDirection * localDeltaY
                    );
                    const centerShiftLocalX = (widthDirection * (size.width - startElemW)) / 2;
                    const centerShiftLocalY = (heightDirection * (size.height - startElemH)) / 2;
                    const centerShiftX = centerShiftLocalX * Math.cos(rotationRadians) - centerShiftLocalY * Math.sin(rotationRadians);
                    const centerShiftY = centerShiftLocalX * Math.sin(rotationRadians) + centerShiftLocalY * Math.cos(rotationRadians);
                    // Unscaled 1024x724 coordinate space (fixes double-scaling bug ADM-008)
                    const newX = Math.max(0, Math.min(100, startElemX + (centerShiftX / CANVAS_WIDTH) * 100));
                    const newY = Math.max(0, Math.min(100, startElemY + (centerShiftY / CANVAS_HEIGHT) * 100));

                    elem.style.left = `${newX}%`;
                    elem.style.top = `${newY}%`;
                    setElementPositionState(id, newX, newY, size.width, size.height, null, state.rotate ?? 0);
                    const elemSize = document.getElementById('elem-size') as HTMLInputElement | null;
                    const elemSizeVal = document.getElementById('elem-size-val');
                    const bgH = document.getElementById('elem-background-height') as HTMLInputElement | null;
                    const bgHVal = document.getElementById('elem-background-height-val');
                    if (elemSize) elemSize.value = String(Math.round(size.width));
                    if (elemSizeVal) elemSizeVal.textContent = `${Math.round(size.width)}px`;
                    if (bgH) bgH.value = String(Math.round(size.height));
                    if (bgHVal) bgHVal.textContent = `${Math.round(size.height)}px`;
                    return;
                }

                const rect = elem.getBoundingClientRect();
                const centerX = rect.left + rect.width / 2;
                const centerY = rect.top + rect.height / 2;
                const currentDistance = Math.hypot(e.clientX - centerX, e.clientY - centerY);
                const ratio = currentDistance / (startDistance || 1);

                const elemSize = document.getElementById('elem-size') as HTMLInputElement | null;
                const elemSizeVal = document.getElementById('elem-size-val');
                if (isTextElement(elem)) {
                    const newFS = Math.max(8, Math.min(150, startFontSize * ratio));
                    elem.style.fontSize = `${newFS}px`;
                    setElementPositionState(id, state.x, state.y, null, null, newFS, state.rotate ?? 0);
                    if (elemSize) elemSize.value = String(Math.round(newFS));
                    if (elemSizeVal) elemSizeVal.textContent = `${Math.round(newFS)}px`;
                } else {
                    const newW = Math.max(10, Math.min(MAX_IMAGE_WIDTH, startElemW * ratio));
                    const size = resizeImageElement(elem, newW, startImageAspectRatio);
                    setElementPositionState(id, state.x, state.y, size.width, size.height, null, state.rotate ?? 0);
                    if (elemSize) elemSize.value = String(Math.round(size.width));
                    if (elemSizeVal) elemSizeVal.textContent = `${Math.round(size.width)}px`;
                }
            } else if (interactionType === 'rotate') {
                const rect = elem.getBoundingClientRect();
                const centerX = rect.left + rect.width / 2;
                const centerY = rect.top + rect.height / 2;
                const angle = Math.atan2(e.clientY - centerY, e.clientX - centerX);
                let deg = (angle * 180) / Math.PI + 90;
                if (deg < 0) deg += 360;
                deg = Math.round(deg % 360);

                elem.style.transform = `translate(-50%, -50%) rotate(${deg}deg)`;
                setElementPositionState(id, state.x, state.y, state.w ?? null, state.h ?? null, state.fontSize ?? null, deg);
                const rotInput = document.getElementById('elem-rotate') as HTMLInputElement | null;
                const rotVal = document.getElementById('elem-rotate-val');
                if (rotInput) rotInput.value = String(deg);
                if (rotVal) rotVal.textContent = `${deg}°`;
            }
        });

        const stopInteraction = (e: PointerEvent): void => {
            if (!isInteracting || selectedElement !== elem) return;
            try { elem.releasePointerCapture(e.pointerId); } catch { /* ignore */ }
            isInteracting = false;
            elem.style.cursor = 'move';
            saveAllPositions();
        };

        elem.addEventListener('pointerup', stopInteraction);
        elem.addEventListener('pointercancel', stopInteraction);

        const editableSpan = elem.querySelector<HTMLElement>('[contenteditable="true"]');
        if (editableSpan) {
            const id = elem.dataset.id ?? '';
            elem.addEventListener('dblclick', (e) => {
                const target = e.target as HTMLElement | null;
                if (target?.closest('.resize-handle, .rotate-handle, .delete-badge')) return;
                e.preventDefault();
                e.stopPropagation();
                selectElement(elem);
                elem.classList.add('is-editing-text');
                editableSpan.focus();

                const selection = window.getSelection();
                if (selection) {
                    const range = document.createRange();
                    range.selectNodeContents(editableSpan);
                    range.collapse(false);
                    selection.removeAllRanges();
                    selection.addRange(range);
                }
            });

            // ADM-001: When focusing cert-body on canvas, swap to raw template ({{name}}/{{course}})
            // so inline editing preserves placeholders, then re-render live preview on blur.
            editableSpan.addEventListener('focus', () => {
                if (id === 'body') {
                    const bodyField = getFieldInput('body_text');
                    const rawTemplate = bodyField ? bodyField.value : (editableSpan.dataset.templateText ?? '');
                    if (rawTemplate !== '') {
                        editableSpan.textContent = rawTemplate;
                    }
                }
            });

            editableSpan.addEventListener('blur', () => {
                elem.classList.remove('is-editing-text');
                if (id === 'body') {
                    const bodyField = getFieldInput('body_text');
                    const rawTemplate = bodyField ? bodyField.value : (editableSpan.dataset.templateText ?? editableSpan.innerText);
                    editableSpan.dataset.templateText = rawTemplate;
                    editableSpan.textContent = renderBodyTemplatePreview(rawTemplate);
                }
            });

            editableSpan.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') {
                    editableSpan.blur();
                }
            });

            editableSpan.addEventListener('input', () => {
                const text = editableSpan.innerText;
                if (!positions[id]) positions[id] = { x: 50, y: 50 };
                positions[id].text = text;
                if (id === 'body') {
                    editableSpan.dataset.templateText = text;
                }
                saveAllPositions();

                const syncField = editableSpan.dataset.sync;
                if (syncField) {
                    const inputElem = getFieldInput(syncField);
                    if (inputElem) inputElem.value = text;
                }
                const elemText = document.getElementById('elem-text') as HTMLTextAreaElement | HTMLInputElement | null;
                if (selectedElement === elem && elemText) {
                    elemText.value = text;
                }
            });
        }
    };

    preview.querySelectorAll<HTMLElement>('.interactive-element').forEach(initElementEvents);

    preview.addEventListener('pointerdown', (e) => {
        const target = e.target as HTMLElement | null;
        if (target === preview || target?.id === 'certificate-border') {
            selectElement(null);
        }
    });

    preview.addEventListener('click', (e) => {
        const target = e.target as HTMLElement | null;
        const btn = target?.closest<HTMLElement>('[data-delete-element]');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        const id = btn.dataset.deleteElement;
        if (id && window.confirm('ยืนยันลบองค์ประกอบนี้หรือไม่?')) {
            win.deleteElementDirectly?.(id);
        }
    });

    win.addCustomTextBox = () => {
        pushUndoSnapshot();
        const id = 'custom_text_' + Date.now();
        const text = 'พิมพ์ข้อความของคุณตรงนี้';
        const state: PositionEntry = {
            x: 50,
            y: 50,
            fontSize: 18,
            rotate: 0,
            text,
            color: '#475569',
            fontFamily: 'Sarabun',
            fontWeight: 'normal',
        };
        const elem = createCustomDomElement(id, state);
        if (!elem) return;
        setElementPositionState(id, 50, 50, null, null, 18, 0, state);
        selectElement(elem);
    };

    win.triggerCustomImageUpload = () => {
        document.getElementById('custom-image-input')?.click();
    };

    win.handleCustomImageUpload = (event: Event) => {
        const input = event.target as HTMLInputElement | null;
        const file = input?.files?.[0];
        if (!file || !input) return;

        const allowedTypes = new Set(['image/png', 'image/jpeg', 'image/webp']);
        if (!allowedTypes.has(file.type)) {
            window.alert('รองรับเฉพาะไฟล์ภาพ PNG, JPG หรือ WebP เท่านั้น');
            input.value = '';
            return;
        }
        if (file.size > 4 * 1024 * 1024) {
            window.alert('ไฟล์ภาพต้องมีขนาดไม่เกิน 4 MB');
            input.value = '';
            return;
        }

        const reader = new FileReader();
        reader.onload = (e) => {
            const src = typeof e.target?.result === 'string' ? e.target.result : '';
            if (!/^data:image\/(?:png|jpeg|webp);base64,/i.test(src)) {
                window.alert('ไม่สามารถอ่านไฟล์ภาพที่เลือกได้');
                input.value = '';
                return;
            }
            pushUndoSnapshot();
            const id = 'custom_image_' + Date.now();
            const state: PositionEntry = { x: 50, y: 50, w: 120, h: 120, rotate: 0, src };
            const elem = createCustomDomElement(id, state);
            if (!elem) return;
            setElementPositionState(id, 50, 50, 120, 120, null, 0, { src });
            selectElement(elem);
            input.value = '';
        };
        reader.readAsDataURL(file);
    };

    win.deleteSelectedElement = () => {
        if (!selectedElement) return;
        const id = selectedElement.dataset.id ?? '';
        if (!id.startsWith('custom_')) {
            window.alert('คุณสามารถลบได้เฉพาะองค์ประกอบที่เพิ่มเข้ามาใหม่เท่านั้นครับ องค์ประกอบหลักระบบสามารถย้ายหรือจัดขนาดหลบซ่อนได้ครับ');
            return;
        }
        if (window.confirm('ยืนยันลบองค์ประกอบนี้หรือไม่?')) {
            win.deleteElementDirectly?.(id);
        }
    };

    win.deleteElementDirectly = (id: string) => {
        pushUndoSnapshot();
        const elem = preview.querySelector<HTMLElement>(`[data-id="${CSS.escape(id)}"]`);
        elem?.remove();
        delete positions[id];
        saveAllPositions();
        if (selectedElement?.dataset.id === id) {
            selectElement(null);
        }
    };

    document.querySelectorAll<HTMLElement>('[data-asset-canvas-id]').forEach((picker) => {
        const canvasId = picker.dataset.assetCanvasId ?? '';
        const element = preview.querySelector<HTMLElement>(`[data-id="${CSS.escape(canvasId)}"]`);
        const fileInput = picker.querySelector<HTMLInputElement>('input[type="file"]');
        const thumbnail = picker.querySelector<HTMLImageElement>('[data-asset-preview]');
        const status = picker.querySelector<HTMLElement>('[data-asset-status]');
        let libraryChoice = picker.querySelector<HTMLInputElement>('input[type="radio"]:checked');
        if (!element || !fileInput || !thumbnail || !status) return;
        let uploadUrl: string | null = null;

        const showAsset = (url: string, name: string): void => {
            thumbnail.hidden = !url;
            if (url) {
                thumbnail.src = url;
            } else {
                thumbnail.removeAttribute('src');
            }
            status.textContent = name || 'ยังไม่ได้เลือกภาพ';

            element.querySelector('img')?.remove();
            element.style.display = url ? '' : 'none';
            if (!url) {
                if (selectedElement === element) selectElement(null);
                return;
            }

            const image = document.createElement('img');
            image.alt = '';
            image.draggable = false;
            image.addEventListener('load', () => {
                const position = positions[canvasId];
                if (!element.contains(image) || canvasId === 'background' || !position?.w || !image.naturalWidth) return;
                position.h = Math.round(((position.w * image.naturalHeight) / image.naturalWidth) * 100) / 100;
                element.style.height = `${position.h}px`;
                saveAllPositions();
                if (selectedElement === element) showInspector(element);
            });
            element.prepend(image);
            image.src = url;
        };

        const releaseUpload = (): void => {
            if (uploadUrl) URL.revokeObjectURL(uploadUrl);
            uploadUrl = null;
        };

        const showLibraryChoice = (): void => {
            releaseUpload();
            if (libraryChoice) {
                libraryChoice.checked = true;
                showAsset(libraryChoice.dataset.assetUrl ?? '', libraryChoice.dataset.assetName ?? '');
            }
        };

        thumbnail.addEventListener('error', () => {
            thumbnail.hidden = true;
            status.textContent = 'เปิดตัวอย่างภาพไม่ได้';
        });

        fileInput.addEventListener('change', () => {
            const file = fileInput.files?.[0];
            if (!file) {
                showLibraryChoice();
                return;
            }
            releaseUpload();
            if (libraryChoice) libraryChoice.checked = false;
            uploadUrl = URL.createObjectURL(file);
            showAsset(uploadUrl, file.name);
        });

        picker.addEventListener('change', (event) => {
            const target = event.target as HTMLInputElement | null;
            if (!target || target.type !== 'radio') return;
            libraryChoice = target;
            fileInput.value = '';
            showLibraryChoice();
        });
    });

    // Aligned PNG/PDF export pipeline matching assets/ts/certificate-export.ts (ADM-008)
    const waitForPreviewImages = (): Promise<void[]> =>
        Promise.all(
            Array.from(preview.querySelectorAll('img')).map((img) => {
                if (img.complete) return Promise.resolve();
                return new Promise<void>((resolve) => {
                    img.addEventListener('load', () => resolve(), { once: true });
                    img.addEventListener('error', () => resolve(), { once: true });
                });
            })
        );

    const renderPreviewToCanvas = async (kind: 'png' | 'pdf'): Promise<HTMLCanvasElement> => {
        selectElement(null);
        await waitForPreviewImages();
        if (document.fonts?.ready) {
            await document.fonts.ready;
        }
        const capture = win.html2canvas;
        if (!capture) {
            throw new Error('โหลดเครื่องมือสร้างไฟล์ไม่สำเร็จ กรุณาลองอีกครั้ง');
        }

        const imageBoxSizes = Array.from(
            preview.querySelectorAll<HTMLElement>('.cert-background, .cert-logo, .cert-signature-image, .cert-custom-image')
        ).map((elem) => ({
            id: elem.dataset.id ?? '',
            width: elem.offsetWidth,
            height: elem.offsetHeight,
        }));

        return capture(preview, {
            scale: kind === 'png' ? 4 : 3,
            width: CANVAS_WIDTH,
            height: CANVAS_HEIGHT,
            windowWidth: Math.max(CANVAS_WIDTH, window.innerWidth),
            scrollX: 0,
            scrollY: 0,
            useCORS: true,
            imageTimeout: 6000,
            logging: false,
            backgroundColor: '#ffffff',
            onclone: (clonedDocument: Document) => {
                const clone = clonedDocument.getElementById('certificate-preview');
                if (!clone) return;
                // Detach from responsive wrapper so output matches learner certificate-export.ts pixel-for-pixel.
                clonedDocument.body.append(clone);
                Object.assign(clone.style, {
                    position: 'absolute',
                    top: '0',
                    left: '0',
                    margin: '0',
                    transform: 'none',
                });
                clone.querySelectorAll('.resize-handle, .rotate-handle, .delete-badge').forEach((el) => el.remove());
                imageBoxSizes.forEach((size) => {
                    if (!size.id) return;
                    const elem = clone.querySelector<HTMLElement>(`[data-id="${CSS.escape(size.id)}"]`);
                    if (!elem) return;
                    elem.style.width = `${size.width}px`;
                    elem.style.height = `${size.height}px`;
                });
            },
        });
    };

    const createOptimizedPdfBlob = (sourceCanvas: HTMLCanvasElement): Blob => {
        const Pdf = win.jspdf?.jsPDF;
        if (!Pdf) throw new Error('โหลดเครื่องมือสร้าง PDF ไม่สำเร็จ กรุณาลองอีกครั้ง');

        const scaled = document.createElement('canvas');
        const context = scaled.getContext('2d');
        if (!context) throw new Error('สร้างไฟล์ PDF ไม่สำเร็จ กรุณาลองอีกครั้ง');

        const variants: Array<[number, number]> = [
            [2560, 0.82],
            [2304, 0.78],
            [2048, 0.76],
            [1800, 0.72],
            [1600, 0.68],
            [1440, 0.64],
            [1280, 0.60],
        ];

        let smallest: Blob | null = null;
        try {
            for (const [width, quality] of variants) {
                scaled.width = Math.min(sourceCanvas.width, width);
                scaled.height = Math.round((scaled.width * sourceCanvas.height) / sourceCanvas.width);
                context.imageSmoothingEnabled = true;
                context.imageSmoothingQuality = 'high';
                context.drawImage(sourceCanvas, 0, 0, scaled.width, scaled.height);

                const pdf = new Pdf({ orientation: 'landscape', unit: 'mm', format: 'a4', compress: true });
                const pageWidth = pdf.internal.pageSize.getWidth();
                const pageHeight = pdf.internal.pageSize.getHeight();
                const scale = Math.min(pageWidth / sourceCanvas.width, pageHeight / sourceCanvas.height);
                const drawWidth = sourceCanvas.width * scale;
                const drawHeight = sourceCanvas.height * scale;
                pdf.addImage(
                    scaled.toDataURL('image/jpeg', quality),
                    'JPEG',
                    (pageWidth - drawWidth) / 2,
                    (pageHeight - drawHeight) / 2,
                    drawWidth,
                    drawHeight
                );
                const blob = pdf.output('blob');
                if (!smallest || blob.size < smallest.size) smallest = blob;
                if (blob.size <= 1_000_000) return blob;
            }
            if (smallest) return smallest;
        } finally {
            scaled.width = 0;
            scaled.height = 0;
        }
        throw new Error('สร้างไฟล์ PDF ไม่สำเร็จ กรุณาบันทึกเป็นรูป PNG แทน');
    };

    const downloadBlob = (blob: Blob, filename: string): void => {
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.download = filename;
        link.href = url;
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    };

    win.exportAsPNG = () => {
        renderPreviewToCanvas('png')
            .then((canvas) => {
                const link = document.createElement('a');
                link.download = `เกียรติบัตร-${config.subjectTitle}.png`;
                link.href = canvas.toDataURL('image/png');
                link.click();
            })
            .catch((error: unknown) => {
                window.alert(error instanceof Error ? error.message : 'สร้างไฟล์ PNG ไม่สำเร็จ');
            });
    };

    win.exportAsPDF = () => {
        renderPreviewToCanvas('pdf')
            .then((canvas) => downloadBlob(createOptimizedPdfBlob(canvas), `เกียรติบัตร-${config.subjectTitle}.pdf`))
            .catch((error: unknown) => {
                window.alert(error instanceof Error ? error.message : 'สร้างไฟล์ PDF ไม่สำเร็จ');
            });
    };

    win.syncCanvasText = (dataId: string, _fieldId: string, text: string) => {
        const elem = preview.querySelector<HTMLElement>(`[data-id="${CSS.escape(dataId)}"]`);
        if (!elem) return;
        const span = elem.querySelector<HTMLElement>('.editable-content') ?? elem.querySelector<HTMLElement>('span');
        if (!span) return;
        if (dataId === 'body') {
            span.dataset.templateText = text;
            span.textContent = renderBodyTemplatePreview(text);
        } else {
            span.textContent = text;
        }
    };
})();
