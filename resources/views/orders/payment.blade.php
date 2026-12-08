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
        <form method="POST" enctype="multipart/form-data" action="{{ route('orders.payments.store', ['order' => $order]) }}" data-record-payment data-payment-balance="{{ \App\MoneyAmount::decimal($summary['balance_in_cents']) }}" data-payment-downpayment="{{ $requiredDownpaymentInCents === null ? '' : \App\MoneyAmount::decimal($requiredDownpaymentInCents) }}" data-payment-first="{{ $firstPayment ? '1' : '0' }}" class="mt-6 space-y-6">
            @csrf
            <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
            <section aria-labelledby="payment-heading" class="oms-surface rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6 dark:border-slate-800 dark:bg-slate-900">
                <h2 id="payment-heading" class="mb-5 text-lg font-semibold">Payment received</h2>
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-form-input name="amount" label="Amount (PHP)" type="number" :value="old('amount', $defaultAmount)" min="0.01" :max="\App\MoneyAmount::decimal($summary['balance_in_cents'])" step="0.01" inputmode="decimal" data-payment-amount :readonly="$forceFullPayment" />
                    <x-form-input name="payment_date" label="Date" type="date" :value="old('payment_date', now()->toDateString())" />
                    @if ($forceFullPayment)
                        <input type="hidden" name="payment_type" value="full_payment">
                        <div>
                            <p class="mb-2 text-sm font-medium">Payment type</p>
                            <p class="flex min-h-12 items-center font-medium">Fully Paid - required for COD</p>
                        </div>
                    @else
                        <div>
                            <label for="payment_type" class="mb-2 block text-sm font-medium">Payment type <span aria-hidden="true" class="text-rose-600">*</span></label>
                            <select id="payment_type" name="payment_type" required data-payment-type class="oms-input min-h-12 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm focus:outline-2 focus:outline-brand-500 dark:border-slate-700 dark:bg-slate-950" @if ($errors->has('payment_type')) aria-invalid="true" aria-describedby="payment_type-error" @endif>
                                @foreach ($paymentTypes as $value => $label)
                                    <option value="{{ $value }}" @selected(old('payment_type', $defaultPaymentType) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('payment_type')<p id="payment_type-error" class="mt-2 text-sm text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                        </div>
                    @endif
                </div>
                @if ($term === \App\PaymentTerm::Cod)
                    <p class="mt-4 text-sm text-slate-500 dark:text-slate-400">COD requires full payment of the remaining balance before delivery can be confirmed.</p>
                @elseif ($term === \App\PaymentTerm::Downpayment && $firstPayment)
                    <p class="mt-4 text-sm text-slate-500 dark:text-slate-400">The first payment must be a 50% downpayment of <x-money :cents="$requiredDownpaymentInCents" />, or the full balance. The remaining balance may be paid in installments.</p>
                @elseif ($term === \App\PaymentTerm::Downpayment)
                    <p class="mt-4 text-sm text-slate-500 dark:text-slate-400">The remaining balance may be paid in installments. Choose Fully Paid for the final settlement.</p>
                @else
                    <p class="mt-4 text-sm text-slate-500 dark:text-slate-400">Downpayment leaves a balance. Fully Paid settles the exact remaining balance.</p>
                @endif
                @if ($receiptUploadsAvailable)
                    <div class="mt-6">
                        <x-form-input name="receipt" label="Receipt or payment screenshot" type="file" :required="false" accept="image/jpeg,image/png,application/pdf,.jpg,.jpeg,.png,.pdf" aria-describedby="receipt-help" />
                        <p id="receipt-help" class="mt-2 text-sm text-slate-500 dark:text-slate-400">Optional. JPG, PNG, or PDF, up to 5 MB. After a failed submission, select the file again.</p>
                        <p data-receipt-feedback role="status" hidden class="mt-3 break-words rounded-lg border border-brand-100 bg-brand-50 p-3 text-xs text-brand-800 dark:border-brand-900 dark:bg-brand-950 dark:text-brand-200"></p>
                    </div>
                @else
                    <p class="mt-6 text-sm text-slate-500 dark:text-slate-400">Receipt uploads are currently unavailable. You can still record a payment without a receipt.</p>
                @endif
            </section>
            <div class="form-actions flex flex-wrap justify-end gap-3">
                <a href="{{ route('orders.show', ['order' => $order]) }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-5 text-sm font-semibold hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 dark:border-slate-700 dark:hover:bg-slate-800">Back to order</a>
                <button type="submit" data-submit-payment class="inline-flex min-h-11 items-center rounded-lg bg-brand-600 px-5 text-sm font-semibold text-white hover:bg-brand-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 disabled:cursor-wait disabled:opacity-60">Record payment</button>
            </div>
        </form>
    @else
        <p role="status" class="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">No payment is due. This order has no remaining balance.</p>
        <a href="{{ route('orders.show', ['order' => $order]) }}" class="mt-6 inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-5 text-sm font-semibold hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 dark:border-slate-700 dark:hover:bg-slate-800">Back to order</a>
    @endif
</x-app-layout>
