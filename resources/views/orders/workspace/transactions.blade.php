@php($pages = array_chunk($summary['payments'], 2))
<section role="tabpanel" id="record-panel-transactions" aria-labelledby="record-tab-transactions" tabindex="0"
    @if ($activeTab !== 'transactions') hidden @endif class="flex min-h-0 flex-1 flex-col">
    <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain">
        @forelse ($pages as $payments)
            <ol data-transaction-page @unless ($loop->first) hidden @endunless class="divide-y divide-slate-200 px-4 dark:divide-slate-700">
                @foreach ($payments as $payment)
                    <li class="grid grid-cols-2 gap-x-3 py-2 text-sm">
                        <div class="min-w-0">
                            <time datetime="{{ $payment['date'] }}" class="font-semibold">{{ \Illuminate\Support\Carbon::parse($payment['date'])->format('M j, Y') }}</time>
                            <p class="text-xs text-slate-600 dark:text-slate-300">{{ $payment['type'] }}</p>
                            @if ($payment['receipt_url'])
                                <a href="{{ $payment['receipt_url'] }}" download title="{{ $payment['receipt_name'] }}"
                                    class="block w-fit max-w-full truncate text-xs font-medium text-brand-700 underline underline-offset-2 dark:text-brand-300"><span class="sr-only">Download </span>{{ $payment['receipt_name'] ?? 'Receipt' }}</a>
                            @else
                                <span class="block text-xs text-slate-500 dark:text-slate-400">No receipt</span>
                            @endif
                        </div>
                        <div class="min-w-0 text-right tabular-nums [overflow-wrap:anywhere]">
                            <p class="font-semibold"><span class="sr-only">Payment amount </span>₱<x-money :cents="$payment['amount_in_cents']" /></p>
                            <p class="text-xs text-slate-600 dark:text-slate-300">Balance after payment <span class="block">₱<x-money :cents="$payment['balance_after_in_cents']" /></span></p>
                        </div>
                    </li>
                @endforeach
            </ol>
        @empty
            <p class="p-4 text-sm text-slate-600 dark:text-slate-300">No payments recorded yet.</p>
        @endforelse
    </div>
    <div class="flex shrink-0 items-center justify-end gap-2 border-t border-slate-200 px-3 py-2 dark:border-slate-700">
        @if (count($pages) > 1)
            <nav aria-label="Transaction pages" class="mr-auto flex items-center gap-1 text-xs">
                <button type="button" data-transaction-previous disabled class="min-h-11 rounded-md px-1.5 font-semibold hover:bg-slate-100 disabled:opacity-40 dark:hover:bg-slate-800">Previous</button>
                <span role="status" class="text-center tabular-nums">Page <span data-transaction-page-number>1</span> of {{ count($pages) }}</span>
                <button type="button" data-transaction-next class="min-h-11 rounded-md px-1.5 font-semibold hover:bg-slate-100 disabled:opacity-40 dark:hover:bg-slate-800">Next</button>
            </nav>
        @endif
        <button type="button" data-close-payment class="min-h-11 rounded-lg border border-slate-300 px-4 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">Close</button>
    </div>
</section>
