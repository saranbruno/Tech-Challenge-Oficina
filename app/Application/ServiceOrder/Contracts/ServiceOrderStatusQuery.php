<?php

namespace App\Application\ServiceOrder\Contracts;

use App\Application\ServiceOrder\Data\ServiceOrderStatusData;

interface ServiceOrderStatusQuery
{
    public function findOrFail(int $serviceOrderId): ServiceOrderStatusData;

    public function findForCustomerOrFail(int $customerId, int $serviceOrderId): ServiceOrderStatusData;
}
