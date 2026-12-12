export function activateTab(tab) {
    for (const sibling of tab.parentElement.querySelectorAll('[role="tab"]')) {
        const active = sibling === tab;
        sibling.setAttribute('aria-selected', String(active));
        sibling.tabIndex = active ? 0 : -1;
        document.getElementById(sibling.getAttribute('aria-controls')).hidden = !active;
    }
    const panel = document.getElementById(tab.getAttribute('aria-controls'));
    const panels = panel.closest('[data-order-panels], .payment-panels');
    if (panels) {
        panels.scrollTop = 0;
    }
}

export function initializeFormTabs(container) {
    container.addEventListener('click', (event) => {
        const tab = event.target.closest('[role="tab"]');
        if (tab) {
            activateTab(tab);
        }
    });
    container.addEventListener('keydown', (event) => {
        const tab = event.target.closest('[role="tab"]');
        if (!tab || event.altKey || event.ctrlKey || event.metaKey) {
            return;
        }
        const tabs = Array.from(tab.parentElement.querySelectorAll('[role="tab"]'));
        const position = tabs.indexOf(tab);
        const next = {
            ArrowLeft: (position + tabs.length - 1) % tabs.length,
            ArrowRight: (position + 1) % tabs.length,
            Home: 0,
            End: tabs.length - 1,
        }[event.key];
        if (next !== undefined) {
            event.preventDefault();
            activateTab(tabs[next]);
            tabs[next].focus();
        }
    });
}
