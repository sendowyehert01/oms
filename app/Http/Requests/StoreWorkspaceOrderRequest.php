<?php

namespace App\Http\Requests;

use App\Models\Customer;
use App\OrderStatus;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\NestedRules;

class StoreWorkspaceOrderRequest extends StoreOrderRequest
{
    protected function prepareForValidation(): void
    {
        $this->mergeIfMissing(['status' => OrderStatus::Pending->value]);
        $encodedItems = $this->input('items');
        if (! is_string($encodedItems)) {
            return;
        }

        $items = json_decode($encodedItems, true);
        if (is_array($items)) {
            array_walk_recursive($items, static function (mixed &$value): void {
                if (is_string($value)) {
                    $trimmed = Str::trim($value);
                    $value = $trimmed === '' ? null : $trimmed;
                }
            });
        }
        $this->merge(['items' => $items]);
    }

    protected function getRedirectUrl(): string
    {
        return route('orders.workspace.index', ['create' => 1] + $this->only('search', 'page', 'payment'));
    }

    /** @return array<string, array<mixed>|NestedRules> */
    public function rules(): array
    {
        return [
            ...Arr::except(parent::rules(), ['customer_name', 'contact_person', 'address', 'contact_number']),
            'customer_id' => ['bail', 'required', 'integer', Customer::visibleIdRule($this->user())],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['customer_id.required' => 'Select a client for this order.'] + parent::messages();
    }
}
