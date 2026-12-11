@php
    $submittedItems = $orderInput['items'] ?? [[]];
    if (is_string($submittedItems)) {
        $submittedItems = json_decode($submittedItems, true);
    }
    $items = is_array($submittedItems) ? array_slice(array_filter($submittedItems, 'is_int', ARRAY_FILTER_USE_KEY), 0, 100, true) : [];
@endphp

<section id="order-panel-items" role="tabpanel" aria-labelledby="order-tab-items" hidden>
    <div class="mb-2 flex items-center gap-2">
        <label for="order-item-picker" class="sr-only">Item to edit</label>
        <select id="order-item-picker" data-item-picker class="oms-input h-10 min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-2 text-sm font-medium dark:border-slate-700 dark:bg-slate-950"></select>
        <button type="button" data-add-item class="min-h-10 shrink-0 rounded-lg border border-brand-200 px-3 text-sm font-semibold text-brand-700 hover:bg-brand-50 disabled:opacity-50 dark:border-brand-800 dark:text-brand-300 dark:hover:bg-brand-950">Add item</button>
        <button type="button" data-remove-item aria-label="Remove selected item" class="min-h-10 shrink-0 rounded-lg px-2 text-sm font-medium text-rose-700 hover:bg-rose-50 disabled:opacity-50 dark:text-rose-300 dark:hover:bg-rose-950">Remove</button>
    </div>
    <div data-workspace-items>
        @foreach ($items as $index => $item)
            @include('orders.workspace.item', ['item' => is_array($item) ? $item : [], 'active' => $loop->first])
        @endforeach
    </div>
    <template data-workspace-item-template>
        @include('orders.workspace.item', ['index' => '__INDEX__', 'item' => [], 'active' => false])
    </template>
    <p data-no-items role="status" @if ($items !== []) hidden @endif class="py-4 text-sm text-slate-600 dark:text-slate-400">Add at least one item to this order.</p>
    <div class="mt-3 flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-t border-slate-200 pt-2 text-sm tabular-nums dark:border-slate-700">
        <span>Item subtotal <strong>₱<output data-subtotal>0.00</output></strong></span>
        <span>Order total <strong>₱<output data-order-total aria-live="polite">0.00</output></strong></span>
    </div>
</section>
