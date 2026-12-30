<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Api\ApiExamples;
use App\Rules\IsoCurrency;
use Illuminate\Foundation\Http\FormRequest;

class UpsertCustomerRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:30', 'alpha_dash'],
            'name' => ['required', 'string', 'max:160'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:1000'],
            'tax_number' => ['nullable', 'string', 'max:60'],
            'currency' => ['nullable', 'string', 'size:3', new IsoCurrency],
            'payment_terms_days' => ['nullable', 'integer', 'between:0,365'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'code' => ['description' => "Your shop's id for the customer, the key of the upsert (stored upper-case).", 'example' => ApiExamples::CUSTOMER['code']],
            'name' => ['description' => 'Customer or company name.', 'example' => ApiExamples::CUSTOMER['name']],
            'contact_name' => ['example' => 'No-example'],
            'email' => ['example' => ApiExamples::CUSTOMER['email']],
            'phone' => ['example' => ApiExamples::CUSTOMER['phone']],
            'address' => ['example' => 'No-example'],
            'tax_number' => ['example' => 'No-example'],
            'currency' => ['description' => 'ISO code; orders default to it. The base currency for a new customer when left out.', 'example' => ApiExamples::CUSTOMER['currency']],
            'payment_terms_days' => ['description' => 'Days to pay an invoice; due on receipt when left out.', 'example' => 'No-example'],
            'is_active' => ['description' => 'Inactive customers cannot order.', 'example' => ApiExamples::CUSTOMER['is_active']],
        ];
    }
}
