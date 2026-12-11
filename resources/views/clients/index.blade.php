<x-app-layout title="Clients">
    @php($listQuery = request()->only('search', 'page'))

    <x-page-heading title="Clients">
        <button type="button" data-open-client-form aria-haspopup="dialog" aria-controls="client-form-dialog" class="inline-flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Create Client</button>
    </x-page-heading>

    @if (session('success'))
        <p role="status" class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">{{ session('success') }}</p>
    @endif
    <x-form-errors />
    <noscript><p class="mb-6 text-sm text-slate-600 dark:text-slate-400">Enable JavaScript to create or update clients.</p></noscript>

    <section aria-label="Clients list" class="rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="border-b border-slate-200 p-4 sm:p-6 dark:border-slate-800">
            <x-table-search id="client-search" :action="route('clients.index')" label="Search clients" placeholder="Customer name, contact person, address, or number" :search="$search" />
        </div>

        <div class="overflow-x-auto lg:overflow-visible" role="region" aria-label="Clients table" tabindex="0">
            <table @class(['w-full text-left text-sm', 'min-w-160 table-fixed' => $clients->isNotEmpty()])>
                <caption class="sr-only">Clients and their contact details</caption>
                @if ($clients->isNotEmpty())
                    <thead class="border-b border-slate-200 bg-slate-50/80 text-xs font-semibold tracking-wide text-slate-500 uppercase dark:border-slate-800 dark:bg-slate-950/40 dark:text-slate-400">
                        <tr>
                            <th scope="col" class="w-[28%] px-6 py-4">Customer Name</th>
                            <th scope="col" class="px-6 py-4">Address</th>
                            <th scope="col" class="w-1/5 px-6 py-4">Contact No.</th>
                            <th scope="col" class="w-36 px-6 py-4 text-right">Actions</th>
                        </tr>
                    </thead>
                @endif
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($clients as $client)
                        <tr>
                            <th scope="row" class="px-6 py-5 font-semibold [overflow-wrap:anywhere]">
                                {{ $client->company_name }}
                                <span class="mt-1 block text-xs font-normal text-slate-500 dark:text-slate-400"><span class="sr-only">Contact person </span>{{ $client->contact_person }}</span>
                            </th>
                            <td class="px-6 py-5 whitespace-pre-line [overflow-wrap:anywhere]">{{ $client->address }}</td>
                            <td class="px-6 py-5 tabular-nums [overflow-wrap:anywhere]">{{ $client->contact_number }}</td>
                            <td class="px-6 py-5">
                                <details name="client-actions" data-client-actions class="group relative ml-auto w-fit">
                                    <summary aria-label="Actions for {{ $client->company_name }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-slate-300 px-3 font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">
                                        Actions
                                        <svg class="size-3 group-open:rotate-180" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m5 8 5 5 5-5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                                    </summary>
                                    <div class="mt-1 rounded-lg border border-slate-200 bg-white p-1 shadow-lg lg:absolute lg:right-0 lg:z-10 lg:w-32 dark:border-slate-700 dark:bg-slate-900">
                                        <button type="button" data-open-client-form aria-haspopup="dialog" aria-controls="client-form-dialog"
                                            data-update-url="{{ route('clients.update', ['client' => $client] + $listQuery) }}"
                                            data-client-values="{{ json_encode($client->only(['company_name', 'contact_person', 'address', 'contact_number']), JSON_THROW_ON_ERROR) }}"
                                            class="flex min-h-11 w-full items-center rounded-md px-3 font-medium hover:bg-slate-100 dark:hover:bg-slate-800">Update</button>
                                        <form method="POST" action="{{ route('clients.destroy', ['client' => $client] + $listQuery) }}" data-delete-client="{{ $client->company_name }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="flex min-h-11 w-full items-center rounded-md px-3 font-medium text-rose-700 hover:bg-rose-50 dark:text-rose-300 dark:hover:bg-rose-950">Delete</button>
                                        </form>
                                    </div>
                                </details>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-6 py-16 text-center font-semibold">{{ $search !== '' ? 'No matching clients' : 'No clients yet' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-pagination :paginator="$clients" resource-label="clients" />
    </section>

    @include('clients.form')

    <x-confirmation-dialog id="delete-client-dialog" title="Delete client" confirm-label="Delete client">
        <p>Delete <strong data-client-name></strong>?</p>
    </x-confirmation-dialog>
</x-app-layout>
