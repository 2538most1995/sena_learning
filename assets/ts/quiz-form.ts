(() => {
    const addDescribedBy = (input: HTMLInputElement, token: string): void => {
        const current = (input.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
        if (!current.includes(token)) {
            current.push(token);
            input.setAttribute('aria-describedby', current.join(' '));
        }
    };

    const removeDescribedBy = (input: HTMLInputElement, token: string): void => {
        const next = (input.getAttribute('aria-describedby') || '')
            .split(/\s+/)
            .filter((item) => item && item !== token);
        if (next.length) {
            input.setAttribute('aria-describedby', next.join(' '));
        } else {
            input.removeAttribute('aria-describedby');
        }
    };

    document.querySelectorAll<HTMLFormElement>('form[data-quiz-form]').forEach((form) => {
        const notice = form.querySelector<HTMLElement>('[data-quiz-notice]');
        const list = form.querySelector<HTMLElement>('[data-quiz-missing]');
        if (!notice || !list) return;

        const checkQuestion = (question: HTMLElement): boolean => {
            const inputs = Array.from(question.querySelectorAll<HTMLInputElement>('input'));
            const answered = inputs.some((input) =>
                ['radio', 'checkbox'].includes(input.type) ? input.checked : input.value.trim() !== ''
            );
            let error = question.querySelector<HTMLElement>('[data-quiz-error]');
            if (!error) {
                error = document.createElement('p');
                error.dataset.quizError = '';
                error.id = `${question.id}-error`;
                error.className = 'mt-3 font-semibold text-red-700';
                error.textContent = 'กรุณาตอบข้อนี้';
                question.append(error);
            }
            error.hidden = answered;
            inputs.forEach((input) => {
                if (answered) {
                    input.removeAttribute('aria-invalid');
                    removeDescribedBy(input, error!.id);
                } else {
                    input.setAttribute('aria-invalid', 'true');
                    addDescribedBy(input, error!.id);
                }
            });
            return answered;
        };

        const validate = (rebuildNotice = true): HTMLElement[] => {
            const missing: HTMLElement[] = [];
            form.querySelectorAll<HTMLElement>('[data-quiz-question]').forEach((question) => {
                if (!checkQuestion(question)) {
                    missing.push(question);
                }
            });
            if (rebuildNotice) {
                list.replaceChildren();
                for (const question of missing) {
                    const link = document.createElement('a');
                    link.href = `#${question.id}`;
                    link.className = 'inline-flex min-h-[36px] items-center px-2 mr-2 underline';
                    link.textContent = `ข้อที่ ${question.dataset.questionNumber || ''}`;
                    list.append(link);
                }
                notice.hidden = missing.length === 0;
            } else if (missing.length === 0) {
                list.replaceChildren();
                notice.hidden = true;
            }
            return missing;
        };

        list.addEventListener('click', (event) => {
            const target = event.target instanceof Element ? event.target.closest<HTMLAnchorElement>('a') : null;
            if (!target) return;
            const question = document.getElementById(target.hash.slice(1));
            if (question) {
                event.preventDefault();
                question.scrollIntoView({ block: 'center' });
                question.querySelector<HTMLElement>('input')?.focus({ preventScroll: true });
            }
        });

        form.addEventListener('submit', (event) => {
            if (validate(true).length) {
                event.preventDefault();
                notice.focus();
                return;
            }
            const submit = form.querySelector<HTMLButtonElement>('button[type="submit"]');
            if (submit && !submit.disabled) {
                submit.disabled = true;
                submit.dataset.originalText = submit.textContent || '';
                submit.textContent = 'กำลังส่งคำตอบ...';
            }
        });

        const handleAnswerUpdate = (event: Event) => {
            const target = event.target instanceof Element ? event.target.closest<HTMLElement>('[data-quiz-question]') : null;
            if (target && target.querySelector('[aria-invalid]')) {
                checkQuestion(target);
                if (!form.querySelector('[aria-invalid]')) {
                    list.replaceChildren();
                    notice.hidden = true;
                }
            }
        };

        form.addEventListener('input', handleAnswerUpdate);
        form.addEventListener('change', handleAnswerUpdate);
        if (!notice.hidden) validate(true);
    });
})();
