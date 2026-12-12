<x-app-layout title="Record Payment">
    <x-page-heading title="Record payment" eyebrow="Order payment" :description="'Enter the amount received for '.$orderNumber.'.'" />

    <x-order-creation-progress :step="4" />
    <x-form-errors />

    @if (session('success'))
        <p role="status" class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">{{ session('success') }}</p>
    @endif

    <section aria-labelledby="customer-heading" class="oms-surface rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6 dark:border-slate-800 dark:bg-slate-900">
        <h2 id="customer-heading" class="mb-5 text-lg font-semibold">Order summary</h2>
        <dl class="grid gap-5 break-words sm:grid-cols-3">
            <div><dt class="text-sm text-slate-500 dark:text-slate-400">Order number</dt><dd class="mt-1 font-semibold">{{ $orderNumber }}</dd></div>
            <div><dt class="text-sm text-slate-500 dark:text-slate-400">Customer</dt><dd class="mt-1 font-semibold">{{ $order->customer->company_name }}</dd></div>
            <div><dt class="text-sm text-slate-500 dark:text-slate-400">Terms of Payment</dt><dd class="mt-1 font-medium">{{ $order->terms_of_payment ?? 'Not specified' }}</dd></div>
        </dl>
    </section>

    <x-payment-summary :summary="$summary" />

    @if ($summary['balance_in_cents'] > 0)
        @include('orders.payment-form')
    @else
        <p role="status" class="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">No payment is due. This order has no remaining balance.</p>
        <a href="{{ route('orders.show', ['order' => $order]) }}" class="mt-6 inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-5 text-sm font-semibold hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 dark:border-slate-700 dark:hover:bg-slate-800">Back to order</a>
    @endif
</x-app-layout>
