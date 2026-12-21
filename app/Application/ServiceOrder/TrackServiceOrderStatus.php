<?php

namespace App\Application\ServiceOrder;

use App\Application\ServiceOrder\Contracts\ServiceOrderStatusQuery;
use App\Application\ServiceOrder\Data\ServiceOrderStatusData;

final readonly class TrackServiceOrderStatus
{
    public function __construct(private ServiceOrderStatusQuery $statuses) {}

    public function execute(int $customerId, int $serviceOrderId): ServiceOrderStatusData
    {
        return $this->statuses->findForCustomerOrFail($customerId, $serviceOrderId);
    }
}
