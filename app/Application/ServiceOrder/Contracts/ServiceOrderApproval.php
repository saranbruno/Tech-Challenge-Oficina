<?php

namespace App\Application\ServiceOrder\Contracts;

use App\Domain\ServiceOrder\ServiceOrder;
use DateTimeImmutable;

interface ServiceOrderApproval
{
    public function approveForCustomer(
        int $customerId,
        int $serviceOrderId,
        DateTimeImmutable $occurredAt,
    ): ServiceOrder;
}
