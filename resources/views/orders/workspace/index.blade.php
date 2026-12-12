<x-app-layout title="Orders">
    <x-page-heading title="Orders">
        <a href="{{ route('orders.index', request()->only('search', 'page')) }}" class="inline-flex min-h-11 items-center rounded-lg px-3 text-sm font-medium text-slate-600 hover:underline dark:text-slate-300">Classic Orders</a>
        <button type="button" data-open-order aria-haspopup="dialog" aria-controls="create-order-dialog" class="inline-flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Create Order</button>
    </x-page-heading>

    <p data-order-success role="status" @if (! session('success')) hidden @endif class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">{{ session('success') }}</p>
    <p data-order-error role="alert" @if (! session('error')) hidden @endif class="mb-6 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800 dark:border-rose-800 dark:bg-rose-950 dark:text-rose-200">{{ session('error') }}</p>
    <noscript><p class="mb-6 text-sm">Use <a href="{{ route('orders.index') }}" class="underline">Classic Orders</a> to enter an order without JavaScript.</p></noscript>

    @fragment('orders-list')
    <section data-orders-list data-list-url="{{ route('orders.workspace.index', ['search' => $search, 'page' => $orders->currentPage()] + $paymentFilter) }}" aria-label="Orders list" class="rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-wrap items-end justify-between gap-4 border-b border-slate-200 p-4 sm:p-6 dark:border-slate-800">
            <div class="min-w-0 grow">
                <x-table-search id="order-search" :action="route('orders.workspace.index', $paymentFilter)" label="Search orders" placeholder="Order number or customer name" :search="$search">
                    @if ($paymentFilter)<input type="hidden" name="payment" value="balance_due">@endif
                </x-table-search>
            </div>
            <nav aria-label="Filter by payment balance" class="inline-flex rounded-lg border border-slate-300 p-1 text-sm font-semibold dark:border-slate-700">
                @foreach (['all' => 'All orders', 'balance_due' => 'Balance due'] as $filter => $label)
                    <a href="{{ route('orders.workspace.index', ($search !== '' ? ['search' => $search] : []) + ($filter === 'balance_due' ? ['payment' => $filter] : [])) }}"
                        @if (($paymentFilter['payment'] ?? 'all') === $filter) aria-current="page" @endif
                        class="inline-flex min-h-10 items-center rounded-md px-3 hover:bg-slate-100 aria-[current=page]:bg-brand-600 aria-[current=page]:text-white dark:hover:bg-slate-800">{{ $label }}</a>
                @endforeach
            </nav>
        </div>
        @include('orders.workspace.table')
        <x-pagination :paginator="$orders" />
    </section>
    @endfragment

    @include('orders.workspace.form')
    <dialog id="record-payment-dialog" data-payment-dialog aria-labelledby="record-payment-title" class="order-entry-dialog payment-dialog dialog-enter m-auto w-[calc(100%_-_1rem)] max-w-xl rounded-2xl border border-slate-200 bg-white text-slate-900 shadow-xl backdrop:bg-slate-950/50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
        <header class="flex shrink-0 items-center justify-between gap-3 border-b border-slate-200 px-4 py-1 dark:border-slate-700">
            <h2 id="record-payment-title" class="text-xl font-semibold">Record payment</h2>
            <button type="button" data-close-payment aria-label="Close Record payment" class="icon-button">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="m5 5 10 10M15 5 5 15" stroke-linecap="round" /></svg>
            </button>
        </header>
        <div data-payment-loading class="p-4 text-sm">
            <p role="status" tabindex="-1"></p>
            <a data-open-payment-page hidden class="mt-2 inline-flex min-h-10 items-center font-semibold text-brand-700 underline dark:text-brand-300">Open payment page</a>
        </div>
    </dialog>
    @if (auth()->user()->isAdmin())
        <x-confirmation-dialog id="delete-order-dialog" title="Delete order" confirm-label="Confirm Delete">
            <p data-delete-message></p>
        </x-confirmation-dialog>
    @endif
</x-app-layout>
