<?php

namespace App\Application\Auth;

use App\Application\Auth\Contracts\CustomerTokenVerifier;
use App\Application\Auth\Data\AuthenticatedCustomerData;
use App\Application\Auth\Exceptions\InvalidCustomerToken;
use App\Application\Customer\Contracts\CustomerRepository;
use App\Application\Shared\Exceptions\ResourceNotFound;

final readonly class AuthenticateCustomer
{
    public function __construct(
        private CustomerTokenVerifier $tokens,
        private CustomerRepository $customers,
    ) {}

    public function execute(?string $token): AuthenticatedCustomerData
    {
        if ($token === null || $token === '') {
            throw new InvalidCustomerToken;
        }

        $customerId = $this->tokens->verify($token);

        try {
            $customer = $this->customers->findOrFail($customerId);
        } catch (ResourceNotFound) {
            throw new InvalidCustomerToken;
        }

        if (! $customer->isActive()) {
            throw new InvalidCustomerToken;
        }

        return new AuthenticatedCustomerData($customerId);
    }
}
