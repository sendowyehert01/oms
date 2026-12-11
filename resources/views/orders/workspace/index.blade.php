<x-app-layout title="Orders">
    <x-page-heading title="Orders">
        <a href="{{ route('orders.index', request()->only('search', 'page')) }}" class="inline-flex min-h-11 items-center rounded-lg px-3 text-sm font-medium text-slate-600 hover:underline dark:text-slate-300">Classic Orders</a>
        <button type="button" data-open-order aria-haspopup="dialog" aria-controls="create-order-dialog" class="inline-flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Create Order</button>
    </x-page-heading>

    <p data-order-success role="status" @if (! session('success')) hidden @endif class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">{{ session('success') }}</p>
    <p data-order-error role="alert" @if (! session('error')) hidden @endif class="mb-6 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800 dark:border-rose-800 dark:bg-rose-950 dark:text-rose-200">{{ session('error') }}</p>
    <noscript><p class="mb-6 text-sm">Use <a href="{{ route('orders.index') }}" class="underline">Classic Orders</a> to enter an order without JavaScript.</p></noscript>

    @fragment('orders-list')
    <section data-orders-list data-list-url="{{ route('orders.workspace.index', ['search' => $search, 'page' => $orders->currentPage()]) }}" aria-label="Orders list" class="rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="border-b border-slate-200 p-4 sm:p-6 dark:border-slate-800">
            <x-table-search id="order-search" :action="route('orders.workspace.index')" label="Search orders" placeholder="Order number or customer name" :search="$search" />
        </div>
        @include('orders.workspace.table')
        <x-pagination :paginator="$orders" />
    </section>
    @endfragment

    @include('orders.workspace.form')
    @if (auth()->user()->isAdmin())
        <x-confirmation-dialog id="delete-order-dialog" title="Delete order" confirm-label="Confirm Delete">
            <p data-delete-message></p>
        </x-confirmation-dialog>
    @endif
</x-app-layout>
