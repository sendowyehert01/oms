export function initializePaymentFields(form) {
    const amountInput = form.querySelector('[data-payment-amount]');
    const typeInput = form.querySelector('[data-payment-type]');

    if (typeInput) {
        typeInput.addEventListener('change', () => {
            if (typeInput.value === 'full_payment') {
                amountInput.value = form.dataset.paymentBalance;
            } else if (form.dataset.paymentFirst === '1' && form.dataset.paymentDownpayment) {
                amountInput.value = form.dataset.paymentDownpayment;
            }
        });
    }

    const receipt = form.elements.receipt;
    const receiptFeedback = form.querySelector('[data-receipt-feedback]');
    if (receipt && receiptFeedback) {
        receipt.addEventListener('change', () => {
            const file = receipt.files?.[0];
            receiptFeedback.hidden = !file;
            if (file) {
                const size = (file.size / 1024 / 1024).toFixed(2);
                const oversized = file.size > 5 * 1024 * 1024;
                const filename = receiptFeedback.querySelector('[data-receipt-filename]');
                filename.textContent = file.name;
                filename.title = file.name;
                receiptFeedback.setAttribute('role', oversized ? 'alert' : 'status');
                receiptFeedback.querySelector('[data-receipt-message]').textContent = oversized
                    ? `${size} MB. Choose a file no larger than 5 MB.`
                    : `${size} MB. Ready to attach when you record the payment.`;
            }
        });
    }
}

const form = document.querySelector('[data-record-payment]');
if (form) {
    initializePaymentFields(form);
    const submitButton = form.querySelector('[data-submit-payment]');
    let isSubmitting = false;

    form.addEventListener('submit', (event) => {
        if (isSubmitting) {
            event.preventDefault();
            return;
        }

        isSubmitting = true;
        submitButton.disabled = true;
        submitButton.textContent = 'Recording payment...';
        form.setAttribute('aria-busy', 'true');
    });

    window.addEventListener('pageshow', () => {
        isSubmitting = false;
        submitButton.disabled = false;
        submitButton.textContent = 'Record payment';
        form.removeAttribute('aria-busy');
    });
}
