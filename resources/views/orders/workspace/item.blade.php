@php
    $fieldName = 'items['.$index.']';
    $errorKey = 'items.'.$index.'.';
    $itemId = 'item-'.$index;
    $unit = $item['unit'] ?? 'pcs';
@endphp

<div data-workspace-item data-item-index="{{ $index }}" @if (! $active) hidden @endif>
    <div role="tablist" aria-label="Item fields" class="mb-3 flex rounded-lg bg-slate-100 p-1 dark:bg-slate-800">
        @foreach (['details' => 'Details', 'specifications' => 'Specifications', 'finishing' => 'Finishing'] as $section => $label)
            <button type="button" role="tab" id="{{ $itemId }}-tab-{{ $section }}" aria-controls="{{ $itemId }}-panel-{{ $section }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? 0 : -1 }}" class="min-h-8 flex-1 rounded-md px-2 text-sm font-medium text-slate-600 aria-selected:bg-white aria-selected:text-slate-900 aria-selected:shadow-sm dark:text-slate-300 dark:aria-selected:bg-slate-700 dark:aria-selected:text-white">{{ $label }}</button>
        @endforeach
    </div>

    <div id="{{ $itemId }}-panel-details" role="tabpanel" aria-labelledby="{{ $itemId }}-tab-details" class="order-entry-grid">
        <x-form-input :name="$fieldName.'[product_name]'" :id="$itemId.'-name'" :error="$errorKey.'product_name'" label="Item name" :value="$item['product_name'] ?? ''" maxlength="255" data-item-name />
        <div>
            <label for="{{ $itemId }}-unit" class="mb-1 block text-sm font-medium">Measurement unit</label>
            <select id="{{ $itemId }}-unit" name="{{ $fieldName }}[unit]" required data-measurement-unit
                @if ($errors->has($errorKey.'unit')) aria-invalid="true" aria-describedby="{{ $itemId }}-unit-error" @endif
                class="oms-input w-full rounded-lg border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950">
                @foreach (\App\Models\OrderItem::MEASUREMENT_UNITS as $option)
                    <option value="{{ $option }}" @selected($unit === $option)>{{ $option }}</option>
                @endforeach
            </select>
            @error($errorKey.'unit')<p id="{{ $itemId }}-unit-error" class="mt-1 text-sm text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
        </div>
        <x-form-input :name="$fieldName.'[quantity]'" :id="$itemId.'-quantity'" :error="$errorKey.'quantity'" label="Quantity" type="number" :value="$item['quantity'] ?? 1" :min="$unit === 'kgs' ? '0.01' : '1'" :step="$unit === 'kgs' ? '0.01' : '1'" :max="\App\Models\OrderItem::MAX_QUANTITY" data-quantity />
        <div>
            <x-form-input :name="$fieldName.'[unit_price]'" :id="$itemId.'-price'" :error="$errorKey.'unit_price'" label="Unit price (PHP)" type="number" :value="$item['unit_price'] ?? ''" min="0" max="999999.99" step="0.01" data-unit-price />
            <p data-price-unit class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $unit === 'kgs' ? 'Price per kg.' : 'Price per piece.' }}</p>
        </div>
    </div>

    <div id="{{ $itemId }}-panel-specifications" role="tabpanel" aria-labelledby="{{ $itemId }}-tab-specifications" class="order-entry-grid" hidden>
        <x-form-input :name="$fieldName.'[material_color]'" :id="$itemId.'-material-color'" :error="$errorKey.'material_color'" label="Material/Color" :value="$item['material_color'] ?? ''" :required="false" maxlength="255" />
        <x-form-input :name="$fieldName.'[size]'" :id="$itemId.'-size'" :error="$errorKey.'size'" label="Size and Thickness" :value="$item['size'] ?? ''" :required="false" maxlength="100" />
        <div class="col-span-full">
            <x-form-input :name="$fieldName.'[print_design_colors]'" :id="$itemId.'-print-design-colors'" :error="$errorKey.'print_design_colors'" label="Print Design and No. of Colors" :value="$item['print_design_colors'] ?? ''" :required="false" maxlength="255" />
        </div>
        <div class="col-span-full">
            <x-form-textarea :name="$fieldName.'[customization_notes]'" :id="$itemId.'-remarks'" :error="$errorKey.'customization_notes'" label="Remarks" :value="$item['customization_notes'] ?? ''" maxlength="2000" />
        </div>
    </div>

    <div id="{{ $itemId }}-panel-finishing" role="tabpanel" aria-labelledby="{{ $itemId }}-tab-finishing" class="order-entry-grid" hidden>
        <x-order-item-choice :index="$index" field="sealing" label="Sealing" :options="\App\Models\OrderItem::SEALING_OPTIONS" :value="$item['sealing'] ?? ''" :other-value="$item['sealing_other'] ?? ''" />
        <x-order-item-choice :index="$index" field="puncher" label="Puncher" :options="\App\Models\OrderItem::PUNCHER_OPTIONS" :value="$item['puncher'] ?? ''" :other-value="$item['puncher_other'] ?? ''" />
    </div>
</div>
