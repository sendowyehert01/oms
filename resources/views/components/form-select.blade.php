@props(['name', 'label', 'id' => null, 'options' => [], 'value' => '', 'required' => true, 'placeholder' => null])

@php
    $inputId = $id ?? $name;
    $oldValue = old($name, $value);
    $selectedValue = is_scalar($oldValue) ? (string) $oldValue : '';
@endphp

<div>
    <label for="{{ $inputId }}" class="mb-2 block text-sm font-medium">{{ $label }} @if ($required)<span aria-hidden="true" class="text-rose-600">*</span>@endif</label>
    <select
        id="{{ $inputId }}"
        name="{{ $name }}"
        @required($required)
        @if ($errors->has($name)) aria-invalid="true" aria-describedby="{{ $inputId }}-error" @endif
        {{ $attributes->class(['oms-input min-h-12 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm focus:outline-2 focus:outline-brand-500 dark:border-slate-700 dark:bg-slate-950']) }}
    >
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $option)
            <option value="{{ $option }}" @selected($selectedValue === (string) $option)>{{ $option }}</option>
        @endforeach
    </select>
    @error($name)<p id="{{ $inputId }}-error" class="mt-2 text-sm text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
</div>
