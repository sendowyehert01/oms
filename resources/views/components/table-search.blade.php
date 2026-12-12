@props(['id', 'action', 'label', 'placeholder', 'search' => ''])

<form action="{{ $action }}" method="GET" role="search">
    {{ $slot }}
    <label for="{{ $id }}" class="mb-2 block text-sm font-medium text-slate-700 dark:text-slate-200">{{ $label }}</label>
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
        <div class="relative flex-1 sm:max-w-md">
            <svg class="pointer-events-none absolute top-3.5 left-3.5 size-5 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <circle cx="10.5" cy="10.5" r="6.5" />
                <path stroke-linecap="round" d="m16 16 4 4" />
            </svg>
            <input
                id="{{ $id }}"
                type="search"
                name="search"
                value="{{ $search }}"
                placeholder="{{ $placeholder }}"
                class="min-h-12 w-full rounded-lg border border-slate-300 bg-white py-3 pr-3 pl-11 text-sm placeholder:text-slate-400 focus:border-brand-600 focus:outline-2 focus:outline-brand-600 dark:border-slate-700 dark:bg-slate-950"
            >
        </div>
        <button type="submit" class="inline-flex min-h-12 items-center justify-center rounded-lg bg-brand-600 px-5 text-sm font-semibold text-white transition hover:bg-brand-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
            Search
        </button>
        @if ($search !== '')
            <a href="{{ $action }}" class="inline-flex min-h-12 items-center justify-center rounded-lg px-3 text-sm font-medium text-slate-600 hover:text-brand-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 dark:text-slate-300 dark:hover:text-brand-300">
                Clear search
            </a>
        @endif
    </div>
</form>
