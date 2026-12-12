<div data-payment-content data-order-id="{{ $order->id }}" class="flex min-h-0 flex-1 flex-col">
    <div class="payment-context shrink-0 border-b border-slate-200 bg-slate-50 px-4 py-2 dark:border-slate-700 dark:bg-slate-950/40">
        <p class="flex items-baseline gap-2 text-sm">
            <strong class="shrink-0">{{ $orderNumber }}</strong>
            <span class="truncate" title="{{ $order->customer->company_name }}">{{ $order->customer->company_name }}</span>
        </p>
        <p class="truncate text-xs text-slate-600 dark:text-slate-300" title="{{ $order->terms_of_payment }}">
            Payment terms · {{ $order->terms_of_payment ?? 'Not specified' }}
        </p>
        <dl class="mt-2 grid grid-cols-3 gap-2 text-xs">
            @foreach (['total_amount_in_cents' => 'Order total', 'total_paid_in_cents' => 'Total paid', 'balance_in_cents' => 'Balance due'] as $field => $label)
                <div class="min-w-0"><dt class="text-slate-600 dark:text-slate-300">{{ $label }}</dt><dd class="font-semibold tabular-nums [overflow-wrap:anywhere]">₱<x-money :cents="$summary[$field]" /></dd></div>
            @endforeach
        </dl>
    </div>
    <div role="tablist" aria-label="Record payment" class="flex shrink-0 border-b border-slate-200 px-3 dark:border-slate-700">
        @foreach (['payment' => 'Payment', 'receipt' => 'Receipt', 'transactions' => 'Transactions'] as $key => $label)
            <button type="button" role="tab" id="record-tab-{{ $key }}" aria-controls="record-panel-{{ $key }}"
                aria-selected="{{ $activeTab === $key ? 'true' : 'false' }}" tabindex="{{ $activeTab === $key ? 0 : -1 }}"
                class="min-h-10 border-b-2 border-transparent px-3 text-sm font-medium aria-selected:border-brand-600 aria-selected:text-brand-700 dark:aria-selected:text-brand-300">{{ $label }}</button>
        @endforeach
    </div>
    @if ($canRecordPayment)
        @include('orders.payment-form')
    @else
        <section role="tabpanel" id="record-panel-payment" aria-labelledby="record-tab-payment" tabindex="0" hidden class="flex-1 p-4 text-sm">
            {{ $summary['balance_in_cents'] === 0 ? 'No payment is due. This order has no remaining balance.' : 'You can view the payments recorded for this order in Transactions.' }}
        </section>
        <section role="tabpanel" id="record-panel-receipt" aria-labelledby="record-tab-receipt" tabindex="0" hidden class="flex-1 p-4 text-sm">
            Open Transactions to download receipts attached to recorded payments.
        </section>
    @endif
    @include('orders.workspace.transactions')
    @unless ($canRecordPayment)
        <div class="payment-readonly-footer flex justify-end border-t border-slate-200 px-4 py-2 dark:border-slate-700">
            <button type="button" data-close-payment class="min-h-11 rounded-lg border border-slate-300 px-4 text-sm font-semibold dark:border-slate-700">Close</button>
        </div>
    @endunless
</div>
