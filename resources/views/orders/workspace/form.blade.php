@php
    $listQuery = request()->only('search', 'page', 'payment');
    $restore = request()->boolean('create') && $errors->any();
    $orderInput = $restore ? session()->getOldInput() : [];
    $key = $orderInput['submission_key'] ?? null;
    $submissionKey = is_string($key) && \Illuminate\Support\Str::isUuid($key) ? $key : (string) \Illuminate\Support\Str::uuid();
@endphp

<dialog id="create-order-dialog" aria-labelledby="create-order-title" data-list-url="{{ route('orders.workspace.index', $listQuery) }}" @if (request()->boolean('create')) data-auto-open @endif @if ($restore) data-restored @endif class="order-entry-dialog dialog-enter m-auto w-[calc(100%_-_1rem)] max-w-2xl rounded-2xl border border-slate-200 bg-white text-slate-900 shadow-xl backdrop:bg-slate-950/50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
    <form method="POST" action="{{ route('orders.workspace.store', $listQuery) }}" data-busy-form="Saving order..." class="flex min-h-0 flex-1 flex-col">
        @csrf
        <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
        <header class="order-entry-header grid shrink-0 grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 border-b border-slate-200 px-4 pt-2 sm:px-6 dark:border-slate-700">
            <h2 id="create-order-title" class="text-xl font-semibold">Create Order</h2>
            <button type="button" data-close-order aria-label="Close Create Order" class="icon-button">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="m5 5 10 10M15 5 5 15" stroke-linecap="round" /></svg>
            </button>
            <div role="tablist" aria-label="Create order" class="col-span-full mt-2 flex">
                @foreach (['client' => 'Client', 'information' => 'Order information', 'items' => 'Order items'] as $panelName => $label)
                    <button type="button" role="tab" id="order-tab-{{ $panelName }}" aria-controls="order-panel-{{ $panelName }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? 0 : -1 }}" class="min-h-10 flex-1 border-b-2 border-transparent px-2 text-sm font-medium whitespace-nowrap text-slate-600 aria-selected:border-brand-600 aria-selected:font-semibold aria-selected:text-brand-700 sm:flex-none sm:px-4 dark:text-slate-300 dark:aria-selected:border-brand-400 dark:aria-selected:text-brand-300">{{ $label }}</button>
                @endforeach
            </div>
        </header>
        <div data-order-panels class="min-h-0 flex-1 overflow-y-auto overscroll-contain p-4 sm:px-6">
            @if ($restore)<p data-order-errors role="alert" tabindex="-1" class="mb-2 text-sm text-rose-700 dark:text-rose-300">{{ $errors->first('order') ?: $errors->first() }}</p>@endif
            <section id="order-panel-client" role="tabpanel" aria-labelledby="order-tab-client">
                <fieldset data-order-client data-url="{{ route('orders.workspace.clients') }}" class="min-w-0">
                    <legend class="mb-2 text-sm font-medium">Select a client <span aria-hidden="true" class="text-rose-600">*</span></legend>
                    <input type="hidden" name="customer_id" value="{{ $selectedClient?->id }}">
                    <div data-selected-client @if (! $selectedClient) hidden @endif class="flex items-center justify-between gap-3 rounded-xl border border-brand-200 bg-brand-50 p-3 dark:border-brand-800 dark:bg-brand-950">
                        <div class="min-w-0 break-words">
                            <strong data-selected-name class="block text-sm">{{ $selectedClient?->company_name }}</strong>
                            <span data-selected-contact class="text-xs text-slate-600 dark:text-slate-400">@if ($selectedClient){{ $selectedClient->contact_person }} · {{ $selectedClient->contact_number }} · #{{ $selectedClient->id }}@endif</span>
                        </div>
                        <button type="button" data-change-client class="min-h-11 rounded-lg px-3 text-sm font-semibold text-brand-700 dark:text-brand-300">Change client</button>
                    </div>
                    <div data-client-choices @if ($selectedClient) hidden @endif>
                        <label for="order-client-search" class="sr-only">Find a client</label>
                        <input id="order-client-search" type="search" maxlength="255" placeholder="Search name, contact person, phone, or client ID" @error('customer_id') aria-invalid="true" aria-describedby="order-client-error" @enderror class="oms-input min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950">
                        <p data-client-status role="status" hidden class="mt-2 text-xs text-slate-600 dark:text-slate-400"></p>
                        <ul data-client-results aria-label="Matching clients" hidden class="mt-2 max-h-40 overflow-y-auto divide-y divide-slate-100 rounded-lg dark:divide-slate-800"></ul>
                        <template data-client-option>
                            <li>
                                <button type="button" class="block min-h-11 w-full rounded-lg px-3 py-2 text-left hover:bg-slate-50 dark:hover:bg-slate-800">
                                    <strong class="block break-words text-sm"></strong>
                                    <span class="block break-words text-xs text-slate-600 dark:text-slate-400"></span>
                                </button>
                            </li>
                        </template>
                        <div class="flex items-center gap-2 text-sm font-medium text-brand-700 dark:text-brand-300">
                            <button type="button" data-client-previous hidden class="min-h-11 px-2">Previous clients</button>
                            <button type="button" data-client-next hidden class="min-h-11 px-2">Next clients</button>
                            <button type="button" data-client-retry hidden class="min-h-11 px-2">Retry search</button>
                            <a data-register-client hidden href="{{ route('clients.index') }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center px-2 underline">Open Clients in a new tab</a>
                        </div>
                    </div>
                    @error('customer_id')<p id="order-client-error" role="alert" class="mt-2 text-sm text-rose-700 dark:text-rose-300">{{ $message }}</p>@enderror
                </fieldset>
            </section>
            <section id="order-panel-information" role="tabpanel" aria-labelledby="order-tab-information" hidden>
                <h3 class="sr-only">Order information</h3>
                <div class="order-entry-grid">
                    <x-form-input name="order_date" label="Order date" type="date" :value="$orderInput['order_date'] ?? now()->toDateString()" />
                    <x-form-input name="target_delivery_date" label="Target delivery date" type="date" :required="false" :value="$orderInput['target_delivery_date'] ?? ''" />
                    <x-form-select name="terms_of_payment" label="Terms of Payment" :options="\App\PaymentTerm::values()" :value="$orderInput['terms_of_payment'] ?? ''" placeholder="Select terms of payment" />
                    @if (auth()->user()->isAdmin())
                        <x-form-input name="payment_due_date" label="Payment due date" type="date" :required="false" :value="$orderInput['payment_due_date'] ?? ''" />
                    @endif
                </div>
                <div class="mt-3 flex items-center gap-3 text-sm font-medium">
                    Initial order status <input type="hidden" name="status" value="Pending"><x-order-status status="Pending" />
                </div>
            </section>
            @include('orders.workspace.items')
        </div>
        <div class="flex shrink-0 justify-end gap-3 border-t border-slate-200 px-4 py-2 sm:px-6 dark:border-slate-700">
            <button type="button" data-close-order class="min-h-11 rounded-lg border border-slate-300 px-4 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">Cancel</button>
            <button type="submit" class="min-h-11 rounded-lg bg-brand-600 px-5 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-50">Save order</button>
        </div>
    </form>
</dialog>
