(() => {
    type TextResizeMode = 'wrap' | 'proportional' | 'squeeze' | 'autofit';

    type PositionEntry = {
        x: number;
        y: number;
        w?: number | null;
        h?: number | null;
        fontSize?: number | null;
        baseFontSize?: number | null;
        rotate?: number | null;
        text?: string | null;
        color?: string | null;
        fontFamily?: string | null;
        fontWeight?: string | null;
        textAlign?: string | null;
        textMode?: TextResizeMode | null;
        scaleX?: number | null;
        letterSpacing?: number | null;
        src?: string | null;
    };

    type SnapGuide = {
        axis: 'v' | 'h';
        posPx: number;
        isCenter: boolean;
        label: string;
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
    const copyLayoutForm = document.getElementById('copy-layout-form') as HTMLFormElement | null;
    const canvasContainer = document.getElementById('canvas-container');
    const canvasStage = document.getElementById('canvas-scale-stage');
    const canvasWrapper = document.getElementById('canvas-scale-wrapper');
    const snapGuidesEl = document.getElementById('cert-snap-guides');
    const dimTooltipEl = document.getElementById('cert-dim-tooltip');
    const quickToolbarEl = document.getElementById('cert-quick-toolbar');
    const undoBtn = document.getElementById('btn-undo-cert') as HTMLButtonElement | null;
    const deleteBtn = document.getElementById('btn-delete-elem') as HTMLButtonElement | null;
    const lockBgBtn = document.getElementById('btn-lock-bg') as HTMLButtonElement | null;
    const courseSelect = document.getElementById('course_id') as HTMLSelectElement | null;
    const dirtyBadge = document.getElementById('cert-dirty-badge');
    const zoomLabel = document.getElementById('cert-zoom-label');
    const liveStatus = document.getElementById('cert-live-status');
    const layerChipsContainer = document.getElementById('cert-layer-chips');
    const selectedNameBadge = document.getElementById('inspector-selected-name');
    const fitBgBtn = document.getElementById('btn-fit-background');
    const textModeHintEl = document.getElementById('text-mode-hint');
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
    const MIN_TEXT_WIDTH = 60;
    const MAX_TEXT_WIDTH = 1000;
    const MIN_FONT_SIZE = 8;
    const MAX_FONT_SIZE = 160;
    const SNAP_THRESHOLD_PX = 6;
    const MAX_UNDO = 40;
    const SYNC_FIELD_IDS = ['title_text', 'body_text', 'signature_name', 'issuer_name'] as const;

    const BUILTIN_LABELS: Record<string, string> = {
        background: 'พื้นหลัง',
        logo: 'ตราสัญลักษณ์',
        title: 'หัวข้อ',
        name: 'ชื่อผู้รับ',
        body: 'คำรับรอง',
        course: 'ชื่อหลักสูตร',
        signature_image: 'รูปลายเซ็น',
        signature: 'ผู้ลงนาม',
        issuer: 'หน่วยงาน',
        code: 'รหัส/วันที่',
    };

    const TEXT_MODE_HINTS: Record<TextResizeMode, string> = {
        wrap: 'ลากมุมเพื่อย่อ-ขยายคงสัดส่วน 1:1 · ลากขอบซ้าย-ขวาเพื่อให้ข้อความตัดคำขึ้นบรรทัดใหม่อัตโนมัติ',
        proportional: 'ล็อกอัตราส่วน 1:1 · ลากมุมหรือขอบซ้าย-ขวาจะปรับขนาดฟอนต์และกล่องไปพร้อมกัน',
        squeeze: 'บีบอัดตัวอักษรแนวนอน (scaleX) ให้อยู่ในบรรทัดเดิมโดยไม่ล้นกรอบ และคงสระ-วรรณยุกต์ไทยครบ',
        autofit: 'คำนวณและย่อขนาดฟอนต์อัตโนมัติให้พอดีกรอบเมื่อย่อกล่องหรือพิมพ์ข้อความยาวขึ้น',
    };

    let positions: Record<string, PositionEntry> = (() => {
        try {
            return JSON.parse(positionsInput.value || '{}') as Record<string, PositionEntry>;
        } catch {
            return {};
        }
    })();

    let canvasScale = 1;
    let isDirty = false;
    let isBackgroundLocked = false;
    let isSubmitting = false;
    const undoStack: string[] = [];

    // Offscreen measurement nodes for fast, jitter-free Squeeze & Auto-Fit calculations
    const measureLineEl = document.createElement('span');
    measureLineEl.setAttribute('aria-hidden', 'true');
    Object.assign(measureLineEl.style, {
        position: 'fixed',
        left: '-99999px',
        top: '-99999px',
        visibility: 'hidden',
        whiteSpace: 'pre',
        pointerEvents: 'none',
        boxSizing: 'border-box',
        padding: '0',
        margin: '0',
    });
    document.body.appendChild(measureLineEl);

    const measureBlockEl = document.createElement('div');
    measureBlockEl.setAttribute('aria-hidden', 'true');
    Object.assign(measureBlockEl.style, {
        position: 'fixed',
        left: '-99999px',
        top: '-99999px',
        visibility: 'hidden',
        whiteSpace: 'pre-wrap',
        wordBreak: 'break-word',
        pointerEvents: 'none',
        boxSizing: 'border-box',
        padding: '0',
        margin: '0',
    });
    document.body.appendChild(measureBlockEl);

    const announce = (message: string): void => {
        if (!liveStatus) return;
        liveStatus.textContent = '';
        window.requestAnimationFrame(() => {
            liveStatus.textContent = message;
        });
    };

    const round2 = (value: number): number => Math.round(value * 100) / 100;
    const round3 = (value: number): number => Math.round(value * 1000) / 1000;
    const clampPercent = (value: number): number => Math.max(0, Math.min(100, value));

    const getElementLabel = (elem: HTMLElement): string => {
        const id = elem.dataset.id ?? '';
        if (BUILTIN_LABELS[id]) return BUILTIN_LABELS[id];
        if (id.startsWith('custom_text_')) {
            const raw = (elem.querySelector<HTMLElement>('.editable-content')?.innerText ?? '').trim();
            return raw ? `ข้อความ: ${raw.slice(0, 12)}${raw.length > 12 ? '…' : ''}` : 'ข้อความเพิ่มเติม';
        }
        if (id.startsWith('custom_image_')) return 'รูปภาพเพิ่มเติม';
        return id || 'องค์ประกอบ';
    };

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

    const getTextMode = (id: string): TextResizeMode => {
        const m = positions[id]?.textMode;
        if (m === 'wrap' || m === 'proportional' || m === 'squeeze' || m === 'autofit') return m;
        return 'wrap';
    };

    // ── Studio Tabs (ARIA + keyboard fallback) ─────────────────────────
    const tablist = document.querySelector<HTMLElement>('.cert-tablist[role="tablist"]');
    const tabs = Array.from(document.querySelectorAll<HTMLButtonElement>('.cert-tab[role="tab"]'));
    const supportsFocusGroup = 'focusGroup' in HTMLElement.prototype;

    const activateTab = (targetTabId: string, shouldFocus = false): void => {
        const targetTab = tabs.find((tab) => tab.id === targetTabId || tab.dataset.tabTarget === targetTabId);
        if (!targetTab) return;
        tabs.forEach((tab) => {
            const isActive = tab === targetTab;
            tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
            tab.toggleAttribute('focusgroupstart', isActive);
            if (!supportsFocusGroup) {
                tab.tabIndex = isActive ? 0 : -1;
            }
            const panelId = tab.dataset.tabTarget;
            if (panelId) {
                const panel = document.getElementById(panelId);
                if (panel) panel.hidden = !isActive;
            }
        });
        if (shouldFocus) targetTab.focus();
    };

    tabs.forEach((tab, index) => {
        if (!supportsFocusGroup) {
            tab.tabIndex = index === 0 ? 0 : -1;
        }
        tab.addEventListener('click', () => {
            activateTab(tab.id);
        });
    });

    if (tablist && !supportsFocusGroup) {
        tablist.addEventListener('keydown', (event) => {
            const currentIndex = tabs.findIndex((t) => t === document.activeElement);
            if (currentIndex === -1) return;
            let nextIndex = -1;
            if (event.key === 'ArrowRight') nextIndex = (currentIndex + 1) % tabs.length;
            else if (event.key === 'ArrowLeft') nextIndex = (currentIndex - 1 + tabs.length) % tabs.length;
            else if (event.key === 'Home') nextIndex = 0;
            else if (event.key === 'End') nextIndex = tabs.length - 1;
            if (nextIndex !== -1) {
                event.preventDefault();
                activateTab(tabs[nextIndex].id, true);
            }
        });
    }

    // ── Canvas Toolbar roving-tabindex fallback when focusgroup unsupported ──
    const canvasToolbar = document.querySelector<HTMLElement>('.cert-canvas-toolbar[role="toolbar"]');
    if (canvasToolbar && !supportsFocusGroup) {
        const toolbarItems = Array.from(canvasToolbar.querySelectorAll<HTMLButtonElement>('button'));
        toolbarItems.forEach((btn, idx) => {
            btn.tabIndex = idx === 0 ? 0 : -1;
        });
        canvasToolbar.addEventListener('focusin', (event) => {
            const target = event.target as HTMLElement | null;
            if (target instanceof HTMLButtonElement && toolbarItems.includes(target)) {
                toolbarItems.forEach((b) => {
                    b.tabIndex = b === target ? 0 : -1;
                });
            }
        });
        canvasToolbar.addEventListener('keydown', (event) => {
            const currentIndex = toolbarItems.findIndex((b) => b === document.activeElement);
            if (currentIndex === -1) return;
            let nextIndex = -1;
            if (event.key === 'ArrowRight') nextIndex = (currentIndex + 1) % toolbarItems.length;
            else if (event.key === 'ArrowLeft') nextIndex = (currentIndex - 1 + toolbarItems.length) % toolbarItems.length;
            else if (event.key === 'Home') nextIndex = 0;
            else if (event.key === 'End') nextIndex = toolbarItems.length - 1;
            if (nextIndex !== -1) {
                event.preventDefault();
                toolbarItems[nextIndex].focus();
            }
        });
    }

    // ── Sticky Offsets Sync (prevents overlap at any viewport width) ───
    const studioRoot = document.querySelector<HTMLElement>('.cert-studio');
    const shellHeader = document.querySelector<HTMLElement>('.admin-shell-header');
    const studioTopbar = document.querySelector<HTMLElement>('.cert-studio-topbar');
    const syncStudioStickyOffsets = (): void => {
        if (!studioRoot) return;
        const shellH = shellHeader ? Math.round(shellHeader.getBoundingClientRect().height) : 65;
        const topbarH = studioTopbar ? Math.round(studioTopbar.getBoundingClientRect().height) : 58;
        studioRoot.style.setProperty('--cd-shell-h', `${shellH}px`);
        studioRoot.style.setProperty('--cd-topbar-h', `${topbarH}px`);
    };
    syncStudioStickyOffsets();
    if (typeof ResizeObserver !== 'undefined') {
        const offsetObserver = new ResizeObserver(syncStudioStickyOffsets);
        if (shellHeader) offsetObserver.observe(shellHeader);
        if (studioTopbar) offsetObserver.observe(studioTopbar);
    } else {
        window.addEventListener('resize', syncStudioStickyOffsets);
    }

    // ── Smart Guides, Tooltip, and Floating Quick Toolbar Overlays ─────
    const clearSnapGuides = (): void => {
        if (snapGuidesEl) snapGuidesEl.innerHTML = '';
    };

    const renderSnapGuides = (guides: SnapGuide[]): void => {
        if (!snapGuidesEl) return;
        snapGuidesEl.innerHTML = '';
        guides.forEach((g) => {
            const line = document.createElement('div');
            line.className = `cert-snap-line ${g.axis === 'v' ? 'is-vertical' : 'is-horizontal'}${g.isCenter ? ' is-center' : ' is-sibling'}`;
            if (g.axis === 'v') {
                line.style.left = `${(g.posPx / CANVAS_WIDTH) * 100}%`;
            } else {
                line.style.top = `${(g.posPx / CANVAS_HEIGHT) * 100}%`;
            }
            if (g.isCenter || g.label) {
                const tag = document.createElement('span');
                tag.className = 'cert-snap-tag';
                tag.textContent = g.label;
                line.appendChild(tag);
            }
            snapGuidesEl.appendChild(line);
        });
    };

    const hideDimensionTooltip = (): void => {
        if (dimTooltipEl) dimTooltipEl.hidden = true;
    };

    const showDimensionTooltip = (elem: HTMLElement, text: string): void => {
        if (!dimTooltipEl || !canvasStage) return;
        dimTooltipEl.textContent = text;
        dimTooltipEl.hidden = false;
        const stageRect = canvasStage.getBoundingClientRect();
        const elemRect = elem.getBoundingClientRect();
        const centerX = elemRect.left - stageRect.left + elemRect.width / 2;
        const belowY = elemRect.bottom - stageRect.top + 10;
        const aboveY = elemRect.top - stageRect.top - 34;
        const tipW = dimTooltipEl.offsetWidth || 120;
        const clampedX = Math.max(tipW / 2 + 8, Math.min(stageRect.width - tipW / 2 - 8, centerX));
        const finalY = belowY + 30 <= stageRect.height ? belowY : Math.max(8, aboveY);
        dimTooltipEl.style.left = `${clampedX}px`;
        dimTooltipEl.style.top = `${finalY}px`;
    };

    const hideQuickToolbar = (): void => {
        if (quickToolbarEl) quickToolbarEl.hidden = true;
    };

    let selectedElement: HTMLElement | null = null;
    let isInteracting = false;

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

    const updateRotateHandleFlip = (elem: HTMLElement): void => {
        const id = elem.dataset.id ?? '';
        if (id === 'background') return;
        const topPct = parseFloat(elem.style.top) || 50;
        const halfH = elem.offsetHeight / 2;
        const topPx = (topPct / 100) * CANVAS_HEIGHT - halfH;
        elem.classList.toggle('rotate-flip-bottom', topPx < 46);
    };

    const updateQuickToolbarPosition = (): void => {
        if (!quickToolbarEl || !canvasStage) return;
        if (!selectedElement || !isTextElement(selectedElement) || isInteracting || selectedElement.classList.contains('is-editing-text')) {
            quickToolbarEl.hidden = true;
            return;
        }
        quickToolbarEl.hidden = false;
        const stageRect = canvasStage.getBoundingClientRect();
        const elemRect = selectedElement.getBoundingClientRect();
        const barW = quickToolbarEl.offsetWidth || 340;
        const barH = quickToolbarEl.offsetHeight || 40;
        const centerX = elemRect.left - stageRect.left + elemRect.width / 2;
        const clampedX = Math.max(barW / 2 + 6, Math.min(stageRect.width - barW / 2 - 6, centerX));
        const belowY = elemRect.bottom - stageRect.top + 12;
        const aboveY = elemRect.top - stageRect.top - barH - 42;
        const topY = belowY + barH + 6 <= stageRect.height ? belowY : Math.max(8, aboveY);
        quickToolbarEl.style.left = `${clampedX}px`;
        quickToolbarEl.style.top = `${topY}px`;
    };

    // ── Viewport Scaling ───────────────────────────────────────────────
    const fitCanvasViewport = (): void => {
        if (!canvasContainer || !canvasStage || !canvasWrapper) return;
        const style = window.getComputedStyle(canvasContainer);
        const padX = (parseFloat(style.paddingLeft) || 0) + (parseFloat(style.paddingRight) || 0);
        const availableWidth = Math.max(260, canvasContainer.clientWidth - padX);
        canvasScale = Math.min(1, availableWidth / CANVAS_WIDTH);
        canvasWrapper.style.transform = `scale(${canvasScale})`;
        canvasStage.style.width = `${Math.round(CANVAS_WIDTH * canvasScale)}px`;
        canvasStage.style.height = `${Math.round(CANVAS_HEIGHT * canvasScale)}px`;
        if (zoomLabel) {
            zoomLabel.textContent = `${Math.round(canvasScale * 100)}%`;
        }
        updateQuickToolbarPosition();
    };
    fitCanvasViewport();
    if (canvasContainer && typeof ResizeObserver !== 'undefined') {
        new ResizeObserver(fitCanvasViewport).observe(canvasContainer);
    } else {
        window.addEventListener('resize', fitCanvasViewport);
    }

    // ── Dirty State & Save UI ──────────────────────────────────────────
    const saveButtons = Array.from(document.querySelectorAll<HTMLButtonElement>('[data-cert-save-btn]'));

    const syncDirtyIndicators = (): void => {
        if (dirtyBadge) {
            dirtyBadge.textContent = isDirty ? 'ยังไม่บันทึก' : 'บันทึกแล้ว';
            dirtyBadge.classList.toggle('is-dirty', isDirty);
        }
        saveButtons.forEach((btn) => {
            btn.classList.toggle('has-unsaved', isDirty);
        });
    };

    const markDirty = (): void => {
        if (!isDirty) {
            isDirty = true;
            syncDirtyIndicators();
        }
    };

    const syncUndoButton = (): void => {
        if (undoBtn) {
            undoBtn.setAttribute('aria-disabled', undoStack.length === 0 ? 'true' : 'false');
        }
    };

    const syncDeleteButton = (elem: HTMLElement | null): void => {
        if (!deleteBtn) return;
        const canDelete = Boolean(elem && (elem.dataset.id ?? '').startsWith('custom_'));
        deleteBtn.setAttribute('aria-disabled', canDelete ? 'false' : 'true');
        deleteBtn.title = canDelete
            ? 'ลบองค์ประกอบเพิ่มเติมที่เลือก'
            : 'เลือกข้อความหรือรูปภาพที่เพิ่มเข้ามาใหม่เพื่อลบ';
    };

    const captureCurrentSnapshot = (): string =>
        JSON.stringify({
            positions,
            fields: readSidebarFields(),
        } satisfies DesignerSnapshot);

    const pushRawUndoSnapshot = (snapshot: string): void => {
        if (undoStack.length && undoStack[undoStack.length - 1] === snapshot) return;
        undoStack.push(snapshot);
        if (undoStack.length > MAX_UNDO) undoStack.shift();
        syncUndoButton();
    };

    const pushUndoSnapshot = (): void => {
        pushRawUndoSnapshot(captureCurrentSnapshot());
    };

    settingsForm?.addEventListener('submit', (event) => {
        if (isSubmitting) {
            event.preventDefault();
            return;
        }
        positionsInput.value = JSON.stringify(positions);
        isDirty = false;
        isSubmitting = true;
        syncDirtyIndicators();
        saveButtons.forEach((btn) => {
            btn.disabled = true;
            const label = btn.querySelector('span');
            if (label) label.textContent = 'กำลังบันทึก...';
        });
    });

    settingsForm?.addEventListener('input', () => {
        markDirty();
    });
    settingsForm?.addEventListener('change', () => {
        markDirty();
    });

    copyLayoutForm?.addEventListener('submit', (event) => {
        const select = document.getElementById('layout_source_course_id') as HTMLSelectElement | null;
        if (!select || !select.value) {
            event.preventDefault();
            window.alert('กรุณาเลือกหลักสูตรต้นแบบก่อน');
            select?.focus();
            return;
        }
        if (!window.confirm('นำตำแหน่งจากหลักสูตรต้นแบบมาใช้แทนตำแหน่งปัจจุบันหรือไม่?')) {
            event.preventDefault();
            return;
        }
        isDirty = false;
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

    let interactionType: 'drag' | 'resize' | 'rotate' | null = null;
    let activeHandle: string | null = null;
    let hasMovedDuringInteraction = false;
    let interactionStartSnapshot: string | null = null;

    let startPointerX = 0;
    let startPointerY = 0;
    let startElemX = 0;
    let startElemY = 0;
    let startElemW = 0;
    let startElemH = 0;
    let startFontSize = 16;
    let startRotation = 0;
    let startImageAspectRatio = 1;

    const saveAllPositions = (dirty = true): void => {
        positionsInput.value = JSON.stringify(positions);
        if (dirty) markDirty();
    };

    const rgbToHex = (rgb: string): string | null => {
        const result = rgb.match(/\d+/g);
        if (!result || result.length < 3) return null;
        return '#' + ((1 << 24) + (parseInt(result[0], 10) << 16) + (parseInt(result[1], 10) << 8) + parseInt(result[2], 10)).toString(16).slice(1);
    };

    const appendHandlesToElement = (elem: HTMLElement, id: string, allowSideWidth = false): void => {
        (['tl', 'tr', 'bl', 'br'] as const).forEach((dir) => {
            const h = document.createElement('div');
            h.className = `resize-handle handle-${dir}`;
            h.dataset.handle = dir;
            h.title = 'ลากมุมเพื่อย่อ-ขยายแบบคงอัตราส่วน';
            elem.appendChild(h);
        });
        if (allowSideWidth) {
            (['left', 'right'] as const).forEach((side) => {
                const s = document.createElement('div');
                s.className = `resize-handle side-resize-handle handle-${side}`;
                s.dataset.handle = side;
                s.title = side === 'left' ? 'ลากเพื่อปรับความกว้างกล่องด้านซ้าย' : 'ลากเพื่อปรับความกว้างกล่องด้านขวา';
                elem.appendChild(s);
            });
        }
        const rot = document.createElement('div');
        rot.className = 'rotate-handle';
        rot.dataset.handle = 'rotate';
        rot.title = 'ลากเพื่อหมุน (กด Shift ค้างเพื่อล็อกทีละ 15°)';
        rot.innerHTML = '<svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M21 12a9 9 0 1 1-2.64-6.36L21 8"/><path d="M21 3v5h-5"/></svg>';
        elem.appendChild(rot);
        const del = document.createElement('button');
        del.type = 'button';
        del.className = 'delete-badge';
        del.dataset.deleteElement = id;
        del.setAttribute('aria-label', 'ลบองค์ประกอบนี้');
        del.textContent = '×';
        elem.appendChild(del);
    };

    // ── Text Measurement & Mode Engine (Wrap / Proportional / Squeeze / Auto-Fit) ──
    const getHorizontalPadding = (elem: HTMLElement): number => {
        const cs = window.getComputedStyle(elem);
        return (parseFloat(cs.paddingLeft) || 0) + (parseFloat(cs.paddingRight) || 0);
    };

    const getVerticalPadding = (elem: HTMLElement): number => {
        const cs = window.getComputedStyle(elem);
        return (parseFloat(cs.paddingTop) || 0) + (parseFloat(cs.paddingBottom) || 0);
    };

    const getElementDisplayedText = (elem: HTMLElement): string => {
        const span = elem.querySelector<HTMLElement>('.editable-content') ?? elem.querySelector<HTMLElement>('span');
        return (span ? span.textContent : elem.textContent) ?? '';
    };

    const measureNaturalLongestLine = (elem: HTMLElement, fontSizePx: number, letterSpacingPx = 0): number => {
        const cs = window.getComputedStyle(elem);
        const text = getElementDisplayedText(elem);
        const lines = text.split('\n');
        measureLineEl.style.fontFamily = cs.fontFamily;
        measureLineEl.style.fontWeight = cs.fontWeight;
        measureLineEl.style.fontSize = `${fontSizePx}px`;
        measureLineEl.style.lineHeight = cs.lineHeight;
        measureLineEl.style.letterSpacing = letterSpacingPx !== 0 ? `${letterSpacingPx}px` : 'normal';
        let maxW = 0;
        for (const line of lines) {
            measureLineEl.textContent = line || ' ';
            const w = measureLineEl.getBoundingClientRect().width;
            if (w > maxW) maxW = w;
        }
        return maxW;
    };

    const measureWrappedBox = (elem: HTMLElement, fontSizePx: number, innerWidthPx: number): { scrollWidth: number; scrollHeight: number } => {
        const cs = window.getComputedStyle(elem);
        measureBlockEl.style.fontFamily = cs.fontFamily;
        measureBlockEl.style.fontWeight = cs.fontWeight;
        measureBlockEl.style.fontSize = `${fontSizePx}px`;
        measureBlockEl.style.lineHeight = cs.lineHeight;
        measureBlockEl.style.width = `${innerWidthPx}px`;
        measureBlockEl.textContent = getElementDisplayedText(elem);
        return {
            scrollWidth: measureBlockEl.scrollWidth,
            scrollHeight: measureBlockEl.scrollHeight,
        };
    };

    const syncTextModeButtons = (mode: TextResizeMode): void => {
        document.querySelectorAll<HTMLButtonElement>('[data-text-mode-btn]').forEach((btn) => {
            btn.setAttribute('aria-pressed', btn.dataset.textModeBtn === mode ? 'true' : 'false');
        });
        if (textModeHintEl) {
            textModeHintEl.textContent = TEXT_MODE_HINTS[mode];
        }
    };

    const syncTextWidthUi = (widthPx: number): void => {
        const rounded = Math.round(widthPx);
        const range = document.getElementById('elem-text-width') as HTMLInputElement | null;
        const num = document.getElementById('elem-text-width-num') as HTMLInputElement | null;
        if (range) range.value = String(Math.max(MIN_TEXT_WIDTH, Math.min(MAX_TEXT_WIDTH, rounded)));
        if (num && document.activeElement !== num) num.value = String(rounded);
    };

    const syncSizeUi = (val: number): void => {
        const rounded = Math.round(val);
        const elemSize = document.getElementById('elem-size') as HTMLInputElement | null;
        const elemSizeNum = document.getElementById('elem-size-num') as HTMLInputElement | null;
        const elemSizeVal = document.getElementById('elem-size-val');
        if (elemSize) elemSize.value = String(rounded);
        if (elemSizeNum && document.activeElement !== elemSizeNum) elemSizeNum.value = String(rounded);
        if (elemSizeVal) elemSizeVal.textContent = `${rounded}px`;
    };

    const applyTextModeLayout = (elem: HTMLElement, options: { save?: boolean; preserveAutoFitTargetH?: number } = {}): void => {
        if (!isTextElement(elem)) return;
        const id = elem.dataset.id ?? '';
        if (!id) return;
        if (!positions[id]) positions[id] = { x: 50, y: 50 };
        const state = positions[id];
        const mode = getTextMode(id);
        elem.dataset.textMode = mode;

        const span = elem.querySelector<HTMLElement>('.editable-content') ?? elem.querySelector<HTMLElement>('span');
        if (!span) return;

        const align = state.textAlign ?? elem.style.textAlign ?? 'center';
        const originX = align === 'left' ? 'left' : (align === 'right' ? 'right' : 'center');
        const boxW = typeof state.w === 'number' && state.w > 0 ? state.w : elem.offsetWidth;
        const availW = Math.max(24, boxW - getHorizontalPadding(elem));

        if (mode === 'squeeze') {
            const currentFs = state.fontSize ?? (parseFloat(window.getComputedStyle(elem).fontSize) || 18);
            const rawNaturalW = measureNaturalLongestLine(elem, currentFs, 0);
            let letterSpacing = 0;
            let scaleX = 1;
            if (rawNaturalW > availW) {
                const preliminaryRatio = availW / rawNaturalW;
                // Gentle Thai-safe tracking reduction before horizontal scaleX so vowels & tone marks never collide
                if (preliminaryRatio < 0.92) {
                    letterSpacing = -0.35;
                }
                const naturalW = measureNaturalLongestLine(elem, currentFs, letterSpacing);
                scaleX = round3(Math.max(0.45, Math.min(1, availW / Math.max(1, naturalW))));
            }
            span.style.whiteSpace = 'pre';
            span.style.width = 'auto';
            span.style.letterSpacing = letterSpacing !== 0 ? `${letterSpacing}px` : '';
            if (scaleX < 0.999) {
                span.style.transform = `scaleX(${scaleX})`;
                span.style.transformOrigin = `${originX} center`;
                state.scaleX = scaleX;
            } else {
                span.style.transform = '';
                span.style.transformOrigin = '';
                state.scaleX = null;
            }
            state.letterSpacing = letterSpacing !== 0 ? letterSpacing : null;
        } else {
            // Clear squeeze transforms for wrap / proportional / autofit
            span.style.transform = '';
            span.style.transformOrigin = '';
            span.style.letterSpacing = '';
            span.style.whiteSpace = 'pre-wrap';
            span.style.width = typeof state.w === 'number' && state.w > 0 ? '100%' : '';
            state.scaleX = null;
            state.letterSpacing = null;

            if (mode === 'autofit') {
                const currentFs = state.fontSize ?? (parseFloat(window.getComputedStyle(elem).fontSize) || 18);
                const maxFs = Math.max(MIN_FONT_SIZE, Math.min(MAX_FONT_SIZE, Math.round(state.baseFontSize ?? currentFs)));
                state.baseFontSize = maxFs;

                const text = getElementDisplayedText(elem);
                const longestExplicitLineChars = text.split('\n').reduce((acc, l) => Math.max(acc, l.length), 0);
                const isWrappingParagraph = id === 'body' || (text.indexOf('\n') === -1 && longestExplicitLineChars > 68);

                let fittedFs = maxFs;
                if (isWrappingParagraph) {
                    const targetH = Math.max(
                        40,
                        (options.preserveAutoFitTargetH ?? (state.h && state.h > 30 ? state.h : elem.offsetHeight)) - getVerticalPadding(elem)
                    );
                    let lo = MIN_FONT_SIZE;
                    let hi = maxFs;
                    fittedFs = lo;
                    while (lo <= hi) {
                        const mid = Math.floor((lo + hi) / 2);
                        const box = measureWrappedBox(elem, mid, availW);
                        if (box.scrollWidth <= availW + 2 && box.scrollHeight <= targetH + 4) {
                            fittedFs = mid;
                            lo = mid + 1;
                        } else {
                            hi = mid - 1;
                        }
                    }
                } else {
                    let lo = MIN_FONT_SIZE;
                    let hi = maxFs;
                    fittedFs = lo;
                    while (lo <= hi) {
                        const mid = Math.floor((lo + hi) / 2);
                        const naturalW = measureNaturalLongestLine(elem, mid, 0);
                        if (naturalW <= availW + 1) {
                            fittedFs = mid;
                            lo = mid + 1;
                        } else {
                            hi = mid - 1;
                        }
                    }
                }

                elem.style.fontSize = `${fittedFs}px`;
                state.fontSize = fittedFs;
                if (selectedElement === elem) {
                    syncSizeUi(fittedFs);
                }
            }
        }

        if (options.save !== false) {
            saveAllPositions();
        }
    };

    const setElementTextMode = (elem: HTMLElement, mode: TextResizeMode): void => {
        if (!isTextElement(elem)) return;
        const id = elem.dataset.id ?? '';
        if (!id) return;
        pushUndoSnapshot();
        if (!positions[id]) positions[id] = { x: 50, y: 50 };
        const state = positions[id];
        const currentFs = state.fontSize ?? Math.round(parseFloat(window.getComputedStyle(elem).fontSize) || 18);
        const currentW = Math.max(MIN_TEXT_WIDTH, Math.min(MAX_TEXT_WIDTH, Math.round(state.w ?? elem.offsetWidth)));
        const currentH = elem.offsetHeight;

        state.textMode = mode;
        // Ensure explicit width is captured so side handles & squeeze/autofit work consistently
        if (!state.w) {
            state.w = currentW;
            elem.style.width = `${currentW}px`;
        }
        if (mode === 'autofit') {
            state.baseFontSize = state.baseFontSize ?? currentFs;
        } else if (state.baseFontSize && mode !== 'proportional') {
            // Restore original base font size cleanly when leaving Auto-Fit
            elem.style.fontSize = `${state.baseFontSize}px`;
            state.fontSize = state.baseFontSize;
            state.baseFontSize = null;
            if (selectedElement === elem) syncSizeUi(state.fontSize);
        }

        applyTextModeLayout(elem, { save: true, preserveAutoFitTargetH: currentH });
        syncTextModeButtons(mode);
        syncTextWidthUi(state.w ?? elem.offsetWidth);
        updateQuickToolbarPosition();
        const modeLabels: Record<TextResizeMode, string> = {
            wrap: 'ตัดคำอัตโนมัติ',
            proportional: 'ล็อกอัตราส่วน 1:1',
            squeeze: 'บีบอัดตัวอักษร',
            autofit: 'Auto-Fit',
        };
        announce(`เปลี่ยนโหมดข้อความเป็น ${modeLabels[mode]} แล้ว`);
    };

    // ── Smart Snapping Engine (Center Magenta + Sibling Cyan) ──────────
    const computeSmartSnap = (
        elem: HTMLElement,
        candidateCenterX: number,
        candidateCenterY: number,
        disableSnap: boolean
    ): { cx: number; cy: number; guides: SnapGuide[]; snapTag: string } => {
        if (disableSnap || elem.dataset.id === 'background') {
            return { cx: candidateCenterX, cy: candidateCenterY, guides: [], snapTag: '' };
        }

        const hw = elem.offsetWidth / 2;
        const hh = elem.offsetHeight / 2;

        type Target = { pos: number; isCenter: boolean; label: string };
        const xTargets: Target[] = [{ pos: CANVAS_WIDTH / 2, isCenter: true, label: 'กึ่งกลาง X' }];
        const yTargets: Target[] = [{ pos: CANVAS_HEIGHT / 2, isCenter: true, label: 'กึ่งกลาง Y' }];

        preview.querySelectorAll<HTMLElement>('.interactive-element').forEach((other) => {
            if (other === elem || other.dataset.id === 'background' || other.style.display === 'none') return;
            const ox = ((parseFloat(other.style.left) || 50) / 100) * CANVAS_WIDTH;
            const oy = ((parseFloat(other.style.top) || 50) / 100) * CANVAS_HEIGHT;
            const ohw = other.offsetWidth / 2;
            const ohh = other.offsetHeight / 2;
            xTargets.push(
                { pos: ox, isCenter: false, label: 'ตรงกลางแนวตั้ง' },
                { pos: ox - ohw, isCenter: false, label: 'ชิดซ้าย' },
                { pos: ox + ohw, isCenter: false, label: 'ชิดขวา' }
            );
            yTargets.push(
                { pos: oy, isCenter: false, label: 'ตรงกลางแนวนอน' },
                { pos: oy - ohh, isCenter: false, label: 'ชิดบน' },
                { pos: oy + ohh, isCenter: false, label: 'ชิดล่าง' }
            );
        });

        let snappedX = candidateCenterX;
        let bestDx = SNAP_THRESHOLD_PX + 1;
        let guideX: SnapGuide | null = null;
        const xPoints = [
            { offset: 0, priority: 0 },
            { offset: -hw, priority: 1 },
            { offset: hw, priority: 1 },
        ];
        for (const t of xTargets) {
            for (const p of xPoints) {
                if (t.isCenter && p.offset !== 0) continue; // Center canvas guide snaps element center
                const diff = Math.abs(candidateCenterX + p.offset - t.pos);
                const weighted = diff + (t.isCenter ? 0 : 0.8) + p.priority * 0.4;
                if (diff <= SNAP_THRESHOLD_PX && weighted < bestDx) {
                    bestDx = weighted;
                    snappedX = t.pos - p.offset;
                    guideX = { axis: 'v', posPx: t.pos, isCenter: t.isCenter, label: t.label };
                }
            }
        }

        let snappedY = candidateCenterY;
        let bestDy = SNAP_THRESHOLD_PX + 1;
        let guideY: SnapGuide | null = null;
        const yPoints = [
            { offset: 0, priority: 0 },
            { offset: -hh, priority: 1 },
            { offset: hh, priority: 1 },
        ];
        for (const t of yTargets) {
            for (const p of yPoints) {
                if (t.isCenter && p.offset !== 0) continue;
                const diff = Math.abs(candidateCenterY + p.offset - t.pos);
                const weighted = diff + (t.isCenter ? 0 : 0.8) + p.priority * 0.4;
                if (diff <= SNAP_THRESHOLD_PX && weighted < bestDy) {
                    bestDy = weighted;
                    snappedY = t.pos - p.offset;
                    guideY = { axis: 'h', posPx: t.pos, isCenter: t.isCenter, label: t.label };
                }
            }
        }

        const guides: SnapGuide[] = [];
        if (guideX) guides.push(guideX);
        if (guideY) guides.push(guideY);
        const snapTag = guideX?.isCenter && guideY?.isCenter
            ? ' · กึ่งกลางแผ่น'
            : (guideX ? ` · ${guideX.label}` : (guideY ? ` · ${guideY.label}` : ''));

        return { cx: snappedX, cy: snappedY, guides, snapTag };
    };

    // ── Quick Layer Selector Chips ─────────────────────────────────────
    const renderLayerChips = (): void => {
        if (!layerChipsContainer) return;
        const elements = Array.from(preview.querySelectorAll<HTMLElement>('.interactive-element'));
        layerChipsContainer.innerHTML = '';
        elements.forEach((elem) => {
            if (elem.style.display === 'none') return;
            const id = elem.dataset.id ?? '';
            if (!id) return;
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'cd-layer-chip';
            btn.dataset.layerId = id;
            btn.setAttribute('aria-pressed', selectedElement === elem ? 'true' : 'false');
            btn.textContent = getElementLabel(elem);
            btn.addEventListener('click', () => {
                selectElement(elem, false);
                announce(`เลือก${getElementLabel(elem)}แล้ว`);
            });
            layerChipsContainer.appendChild(btn);
        });
    };

    const syncLayerChipSelection = (): void => {
        if (!layerChipsContainer) return;
        const activeId = selectedElement?.dataset.id ?? '';
        layerChipsContainer.querySelectorAll<HTMLButtonElement>('[data-layer-id]').forEach((btn) => {
            btn.setAttribute('aria-pressed', btn.dataset.layerId === activeId ? 'true' : 'false');
        });
    };

    const createCustomDomElement = (id: string, st: PositionEntry): HTMLElement | null => {
        if (id.startsWith('custom_text_')) {
            const elem = document.createElement('div');
            elem.className = 'certificate-element interactive-element certificate-text-item cert-custom-text';
            elem.dataset.id = id;
            elem.dataset.textMode = st.textMode ?? 'wrap';
            elem.tabIndex = 0;
            elem.setAttribute('role', 'group');
            elem.setAttribute('aria-label', 'เลือกและปรับตำแหน่ง ข้อความเพิ่มเติม (ใช้ปุ่มลูกศรเพื่อขยับ)');
            elem.style.left = `${st.x ?? 50}%`;
            elem.style.top = `${st.y ?? 50}%`;
            if (typeof st.w === 'number' && st.w > 0) elem.style.width = `${st.w}px`;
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
            appendHandlesToElement(elem, id, true);
            preview.appendChild(elem);
            initElementEvents(elem);
            applyTextModeLayout(elem, { save: false });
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
            appendHandlesToElement(elem, id, false);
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
        });
    };

    const syncBgHeightUi = (val: number): void => {
        const rounded = Math.round(val);
        const bgH = document.getElementById('elem-background-height') as HTMLInputElement | null;
        const bgHNum = document.getElementById('elem-background-height-num') as HTMLInputElement | null;
        const bgHVal = document.getElementById('elem-background-height-val');
        if (bgH) bgH.value = String(rounded);
        if (bgHNum && document.activeElement !== bgHNum) bgHNum.value = String(rounded);
        if (bgHVal) bgHVal.textContent = `${rounded}px`;
    };

    const syncRotateUi = (deg: number): void => {
        const normalized = Math.round(deg);
        const rotRange = document.getElementById('elem-rotate') as HTMLInputElement | null;
        const rotNum = document.getElementById('elem-rotate-num') as HTMLInputElement | null;
        const rotVal = document.getElementById('elem-rotate-val');
        if (rotRange) rotRange.value = String(((normalized % 360) + 360) % 360);
        if (rotNum && document.activeElement !== rotNum) rotNum.value = String(normalized);
        if (rotVal) rotVal.textContent = `${normalized}°`;
    };

    const syncPositionInputs = (x: number, y: number): void => {
        const elemXInput = document.getElementById('elem-x') as HTMLInputElement | null;
        const elemYInput = document.getElementById('elem-y') as HTMLInputElement | null;
        if (elemXInput && document.activeElement !== elemXInput) elemXInput.value = String(round2(x));
        if (elemYInput && document.activeElement !== elemYInput) elemYInput.value = String(round2(y));
    };

    const hideInspector = (): void => {
        document.getElementById('inspector-empty')?.classList.remove('hidden');
        document.getElementById('inspector-controls')?.classList.add('hidden');
        if (selectedNameBadge) {
            selectedNameBadge.hidden = true;
            selectedNameBadge.textContent = '';
        }
    };

    const showInspector = (elem: HTMLElement): void => {
        const id = elem.dataset.id ?? '';
        const state: PositionEntry = positions[id] ?? { x: 50, y: 50, rotate: 0 };

        document.getElementById('inspector-empty')?.classList.add('hidden');
        document.getElementById('inspector-controls')?.classList.remove('hidden');
        if (selectedNameBadge) {
            selectedNameBadge.textContent = getElementLabel(elem);
            selectedNameBadge.hidden = false;
        }

        const elemText = document.getElementById('elem-text') as HTMLTextAreaElement | HTMLInputElement | null;
        const elemSize = document.getElementById('elem-size') as HTMLInputElement | null;
        const elemSizeNum = document.getElementById('elem-size-num') as HTMLInputElement | null;
        const elemColor = document.getElementById('elem-color') as HTMLInputElement | null;
        const elemColorHex = document.getElementById('elem-color-hex') as HTMLInputElement | null;
        const elemFont = document.getElementById('elem-font') as HTMLSelectElement | null;
        const elemWeight = document.getElementById('elem-weight') as HTMLSelectElement | null;
        const sizeLabel = document.getElementById('size-label');

        if (isTextElement(elem)) {
            document.getElementById('control-background-height-group')?.classList.add('hidden');
            fitBgBtn?.classList.add('hidden');
            document.getElementById('control-text-group')?.classList.remove('hidden');
            document.getElementById('control-text-mode-group')?.classList.remove('hidden');
            document.getElementById('control-text-width-group')?.classList.remove('hidden');
            document.getElementById('control-color-group')?.classList.remove('hidden');
            document.getElementById('control-font-group')?.classList.remove('hidden');
            document.getElementById('control-weight-group')?.classList.remove('hidden');
            document.getElementById('control-align-group')?.classList.remove('hidden');
            if (sizeLabel) sizeLabel.textContent = 'ขนาดตัวอักษร';

            const editableTextSpan = elem.querySelector<HTMLElement>('.editable-content') ?? elem.querySelector<HTMLElement>('span');
            if (elemText) {
                if (id === 'body') {
                    const bodyField = getFieldInput('body_text');
                    elemText.value = bodyField ? bodyField.value : (editableTextSpan?.dataset.templateText ?? editableTextSpan?.innerText.trim() ?? '');
                } else {
                    elemText.value = editableTextSpan ? editableTextSpan.innerText.trim() : elem.innerText.trim();
                }
            }

            syncTextModeButtons(getTextMode(id));
            syncTextWidthUi(state.w ?? elem.offsetWidth);

            const currentFS = parseFloat(window.getComputedStyle(elem).fontSize) || 16;
            const fsVal = state.fontSize ?? Math.round(currentFS);
            if (elemSize) {
                elemSize.min = String(MIN_FONT_SIZE);
                elemSize.max = '120';
            }
            if (elemSizeNum) {
                elemSizeNum.min = String(MIN_FONT_SIZE);
                elemSizeNum.max = String(MAX_FONT_SIZE);
            }
            syncSizeUi(fsVal);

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
            document.getElementById('control-text-mode-group')?.classList.add('hidden');
            document.getElementById('control-text-width-group')?.classList.add('hidden');
            document.getElementById('control-color-group')?.classList.add('hidden');
            document.getElementById('control-font-group')?.classList.add('hidden');
            document.getElementById('control-weight-group')?.classList.add('hidden');
            document.getElementById('control-align-group')?.classList.add('hidden');
            if (sizeLabel) sizeLabel.textContent = id === 'background' ? 'ความกว้างรูปพื้นหลัง' : 'ขนาดรูปภาพ (กว้าง)';

            const currentW = elem.offsetWidth;
            if (elemSize) {
                elemSize.min = '10';
                elemSize.max = String(MAX_IMAGE_WIDTH);
            }
            if (elemSizeNum) {
                elemSizeNum.min = '10';
                elemSizeNum.max = String(MAX_IMAGE_WIDTH);
            }
            syncSizeUi(state.w ?? currentW);

            const backgroundHeightGroup = document.getElementById('control-background-height-group');
            const bgHeightInput = document.getElementById('elem-background-height') as HTMLInputElement | null;
            if (id === 'background') {
                const currentH = elem.offsetHeight;
                backgroundHeightGroup?.classList.remove('hidden');
                fitBgBtn?.classList.remove('hidden');
                if (bgHeightInput) bgHeightInput.max = String(MAX_IMAGE_HEIGHT);
                syncBgHeightUi(state.h ?? currentH);
            } else {
                backgroundHeightGroup?.classList.add('hidden');
                fitBgBtn?.classList.add('hidden');
            }
        }

        syncRotateUi(state.rotate ?? 0);
        const curX = typeof state.x === 'number' ? state.x : (parseFloat(elem.style.left) || 50);
        const curY = typeof state.y === 'number' ? state.y : (parseFloat(elem.style.top) || 50);
        syncPositionInputs(curX, curY);
    };

    const selectElement = (elem: HTMLElement | null, switchToInspector = true): void => {
        if (selectedElement) {
            selectedElement.classList.remove('selected-active', 'is-editing-text');
        }
        selectedElement = elem;
        if (elem) {
            elem.classList.add('selected-active');
            updateRotateHandleFlip(elem);
            if (switchToInspector) activateTab('tab-inspector');
            showInspector(elem);
        } else {
            hideInspector();
        }
        syncDeleteButton(elem);
        syncLayerChipSelection();
        updateQuickToolbarPosition();
    };

    const applyPositionsToDom = (fields?: Record<string, string>): void => {
        preview.querySelectorAll<HTMLElement>('[data-id^="custom_"]').forEach((elem) => {
            const id = elem.dataset.id ?? '';
            if (id && !Object.prototype.hasOwnProperty.call(positions, id)) {
                elem.remove();
            }
        });

        if (fields) {
            SYNC_FIELD_IDS.forEach((fid) => {
                const input = getFieldInput(fid);
                if (input && typeof fields[fid] === 'string') {
                    input.value = fields[fid];
                }
            });
        }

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
            else if (isTextElement(elem)) elem.style.width = '';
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
            if (isTextElement(elem)) {
                applyTextModeLayout(elem, { save: false });
            }
        });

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
                    if (elem && isTextElement(elem)) applyTextModeLayout(elem, { save: false });
                }
            });
        }

        renderLayerChips();
        if (selectedElement && preview.contains(selectedElement)) {
            showInspector(selectedElement);
            syncDeleteButton(selectedElement);
            syncLayerChipSelection();
            updateQuickToolbarPosition();
        } else {
            selectElement(null, false);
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
            announce('เลิกทำการแก้ไขล่าสุดแล้ว');
        } catch {
            // ignore malformed snapshot
        }
    };

    // Global keyboard shortcuts: Ctrl+Z (Undo) & Ctrl+S / Cmd+S (Save)
    document.addEventListener('keydown', (event) => {
        const mod = event.metaKey || event.ctrlKey;
        if (mod && !event.shiftKey && event.key.toLowerCase() === 's') {
            event.preventDefault();
            if (settingsForm && !isSubmitting) {
                if (typeof settingsForm.requestSubmit === 'function') {
                    settingsForm.requestSubmit();
                } else {
                    settingsForm.submit();
                }
            }
            return;
        }
        if (mod && !event.shiftKey && event.key.toLowerCase() === 'z') {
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
        positions[id].x = round2(clampPercent(x));
        positions[id].y = round2(clampPercent(y));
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
        const safeWidth = Math.max(10, Math.min(MAX_IMAGE_WIDTH, Math.round(width)));
        const ratio = aspectRatio || getImageAspectRatio(elem);
        const safeHeight = Math.max(10, Math.round(safeWidth / (ratio || 1)));
        elem.style.width = `${safeWidth}px`;
        elem.style.height = `${safeHeight}px`;
        return { width: safeWidth, height: safeHeight };
    };

    const resizeBackgroundElement = (elem: HTMLElement, width: number, height: number): { width: number; height: number } => {
        const safeWidth = Math.max(10, Math.min(MAX_IMAGE_WIDTH, Math.round(width)));
        const safeHeight = Math.max(10, Math.min(MAX_IMAGE_HEIGHT, Math.round(height)));
        elem.style.width = `${safeWidth}px`;
        elem.style.height = `${safeHeight}px`;
        return { width: safeWidth, height: safeHeight };
    };

    const applySizeChange = (rawVal: number): void => {
        if (!selectedElement || Number.isNaN(rawVal)) return;
        const id = selectedElement.dataset.id ?? '';
        if (isTextElement(selectedElement)) {
            const val = Math.max(MIN_FONT_SIZE, Math.min(MAX_FONT_SIZE, Math.round(rawVal)));
            selectedElement.style.fontSize = `${val}px`;
            if (!positions[id]) positions[id] = { x: 50, y: 50 };
            positions[id].fontSize = val;
            if (getTextMode(id) === 'autofit') {
                positions[id].baseFontSize = val;
            }
            syncSizeUi(val);
            applyTextModeLayout(selectedElement, { save: true });
            updateQuickToolbarPosition();
            return;
        } else if (id === 'background') {
            const state = positions.background ?? { x: 50, y: 50 };
            const size = resizeBackgroundElement(selectedElement, rawVal, state.h ?? selectedElement.offsetHeight);
            positions.background = { ...state, w: size.width, h: size.height };
            syncSizeUi(size.width);
        } else {
            const size = resizeImageElement(selectedElement, rawVal);
            if (!positions[id]) positions[id] = { x: 50, y: 50 };
            positions[id].w = size.width;
            positions[id].h = size.height;
            syncSizeUi(size.width);
        }
        saveAllPositions();
    };

    const applyTextWidthChange = (rawVal: number): void => {
        if (!selectedElement || !isTextElement(selectedElement) || Number.isNaN(rawVal)) return;
        const id = selectedElement.dataset.id ?? '';
        const newW = Math.max(MIN_TEXT_WIDTH, Math.min(MAX_TEXT_WIDTH, Math.round(rawVal)));
        if (!positions[id]) positions[id] = { x: 50, y: 50 };
        const prevW = positions[id].w ?? selectedElement.offsetWidth;
        const mode = getTextMode(id);

        selectedElement.style.width = `${newW}px`;
        positions[id].w = newW;

        if (mode === 'proportional' && prevW > 0) {
            const curFs = positions[id].fontSize ?? (parseFloat(window.getComputedStyle(selectedElement).fontSize) || 18);
            const scaledFs = Math.max(MIN_FONT_SIZE, Math.min(MAX_FONT_SIZE, Math.round(curFs * (newW / prevW))));
            selectedElement.style.fontSize = `${scaledFs}px`;
            positions[id].fontSize = scaledFs;
            syncSizeUi(scaledFs);
        }

        syncTextWidthUi(newW);
        applyTextModeLayout(selectedElement, { save: true });
        updateQuickToolbarPosition();
    };

    const applyBackgroundHeightChange = (rawVal: number): void => {
        if (!selectedElement || selectedElement.dataset.id !== 'background' || Number.isNaN(rawVal)) return;
        const height = Math.max(10, Math.min(MAX_IMAGE_HEIGHT, Math.round(rawVal)));
        const state = positions.background ?? { x: 50, y: 50, w: selectedElement.offsetWidth };
        selectedElement.style.height = `${height}px`;
        positions.background = { ...state, h: height };
        syncBgHeightUi(height);
        saveAllPositions();
    };

    const applyRotateChange = (rawVal: number): void => {
        if (!selectedElement || Number.isNaN(rawVal)) return;
        const val = Math.max(-360, Math.min(360, Math.round(rawVal)));
        const id = selectedElement.dataset.id ?? '';
        if (!positions[id]) positions[id] = { x: 50, y: 50 };
        positions[id].rotate = val;
        selectedElement.style.transform = `translate(-50%, -50%) rotate(${val}deg)`;
        syncRotateUi(val);
        saveAllPositions();
        updateQuickToolbarPosition();
    };

    const applyColorChange = (color: string): void => {
        if (!selectedElement) return;
        const picker = document.getElementById('elem-color') as HTMLInputElement | null;
        const hexInput = document.getElementById('elem-color-hex') as HTMLInputElement | null;
        if (picker) picker.value = color;
        if (hexInput && document.activeElement !== hexInput) hexInput.value = color;
        selectedElement.style.color = color;
        const id = selectedElement.dataset.id ?? '';
        if (!positions[id]) positions[id] = { x: 50, y: 50 };
        positions[id].color = color;
        saveAllPositions();
    };

    // ── Inspector Control Listeners ────────────────────────────────────
    const bindUndoOnInteract = (el: HTMLElement | null): void => {
        if (!el) return;
        let pendingSnapshot: string | null = null;
        const arm = (): void => {
            pendingSnapshot = captureCurrentSnapshot();
        };
        const commit = (): void => {
            if (pendingSnapshot !== null) {
                pushRawUndoSnapshot(pendingSnapshot);
                pendingSnapshot = null;
            }
        };
        el.addEventListener('pointerdown', arm);
        el.addEventListener('focus', arm);
        el.addEventListener('input', commit);
        el.addEventListener('change', commit);
        el.addEventListener('blur', () => { pendingSnapshot = null; });
    };

    const elemTextEl = document.getElementById('elem-text');
    bindUndoOnInteract(elemTextEl);
    elemTextEl?.addEventListener('input', (e) => {
        if (!selectedElement) return;
        const rawText = (e.target as HTMLTextAreaElement | HTMLInputElement).value;
        const targetSpan = selectedElement.querySelector<HTMLElement>('.editable-content')
            ?? selectedElement.querySelector<HTMLElement>('span')
            ?? selectedElement;
        const id = selectedElement.dataset.id ?? '';
        if (!positions[id]) positions[id] = { x: 50, y: 50 };

        if (id === 'body') {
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
            if (id.startsWith('custom_text_')) {
                renderLayerChips();
                if (selectedNameBadge) selectedNameBadge.textContent = getElementLabel(selectedElement);
            }
        }
        applyTextModeLayout(selectedElement, { save: true });
        updateQuickToolbarPosition();
    });

    const elemTextWidthRange = document.getElementById('elem-text-width');
    const elemTextWidthNum = document.getElementById('elem-text-width-num');
    bindUndoOnInteract(elemTextWidthRange);
    bindUndoOnInteract(elemTextWidthNum);
    elemTextWidthRange?.addEventListener('input', (e) => applyTextWidthChange(parseFloat((e.target as HTMLInputElement).value)));
    elemTextWidthNum?.addEventListener('input', (e) => applyTextWidthChange(parseFloat((e.target as HTMLInputElement).value)));

    const elemSizeRange = document.getElementById('elem-size');
    const elemSizeNum = document.getElementById('elem-size-num');
    bindUndoOnInteract(elemSizeRange);
    bindUndoOnInteract(elemSizeNum);
    elemSizeRange?.addEventListener('input', (e) => applySizeChange(parseFloat((e.target as HTMLInputElement).value)));
    elemSizeNum?.addEventListener('input', (e) => applySizeChange(parseFloat((e.target as HTMLInputElement).value)));

    const bgHeightRange = document.getElementById('elem-background-height');
    const bgHeightNum = document.getElementById('elem-background-height-num');
    bindUndoOnInteract(bgHeightRange);
    bindUndoOnInteract(bgHeightNum);
    bgHeightRange?.addEventListener('input', (e) => applyBackgroundHeightChange(parseFloat((e.target as HTMLInputElement).value)));
    bgHeightNum?.addEventListener('input', (e) => applyBackgroundHeightChange(parseFloat((e.target as HTMLInputElement).value)));

    const rotateRange = document.getElementById('elem-rotate');
    const rotateNum = document.getElementById('elem-rotate-num');
    bindUndoOnInteract(rotateRange);
    bindUndoOnInteract(rotateNum);
    rotateRange?.addEventListener('input', (e) => applyRotateChange(parseFloat((e.target as HTMLInputElement).value)));
    rotateNum?.addEventListener('input', (e) => applyRotateChange(parseFloat((e.target as HTMLInputElement).value)));

    const elemColorEl = document.getElementById('elem-color');
    const elemColorHexEl = document.getElementById('elem-color-hex');
    bindUndoOnInteract(elemColorEl);
    bindUndoOnInteract(elemColorHexEl);
    elemColorEl?.addEventListener('input', (e) => applyColorChange((e.target as HTMLInputElement).value));
    elemColorHexEl?.addEventListener('input', (e) => {
        const color = (e.target as HTMLInputElement).value.trim();
        if (/^#[0-9A-F]{6}$/i.test(color)) {
            applyColorChange(color.toLowerCase());
        }
    });

    document.querySelectorAll<HTMLButtonElement>('[data-color-swatch]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const hex = btn.dataset.colorSwatch;
            if (!hex || !selectedElement) return;
            pushUndoSnapshot();
            applyColorChange(hex);
        });
    });

    const elemFontEl = document.getElementById('elem-font');
    bindUndoOnInteract(elemFontEl);
    elemFontEl?.addEventListener('change', (e) => {
        if (!selectedElement) return;
        const font = (e.target as HTMLSelectElement).value;
        selectedElement.style.fontFamily = font;
        const id = selectedElement.dataset.id ?? '';
        if (!positions[id]) positions[id] = { x: 50, y: 50 };
        positions[id].fontFamily = font;
        applyTextModeLayout(selectedElement, { save: true });
        updateQuickToolbarPosition();
    });

    const elemWeightEl = document.getElementById('elem-weight');
    bindUndoOnInteract(elemWeightEl);
    elemWeightEl?.addEventListener('change', (e) => {
        if (!selectedElement) return;
        const weight = (e.target as HTMLSelectElement).value;
        selectedElement.style.fontWeight = weight;
        const id = selectedElement.dataset.id ?? '';
        if (!positions[id]) positions[id] = { x: 50, y: 50 };
        positions[id].fontWeight = weight;
        applyTextModeLayout(selectedElement, { save: true });
        updateQuickToolbarPosition();
    });

    const elemXEl = document.getElementById('elem-x') as HTMLInputElement | null;
    const elemYEl = document.getElementById('elem-y') as HTMLInputElement | null;
    bindUndoOnInteract(elemXEl);
    bindUndoOnInteract(elemYEl);

    elemXEl?.addEventListener('input', () => {
        if (!selectedElement) return;
        const parsed = parseFloat(elemXEl.value);
        if (Number.isNaN(parsed)) return;
        const val = round2(clampPercent(parsed));
        const id = selectedElement.dataset.id ?? '';
        const state = positions[id] ?? { x: 50, y: 50 };
        selectedElement.style.left = `${val}%`;
        setElementPositionState(id, val, state.y ?? 50, state.w ?? null, state.h ?? null, state.fontSize ?? null, state.rotate ?? null);
        updateQuickToolbarPosition();
    });

    elemXEl?.addEventListener('blur', () => {
        if (!selectedElement) return;
        const id = selectedElement.dataset.id ?? '';
        const state = positions[id] ?? { x: 50, y: 50 };
        elemXEl.value = String(round2(state.x ?? 50));
    });

    elemYEl?.addEventListener('input', () => {
        if (!selectedElement) return;
        const parsed = parseFloat(elemYEl.value);
        if (Number.isNaN(parsed)) return;
        const val = round2(clampPercent(parsed));
        const id = selectedElement.dataset.id ?? '';
        const state = positions[id] ?? { x: 50, y: 50 };
        selectedElement.style.top = `${val}%`;
        setElementPositionState(id, state.x ?? 50, val, state.w ?? null, state.h ?? null, state.fontSize ?? null, state.rotate ?? null);
        updateRotateHandleFlip(selectedElement);
        updateQuickToolbarPosition();
    });

    elemYEl?.addEventListener('blur', () => {
        if (!selectedElement) return;
        const id = selectedElement.dataset.id ?? '';
        const state = positions[id] ?? { x: 50, y: 50 };
        elemYEl.value = String(round2(state.y ?? 50));
    });

    win.setTextAlign = (align: string) => {
        if (!selectedElement) return;
        pushUndoSnapshot();
        selectedElement.style.textAlign = align;
        const id = selectedElement.dataset.id ?? '';
        if (!positions[id]) positions[id] = { x: 50, y: 50 };
        positions[id].textAlign = align;
        applyTextModeLayout(selectedElement, { save: true });
        highlightAlignButton(align);
    };

    document.querySelectorAll<HTMLButtonElement>('.align-btn[data-align]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const align = btn.dataset.align;
            if (align) win.setTextAlign?.(align);
        });
    });

    // Bind Text Mode buttons (both in Sidebar Inspector & Floating Quick Toolbar)
    document.addEventListener('click', (event) => {
        const modeBtn = (event.target as HTMLElement | null)?.closest<HTMLButtonElement>('[data-text-mode-btn]');
        if (!modeBtn || !selectedElement) return;
        const mode = modeBtn.dataset.textModeBtn as TextResizeMode | undefined;
        if (mode === 'wrap' || mode === 'proportional' || mode === 'squeeze' || mode === 'autofit') {
            setElementTextMode(selectedElement, mode);
        }
    });

    // ── Sidebar Basic Text Inputs -> Live Canvas Sync ──────────────────
    document.querySelectorAll<HTMLTextAreaElement | HTMLInputElement>('[data-sync-canvas]').forEach((field) => {
        field.addEventListener('input', () => {
            const dataId = field.dataset.syncCanvas ?? '';
            if (!dataId) return;
            win.syncCanvasText?.(dataId, field.id, field.value);
            if (selectedElement && selectedElement.dataset.id === dataId) {
                const inspectorText = document.getElementById('elem-text') as HTMLTextAreaElement | null;
                if (inspectorText) inspectorText.value = field.value;
            }
        });
    });

    // ── Variable Placeholder Chips for Body Text ───────────────────────
    document.querySelectorAll<HTMLButtonElement>('[data-insert-var]').forEach((chip) => {
        chip.addEventListener('click', () => {
            const token = chip.dataset.insertVar ?? '';
            const bodyField = getFieldInput('body_text') as HTMLTextAreaElement | null;
            if (!token || !bodyField) return;
            pushUndoSnapshot();
            const start = bodyField.selectionStart ?? bodyField.value.length;
            const end = bodyField.selectionEnd ?? bodyField.value.length;
            const before = bodyField.value.slice(0, start);
            const after = bodyField.value.slice(end);
            bodyField.value = before + token + after;
            const nextPos = start + token.length;
            bodyField.focus();
            bodyField.setSelectionRange(nextPos, nextPos);
            win.syncCanvasText?.('body', 'body_text', bodyField.value);
            if (selectedElement && selectedElement.dataset.id === 'body') {
                const inspectorText = document.getElementById('elem-text') as HTMLTextAreaElement | null;
                if (inspectorText) inspectorText.value = bodyField.value;
            }
            markDirty();
            announce(`แทรกตัวแปร ${token} แล้ว`);
        });
    });

    // ── Background Lock Helper ─────────────────────────────────────────
    const toggleBackgroundLock = (): void => {
        const bgElem = preview.querySelector<HTMLElement>('[data-id="background"]');
        isBackgroundLocked = !isBackgroundLocked;
        bgElem?.classList.toggle('is-bg-locked', isBackgroundLocked);
        if (isBackgroundLocked && selectedElement?.dataset.id === 'background') {
            selectElement(null, false);
        }
        if (lockBgBtn) {
            lockBgBtn.setAttribute('aria-pressed', isBackgroundLocked ? 'true' : 'false');
            const label = lockBgBtn.querySelector('[data-bg-lock-label]');
            const iconSlot = lockBgBtn.querySelector('[data-bg-lock-icon]');
            if (label) label.textContent = isBackgroundLocked ? 'พื้นหลัง: ล็อกอยู่' : 'พื้นหลัง: อิสระ';
            if (iconSlot) {
                iconSlot.innerHTML = isBackgroundLocked
                    ? '<svg class="cert-studio-icon" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>'
                    : '<svg class="cert-studio-icon" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 7.6-1.7"/></svg>';
            }
        }
        announce(isBackgroundLocked ? 'ล็อกตำแหน่งพื้นหลังแล้ว' : 'ปลดล็อกพื้นหลัง สามารถลากได้อย่างอิสระ');
    };

    // ── Action Button Delegation ───────────────────────────────────────
    document.addEventListener('click', (event) => {
        const trigger = (event.target as HTMLElement | null)?.closest<HTMLButtonElement>('[data-cert-action]');
        if (!trigger) return;
        if (trigger.getAttribute('aria-disabled') === 'true') {
            event.preventDefault();
            return;
        }
        const action = trigger.dataset.certAction;
        if (action === 'add-text') {
            win.addCustomTextBox?.();
        } else if (action === 'add-image') {
            win.triggerCustomImageUpload?.();
        } else if (action === 'undo') {
            win.undoCertificateChange?.();
        } else if (action === 'delete') {
            win.deleteSelectedElement?.();
        } else if (action === 'toggle-bg-lock') {
            toggleBackgroundLock();
        } else if (action === 'export-png') {
            win.exportAsPNG?.();
        } else if (action === 'export-pdf') {
            win.exportAsPDF?.();
        } else if (action === 'center-x' && selectedElement) {
            pushUndoSnapshot();
            const id = selectedElement.dataset.id ?? '';
            const state = positions[id] ?? { x: 50, y: 50 };
            selectedElement.style.left = '50%';
            setElementPositionState(id, 50, state.y ?? 50, state.w ?? null, state.h ?? null, state.fontSize ?? null, state.rotate ?? null);
            syncPositionInputs(50, state.y ?? 50);
            updateQuickToolbarPosition();
            announce('จัดกึ่งกลางแนวนอนแล้ว');
        } else if (action === 'center-y' && selectedElement) {
            pushUndoSnapshot();
            const id = selectedElement.dataset.id ?? '';
            const state = positions[id] ?? { x: 50, y: 50 };
            selectedElement.style.top = '50%';
            setElementPositionState(id, state.x ?? 50, 50, state.w ?? null, state.h ?? null, state.fontSize ?? null, state.rotate ?? null);
            syncPositionInputs(state.x ?? 50, 50);
            updateRotateHandleFlip(selectedElement);
            updateQuickToolbarPosition();
            announce('จัดกึ่งกลางแนวตั้งแล้ว');
        } else if (action === 'fit-background' && selectedElement && selectedElement.dataset.id === 'background') {
            pushUndoSnapshot();
            selectedElement.style.left = '50%';
            selectedElement.style.top = '50%';
            selectedElement.style.width = `${CANVAS_WIDTH}px`;
            selectedElement.style.height = `${CANVAS_HEIGHT}px`;
            selectedElement.style.transform = 'translate(-50%, -50%) rotate(0deg)';
            setElementPositionState('background', 50, 50, CANVAS_WIDTH, CANVAS_HEIGHT, null, 0);
            showInspector(selectedElement);
            announce('ปรับพื้นหลังพอดีแผ่น A4 แล้ว');
        } else if (action === 'reset-rotate' && selectedElement) {
            pushUndoSnapshot();
            applyRotateChange(0);
            announce('รีเซ็ตมุมหมุนเป็น 0 องศาแล้ว');
        }
    });

    const customImageInput = document.getElementById('custom-image-input');
    customImageInput?.addEventListener('change', (event) => {
        win.handleCustomImageUpload?.(event);
    });

    // ── Canvas Element Interactions (Drag, 4-Corner Proportional Scale, Side Width Resize, Shift-15° Rotate) ──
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
                        hideQuickToolbar();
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
                const step = e.altKey ? 0.1 : (e.shiftKey ? 2 : 0.5);
                let newX = typeof state.x === 'number' ? state.x : (parseFloat(elem.style.left) || 50);
                let newY = typeof state.y === 'number' ? state.y : (parseFloat(elem.style.top) || 50);
                if (e.key === 'ArrowLeft') newX = clampPercent(newX - step);
                if (e.key === 'ArrowRight') newX = clampPercent(newX + step);
                if (e.key === 'ArrowUp') newY = clampPercent(newY - step);
                if (e.key === 'ArrowDown') newY = clampPercent(newY + step);
                newX = round2(newX);
                newY = round2(newY);
                elem.style.left = `${newX}%`;
                elem.style.top = `${newY}%`;
                setElementPositionState(id, newX, newY, state.w ?? null, state.h ?? null, state.fontSize ?? null, state.rotate ?? null);
                updateRotateHandleFlip(elem);
                showInspector(elem);
                updateQuickToolbarPosition();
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
            if (e.button !== 0) return;
            const target = e.target as HTMLElement | null;
            if (target?.closest('[data-delete-element], .delete-badge')) return;
            if (elem.classList.contains('is-editing-text') && target?.closest('[contenteditable="true"]')) return;

            e.preventDefault();
            selectElement(elem);
            isInteracting = true;
            hasMovedDuringInteraction = false;
            interactionStartSnapshot = captureCurrentSnapshot();
            try { elem.setPointerCapture(e.pointerId); } catch { /* ignore */ }

            const id = elem.dataset.id ?? '';
            const state = positions[id] ?? { x: 50, y: 50, rotate: 0 };

            startPointerX = e.clientX;
            startPointerY = e.clientY;
            startElemX = parseFloat(elem.style.left) || 50;
            startElemY = parseFloat(elem.style.top) || 50;
            startElemW = elem.offsetWidth;
            startElemH = elem.offsetHeight;
            startFontSize = parseFloat(window.getComputedStyle(elem).fontSize) || 16;
            startRotation = state.rotate ?? 0;
            startImageAspectRatio = getImageAspectRatio(elem);

            const handle = target?.closest<HTMLElement>('.resize-handle');
            const rotateH = target?.closest<HTMLElement>('.rotate-handle');

            if (handle) {
                interactionType = 'resize';
                activeHandle = handle.dataset.handle ?? null;
            } else if (rotateH) {
                interactionType = 'rotate';
                elem.style.cursor = 'grabbing';
            } else {
                interactionType = 'drag';
                elem.style.cursor = 'grabbing';
            }
        });

        elem.addEventListener('pointermove', (e) => {
            if (!isInteracting || selectedElement !== elem) return;
            e.preventDefault();

            if (!hasMovedDuringInteraction) {
                const moveDist = Math.hypot(e.clientX - startPointerX, e.clientY - startPointerY);
                if (interactionType === 'drag' && moveDist < 2) {
                    return;
                }
                hasMovedDuringInteraction = true;
                if (interactionStartSnapshot !== null) {
                    pushRawUndoSnapshot(interactionStartSnapshot);
                    interactionStartSnapshot = null;
                }
                hideQuickToolbar();
            }

            const canvasRect = preview.getBoundingClientRect();
            const id = elem.dataset.id ?? '';
            const state = positions[id] ?? { x: 50, y: 50, rotate: 0 };
            const scale = canvasScale || 1;
            const rotationRadians = (startRotation * Math.PI) / 180;

            if (interactionType === 'drag') {
                const rawCenterX = (startElemX / 100) * CANVAS_WIDTH + ((e.clientX - startPointerX) / canvasRect.width) * CANVAS_WIDTH;
                const rawCenterY = (startElemY / 100) * CANVAS_HEIGHT + ((e.clientY - startPointerY) / canvasRect.height) * CANVAS_HEIGHT;
                const snapped = computeSmartSnap(elem, rawCenterX, rawCenterY, e.altKey);

                const newX = round2(clampPercent((snapped.cx / CANVAS_WIDTH) * 100));
                const newY = round2(clampPercent((snapped.cy / CANVAS_HEIGHT) * 100));

                elem.style.left = `${newX}%`;
                elem.style.top = `${newY}%`;
                setElementPositionState(id, newX, newY, state.w ?? null, state.h ?? null, state.fontSize ?? null, state.rotate ?? null);
                syncPositionInputs(newX, newY);
                updateRotateHandleFlip(elem);
                renderSnapGuides(snapped.guides);
                showDimensionTooltip(elem, `X ${newX.toFixed(1)}% · Y ${newY.toFixed(1)}%${snapped.snapTag}`);
                return;
            }

            if (interactionType === 'resize') {
                clearSnapGuides();
                const pointerDeltaX = (e.clientX - startPointerX) / scale;
                const pointerDeltaY = (e.clientY - startPointerY) / scale;
                const localDeltaX = pointerDeltaX * Math.cos(rotationRadians) + pointerDeltaY * Math.sin(rotationRadians);
                const localDeltaY = -pointerDeltaX * Math.sin(rotationRadians) + pointerDeltaY * Math.cos(rotationRadians);

                // 1. Background image: free independent W/H resize (Shift locks aspect ratio on corners)
                if (id === 'background') {
                    const resizeLeft = activeHandle === 'left' || activeHandle === 'tl' || activeHandle === 'bl';
                    const resizeRight = activeHandle === 'right' || activeHandle === 'tr' || activeHandle === 'br';
                    const resizeTop = activeHandle === 'top' || activeHandle === 'tl' || activeHandle === 'tr';
                    const resizeBottom = activeHandle === 'bottom' || activeHandle === 'bl' || activeHandle === 'br';
                    const widthDirection = resizeLeft ? -1 : (resizeRight ? 1 : 0);
                    const heightDirection = resizeTop ? -1 : (resizeBottom ? 1 : 0);

                    let targetW = startElemW + widthDirection * localDeltaX;
                    let targetH = startElemH + heightDirection * localDeltaY;
                    if (e.shiftKey && widthDirection !== 0 && heightDirection !== 0 && startElemH > 0) {
                        const aspect = startElemW / startElemH;
                        targetH = targetW / aspect;
                    }
                    const size = resizeBackgroundElement(elem, targetW, targetH);
                    const centerShiftLocalX = (widthDirection * (size.width - startElemW)) / 2;
                    const centerShiftLocalY = (heightDirection * (size.height - startElemH)) / 2;
                    const centerShiftX = centerShiftLocalX * Math.cos(rotationRadians) - centerShiftLocalY * Math.sin(rotationRadians);
                    const centerShiftY = centerShiftLocalX * Math.sin(rotationRadians) + centerShiftLocalY * Math.cos(rotationRadians);
                    const newX = round2(clampPercent(startElemX + (centerShiftX / CANVAS_WIDTH) * 100));
                    const newY = round2(clampPercent(startElemY + (centerShiftY / CANVAS_HEIGHT) * 100));

                    elem.style.left = `${newX}%`;
                    elem.style.top = `${newY}%`;
                    setElementPositionState(id, newX, newY, size.width, size.height, null, state.rotate ?? 0);
                    syncPositionInputs(newX, newY);
                    syncSizeUi(size.width);
                    syncBgHeightUi(size.height);
                    showDimensionTooltip(elem, `${size.width} × ${size.height} px`);
                    return;
                }

                // 2. Text Elements: Distinct Side Handles (Width) vs 4 Corner Handles (1:1 Proportional Scale)
                if (isTextElement(elem)) {
                    const isSideHandle = activeHandle === 'left' || activeHandle === 'right';
                    const mode = getTextMode(id);

                    if (isSideHandle) {
                        const dirX = activeHandle === 'left' ? -1 : 1;
                        const newW = Math.max(MIN_TEXT_WIDTH, Math.min(MAX_TEXT_WIDTH, Math.round(startElemW + dirX * localDeltaX)));
                        const centerShiftLocalX = (dirX * (newW - startElemW)) / 2;
                        const worldShiftX = centerShiftLocalX * Math.cos(rotationRadians);
                        const worldShiftY = centerShiftLocalX * Math.sin(rotationRadians);
                        const newX = round2(clampPercent(startElemX + (worldShiftX / CANVAS_WIDTH) * 100));
                        const newY = round2(clampPercent(startElemY + (worldShiftY / CANVAS_HEIGHT) * 100));

                        elem.style.width = `${newW}px`;
                        elem.style.left = `${newX}%`;
                        elem.style.top = `${newY}%`;

                        let activeFs = state.fontSize ?? Math.round(startFontSize);
                        if (mode === 'proportional' || e.shiftKey) {
                            const scaleFactor = newW / Math.max(1, startElemW);
                            activeFs = Math.max(MIN_FONT_SIZE, Math.min(MAX_FONT_SIZE, Math.round(startFontSize * scaleFactor)));
                            elem.style.fontSize = `${activeFs}px`;
                            setElementPositionState(id, newX, newY, newW, null, activeFs, state.rotate ?? 0, {
                                baseFontSize: activeFs,
                            });
                            syncSizeUi(activeFs);
                        } else {
                            setElementPositionState(id, newX, newY, newW, null, null, state.rotate ?? 0);
                        }

                        applyTextModeLayout(elem, { save: true, preserveAutoFitTargetH: startElemH });
                        syncPositionInputs(newX, newY);
                        syncTextWidthUi(newW);
                        const currentFs = positions[id]?.fontSize ?? activeFs;
                        const squeezePct = positions[id]?.scaleX ? ` · บีบ ${Math.round((positions[id].scaleX ?? 1) * 100)}%` : '';
                        const modeSuffix = mode === 'autofit' ? ' · Auto-Fit' : (mode === 'proportional' || e.shiftKey ? ' · 1:1' : squeezePct);
                        showDimensionTooltip(elem, `${newW} × ${Math.round(elem.offsetHeight)} px · ${Math.round(currentFs)}px${modeSuffix}`);
                        return;
                    }

                    // 4 Corner Handles: True 1:1 Proportional Scaling (anchored at opposite corner)
                    const dirX = activeHandle === 'tl' || activeHandle === 'bl' ? -1 : 1;
                    const dirY = activeHandle === 'tl' || activeHandle === 'tr' ? -1 : 1;
                    const baseDiagLen = Math.max(20, Math.hypot(startElemW, startElemH));
                    const vec0X = dirX * startElemW;
                    const vec0Y = dirY * startElemH;
                    const vec1X = vec0X + localDeltaX;
                    const vec1Y = vec0Y + localDeltaY;
                    const projLen = (vec1X * vec0X + vec1Y * vec0Y) / baseDiagLen;
                    const rawScale = Math.max(0.15, projLen / baseDiagLen);

                    const clampedFs = Math.max(MIN_FONT_SIZE, Math.min(MAX_FONT_SIZE, Math.round(startFontSize * rawScale)));
                    const effectiveScale = clampedFs / Math.max(1, startFontSize);
                    const newW = Math.max(MIN_TEXT_WIDTH, Math.min(MAX_TEXT_WIDTH, Math.round(startElemW * effectiveScale)));

                    elem.style.fontSize = `${clampedFs}px`;
                    elem.style.width = `${newW}px`;
                    const actualH = elem.offsetHeight;

                    const centerShiftLocalX = (dirX * (newW - startElemW)) / 2;
                    const centerShiftLocalY = (dirY * (actualH - startElemH)) / 2;
                    const centerShiftX = centerShiftLocalX * Math.cos(rotationRadians) - centerShiftLocalY * Math.sin(rotationRadians);
                    const centerShiftY = centerShiftLocalX * Math.sin(rotationRadians) + centerShiftLocalY * Math.cos(rotationRadians);
                    const newX = round2(clampPercent(startElemX + (centerShiftX / CANVAS_WIDTH) * 100));
                    const newY = round2(clampPercent(startElemY + (centerShiftY / CANVAS_HEIGHT) * 100));

                    elem.style.left = `${newX}%`;
                    elem.style.top = `${newY}%`;
                    setElementPositionState(id, newX, newY, newW, null, clampedFs, state.rotate ?? 0, {
                        baseFontSize: mode === 'autofit' ? clampedFs : positions[id]?.baseFontSize ?? null,
                    });
                    applyTextModeLayout(elem, { save: true, preserveAutoFitTargetH: actualH });
                    syncPositionInputs(newX, newY);
                    syncSizeUi(clampedFs);
                    syncTextWidthUi(newW);
                    updateRotateHandleFlip(elem);
                    showDimensionTooltip(elem, `${newW} × ${Math.round(elem.offsetHeight)} px · ${clampedFs}px · 1:1`);
                    return;
                }

                // 3. Logo / Signature / Custom Images: Proportional corner resize anchored at opposite corner
                const dirX = activeHandle === 'tl' || activeHandle === 'bl' ? -1 : 1;
                const dirY = activeHandle === 'tl' || activeHandle === 'tr' ? -1 : 1;
                const baseDiagLen = Math.max(20, Math.hypot(startElemW, startElemH));
                const vec0X = dirX * startElemW;
                const vec0Y = dirY * startElemH;
                const projLen = ((vec0X + localDeltaX) * vec0X + (vec0Y + localDeltaY) * vec0Y) / baseDiagLen;
                const rawScale = Math.max(0.1, projLen / baseDiagLen);
                const newW = Math.max(10, Math.min(MAX_IMAGE_WIDTH, startElemW * rawScale));
                const size = resizeImageElement(elem, newW, startImageAspectRatio);

                const centerShiftLocalX = (dirX * (size.width - startElemW)) / 2;
                const centerShiftLocalY = (dirY * (size.height - startElemH)) / 2;
                const centerShiftX = centerShiftLocalX * Math.cos(rotationRadians) - centerShiftLocalY * Math.sin(rotationRadians);
                const centerShiftY = centerShiftLocalX * Math.sin(rotationRadians) + centerShiftLocalY * Math.cos(rotationRadians);
                const newX = round2(clampPercent(startElemX + (centerShiftX / CANVAS_WIDTH) * 100));
                const newY = round2(clampPercent(startElemY + (centerShiftY / CANVAS_HEIGHT) * 100));

                elem.style.left = `${newX}%`;
                elem.style.top = `${newY}%`;
                setElementPositionState(id, newX, newY, size.width, size.height, null, state.rotate ?? 0);
                syncPositionInputs(newX, newY);
                syncSizeUi(size.width);
                showDimensionTooltip(elem, `${size.width} × ${size.height} px`);
                return;
            }

            if (interactionType === 'rotate') {
                clearSnapGuides();
                const rect = elem.getBoundingClientRect();
                const centerX = rect.left + rect.width / 2;
                const centerY = rect.top + rect.height / 2;
                const angle = Math.atan2(e.clientY - centerY, e.clientX - centerX);
                let deg = (angle * 180) / Math.PI + 90;
                if (deg < 0) deg += 360;
                if (e.shiftKey) {
                    deg = (Math.round(deg / 15) * 15) % 360;
                } else {
                    deg = Math.round(deg % 360);
                }

                elem.style.transform = `translate(-50%, -50%) rotate(${deg}deg)`;
                setElementPositionState(id, state.x, state.y, state.w ?? null, state.h ?? null, state.fontSize ?? null, deg);
                syncRotateUi(deg);
                showDimensionTooltip(elem, e.shiftKey ? `${deg}° · Snap 15°` : `${deg}°`);
            }
        });

        const stopInteraction = (e: PointerEvent): void => {
            if (!isInteracting || selectedElement !== elem) return;
            try { elem.releasePointerCapture(e.pointerId); } catch { /* ignore */ }
            const didMove = hasMovedDuringInteraction;
            isInteracting = false;
            hasMovedDuringInteraction = false;
            interactionStartSnapshot = null;
            interactionType = null;
            activeHandle = null;
            elem.style.cursor = 'move';
            clearSnapGuides();
            hideDimensionTooltip();
            if (didMove) {
                saveAllPositions();
            }
            updateQuickToolbarPosition();
        };

        elem.addEventListener('pointerup', stopInteraction);
        elem.addEventListener('pointercancel', stopInteraction);
        elem.addEventListener('lostpointercapture', () => {
            if (!isInteracting || selectedElement !== elem) return;
            isInteracting = false;
            hasMovedDuringInteraction = false;
            interactionStartSnapshot = null;
            interactionType = null;
            activeHandle = null;
            elem.style.cursor = 'move';
            clearSnapGuides();
            hideDimensionTooltip();
            updateQuickToolbarPosition();
        });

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
                hideQuickToolbar();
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
                applyTextModeLayout(elem, { save: true });
                updateQuickToolbarPosition();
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
                applyTextModeLayout(elem, { save: true });

                const syncField = editableSpan.dataset.sync;
                if (syncField) {
                    const inputElem = getFieldInput(syncField);
                    if (inputElem) inputElem.value = text;
                }
                const elemText = document.getElementById('elem-text') as HTMLTextAreaElement | HTMLInputElement | null;
                if (selectedElement === elem && elemText) {
                    elemText.value = text;
                }
                if (id.startsWith('custom_text_')) {
                    renderLayerChips();
                }
            });
        }
    };

    preview.querySelectorAll<HTMLElement>('.interactive-element').forEach((el) => {
        initElementEvents(el);
        if (isTextElement(el)) {
            applyTextModeLayout(el, { save: false });
        }
    });
    if (document.fonts?.ready) {
        document.fonts.ready.then(() => {
            preview.querySelectorAll<HTMLElement>('.interactive-element').forEach((el) => {
                if (isTextElement(el) && getTextMode(el.dataset.id ?? '') !== 'wrap') {
                    applyTextModeLayout(el, { save: false });
                }
            });
            updateQuickToolbarPosition();
        }).catch(() => { /* ignore */ });
    }
    renderLayerChips();

    preview.addEventListener('pointerdown', (e) => {
        const target = e.target as HTMLElement | null;
        if (target === preview || target?.id === 'certificate-border') {
            selectElement(null, false);
        }
    });

    canvasContainer?.addEventListener('pointerdown', (e) => {
        if (e.target === canvasContainer) {
            selectElement(null, false);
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
            w: 320,
            fontSize: 20,
            rotate: 0,
            text,
            color: '#0f172a',
            fontFamily: 'Sarabun',
            fontWeight: 'normal',
            textMode: 'wrap',
        };
        const elem = createCustomDomElement(id, state);
        if (!elem) return;
        setElementPositionState(id, 50, 50, 320, null, 20, 0, state);
        renderLayerChips();
        selectElement(elem);
        announce('เพิ่มกล่องข้อความใหม่แล้ว');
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
            renderLayerChips();
            selectElement(elem);
            input.value = '';
            announce('เพิ่มรูปภาพเพิ่มเติมแล้ว');
        };
        reader.readAsDataURL(file);
    };

    win.deleteSelectedElement = () => {
        if (!selectedElement) return;
        const id = selectedElement.dataset.id ?? '';
        if (!id.startsWith('custom_')) {
            window.alert('คุณสามารถลบได้เฉพาะองค์ประกอบที่เพิ่มเข้ามาใหม่เท่านั้นครับ องค์ประกอบหลักระบบสามารถย้ายหรือปรับขนาดได้ครับ');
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
        renderLayerChips();
        if (selectedElement?.dataset.id === id) {
            selectElement(null, false);
        }
        announce('ลบองค์ประกอบที่เลือกแล้ว');
    };

    // ── Asset Upload & Gallery Pickers ─────────────────────────────────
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
            renderLayerChips();
            if (!url) {
                if (selectedElement === element) selectElement(null, false);
                return;
            }

            const image = document.createElement('img');
            image.alt = '';
            image.draggable = false;
            image.addEventListener('load', () => {
                const position = positions[canvasId];
                if (!element.contains(image) || canvasId === 'background' || !position?.w || !image.naturalWidth) return;
                position.h = round2((position.w * image.naturalHeight) / image.naturalWidth);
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
            markDirty();
        });

        picker.addEventListener('change', (event) => {
            const target = event.target as HTMLInputElement | null;
            if (!target || target.type !== 'radio') return;
            libraryChoice = target;
            fileInput.value = '';
            showLibraryChoice();
            markDirty();
        });
    });

    // ── Aligned PNG/PDF Export Pipeline (matches assets/ts/certificate-export.ts) ──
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
        selectElement(null, false);
        clearSnapGuides();
        hideDimensionTooltip();
        hideQuickToolbar();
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

    const setExportBusy = (actionName: 'export-png' | 'export-pdf', busy: boolean): void => {
        const btn = document.querySelector<HTMLButtonElement>(`[data-cert-action="${actionName}"]`);
        if (btn) btn.disabled = busy;
    };

    win.exportAsPNG = () => {
        setExportBusy('export-png', true);
        announce('กำลังสร้างไฟล์ PNG');
        renderPreviewToCanvas('png')
            .then((canvas) => {
                const link = document.createElement('a');
                link.download = `เกียรติบัตร-${config.subjectTitle}.png`;
                link.href = canvas.toDataURL('image/png');
                link.click();
                announce('ดาวน์โหลดไฟล์ PNG แล้ว');
            })
            .catch((error: unknown) => {
                window.alert(error instanceof Error ? error.message : 'สร้างไฟล์ PNG ไม่สำเร็จ');
            })
            .finally(() => {
                setExportBusy('export-png', false);
            });
    };

    win.exportAsPDF = () => {
        setExportBusy('export-pdf', true);
        announce('กำลังสร้างไฟล์ PDF');
        renderPreviewToCanvas('pdf')
            .then((canvas) => {
                downloadBlob(createOptimizedPdfBlob(canvas), `เกียรติบัตร-${config.subjectTitle}.pdf`);
                announce('ดาวน์โหลดไฟล์ PDF แล้ว');
            })
            .catch((error: unknown) => {
                window.alert(error instanceof Error ? error.message : 'สร้างไฟล์ PDF ไม่สำเร็จ');
            })
            .finally(() => {
                setExportBusy('export-pdf', false);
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
        if (isTextElement(elem)) {
            applyTextModeLayout(elem, { save: true });
            if (selectedElement === elem) updateQuickToolbarPosition();
        }
    };
})();
