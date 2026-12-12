import { activateTab, initializeFormTabs } from './form-tabs.js';
import { initializePaymentFields } from './record-payment.js';
import { replaceOrdersList } from './orders-list.js';

const dialog = document.querySelector('[data-payment-dialog]');
const loading = dialog.querySelector('[data-payment-loading]');
const loadingStatus = loading.querySelector('[role="status"]');
const fallback = loading.querySelector('[data-open-payment-page]');
let trigger;
let controller;
let submitting = false;

function showField(field) {
    const panel = field.closest('[role="tabpanel"]');
    if (panel) {
        activateTab(document.getElementById(panel.getAttribute('aria-labelledby')));
    }
    field.focus();
}

function showError(form, message, field) {
    const notice = form.querySelector('[data-payment-error]');
    notice.textContent = message;
    notice.hidden = false;
    if (field && field.type !== 'hidden') {
        field.setAttribute('aria-invalid', 'true');
        field.setAttribute('aria-errormessage', notice.id);
        if (field.name === 'receipt') {
            form.querySelector('[data-receipt-feedback]').hidden = true;
        }
        showField(field);
    } else {
        notice.focus();
    }
}

function clearError(form) {
    form.querySelector('[data-payment-error]').hidden = true;
    for (const field of form.querySelectorAll('[aria-errormessage]')) {
        field.removeAttribute('aria-invalid');
        field.removeAttribute('aria-errormessage');
    }
}

function setSubmitting(busy) {
    submitting = busy;
    dialog.setAttribute('aria-busy', String(busy));
    dialog.querySelectorAll('[data-close-payment], [data-submit-payment], [role="tab"]').forEach(button => {
        button.disabled = busy;
    });
    const save = dialog.querySelector('[data-submit-payment]');
    if (save) {
        save.textContent = busy ? 'Recording payment…' : 'Record payment';
    }
}

function initializeTransactionPages(content) {
    const pages = content.querySelectorAll('[data-transaction-page]');
    if (pages.length < 2) {
        return;
    }
    const previous = content.querySelector('[data-transaction-previous]');
    const next = content.querySelector('[data-transaction-next]');
    const number = content.querySelector('[data-transaction-page-number]');
    let current = 0;

    function showPage(index) {
        pages[current].hidden = true;
        current = index;
        pages[current].hidden = false;
        number.textContent = String(current + 1);
        const focused = document.activeElement;
        previous.disabled = current === 0;
        next.disabled = current === pages.length - 1;
        if (focused === next && next.disabled) {
            previous.focus();
        } else if (focused === previous && previous.disabled) {
            next.focus();
        }
    }

    previous.addEventListener('click', () => showPage(current - 1));
    next.addEventListener('click', () => showPage(current + 1));
}

async function refreshList() {
    const url = document.querySelector('[data-orders-list]').dataset.listUrl;
    const response = await fetch(url, { headers: { 'X-Orders-Fragment': '1' }, cache: 'no-store' });
    if (!response.ok || !replaceOrdersList(await response.text())) {
        throw new Error('Refresh Orders to see the latest balance.');
    }
}

async function loadPayment(previousForm) {
    const { signal } = controller;
    const response = await fetch(trigger.href, {
        headers: { 'X-Payment-Dialog': '1' },
        cache: 'no-store',
        signal,
    });
    if (!response.ok) {
        throw new Error(response.status === 404 ? 'This order is no longer available.' : 'Payment details could not be loaded.');
    }
    const content = new DOMParser().parseFromString(await response.text(), 'text/html').querySelector('[data-payment-content]');
    signal.throwIfAborted();
    if (!content || content.dataset.orderId !== trigger.closest('[data-order-actions]').dataset.orderId) {
        throw new Error('Payment details could not be loaded.');
    }

    const form = content.querySelector('[data-record-payment]');
    if (form) {
        if (previousForm) {
            const old = previousForm.elements;
            const fields = form.elements;
            fields.submission_key.value = old.submission_key.value;
            fields.payment_date.value = old.payment_date.value;
            if (!fields.amount.readOnly) {
                fields.payment_type.value = old.payment_type.value;
                fields.amount.value = fields.payment_type.value === 'full_payment' ? form.dataset.paymentBalance : old.amount.value;
            }
            if (fields.receipt && old.receipt?.files.length) {
                fields.receipt.files = old.receipt.files;
            }
        }
        initializePaymentFields(form);
        form.noValidate = true;
        if (form.elements.receipt?.files.length) {
            form.elements.receipt.dispatchEvent(new Event('change'));
        }
    }

    loading.hidden = true;
    dialog.querySelector('[data-payment-content]')?.remove();
    dialog.append(content);
    initializeFormTabs(content);
    initializeTransactionPages(content);
    const selectedTab = content.querySelector('[role="tab"][aria-selected="true"]');
    if (form && selectedTab.id === 'record-tab-payment') {
        form.elements.amount.focus();
    } else {
        selectedTab.focus();
    }
    return form;
}

