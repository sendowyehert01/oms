import { initializeClientPicker } from './order-client-picker.js';
import { initializeOrderItems } from './order-workspace-items.js';

const dialog = document.getElementById('create-order-dialog');
const openButton = document.querySelector('[data-open-order]');
const form = dialog.querySelector('form');
const picker = initializeClientPicker(form.querySelector('[data-order-client]'));
const items = initializeOrderItems(form);
let submitted = false;

function activateTab(tab) {
    for (const sibling of tab.parentElement.querySelectorAll('[role="tab"]')) {
        const active = sibling === tab;
        sibling.setAttribute('aria-selected', String(active));
        sibling.tabIndex = active ? 0 : -1;
        document.getElementById(sibling.getAttribute('aria-controls')).hidden = !active;
    }
    form.querySelector('[data-order-panels]').scrollTop = 0;
}

function revealField(field) {
    const row = field.closest('[data-workspace-item]');
    if (row) {
        items.showItem(row);
    }
    const panels = [];
    for (let panel = field.closest('[role="tabpanel"]'); panel; panel = panel.parentElement.closest('[role="tabpanel"]')) {
        panels.unshift(panel);
    }
    for (const panel of panels) {
        activateTab(document.getElementById(panel.getAttribute('aria-labelledby')));
    }
    field.focus();
}

function openOrder() {
    const listUrl = new URL(window.location.href);
    listUrl.searchParams.delete('create');
    const action = new URL(form.action);
    action.search = listUrl.search;
    form.action = action;
    dialog.dataset.listUrl = listUrl.href;
    activateTab(document.getElementById('order-tab-client'));
    picker.open();
    dialog.showModal();
    const field = form.querySelector('[aria-invalid="true"]:not(:disabled)')
        ?? (!items.hasItems() && dialog.hasAttribute('data-restored') ? form.querySelector('[data-add-item]') : null)
        ?? dialog.querySelector('[data-order-errors]')
        ?? form.querySelector('[type="search"]:enabled')
        ?? form.querySelector('[data-change-client]');
    revealField(field);
}

form.addEventListener('click', (event) => {
    const tab = event.target.closest('[role="tab"]');
    if (tab) {
        activateTab(tab);
    }
});
form.addEventListener('keydown', (event) => {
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

form.noValidate = true;
form.addEventListener('submit', (event) => {
    if (submitted) {
        event.preventDefault();
        return;
    }
    const invalid = form.querySelector('input:invalid, select:invalid, textarea:invalid');
    if (invalid) {
        event.preventDefault();
        revealField(invalid);
        invalid.reportValidity();
    } else if (!items.hasItems()) {
        event.preventDefault();
        revealField(form.querySelector('[data-add-item]'));
    } else {
        submitted = true;
    }
});
openButton.addEventListener('click', openOrder);
dialog.querySelectorAll('[data-close-order]').forEach((button) => {
    button.addEventListener('click', () => {
        if (!submitted) {
            dialog.close();
        }
    });
});
dialog.addEventListener('cancel', (event) => {
    if (submitted) {
        event.preventDefault();
    }
});
dialog.addEventListener('close', () => {
    picker.reset();
    if (dialog.hasAttribute('data-restored')) {
        window.location.replace(dialog.dataset.listUrl);
        return;
    }
    form.reset();
    items.reset();
    window.history.replaceState(window.history.state, '', dialog.dataset.listUrl);
    openButton.focus();
});
window.addEventListener('pageshow', (event) => {
    if (event.persisted && submitted) {
        window.location.replace(dialog.dataset.listUrl);
    }
});
if (dialog.hasAttribute('data-auto-open')) {
    openOrder();
}
