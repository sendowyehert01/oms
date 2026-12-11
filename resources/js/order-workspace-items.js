const wholeAmount = new Intl.NumberFormat('en-PH', { maximumFractionDigits: 0 });

function formatAmount(cents) {
    return wholeAmount.format(cents / 100n) + '.' + String(cents % 100n).padStart(2, '0');
}

function hundredths(value) {
    const [whole, fraction = ''] = value.split('.');
    return BigInt(whole) * 100n + BigInt(fraction.padEnd(2, '0'));
}

function updateItem(row) {
    const quantity = row.querySelector('[data-quantity]');
    const price = row.querySelector('[data-unit-price]');
    const unit = row.querySelector('[data-measurement-unit]').value;
    const isWeight = unit === 'kgs';
    quantity.step = quantity.min = isWeight ? '0.01' : '1';
    row.querySelector('[data-price-unit]').textContent = isWeight ? 'Price per kg.' : 'Price per piece.';

    const decimal = /^\d+(?:\.\d{1,2})?$/;
    const quantityFormat = isWeight ? decimal : /^\d+$/;
    quantity.setCustomValidity(quantity.value && !quantityFormat.test(quantity.value)
        ? (isWeight ? 'Enter a weight with up to two decimal places.' : 'Enter a whole number of pieces.') : '');
    price.setCustomValidity(price.value && !decimal.test(price.value) ? 'Enter a price with up to two decimal places.' : '');
    const subtotal = quantity.validity.valid && price.validity.valid
        ? (hundredths(quantity.value) * hundredths(price.value) + 50n) / 100n : 0n;

    row.dataset.subtotalCents = String(subtotal);
    row.querySelector('[data-subtotal]').value = formatAmount(subtotal);
    row.querySelector('[data-item-name]').textContent = row.querySelector('[id$="-name"]').value.trim() || 'Order item';
    row.querySelector('[data-item-measurement]').textContent = (quantity.value || '0') + ' ' + unit;
    row.querySelector('[data-item-amount]').textContent = '₱' + formatAmount(subtotal);

    for (const choice of row.querySelectorAll('[data-item-choice]')) {
        const other = choice.querySelector('[data-choice-other]');
        const custom = choice.querySelector('[data-choice-select]').value === 'Others';
        other.hidden = !custom;
        const input = other.querySelector('input');
        input.disabled = !custom;
        input.required = custom;
    }
}

export function initializeOrderItems(form) {
    const items = form.querySelector('[data-workspace-items]');
    const template = form.querySelector('[data-workspace-item-template]');
    const addButton = form.querySelector('[data-add-item]');
    const empty = form.querySelector('[data-no-items]');
    const total = form.querySelector('[data-order-total]');
    let nextIndex = 0;

    function updateTotal() {
        let cents = 0n;
        for (const row of items.children) {
            cents += BigInt(row.dataset.subtotalCents);
        }
        total.value = formatAmount(cents);
        empty.hidden = items.childElementCount > 0;
        addButton.disabled = items.childElementCount >= 100;
    }

    function addItem(focus) {
        while (document.getElementById('item-' + nextIndex + '-name')) {
            nextIndex++;
        }
        items.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', String(nextIndex++)));
        const row = items.lastElementChild;
        row.open = true;
        updateItem(row);
        updateTotal();
        if (focus) {
            row.querySelector('[id$="-name"]').focus();
        }
    }

    addButton.addEventListener('click', () => addItem(true));
    items.addEventListener('input', (event) => {
        updateItem(event.target.closest('[data-workspace-item]'));
        updateTotal();
    });
    items.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-remove-item]');
        if (remove) {
            remove.closest('[data-workspace-item]').remove();
            updateTotal();
            addButton.focus();
        }
    });
    form.addEventListener('formdata', ({ formData }) => {
        // Send all 100 items within PHP's input-variable limit, including their specifications.
        const orderItems = new Map();
        for (const [name, value] of Array.from(formData.entries())) {
            const field = /^items\[(\d+)\]\[(\w+)\]$/.exec(name);
            if (!field) {
                continue;
            }
            const [, index, attribute] = field;
            if (!orderItems.has(index)) {
                orderItems.set(index, {});
            }
            orderItems.get(index)[attribute] = value;
            formData.delete(name);
        }
        formData.set('items', JSON.stringify(Array.from(orderItems.values())));
    });
    for (const row of items.children) {
        updateItem(row);
    }
    updateTotal();

    return {
        reset() {
            items.replaceChildren();
            nextIndex = 0;
            addItem(false);
        },
        hasItems() {
            return items.childElementCount > 0;
        },
    };
}
