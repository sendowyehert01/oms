import './order-payment-dialog.js';
import { activateTab, initializeFormTabs } from './form-tabs.js';
import { initializeClientPicker } from './order-client-picker.js';
import { initializeOrderItems } from './order-workspace-items.js';

const dialog = document.getElementById('create-order-dialog');
const openButton = document.querySelector('[data-open-order]');
const form = dialog.querySelector('form');
const picker = initializeClientPicker(form.querySelector('[data-order-client]'));
const items = initializeOrderItems(form);
let submitted = false;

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

initializeFormTabs(form);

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
