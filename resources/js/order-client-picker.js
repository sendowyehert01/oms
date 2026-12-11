export function initializeClientPicker(fieldset) {
    const clientId = fieldset.querySelector('[name="customer_id"]');
    const search = fieldset.querySelector('[type="search"]');
    const selected = fieldset.querySelector('[data-selected-client]');
    const choices = fieldset.querySelector('[data-client-choices]');
    const change = fieldset.querySelector('[data-change-client]');
    const results = fieldset.querySelector('[data-client-results]');
    const option = fieldset.querySelector('[data-client-option]');
    const status = fieldset.querySelector('[data-client-status]');
    const previous = fieldset.querySelector('[data-client-previous]');
    const next = fieldset.querySelector('[data-client-next]');
    const retry = fieldset.querySelector('[data-client-retry]');
    const register = fieldset.querySelector('[data-register-client]');
    let page = 1;
    let timer;
    let request;

    function clearResults() {
        clearTimeout(timer);
        request?.abort();
        results.replaceChildren();
        results.hidden = true;
        previous.hidden = next.hidden = retry.hidden = register.hidden = true;
        status.hidden = true;
        status.textContent = '';
    }

    function showSelection() {
        const hasClient = clientId.value !== '';
        selected.hidden = !hasClient;
        choices.hidden = hasClient;
        search.disabled = hasClient;
        search.setCustomValidity(hasClient ? '' : 'Select a client from the search results.');
    }

    function clientOption(client) {
        const row = option.content.firstElementChild.cloneNode(true);
        const contact = [client.contact_person, client.contact_number, '#' + client.id].filter(Boolean).join(' · ');
        row.querySelector('strong').textContent = client.company_name;
        row.querySelector('span').textContent = contact;
        row.querySelector('button').addEventListener('click', () => {
            clientId.value = client.id;
            selected.querySelector('[data-selected-name]').textContent = client.company_name;
            selected.querySelector('[data-selected-contact]').textContent = contact;
            fieldset.querySelector('#order-client-error')?.remove();
            search.removeAttribute('aria-invalid');
            search.removeAttribute('aria-describedby');
            showSelection();
            change.focus();
        });
        return row;
    }

    function findClients(requestedPage = 1, delay = 0, focusResults = false) {
        clearResults();
        const query = search.value.trim();
        if (query === '') {
            return;
        }

        const controller = new AbortController();
        request = controller;
        page = requestedPage;
        const url = new URL(fieldset.dataset.url);
        url.searchParams.set('search', query);
        url.searchParams.set('page', String(page));
        status.hidden = false;
        status.textContent = 'Loading clients…';

        timer = setTimeout(async () => {
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: controller.signal });
                if (!response.ok) {
                    throw new Error('Client search failed');
                }
                const matches = await response.json();
                if (controller.signal.aborted) {
                    return;
                }
                results.replaceChildren(...matches.data.map(clientOption));
                results.hidden = matches.data.length === 0;
                previous.hidden = !matches.prev_page_url;
                next.hidden = !matches.next_page_url;
                register.hidden = matches.data.length > 0;
                status.textContent = matches.data.length
                    ? 'Select a client · Page ' + matches.current_page
                    : 'No matching clients.';
                if (focusResults) {
                    (results.querySelector('button') ?? search).focus();
                }
            } catch {
                if (controller.signal.aborted) {
                    return;
                }
                status.textContent = 'Unable to load clients. Try the search again.';
                retry.hidden = false;
                if (focusResults) {
                    retry.focus();
                }
            }
        }, delay);
    }

    function reset() {
        clientId.value = '';
        search.value = '';
        clearResults();
        showSelection();
    }

    search.addEventListener('input', () => findClients(1, 250));
    search.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.isComposing) {
            event.preventDefault();
            findClients(1, 0, true);
        }
    });
    previous.addEventListener('click', () => findClients(page - 1, 0, true));
    next.addEventListener('click', () => findClients(page + 1, 0, true));
    retry.addEventListener('click', () => findClients(page, 0, true));
    register.addEventListener('click', () => {
        window.addEventListener('focus', () => {
            if (fieldset.closest('dialog').open && !clientId.value) {
                findClients();
            }
        }, { once: true });
    });
    change.addEventListener('click', () => {
        reset();
        search.focus();
    });

    return {
        open() {
            showSelection();
            if (!clientId.value) {
                findClients();
            }
        },
        reset,
    };
}
