<?php

namespace App\Domain\Customer\Enums;

use App\Domain\Customer\Exceptions\InvalidCustomerStatus;

enum CustomerStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';

    public static function fromInput(string $value): self
    {
        return self::tryFrom(strtolower(trim($value)))
            ?? throw new InvalidCustomerStatus('O status do cliente deve ser active ou inactive.');
    }
}
