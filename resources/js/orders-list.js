export function replaceOrdersList(html) {
    const updated = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-orders-list]');
    if (!updated) {
        return false;
    }

    document.querySelector('[data-orders-list]').replaceWith(updated);
    window.history.replaceState(window.history.state, '', updated.dataset.listUrl);
    document.dispatchEvent(new Event('orders-list-updated'));
    return true;
}
