<form method="POST" enctype="multipart/form-data" action="{{ route('orders.payments.store', ['order' => $order]) }}"
    data-record-payment data-payment-balance="{{ \App\MoneyAmount::decimal($summary['balance_in_cents']) }}"
    data-payment-downpayment="{{ $requiredDownpaymentInCents === null ? '' : \App\MoneyAmount::decimal($requiredDownpaymentInCents) }}"
    data-payment-first="{{ $firstPayment ? '1' : '0' }}"
    @class(['flex min-h-0 flex-1 flex-col' => $inDialog, 'mt-6 space-y-6' => ! $inDialog])>
    @csrf
    <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
    @if ($inDialog)
        <input type="hidden" name="expected_balance_in_cents" value="{{ $summary['balance_in_cents'] }}">
    @endif
    <section aria-label="Payment received" @class([
        'payment-panels min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 py-3' => $inDialog,
        'oms-surface rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6 dark:border-slate-800 dark:bg-slate-900' => ! $inDialog,
    ])>
        @if ($inDialog)
            <p id="record-payment-error" data-payment-error role="alert" tabindex="-1" hidden class="mb-2 text-sm font-medium text-rose-700 dark:text-rose-300"></p>
        @else
            <h2 class="mb-5 text-lg font-semibold">Payment received</h2>
        @endif
        <div @if ($inDialog) role="tabpanel" id="record-panel-payment" aria-labelledby="record-tab-payment" @if ($activeTab !== 'payment') hidden @endif @endif>
            <div @class(['payment-fields grid' => $inDialog, 'grid gap-4 sm:grid-cols-3' => ! $inDialog])>
                <x-form-input name="amount" label="Amount (PHP)" type="number" :value="$inDialog ? $defaultAmount : old('amount', $defaultAmount)" min="0.01" :max="\App\MoneyAmount::decimal($summary['balance_in_cents'])" step="0.01" inputmode="decimal" data-payment-amount :readonly="$forceFullPayment" />
                <x-form-input name="payment_date" label="Date" type="date" :value="$inDialog ? now()->toDateString() : old('payment_date', now()->toDateString())" />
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
                                <option value="{{ $value }}" @selected(($inDialog ? $defaultPaymentType : old('payment_type', $defaultPaymentType)) === $value)>{{ $label }}</option>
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
        </div>
        <div @if ($inDialog) role="tabpanel" id="record-panel-receipt" aria-labelledby="record-tab-receipt" hidden @endif>
            @if ($receiptUploadsAvailable)
                <div @class(['mt-6' => ! $inDialog])>
                    <x-form-input name="receipt" label="Receipt or payment screenshot" type="file" :required="false" accept="image/jpeg,image/png,application/pdf,.jpg,.jpeg,.png,.pdf" aria-describedby="receipt-help" />
                    <p id="receipt-help" class="mt-2 text-sm text-slate-500 dark:text-slate-400">Optional. JPG, PNG, or PDF, up to 5 MB.@unless ($inDialog) After a failed submission, select the file again.@endunless</p>
                    <p data-receipt-feedback role="status" hidden class="mt-2 rounded-lg border border-brand-100 bg-brand-50 px-3 py-2 text-xs text-brand-800 dark:border-brand-900 dark:bg-brand-950 dark:text-brand-200">
                        <span data-receipt-filename class="block truncate font-semibold"></span>
                        <span data-receipt-message></span>
                    </p>
                </div>
            @else
                <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">Receipt uploads are currently unavailable. You can still record a payment without a receipt.</p>
            @endif
        </div>
    </section>
    <div @class(['flex flex-wrap justify-end gap-3', 'shrink-0 border-t border-slate-200 px-4 py-2 dark:border-slate-700' => $inDialog, 'form-actions' => ! $inDialog])>
        @if ($inDialog)
            <button type="button" data-close-payment class="min-h-11 rounded-lg border border-slate-300 px-4 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">Cancel</button>
        @else
            <a href="{{ route('orders.show', ['order' => $order]) }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-5 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">Back to order</a>
        @endif
        <button type="submit" data-submit-payment class="inline-flex min-h-11 items-center rounded-lg bg-brand-600 px-5 text-sm font-semibold text-white hover:bg-brand-700 disabled:cursor-wait disabled:opacity-60">Record payment</button>
    </div>
</form>
