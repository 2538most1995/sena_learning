(() => {
    // 1. Account dropdown light-dismiss & Escape handling
    const accounts = Array.from(document.querySelectorAll<HTMLDetailsElement>('[data-homepage-account]'));
    if (accounts.length) {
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
    }

    // 2. Dashboard Stats Hub Popup Dialog (Progress / Certificates / Categories)
    const hubDialog = document.getElementById('nh-hub-dialog') as HTMLDialogElement | null;
    if (!hubDialog || typeof hubDialog.showModal !== 'function') return;

    const hubTabs = Array.from(hubDialog.querySelectorAll<HTMLButtonElement>('[data-hub-tab]'));
    const hubPanels = Array.from(hubDialog.querySelectorAll<HTMLElement>('.nh-hub-panel'));

    const activateHubTab = (tabId: string, focusTab = false): boolean => {
        const targetPanel = document.getElementById(`nh-hub-panel-${tabId}`);
        if (!targetPanel) return false;
        hubTabs.forEach((tab) => {
            const isMatch = tab.dataset.hubTab === tabId;
            tab.setAttribute('aria-selected', isMatch ? 'true' : 'false');
            tab.tabIndex = isMatch ? 0 : -1;
            if (isMatch && focusTab) tab.focus();
        });
        hubPanels.forEach((panel) => {
            panel.hidden = panel !== targetPanel;
        });
        return true;
    };

    const openHubModal = (tabId: string): void => {
        if (!activateHubTab(tabId)) {
            const firstId = hubTabs[0]?.dataset.hubTab;
            if (firstId) activateHubTab(firstId);
        }
        if (!hubDialog.open) {
            hubDialog.showModal();
        }
    };

    // Open triggers inside Stats card
    document.addEventListener('click', (event) => {
        const trigger = (event.target as HTMLElement | null)?.closest<HTMLButtonElement>('[data-hub-open]');
        if (!trigger) return;
        const tabId = trigger.dataset.hubOpen;
        if (tabId) openHubModal(tabId);
    });

    // Tab switching & keyboard arrows inside dialog
    hubTabs.forEach((tab, idx) => {
        tab.tabIndex = tab.getAttribute('aria-selected') === 'true' ? 0 : (idx === 0 ? 0 : -1);
        tab.addEventListener('click', () => {
            const id = tab.dataset.hubTab;
            if (id) activateHubTab(id);
        });
    });

    const tablist = hubDialog.querySelector<HTMLElement>('.nh-hub-tabs[role="tablist"]');
    tablist?.addEventListener('keydown', (event) => {
        const cur = hubTabs.findIndex((t) => t === document.activeElement);
        if (cur === -1) return;
        let next = -1;
        if (event.key === 'ArrowRight') next = (cur + 1) % hubTabs.length;
        else if (event.key === 'ArrowLeft') next = (cur - 1 + hubTabs.length) % hubTabs.length;
        else if (event.key === 'Home') next = 0;
        else if (event.key === 'End') next = hubTabs.length - 1;
        if (next !== -1) {
            event.preventDefault();
            const id = hubTabs[next].dataset.hubTab;
            if (id) activateHubTab(id, true);
        }
    });

    // Intercept top/bottom nav anchor clicks for embedded sections so they open the popup directly
    const hashToTab: Record<string, string> = {
        '#learning-progress': 'progress',
        '#learning-certificates': 'certificates',
        '#learning-categories': 'categories',
    };

    document.addEventListener('click', (event) => {
        const link = (event.target as HTMLElement | null)?.closest<HTMLAnchorElement>('a[href^="#learning-"]');
        if (!link) return;
        const href = link.getAttribute('href') ?? '';
        const tabId = hashToTab[href];
        if (tabId && document.getElementById(`nh-hub-panel-${tabId}`)) {
            event.preventDefault();
            openHubModal(tabId);
        }
    });

    // Open popup automatically when returning from certificate.php (#learning-certificates)
    const checkHashAndOpen = (): void => {
        const tabId = hashToTab[window.location.hash];
        if (tabId && document.getElementById(`nh-hub-panel-${tabId}`)) {
            openHubModal(tabId);
        }
    };
    checkHashAndOpen();
    window.addEventListener('hashchange', checkHashAndOpen);

    // Clear returnValue on close per Modern Web Guidance
    hubDialog.addEventListener('close', () => {
        hubDialog.returnValue = '';
    });

    // Safari / older browser light-dismiss fallback when closedby="any" is not natively supported
    if (!('closedBy' in HTMLDialogElement.prototype)) {
        const isOutside = (event: PointerEvent): boolean => {
            const rect = hubDialog.getBoundingClientRect();
            return (
                event.clientX < rect.left
                || event.clientX > rect.right
                || event.clientY < rect.top
                || event.clientY > rect.bottom
            );
        };
        let pressedOutside = false;
        hubDialog.addEventListener('pointerdown', (event) => {
            pressedOutside = isOutside(event);
        });
        hubDialog.addEventListener('pointerup', (event) => {
            if (pressedOutside && isOutside(event)) {
                hubDialog.close();
            }
            pressedOutside = false;
        });
    }
})();
