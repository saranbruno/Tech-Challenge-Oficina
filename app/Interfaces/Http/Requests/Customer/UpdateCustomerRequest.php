<?php

namespace App\Interfaces\Http\Requests\Customer;

use App\Domain\Customer\Enums\CustomerStatus;
use Illuminate\Validation\Rule;

class UpdateCustomerRequest extends StoreCustomerRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['sometimes', 'string', Rule::enum(CustomerStatus::class)],
        ];
    }
}
