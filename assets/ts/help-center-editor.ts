((): void => {
    const container = document.querySelector<HTMLElement>('[data-help-editor]');
    const source = container?.querySelector<HTMLTextAreaElement>('textarea');
    const rich = container?.querySelector<HTMLElement>('[data-help-rich]');
    const editor = container?.querySelector<HTMLElement>('[data-help-editable]');
    const message = container?.querySelector<HTMLElement>('[data-help-editor-message]');
    if (!container || !source || !source.form || !rich || !editor || !message) return;

    const formatButtons = Array.from(rich.querySelectorAll<HTMLButtonElement>('[data-command]'));
    let editorSelection: Range | null = null;

    const updateFormats = (): void => {
        for (const button of formatButtons) {
            if (button.hasAttribute('aria-pressed')) {
                try {
                    button.setAttribute('aria-pressed', String(document.queryCommandState(button.dataset.command ?? '')));
                } catch {
                    button.setAttribute('aria-pressed', 'false');
                }
            }
        }
    };

    const syncContent = (): void => {
        source.value = editor.innerHTML;
        if (editor.textContent?.trim()) {
            editor.removeAttribute('aria-invalid');
            message.hidden = true;
        }
        updateFormats();
    };

    if (typeof document.queryCommandSupported === 'function') {
        for (const button of formatButtons) {
            const command = button.dataset.command ?? '';
            try {
                button.hidden = !document.queryCommandSupported(command);
            } catch {
                button.hidden = false;
            }
            button.addEventListener('mousedown', event => event.preventDefault());
            button.addEventListener('click', () => {
                editor.focus();
                const selection = window.getSelection();
                if (selection && editorSelection && editor.contains(editorSelection.commonAncestorContainer)) {
                    selection.removeAllRanges();
                    selection.addRange(editorSelection);
                }
                if (command === 'createLink') {
                    const href = window.prompt('กรอกลิงก์ (https://... หรือชื่อไฟล์เช่น help.php)', 'https://');
                    if (!href) return;
                    const trimmed = href.trim();
                    if (!/^https:\/\/\S+$/.test(trimmed) && !/^(?:[a-zA-Z0-9_-]+\/)*[a-zA-Z0-9_-]+\.php(?:\?[^\s]*)?(?:#[^\s]*)?$/.test(trimmed)) {
                        message.textContent = 'ลิงก์ต้องขึ้นต้นด้วย https:// หรือเป็นเส้นทางไฟล์ .php ในระบบ';
                        message.hidden = false;
                        return;
                    }
                    if (selection && selection.isCollapsed) {
                        const anchor = document.createElement('a');
                        anchor.href = trimmed;
                        anchor.textContent = trimmed;
                        if (selection.rangeCount) {
                            const range = selection.getRangeAt(0);
                            if (editor.contains(range.commonAncestorContainer)) {
                                range.insertNode(anchor);
                                range.setStartAfter(anchor);
                                range.collapse(true);
                                selection.removeAllRanges();
                                selection.addRange(range);
                            } else {
                                editor.append(anchor);
                            }
                        } else {
                            editor.append(anchor);
                        }
                    } else {
                        document.execCommand('createLink', false, trimmed);
                    }
                } else {
                    document.execCommand(command, false, button.dataset.value);
                }
                syncContent();
            });
        }
    } else {
        for (const button of formatButtons) button.hidden = true;
    }

    document.addEventListener('selectionchange', () => {
        const selection = window.getSelection();
        if (selection?.rangeCount) {
            const range = selection.getRangeAt(0);
            if (editor.contains(range.commonAncestorContainer)) {
                editorSelection = range.cloneRange();
                updateFormats();
            }
        }
    });

    editor.addEventListener('input', syncContent);
    editor.addEventListener('click', event => {
        if (event.target instanceof Element && event.target.closest('a')) event.preventDefault();
    });
    editor.addEventListener('drop', event => event.preventDefault());
    editor.addEventListener('paste', event => {
        event.preventDefault();
        const plain = event.clipboardData?.getData('text/plain') ?? '';
        if (!plain) return;
        if (document.queryCommandSupported?.('insertText') && document.execCommand('insertText', false, plain)) {
            syncContent();
            return;
        }

        const selection = window.getSelection();
        if (!selection?.rangeCount) return;
        const range = selection.getRangeAt(0);
        if (!editor.contains(range.commonAncestorContainer)) return;
        range.deleteContents();
        const lines = document.createDocumentFragment();
        for (const [index, line] of plain.split(/\r?\n/).entries()) {
            if (index > 0) lines.append(document.createElement('br'));
            lines.append(document.createTextNode(line));
        }
        const last = lines.lastChild;
        range.insertNode(lines);
        if (last) {
            range.setStartAfter(last);
            range.collapse(true);
            selection.removeAllRanges();
            selection.addRange(range);
        }
        syncContent();
    });

    source.form.addEventListener('submit', event => {
        syncContent();
        if (editor.textContent?.trim()) return;
        event.preventDefault();
        editor.setAttribute('aria-invalid', 'true');
        message.textContent = 'กรุณากรอกเนื้อหาคู่มือหรือคำตอบ';
        message.hidden = false;
        editor.focus();
    });
    source.hidden = true;
    source.required = false;
    rich.hidden = false;
    container.querySelector<HTMLLabelElement>('label[for="help-cms-body"]')?.addEventListener('click', () => editor.focus());
})();

((): void => {
    const upload = document.querySelector<HTMLElement>('[data-help-image]');
    const input = upload?.querySelector<HTMLInputElement>('input[type="file"]');
    const alt = upload?.querySelector<HTMLInputElement>('input[name="image_alt"]');
    const preview = upload?.querySelector<HTMLImageElement>('[data-help-image-preview]');
    if (!upload || !input || !alt || !preview) return;

    let errorBox = upload.querySelector<HTMLElement>('[data-help-image-error]');
    if (!errorBox) {
        errorBox = document.createElement('p');
        errorBox.dataset.helpImageError = '';
        errorBox.className = 'help-cms-editor-message';
        errorBox.setAttribute('role', 'alert');
        errorBox.hidden = true;
        input.insertAdjacentElement('afterend', errorBox);
    }

    const allowedTypes = new Set(['image/png', 'image/jpeg', 'image/webp']);
    const allowedExt = /\.(png|jpe?g|webp)$/i;
    const maxBytes = 2 * 1024 * 1024;
    let imageUrl: string | null = null;

    input.addEventListener('change', () => {
        if (imageUrl) {
            URL.revokeObjectURL(imageUrl);
            imageUrl = null;
        }
        const file = input.files?.[0];
        if (!file) {
            alt.required = false;
            input.removeAttribute('aria-invalid');
            errorBox!.textContent = '';
            errorBox!.hidden = true;
            preview.removeAttribute('src');
            preview.hidden = true;
            return;
        }

        const typeOk = file.type ? allowedTypes.has(file.type) : allowedExt.test(file.name);
        const sizeOk = file.size <= maxBytes;
        if (!typeOk || !sizeOk) {
            alt.required = false;
            input.value = '';
            input.setAttribute('aria-invalid', 'true');
            errorBox!.textContent = !typeOk
                ? 'รองรับเฉพาะไฟล์ภาพ PNG, JPG หรือ WebP เท่านั้น'
                : 'ไฟล์ภาพต้องมีขนาดไม่เกิน 2 MB';
            errorBox!.hidden = false;
            preview.removeAttribute('src');
            preview.hidden = true;
            return;
        }

        input.removeAttribute('aria-invalid');
        errorBox!.textContent = '';
        errorBox!.hidden = true;
        alt.required = true;
        imageUrl = URL.createObjectURL(file);
        preview.src = imageUrl;
        preview.hidden = false;
    });
})();
