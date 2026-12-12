<div class="overflow-x-auto xl:overflow-visible" role="region" aria-label="Orders table" tabindex="0">
    <table class="w-full min-w-190 text-left text-sm">
        <caption class="sr-only">Orders and their totals in Philippine pesos</caption>
        <thead class="border-b border-slate-200 bg-slate-50/80 text-xs font-semibold tracking-wide text-slate-500 uppercase dark:border-slate-800 dark:bg-slate-950/40 dark:text-slate-400">
            <tr>
                <th scope="col" class="px-5 py-4">Order No.</th>
                <th scope="col" class="px-5 py-4">Customer Name</th>
                <th scope="col" class="px-5 py-4">Order Date</th>
                <th scope="col" class="px-5 py-4">Order Status</th>
                <th scope="col" class="px-5 py-4 text-right">Total Amount</th>
                <th scope="col" class="px-5 py-4 text-right">Actions</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            @forelse ($orders as $order)
                @php($orderLink = ['order' => $order['id'], 'from' => 'workspace', 'search' => $search, 'page' => $orders->currentPage()] + $paymentFilter)
                <tr>
                    <th scope="row" class="px-5 py-5 font-semibold whitespace-nowrap text-brand-700 dark:text-brand-300">{{ $order['number'] }}</th>
                    <td class="max-w-64 px-5 py-5 font-medium [overflow-wrap:anywhere]">{{ $order['customer_name'] }}</td>
                    <td class="px-5 py-5 whitespace-nowrap"><time datetime="{{ $order['order_date'] }}">{{ \Illuminate\Support\Carbon::parse($order['order_date'])->format('M j, Y') }}</time></td>
                    <td class="px-5 py-5 whitespace-nowrap"><x-order-status :status="$order['status']" /></td>
                    <td class="px-5 py-5 text-right font-medium whitespace-nowrap tabular-nums">
                        ₱<x-money :cents="$order['total_amount_in_cents']" />
                        <small class="block text-xs text-slate-600 dark:text-slate-300">
                            {{ $order['payment_status'] }}
                            @if ($order['balance_in_cents'] > 0)
                                · ₱<x-money :cents="$order['balance_in_cents']" /> due
                            @endif
                        </small>
                    </td>
                    <td class="px-5 py-5">
                        <details name="order-actions" data-order-actions data-order-id="{{ $order['id'] }}" class="group relative ml-auto w-fit">
                            <summary aria-label="Actions for {{ $order['number'] }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-slate-300 px-3 font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">
                                Actions
                                <svg class="size-3 group-open:rotate-180" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m5 8 5 5 5-5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                            </summary>
                            <div class="mt-1 rounded-lg border border-slate-200 bg-white p-1 shadow-lg xl:absolute xl:right-0 xl:z-10 xl:w-40 dark:border-slate-700 dark:bg-slate-900">
                                <a href="{{ route('orders.show', $orderLink) }}" data-view-order class="flex min-h-11 items-center rounded-md px-3 font-medium hover:bg-slate-100 dark:hover:bg-slate-800">View</a>
                                @if ($order['can_record_payment'])
                                    <a href="{{ route('orders.payments.create', $orderLink) }}" data-record-order-payment aria-haspopup="dialog" aria-controls="record-payment-dialog" class="flex min-h-11 items-center rounded-md px-3 font-medium hover:bg-slate-100 dark:hover:bg-slate-800">Record payment</a>
                                @endif
                                <a href="{{ route('orders.payments.index', $orderLink) }}" data-order-transactions aria-haspopup="dialog" aria-controls="record-payment-dialog" class="flex min-h-11 items-center rounded-md px-3 font-medium hover:bg-slate-100 dark:hover:bg-slate-800">Transactions</a>
                                @if (auth()->user()->isAdmin())
                                    <button type="button" disabled data-delete-order data-order-number="{{ $order['number'] }}" data-delete-url="{{ route('orders.destroy', $orderLink) }}" class="flex min-h-11 w-full items-center rounded-md px-3 font-medium text-rose-700 hover:bg-rose-50 dark:text-rose-300 dark:hover:bg-rose-950">Delete</button>
                                @endif
                            </div>
                        </details>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-5 py-14 text-center font-semibold">{{ $search !== '' ? 'No matching orders' : ($paymentFilter ? 'No orders with a balance due' : 'No orders yet') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
