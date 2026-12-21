<?php

namespace App\Application\ServiceOrder;

use App\Application\ServiceOrder\Contracts\ServiceOrderApproval;
use App\Domain\ServiceOrder\ServiceOrder;
use DateTimeImmutable;

final readonly class ApproveClientServiceOrderBudget
{
    public function __construct(
        private ServiceOrderApproval $serviceOrders,
        private NotifyServiceOrderStatus $statusNotifications,
    ) {}

    public function execute(
        int $customerId,
        int $serviceOrderId,
        DateTimeImmutable $occurredAt,
    ): ServiceOrder {
        $approvedServiceOrder = $this->serviceOrders->approveForCustomer(
            $customerId,
            $serviceOrderId,
            $occurredAt,
        );

        $this->statusNotifications->execute($approvedServiceOrder);

        return $approvedServiceOrder;
    }
}