document.addEventListener('click', async (event) => {
    const link = event.target.closest('[data-record-order-payment], [data-order-transactions]');
    if (!link || !dialog.showModal || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
        return;
    }
    event.preventDefault();
    trigger = link;
    controller = new AbortController();
    const signal = controller.signal;
    link.closest('[data-order-actions]').open = false;
    loading.hidden = false;
    fallback.hidden = true;
    fallback.href = link.href;
    fallback.textContent = link.hasAttribute('data-order-transactions') ? 'View order details' : 'Open payment page';
    loadingStatus.textContent = 'Loading payment details…';
    dialog.showModal();
    loadingStatus.focus();
    try {
        const form = await loadPayment();
        if (!form && link.hasAttribute('data-record-order-payment')) {
            await refreshList();
        }
    } catch (error) {
        if (!signal.aborted) {
            loading.hidden = false;
            loadingStatus.textContent = error instanceof TypeError ? 'Check your connection and try again.' : error.message;
            fallback.hidden = false;
        }
    }
});

dialog.addEventListener('click', (event) => {
    if (event.target.closest('[data-close-payment]') && !submitting) {
        dialog.close();
    }
});
dialog.addEventListener('cancel', (event) => {
    if (submitting) {
        event.preventDefault();
    }
});
dialog.addEventListener('input', (event) => {
    if (event.target.hasAttribute('aria-errormessage')) {
        clearError(event.target.form);
    }
});
dialog.addEventListener('close', () => {
    controller?.abort();
    dialog.querySelector('[data-payment-content]')?.remove();
    const id = trigger.closest('[data-order-actions]').dataset.orderId;
    const focusTarget = document.querySelector('[data-order-actions][data-order-id="' + id + '"] > summary')
        ?? document.querySelector('[data-order-actions] > summary, #order-search');
    focusTarget?.focus();
});

dialog.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (submitting) {
        return;
    }
    const form = event.target;
    clearError(form);
    const invalid = form.querySelector('input:invalid, select:invalid');
    if (invalid) {
        showField(invalid);
        invalid.reportValidity();
        return;
    }

    setSubmitting(true);
    try {
        const response = await fetch(form.action, {
            method: 'POST',
            headers: { Accept: 'application/json' },
            body: new FormData(form),
        });
        if (response.status === 413) {
            showError(form, 'Choose a receipt no larger than 5 MB.', form.elements.receipt);
            return;
        }
        if (response.status === 401 || response.status === 419) {
            throw new Error('Your session expired. Reload Orders and sign in to record the payment.');
        }
        const result = await response.json();
        if (response.status === 422) {
            const [name, messages] = Object.entries(result.errors)[0];
            if (name === 'expected_balance_in_cents') {
                const updated = await loadPayment(form);
                if (updated) {
                    showError(updated, messages[0], updated.elements.amount);
                }
                await refreshList();
            } else {
                showError(form, messages[0], form.elements.namedItem(name));
            }
            return;
        }
        if (!response.ok) {
            throw new Error(result.message || 'The payment could not be saved.');
        }

        try {
            await refreshList();
        } catch {
            window.location.assign(document.querySelector('[data-orders-list]').dataset.listUrl);
            return;
        }
        const notice = document.querySelector('[data-order-success]');
        notice.textContent = result.message;
        notice.hidden = false;
        document.querySelector('[data-order-error]').hidden = true;
        dialog.close();
    } catch (error) {
        const current = dialog.querySelector('[data-record-payment]');
        const message = error instanceof TypeError || error instanceof SyntaxError
            ? 'The server could not confirm the payment. Check your connection and retry this form.'
            : error.message;
        if (current) {
            showError(current, message);
        } else {
            loading.hidden = false;
            loadingStatus.textContent = message;
        }
    } finally {
        setSubmitting(false);
    }
});
