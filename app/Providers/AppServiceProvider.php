<?php

namespace App\Providers;

use App\Application\Auth\Contracts\AdminTokenProvider;
use App\Application\Auth\Contracts\CustomerTokenVerifier;
use App\Application\Customer\Contracts\CustomerRepository;
use App\Application\Inventory\Contracts\InventoryItemRepository;
use App\Application\Notification\Contracts\EmailNotificationSender;
use App\Application\Notification\Contracts\NotificationFailureReporter;
use App\Application\Notification\Contracts\SmsNotificationSender;
use App\Application\Service\Contracts\ServiceRepository;
use App\Application\ServiceOrder\Contracts\ServiceOrderApproval;
use App\Application\ServiceOrder\Contracts\ServiceOrderBudgetDecision;
use App\Application\ServiceOrder\Contracts\ServiceOrderMetricsQuery;
use App\Application\ServiceOrder\Contracts\ServiceOrderQuery;
use App\Application\ServiceOrder\Contracts\ServiceOrderRepository;
use App\Application\ServiceOrder\Contracts\ServiceOrderStatusQuery;
use App\Application\Vehicle\Contracts\VehicleRepository;
use App\Infrastructure\Auth\Jwks\HttpJwksKeySet;
use App\Infrastructure\Auth\Jwks\RsaJwkConverter;
use App\Infrastructure\Auth\JwksCustomerTokenVerifier;
use App\Infrastructure\Auth\JwtAdminTokenProvider;
use App\Infrastructure\Auth\LaravelClock;
use App\Infrastructure\Notification\Email\LaravelEmailNotificationSender;
use App\Infrastructure\Notification\LoggingNotificationFailureReporter;
use App\Infrastructure\Notification\Sms\LoggingSmsNotificationSender;
use App\Infrastructure\Notification\Sms\TwilioSmsNotificationSender;
use App\Infrastructure\Persistence\Eloquent\EloquentCustomerRepository;
use App\Infrastructure\Persistence\Eloquent\EloquentInventoryItemRepository;
use App\Infrastructure\Persistence\Eloquent\EloquentServiceOrderApproval;
use App\Infrastructure\Persistence\Eloquent\EloquentServiceOrderMetricsQuery;
use App\Infrastructure\Persistence\Eloquent\EloquentServiceOrderQuery;
use App\Infrastructure\Persistence\Eloquent\EloquentServiceOrderRepository;
use App\Infrastructure\Persistence\Eloquent\EloquentServiceOrderStatusQuery;
use App\Infrastructure\Persistence\Eloquent\EloquentServiceRepository;
use App\Infrastructure\Persistence\Eloquent\EloquentVehicleRepository;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Log\LogManager;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AdminTokenProvider::class, JwtAdminTokenProvider::class);
        $this->app->bind(HttpJwksKeySet::class, fn (): HttpJwksKeySet => new HttpJwksKeySet(
            $this->app->make(Cache::class),
            $this->app->make(Http::class),
            new RsaJwkConverter,
            $this->app->make(LoggerInterface::class),
            (string) config('services.customer_jwt.jwks_url'),
            (int) config('services.customer_jwt.jwks_cache_ttl_seconds'),
            (int) config('services.customer_jwt.jwks_refresh_interval_seconds'),
            (int) config('services.customer_jwt.jwks_timeout_seconds'),
        ));
        $this->app->bind(CustomerTokenVerifier::class, fn (): CustomerTokenVerifier => new JwksCustomerTokenVerifier(
            $this->app->make(HttpJwksKeySet::class),
            new LaravelClock,
            $this->app->make(LoggerInterface::class),
            (string) config('services.customer_jwt.issuer'),
            (string) config('services.customer_jwt.audience'),
            (int) config('services.customer_jwt.leeway_seconds'),
        ));
        $this->app->bind(CustomerRepository::class, EloquentCustomerRepository::class);
        $this->app->bind(InventoryItemRepository::class, EloquentInventoryItemRepository::class);
        $this->app->bind(EmailNotificationSender::class, LaravelEmailNotificationSender::class);
        $this->app->bind(SmsNotificationSender::class, function (): SmsNotificationSender {
            return match (config('notifications.sms.driver')) {
                'twilio' => $this->app->make(TwilioSmsNotificationSender::class),
                'log' => $this->app->make(LoggingSmsNotificationSender::class),
                default => throw new \InvalidArgumentException('Unsupported SMS notification driver.'),
            };
        });
        $this->app->bind(NotificationFailureReporter::class, function (): NotificationFailureReporter {
            $logger = $this->app->make(LogManager::class)
                ->channel((string) config('notifications.failure_log_channel'));

            return new LoggingNotificationFailureReporter($logger);
        });
        $this->app->bind(ServiceRepository::class, EloquentServiceRepository::class);
        $this->app->bind(ServiceOrderApproval::class, EloquentServiceOrderApproval::class);
        $this->app->bind(ServiceOrderBudgetDecision::class, EloquentServiceOrderApproval::class);
        $this->app->bind(ServiceOrderMetricsQuery::class, EloquentServiceOrderMetricsQuery::class);
        $this->app->bind(ServiceOrderQuery::class, EloquentServiceOrderQuery::class);
        $this->app->bind(ServiceOrderRepository::class, EloquentServiceOrderRepository::class);
        $this->app->bind(ServiceOrderStatusQuery::class, EloquentServiceOrderStatusQuery::class);
        $this->app->bind(VehicleRepository::class, EloquentVehicleRepository::class);
    }

    public function boot(): void {}
}
