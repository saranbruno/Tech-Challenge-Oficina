<?php

use App\Interfaces\Http\Controllers\ServiceOrder\ClientServiceOrderController;
use App\Interfaces\Http\Middleware\AuthenticateCustomerToken;
use Illuminate\Support\Facades\Route;

Route::middleware(AuthenticateCustomerToken::class)->group(function (): void {
    Route::get('service-orders/{serviceOrder}', [ClientServiceOrderController::class, 'show'])
        ->where('serviceOrder', '[1-9][0-9]{0,17}')
        ->name('service-orders.show');
    Route::get('service-orders/{serviceOrder}/status', [ClientServiceOrderController::class, 'status'])
        ->where('serviceOrder', '[1-9][0-9]{0,17}')
        ->name('service-orders.status');
    Route::post('service-orders/{serviceOrder}/approve', [ClientServiceOrderController::class, 'approve'])
        ->where('serviceOrder', '[1-9][0-9]{0,17}')
        ->name('service-orders.approve');
});
