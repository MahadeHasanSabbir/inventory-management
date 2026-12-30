<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\ApiExamples;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpsertCustomerRequest;
use App\Http\Resources\V1\CustomerResource;
use App\Models\Customer;
use App\Support\Money\CurrencyConverter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response;

#[Group('Customers', 'Needs the `customers:write` ability.')]
class CustomerController extends Controller
{
    /**
     * Create or update a customer
     *
     * Keyed by `code`: creates the customer (201) or updates the one with that code (200). Fields
     * left out of an update keep their value.
     */
    #[Response(['data' => ['id' => ApiExamples::CUSTOMER_ID, 'code' => ApiExamples::CUSTOMER['code'], 'name' => ApiExamples::CUSTOMER['name'], 'contact_name' => null, 'email' => 'rahim@example.com', 'phone' => '+8801711000000', 'address' => null, 'tax_number' => null, 'currency' => 'BDT', 'payment_terms_days' => null, 'is_active' => true, 'created_at' => '2026-12-10T09:00:00+00:00', 'updated_at' => '2026-12-10T09:00:00+00:00']], 201)]
    public function upsert(UpsertCustomerRequest $request, CurrencyConverter $converter): JsonResponse
    {
        $data = $request->validated();
        $data['code'] = strtoupper(trim($data['code']));

        // A null for these means "leave as is" (they cannot be empty).
        $data = array_filter($data, fn (mixed $value, string $key): bool => $value !== null || ! in_array($key, ['currency', 'is_active'], true), ARRAY_FILTER_USE_BOTH);

        if (isset($data['currency'])) {
            $data['currency'] = strtoupper($data['currency']);
        }

        try {
            $customer = $this->save($data, $converter);
        } catch (UniqueConstraintViolationException) {
            // Created by a parallel request in the meantime: update it instead.
            $customer = $this->save($data, $converter);
        }

        return (new CustomerResource($customer))
            ->response()
            ->setStatusCode($customer->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function save(array $data, CurrencyConverter $converter): Customer
    {
        $customer = Customer::query()->where('code', $data['code'])->first()
            ?? new Customer(['currency' => $converter->baseCurrency()]);

        $customer->fill($data)->save();

        return $customer;
    }
}
