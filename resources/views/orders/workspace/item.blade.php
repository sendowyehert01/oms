<details data-workspace-item name="workspace-order-items" @if ($expanded ?? false) open @endif class="rounded-xl border border-slate-200 dark:border-slate-700">
    <summary class="flex min-h-12 items-center justify-between gap-3 rounded-xl px-4 py-3 text-sm hover:bg-slate-50 dark:hover:bg-slate-800">
        <span class="min-w-0">
            <strong data-item-name class="block break-words">{{ is_scalar($item['product_name'] ?? '') && filled($item['product_name'] ?? '') ? $item['product_name'] : 'Order item' }}</strong>
            <span data-item-measurement class="block text-xs text-slate-500 dark:text-slate-400"></span>
        </span>
        <span class="flex shrink-0 items-center gap-3">
            <span data-item-amount class="font-semibold tabular-nums"></span>
            <svg class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="m5 8 5 5 5-5" stroke-linecap="round" stroke-linejoin="round" /></svg>
        </span>
    </summary>
    <div class="p-3 pt-0"><x-order-item :index="$index" :item="$item" /></div>
</details>
