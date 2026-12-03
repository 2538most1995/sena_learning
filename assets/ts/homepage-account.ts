{
    const account = document.querySelector<HTMLDetailsElement>('[data-homepage-account]');
    const opener = account?.querySelector('summary');

    if (account && opener) {
        document.addEventListener('pointerdown', (event) => {
            if (account.open && !event.composedPath().includes(account)) {
                account.open = false;
            }
        });

        document.addEventListener('keydown', (event) => {
            if (account.open && event.key === 'Escape') {
                event.preventDefault();
                account.open = false;
                opener.focus();
            }
        });
    }
}
