@php
    $hasErrors = $errors->getBag('client')->any();
    $editId = $hasErrors ? request()->integer('edit') : null;
    $createUrl = route('clients.store', $listQuery);
@endphp

<dialog id="client-form-dialog" aria-labelledby="client-form-title" @if ($hasErrors) data-open-on-error @endif class="dialog-enter m-auto max-h-[calc(100dvh_-_2rem)] w-[calc(100%_-_2rem)] max-w-2xl overflow-y-auto rounded-2xl border border-slate-200 bg-white p-5 text-slate-900 shadow-xl backdrop:bg-slate-950/50 sm:p-6 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
    <h2 id="client-form-title" class="mb-5 text-xl font-semibold">{{ $editId ? 'Update client' : 'Create client' }}</h2>
    @if ($hasErrors)
        <div data-client-form-errors><x-form-errors error-bag="client" /></div>
    @endif
    <form method="POST" action="{{ $editId ? route('clients.update', ['client' => $editId] + $listQuery) : $createUrl }}" data-create-url="{{ $createUrl }}" data-busy-form="Saving client..." class="space-y-5">
        @csrf
        <input type="hidden" name="_method" value="PUT" @disabled(! $editId)>

        <div class="grid gap-5 sm:grid-cols-2">
            <x-form-input name="company_name" label="Customer name" :value="$hasErrors ? old('company_name') : ''" error-bag="client" maxlength="255" autocomplete="organization" autofocus />
            <x-form-input name="contact_person" label="Contact person" :value="$hasErrors ? old('contact_person') : ''" error-bag="client" maxlength="255" autocomplete="name" />
        </div>
        <x-form-textarea name="address" label="Address" :value="$hasErrors ? old('address') : ''" error-bag="client" required maxlength="2000" autocomplete="street-address" />
        <x-form-input name="contact_number" label="Contact No." type="tel" :value="$hasErrors ? old('contact_number') : ''" error-bag="client" maxlength="30" autocomplete="tel" />

        <div class="flex flex-wrap justify-end gap-3">
            <button type="button" data-client-form-cancel class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-4 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">Cancel</button>
            <button type="submit" class="min-h-11 rounded-lg bg-brand-600 px-5 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-50">{{ $editId ? 'Save changes' : 'Create client' }}</button>
        </div>
    </form>
</dialog>
