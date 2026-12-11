@php
    $submittedItems = $orderInput['items'] ?? [[]];
    if (is_string($submittedItems)) {
        $submittedItems = json_decode($submittedItems, true);
    }
    $items = is_array($submittedItems) ? array_slice(array_filter($submittedItems, 'is_int', ARRAY_FILTER_USE_KEY), 0, 100, true) : [];
@endphp

<section aria-labelledby="workspace-items-heading" class="oms-surface min-w-0 rounded-2xl border border-slate-200 bg-white p-4 sm:p-5 dark:border-slate-800 dark:bg-slate-900">
    <div class="mb-4 flex items-center justify-between gap-3">
        <h3 id="workspace-items-heading" class="text-lg font-semibold">Order items</h3>
        <button type="button" data-add-item class="min-h-11 rounded-lg border border-brand-200 px-4 text-sm font-semibold text-brand-700 hover:bg-brand-50 disabled:opacity-50 dark:border-brand-800 dark:text-brand-300 dark:hover:bg-brand-950">Add item</button>
    </div>
    <div data-workspace-items class="space-y-3">
        @foreach ($items as $index => $item)
            @include('orders.workspace.item', ['item' => is_array($item) ? $item : [], 'expanded' => $loop->first])
        @endforeach
    </div>
    <template data-workspace-item-template>
        @include('orders.workspace.item', ['index' => '__INDEX__', 'item' => [], 'expanded' => false])
    </template>
    <p data-no-items role="status" @if ($items !== []) hidden @endif class="py-4 text-sm text-slate-600 dark:text-slate-400">Add at least one item to this order.</p>
    <div class="mt-5 flex items-center justify-between gap-3 border-t border-slate-200 pt-4 dark:border-slate-800">
        <span class="font-semibold">Total amount (PHP)</span>
        <output data-order-total aria-live="polite" class="text-xl font-semibold tabular-nums">0.00</output>
    </div>
</section>
