<?php

namespace App\Domain\Customer;

use App\Domain\Customer\Enums\CustomerStatus;
use App\Domain\Customer\ValueObjects\Document;
use App\Domain\Customer\ValueObjects\Email;
use App\Domain\Customer\ValueObjects\Phone;

final readonly class Customer
{
    public function __construct(
        public ?int $id,
        public string $name,
        public Document $document,
        public ?Email $email = null,
        public ?Phone $phone = null,
        public CustomerStatus $status = CustomerStatus::Active,
    ) {}

    public function isActive(): bool
    {
        return $this->status === CustomerStatus::Active;
    }
}
