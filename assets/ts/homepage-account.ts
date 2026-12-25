(() => {
    const accounts = Array.from(document.querySelectorAll<HTMLDetailsElement>('[data-homepage-account]'));
    if (!accounts.length) return;

    document.addEventListener('pointerdown', (event) => {
        const path = event.composedPath();
        for (const account of accounts) {
            if (account.open && !path.includes(account)) {
                account.open = false;
            }
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        for (const account of accounts) {
            if (account.open) {
                event.preventDefault();
                account.open = false;
                account.querySelector<HTMLElement>('summary')?.focus();
            }
        }
    });
})();
