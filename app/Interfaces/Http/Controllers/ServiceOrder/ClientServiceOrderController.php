<?php

namespace App\Interfaces\Http\Controllers\ServiceOrder;

use App\Application\ServiceOrder\ApproveClientServiceOrderBudget;
use App\Application\ServiceOrder\TrackServiceOrder;
use App\Application\ServiceOrder\TrackServiceOrderStatus;
use App\Interfaces\Http\Middleware\AuthenticateCustomerToken;
use App\Interfaces\Http\Resources\ClientServiceOrderResource;
use App\Interfaces\Http\Resources\ClientServiceOrderStatusResource;
use Illuminate\Http\Request;

class ClientServiceOrderController
{
    public function __construct(
        private readonly ApproveClientServiceOrderBudget $approveClientServiceOrderBudget,
        private readonly TrackServiceOrder $trackServiceOrder,
        private readonly TrackServiceOrderStatus $trackServiceOrderStatus,
    ) {}

    public function show(Request $request, int $serviceOrder): ClientServiceOrderResource
    {
        return new ClientServiceOrderResource($this->trackServiceOrder->execute(
            $this->customerId($request),
            $serviceOrder,
        ));
    }

    public function approve(Request $request, int $serviceOrder): ClientServiceOrderResource
    {
        return new ClientServiceOrderResource($this->approveClientServiceOrderBudget->execute(
            $this->customerId($request),
            $serviceOrder,
            new \DateTimeImmutable,
        ));
    }

    public function status(Request $request, int $serviceOrder): ClientServiceOrderStatusResource
    {
        return new ClientServiceOrderStatusResource($this->trackServiceOrderStatus->execute(
            $this->customerId($request),
            $serviceOrder,
        ));
    }

    private function customerId(Request $request): int
    {
        return (int) $request->attributes->get(AuthenticateCustomerToken::CUSTOMER_ID_ATTRIBUTE);
    }
}
