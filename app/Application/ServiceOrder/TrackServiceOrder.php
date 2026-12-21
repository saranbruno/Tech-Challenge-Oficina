<?php

namespace App\Application\ServiceOrder;

use App\Application\ServiceOrder\Contracts\ServiceOrderQuery;
use App\Domain\ServiceOrder\ServiceOrder;

final readonly class TrackServiceOrder
{
    public function __construct(private ServiceOrderQuery $serviceOrders) {}

    public function execute(int $customerId, int $serviceOrderId): ServiceOrder
    {
        return $this->serviceOrders->findForCustomerOrFail($customerId, $serviceOrderId);
    }
}
