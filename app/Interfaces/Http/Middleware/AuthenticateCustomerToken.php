<?php

namespace App\Interfaces\Http\Middleware;

use App\Application\Auth\AuthenticateCustomer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class AuthenticateCustomerToken
{
    public const CUSTOMER_ID_ATTRIBUTE = 'authenticated_customer_id';

    public function __construct(private AuthenticateCustomer $authenticateCustomer) {}

    public function handle(Request $request, Closure $next): Response
    {
        $customer = $this->authenticateCustomer->execute($request->bearerToken());

        $request->attributes->set(self::CUSTOMER_ID_ATTRIBUTE, $customer->customerId);

        return $next($request);
    }
}
