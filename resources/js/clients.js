const formDialog = document.getElementById('client-form-dialog');
const clientForm = formDialog.querySelector('form');
const deleteDialog = document.getElementById('delete-client-dialog');
let pendingDeleteForm = null;

function closeActionsMenu(trigger) {
    const menu = trigger.closest('[data-client-actions]');
    if (menu) {
        menu.open = false;
        menu.querySelector('summary').focus();
    }
}

document.querySelectorAll('[data-open-client-form]').forEach((button) => {
    button.addEventListener('click', () => {
        const updateUrl = button.dataset.updateUrl;
        const values = JSON.parse(button.dataset.clientValues ?? '{}');
        clientForm.action = updateUrl ?? clientForm.dataset.createUrl;
        clientForm.elements.namedItem('_method').disabled = !updateUrl;
        formDialog.querySelector('#client-form-title').textContent = updateUrl ? 'Update client' : 'Create client';
        clientForm.querySelector('[type="submit"]').textContent = updateUrl ? 'Save changes' : 'Create client';

        for (const field of clientForm.querySelectorAll('input:not([type="hidden"]), textarea')) {
            field.value = values[field.name] ?? '';
        }

        closeActionsMenu(button);
        formDialog.showModal();
    });
});

formDialog.querySelector('[data-client-form-cancel]').addEventListener('click', () => formDialog.close());
formDialog.addEventListener('close', () => {
    formDialog.querySelector('[data-client-form-errors]')?.remove();
    clientForm.querySelectorAll('[aria-invalid="true"]').forEach((field) => {
        document.getElementById(field.getAttribute('aria-describedby'))?.remove();
        field.removeAttribute('aria-invalid');
        field.removeAttribute('aria-describedby');
    });
});

if (formDialog.hasAttribute('data-open-on-error')) {
    formDialog.showModal();
    clientForm.querySelector('[aria-invalid="true"]')?.focus();
}

document.querySelectorAll('[data-delete-client]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        pendingDeleteForm = form;
        closeActionsMenu(form);
        deleteDialog.querySelector('[data-client-name]').textContent = form.dataset.deleteClient;
        deleteDialog.showModal();
    });
});

deleteDialog.querySelector('[data-confirmation-confirm]').addEventListener('click', () => {
    pendingDeleteForm?.submit();
    deleteDialog.close();
});
deleteDialog.addEventListener('close', () => { pendingDeleteForm = null; });
