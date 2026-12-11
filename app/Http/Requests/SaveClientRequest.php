<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveClientRequest extends FormRequest
{
    protected $errorBag = 'client';

    protected function getRedirectUrl(): string
    {
        return route('clients.index', [
            ...$this->only('search', 'page'),
            'edit' => $this->route('client')?->getKey(),
        ]);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'company_name' => ['required', 'string', 'max:255'],
            'contact_person' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:2000'],
            'contact_number' => ['required', 'string', 'max:30'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['company_name' => 'customer name'];
    }
}
