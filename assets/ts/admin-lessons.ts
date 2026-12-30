(() => {
    const root = document.querySelector<HTMLElement>('.curriculum-admin');
    const csrfToken = root?.dataset.csrfToken ?? '';
    const shell = document.querySelector<HTMLElement>('.curriculum-admin-shell');

    const getVisibleFocusable = (container: HTMLElement): HTMLElement[] => {
        const selector = [
            'a[href]',
            'button:not([disabled])',
            'input:not([disabled]):not([type="hidden"])',
            'select:not([disabled])',
            'textarea:not([disabled])',
            '[tabindex]:not([tabindex="-1"])',
        ].join(', ');
        return Array.from(container.querySelectorAll<HTMLElement>(selector)).filter((el) => {
            if (el.closest('[hidden]')) return false;
            const style = window.getComputedStyle(el);
            return style.display !== 'none' && style.visibility !== 'hidden' && el.offsetParent !== null;
        });
    };

    const setBackgroundInert = (active: boolean): void => {
        if (!shell) return;
        if (active) {
            shell.setAttribute('inert', '');
            shell.setAttribute('aria-hidden', 'true');
        } else {
            shell.removeAttribute('inert');
            shell.removeAttribute('aria-hidden');
        }
    };

    // 1. Drag-and-drop reorder across sections
    (() => {
        const lists = Array.from(document.querySelectorAll<HTMLElement>('.curriculum-list'));
        if (!lists.length || !csrfToken) return;
        let dragging: HTMLElement | null = null;

        const save = async (): Promise<void> => {
            const locations = lists.flatMap((list) =>
                Array.from(list.querySelectorAll<HTMLElement>('.curriculum-row')).map((row) => ({
                    id: Number(row.dataset.itemId),
                    section_id: Number(list.dataset.sectionId),
                }))
            );
            const form = new FormData();
            form.append('csrf_token', csrfToken);
            form.append('action', 'reorder');
            form.append('item_locations', JSON.stringify(locations));
            const response = await fetch(window.location.href, {
                method: 'POST',
                body: form,
                headers: { 'X-CSRF-Token': csrfToken },
            });
            if (response.ok) {
                window.location.reload();
            }
        };

        document.querySelectorAll<HTMLElement>('.curriculum-row').forEach((row) => {
            row.addEventListener('dragstart', () => {
                dragging = row;
                row.classList.add('is-dragging');
            });
            row.addEventListener('dragend', () => {
                row.classList.remove('is-dragging');
                dragging = null;
                void save();
            });
        });

        lists.forEach((list) => {
            list.addEventListener('dragover', (event) => {
                event.preventDefault();
                if (!dragging) return;
                const target = event.target as HTMLElement | null;
                const row = target?.closest<HTMLElement>('.curriculum-row');
                if (!row) {
                    list.appendChild(dragging);
                    return;
                }
                const rect = row.getBoundingClientRect();
                list.insertBefore(dragging, event.clientY > rect.top + rect.height / 2 ? row.nextSibling : row);
            });
        });
    })();

    // 2. Quiz picker drawer
    (() => {
        const picker = document.querySelector<HTMLElement>('[data-quiz-picker]');
        if (!picker) return;
        const form = picker.querySelector<HTMLFormElement>('[data-quiz-picker-form]');
        const search = picker.querySelector<HTMLInputElement>('[data-quiz-search]');
        const clear = picker.querySelector<HTMLButtonElement>('[data-quiz-clear]');
        const count = picker.querySelector<HTMLElement>('[data-quiz-count]');
        const empty = picker.querySelector<HTMLElement>('[data-quiz-empty]');
        const submit = picker.querySelector<HTMLButtonElement>('[data-quiz-submit]');
        const submitLabel = picker.querySelector<HTMLElement>('[data-quiz-submit-label]');
        const filters = Array.from(picker.querySelectorAll<HTMLButtonElement>('[data-quiz-filter]'));
        const items = Array.from(picker.querySelectorAll<HTMLElement>('[data-quiz-item]'));
        const defaultLabel = submitLabel?.textContent ?? '';
        let activeFilter = 'all';

        document.body.classList.add('has-quiz-picker');
        setBackgroundInert(true);

        const highlight = (node: HTMLElement | null, terms: string[]): void => {
            if (!node) return;
            const text = node.dataset.original ?? node.textContent ?? '';
            node.dataset.original = text;
            node.textContent = '';
            if (!terms.length) {
                node.textContent = text;
                return;
            }
            const lower = text.toLocaleLowerCase('th');
            const ranges: Array<[number, number]> = [];
            terms.forEach((term) => {
                let index = lower.indexOf(term);
                while (term && index !== -1) {
                    ranges.push([index, index + term.length]);
                    index = lower.indexOf(term, index + term.length);
                }
            });
            ranges.sort((a, b) => a[0] - b[0]);
            let cursor = 0;
            ranges.forEach(([start, end]) => {
                if (start < cursor) return;
                node.append(text.slice(cursor, start));
                const mark = document.createElement('mark');
                mark.textContent = text.slice(start, end);
                node.append(mark);
                cursor = end;
            });
            node.append(text.slice(cursor));
        };

        const apply = (): void => {
            const query = (search?.value ?? '').trim().toLocaleLowerCase('th');
            const terms = query.split(/\s+/).filter(Boolean);
            let visible = 0;
            items.forEach((item) => {
                const haystack = item.dataset.search ?? '';
                const matchesText = terms.every((term) => haystack.includes(term));
                const matchesFilter = activeFilter === 'all'
                    || (activeFilter === 'course' && item.dataset.course === '1')
                    || (activeFilter === 'unused' && item.dataset.unused === '1');
                const show = matchesText && matchesFilter;
                item.hidden = !show;
                if (show) {
                    visible += 1;
                    highlight(item.querySelector<HTMLElement>('[data-quiz-title]'), terms);
                    highlight(item.querySelector<HTMLElement>('[data-quiz-course]'), terms);
                }
            });
            if (empty) empty.hidden = visible > 0;
            if (clear) clear.hidden = query === '';
            if (count) count.textContent = `แสดง ${visible} จาก ${items.length} ชุด`;
        };

        const syncSelection = (): void => {
            if (!form) return;
            const checked = form.querySelector<HTMLInputElement>('input[name="quiz_set_id"]:checked');
            items.forEach((item) => item.classList.toggle('is-selected', Boolean(checked && item.contains(checked))));
            if (submit) submit.disabled = !checked;
            if (submitLabel) {
                const titleEl = checked?.closest<HTMLElement>('[data-quiz-item]')?.querySelector<HTMLElement>('[data-quiz-title]');
                const title = titleEl?.dataset.original ?? titleEl?.textContent ?? '';
                submitLabel.textContent = checked ? `เพิ่ม “${title}”` : 'เลือกชุดข้อสอบก่อน';
                if (!checked && !items.length) submitLabel.textContent = defaultLabel;
            }
        };

        search?.addEventListener('input', apply);
        search?.addEventListener('keydown', (event) => {
            const visibleItems = items.filter((item) => !item.hidden);
            if (event.key === 'ArrowDown' && visibleItems.length) {
                event.preventDefault();
                visibleItems[0].querySelector<HTMLInputElement>('input')?.focus();
            }
            if (event.key === 'Enter') {
                event.preventDefault();
                if (visibleItems.length === 1) {
                    const radio = visibleItems[0].querySelector<HTMLInputElement>('input');
                    if (radio) {
                        radio.checked = true;
                        syncSelection();
                        submit?.focus();
                    }
                }
            }
        });
        clear?.addEventListener('click', () => {
            if (search) {
                search.value = '';
                apply();
                search.focus();
            }
        });
        filters.forEach((button) => {
            button.addEventListener('click', () => {
                activeFilter = button.dataset.quizFilter ?? 'all';
                filters.forEach((other) => {
                    other.classList.toggle('is-active', other === button);
                    other.setAttribute('aria-pressed', other === button ? 'true' : 'false');
                });
                apply();
            });
        });
        form?.addEventListener('change', syncSelection);
        form?.addEventListener('submit', () => {
            if (submit && submitLabel) {
                submit.disabled = true;
                submitLabel.textContent = 'กำลังเพิ่ม...';
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && picker.dataset.closeHref) {
                window.location.href = picker.dataset.closeHref;
            }
            if (event.key === 'Tab') {
                const focusable = getVisibleFocusable(picker);
                if (focusable.length) {
                    const first = focusable[0];
                    const last = focusable[focusable.length - 1];
                    if (event.shiftKey && document.activeElement === first) {
                        event.preventDefault();
                        last.focus();
                    } else if (!event.shiftKey && document.activeElement === last) {
                        event.preventDefault();
                        first.focus();
                    }
                }
            }
            if (event.key === '/' && document.activeElement !== search && search) {
                event.preventDefault();
                search.focus();
            }
        });

        apply();
        syncSelection();
    })();

    // 3. Lesson & Section modal drawer
    (() => {
        const modal = document.querySelector<HTMLElement>('[data-curriculum-modal]');
        if (!modal) return;
        document.body.classList.add('has-quiz-picker');
        setBackgroundInert(true);

        let dirty = false;
        let submitting = false;
        modal.addEventListener('input', () => { dirty = true; });
        modal.addEventListener('change', () => { dirty = true; });
        modal.querySelectorAll<HTMLFormElement>('form').forEach((form) => {
            form.addEventListener('submit', (event) => {
                if (event.defaultPrevented) return;
                submitting = true;
                const button = form.querySelector<HTMLButtonElement>('[data-modal-submit]');
                if (button) {
                    button.disabled = true;
                    const label = button.querySelector('span');
                    if (label) label.textContent = 'กำลังบันทึก...';
                }
            });
        });

        const close = (): void => {
            if (dirty && !submitting && !window.confirm('ยังไม่ได้บันทึกการเปลี่ยนแปลง ต้องการปิดหรือไม่?')) {
                return;
            }
            if (modal.dataset.closeHref) {
                window.location.href = modal.dataset.closeHref;
            }
        };

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') close();
            if (event.key === 'Tab') {
                const focusable = getVisibleFocusable(modal);
                if (focusable.length) {
                    const first = focusable[0];
                    const last = focusable[focusable.length - 1];
                    if (event.shiftKey && document.activeElement === first) {
                        event.preventDefault();
                        last.focus();
                    } else if (!event.shiftKey && document.activeElement === last) {
                        event.preventDefault();
                        first.focus();
                    }
                }
            }
        });

        document.querySelectorAll<HTMLElement>('.quiz-picker-close, .curriculum-drawer-backdrop, .curriculum-modal .quiz-picker-link.is-muted')
            .forEach((link) => {
                link.addEventListener('click', (event) => {
                    if (!dirty) return;
                    event.preventDefault();
                    close();
                });
            });

        const sectionForm = modal.querySelector<HTMLFormElement>('[data-section-form]');
        if (!sectionForm) return;
        const title = sectionForm.querySelector<HTMLInputElement>('[data-section-title]');
        const description = sectionForm.querySelector<HTMLTextAreaElement>('[data-section-description]');
        const counter = sectionForm.querySelector<HTMLElement>('[data-char-count]');
        const previewTitle = sectionForm.querySelector<HTMLElement>('[data-section-preview-title]');
        const previewDescription = sectionForm.querySelector<HTMLElement>('[data-section-preview-description]');
        if (!title || !description || !counter || !previewTitle || !previewDescription) return;

        const sync = (): void => {
            const value = title.value.trim();
            counter.textContent = `${title.value.length}/255`;
            previewTitle.textContent = value || 'ชื่อส่วนจะแสดงที่นี่';
            previewTitle.classList.toggle('is-placeholder', value === '');
            const text = description.value.trim();
            previewDescription.textContent = text || 'คำอธิบายของส่วน';
            previewDescription.classList.toggle('is-placeholder', text === '');
            sectionForm.querySelectorAll<HTMLElement>('[data-section-suggestion]').forEach((chip) => {
                chip.classList.toggle('is-active', chip.dataset.sectionSuggestion === value);
            });
        };
        sectionForm.querySelectorAll<HTMLElement>('[data-section-suggestion]').forEach((chip) => {
            chip.addEventListener('click', () => {
                title.value = chip.dataset.sectionSuggestion ?? '';
                dirty = true;
                sync();
                title.focus();
            });
        });
        title.addEventListener('input', sync);
        description.addEventListener('input', sync);
        sync();
    })();

    // 4. Lesson editor type switcher & video duration auto-detector
    (() => {
        const form = document.querySelector<HTMLFormElement>('.lesson-editor-form');
        if (!form) return;
        const typeInputs = Array.from(form.querySelectorAll<HTMLInputElement>('[name="content_type"]'));
        if (!typeInputs.length) return;
        const getTypeValue = (): string => (typeInputs.find((i) => i.checked) ?? typeInputs[0]).value;
        const typeHint = form.querySelector<HTMLElement>('[data-lesson-type-hint]');
        const typeConfig: Record<string, { label: string; placeholder: string; hint: string; rows: number }> = {
            html: { label: 'เนื้อหาบทเรียน', placeholder: 'พิมพ์เนื้อหา หรือวางโค้ด HTML ของบทเรียน', hint: 'รองรับข้อความธรรมดาและ HTML เช่น หัวข้อ รูปภาพ ตาราง', rows: 7 },
            video: { label: 'URL วิดีโอ', placeholder: 'https://www.youtube.com/watch?v=... หรือ https://.../video.mp4', hint: 'ระบบจะบันทึกว่าเรียนจบเมื่อผู้เรียนดูวิดีโอจนจบ', rows: 3 },
            embed: { label: 'Embed code', placeholder: '<iframe src="https://..."></iframe>', hint: 'คัดลอกโค้ดฝังจาก YouTube, Canva, Google Slides หรือเว็บอื่น', rows: 5 },
            google_drive: { label: 'ลิงก์แชร์ Google Drive', placeholder: 'https://drive.google.com/file/d/.../view', hint: '', rows: 2 },
            link: { label: 'URL ลิงก์ภายนอก', placeholder: 'https://...', hint: 'ผู้เรียนจะเห็นปุ่มเปิดลิงก์นี้ในหน้าเรียน', rows: 2 },
        };
        const contentInput = form.querySelector<HTMLTextAreaElement>('[name="content"]');
        const durationInput = form.querySelector<HTMLInputElement>('[name="video_duration_seconds"]');
        const settings = form.querySelector<HTMLElement>('[data-video-settings]');
        const driveSettings = form.querySelector<HTMLElement>('[data-drive-settings]');
        const contentLabel = form.querySelector<HTMLElement>('[data-lesson-content-label]');
        const driveLabel = form.querySelector<HTMLElement>('[data-drive-link-label]');
        const driveError = form.querySelector<HTMLElement>('#lesson-drive-error');
        const detectButton = form.querySelector<HTMLButtonElement>('[data-detect-video-duration]');
        const status = form.querySelector<HTMLElement>('[data-video-duration-status]');
        if (!contentInput || !durationInput || !settings || !driveSettings || !contentLabel || !driveLabel || !detectButton || !status) return;

        const initialContent = contentInput.value.trim();
        let youtubeApiPromise: Promise<void> | null = null;

        type YtWindow = Window & {
            YT?: {
                Player?: new (
                    el: HTMLElement,
                    opts: {
                        videoId: string;
                        events: {
                            onReady: (e: { target: { getDuration: () => number } }) => void;
                            onError: () => void;
                        };
                    }
                ) => { destroy?: () => void };
            };
            onYouTubeIframeAPIReady?: () => void;
        };

        const formatDuration = (seconds: number): string => {
            const total = Math.max(1, Math.round(seconds));
            const minutes = Math.floor(total / 60);
            const remaining = total % 60;
            return minutes > 0 ? `${minutes}:${String(remaining).padStart(2, '0')} นาที` : `${remaining} วินาที`;
        };
        const setStatus = (message: string, isError = false): void => {
            status.textContent = message;
            status.classList.toggle('is-error', isError);
        };
        const updateVisibility = (): void => {
            const currentType = getTypeValue();
            typeInputs.forEach((input) => input.closest('.lesson-type-option')?.classList.toggle('is-selected', input.checked));
            settings.hidden = !['video', 'embed'].includes(currentType);
            const isDrive = currentType === 'google_drive';
            driveSettings.hidden = !isDrive;
            contentLabel.hidden = isDrive;
            driveLabel.hidden = !isDrive;
            const config = typeConfig[currentType] ?? typeConfig.html;
            contentLabel.textContent = config.label;
            contentInput.placeholder = config.placeholder;
            if (typeHint) {
                typeHint.textContent = config.hint;
                typeHint.hidden = config.hint === '';
            }
            contentInput.rows = config.rows;
            contentInput.inputMode = isDrive ? 'url' : '';
            if (isDrive) {
                contentInput.setAttribute('spellcheck', 'false');
                const hasError = Boolean(driveError && !driveError.hidden);
                contentInput.setAttribute('aria-describedby', hasError ? 'lesson-drive-hint lesson-drive-error' : 'lesson-drive-hint');
                if (hasError) contentInput.setAttribute('aria-invalid', 'true');
            } else {
                contentInput.removeAttribute('spellcheck');
                contentInput.removeAttribute('aria-describedby');
                contentInput.removeAttribute('aria-invalid');
            }
        };
        const youtubeIdFromContent = (value: string): string => {
            const match = value.match(/(?:youtu\.be\/|youtube(?:-nocookie)?\.com\/(?:embed\/|shorts\/|live\/|watch\?(?:[^#]*&)?v=))([A-Za-z0-9_-]{6,})/i);
            return match ? match[1] : '';
        };
        const loadYouTubeApi = (): Promise<void> => {
            const ytWin = window as YtWindow;
            if (ytWin.YT?.Player) return Promise.resolve();
            if (youtubeApiPromise) return youtubeApiPromise;
            youtubeApiPromise = new Promise((resolve) => {
                const previousReady = ytWin.onYouTubeIframeAPIReady;
                ytWin.onYouTubeIframeAPIReady = () => {
                    if (typeof previousReady === 'function') previousReady();
                    resolve();
                };
                if (!document.querySelector('script[src="https://www.youtube.com/iframe_api"]')) {
                    const script = document.createElement('script');
                    script.src = 'https://www.youtube.com/iframe_api';
                    document.head.appendChild(script);
                }
            });
            return youtubeApiPromise;
        };
        const detectYouTubeDuration = async (videoId: string): Promise<number> => {
            await loadYouTubeApi();
            const ytWin = window as YtWindow;
            const PlayerCtor = ytWin.YT?.Player;
            if (!PlayerCtor) throw new Error('YouTube API ไม่พร้อมใช้งาน');
            return new Promise((resolve, reject) => {
                const holder = document.createElement('div');
                holder.style.cssText = 'position:fixed;left:-9999px;top:-9999px;width:1px;height:1px;';
                document.body.appendChild(holder);
                let player: { destroy?: () => void } | null = null;
                const finish = <T,>(callback: (v: T) => void, value: T): void => {
                    if (player && typeof player.destroy === 'function') player.destroy();
                    holder.remove();
                    callback(value);
                };
                player = new PlayerCtor(holder, {
                    videoId,
                    events: {
                        onReady: (event) => {
                            const seconds = Math.round(event.target.getDuration());
                            if (seconds > 0) finish(resolve, seconds);
                            else finish(reject, new Error('ไม่พบความยาววิดีโอ'));
                        },
                        onError: () => finish(reject, new Error('YouTube ไม่สามารถอ่านวิดีโอนี้ได้')),
                    },
                });
            });
        };
        const detectNativeDuration = (url: string): Promise<number> => new Promise((resolve, reject) => {
            const video = document.createElement('video');
            video.preload = 'metadata';
            video.onloadedmetadata = () => {
                const seconds = Math.round(video.duration);
                video.removeAttribute('src');
                if (seconds > 0) resolve(seconds);
                else reject(new Error('ไม่พบความยาววิดีโอ'));
            };
            video.onerror = () => reject(new Error('ไม่สามารถอ่านข้อมูลวิดีโอจาก URL นี้ได้'));
            video.src = url;
        });

        detectButton.addEventListener('click', async () => {
            const content = contentInput.value.trim();
            if (!content) {
                setStatus('กรุณาวาง URL หรือ Embed code ก่อนตรวจเวลา', true);
                return;
            }
            detectButton.disabled = true;
            setStatus('กำลังตรวจความยาววิดีโอ...');
            try {
                const youtubeId = youtubeIdFromContent(content);
                const seconds = youtubeId
                    ? await detectYouTubeDuration(youtubeId)
                    : await detectNativeDuration(content);
                durationInput.value = String(seconds);
                setStatus(`ตรวจพบ ${formatDuration(seconds)} และจะนำไปรวมเป็นเวลาเรียนของหลักสูตร`);
            } catch (error) {
                const message = error instanceof Error ? error.message : 'ไม่สามารถตรวจเวลาได้';
                setStatus(`${message} กรุณากรอกจำนวนวินาทีด้วยตนเอง`, true);
            } finally {
                detectButton.disabled = false;
            }
        });

        contentInput.addEventListener('input', () => {
            if (driveError && !driveError.hidden) {
                driveError.hidden = true;
                contentInput.removeAttribute('aria-invalid');
                if (getTypeValue() === 'google_drive') {
                    contentInput.setAttribute('aria-describedby', 'lesson-drive-hint');
                }
            }
            if (contentInput.value.trim() !== initialContent) {
                durationInput.value = '';
                setStatus('เนื้อหาวิดีโอเปลี่ยนแล้ว กรุณาตรวจเวลาใหม่ก่อนบันทึก');
            }
        });
        contentInput.addEventListener('blur', () => {
            if (!settings.hidden && contentInput.value.trim() && !durationInput.value) {
                detectButton.click();
            }
        });
        typeInputs.forEach((input) => input.addEventListener('change', updateVisibility));
        updateVisibility();
    })();
})();
