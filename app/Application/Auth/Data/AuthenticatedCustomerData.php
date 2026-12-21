<?php

namespace App\Application\Auth\Data;

final readonly class AuthenticatedCustomerData
{
    public function __construct(public int $customerId) {}
}
