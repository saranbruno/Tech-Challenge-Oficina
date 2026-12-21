<?php

namespace Tests\Unit\Application\Auth;

use App\Application\Auth\AuthenticateCustomer;
use App\Application\Auth\Contracts\CustomerTokenVerifier;
use App\Application\Auth\Exceptions\InvalidCustomerToken;
use App\Application\Customer\Contracts\CustomerRepository;
use App\Application\Shared\Data\PaginatedResult;
use App\Application\Shared\Exceptions\ResourceNotFound;
use App\Domain\Customer\Customer;
use App\Domain\Customer\Enums\CustomerStatus;
use App\Domain\Customer\ValueObjects\Document;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AuthenticateCustomerTest extends TestCase
{
    public function test_active_customer_from_valid_token_is_authenticated(): void
    {
        $result = $this->useCase([7 => CustomerStatus::Active])->execute('token-valido');

        self::assertSame(7, $result->customerId);
    }

    #[DataProvider('rejectedProvider')]
    public function test_missing_token_unknown_and_inactive_customers_are_rejected_the_same_way(?string $token, array $customers): void
    {
        $this->expectException(InvalidCustomerToken::class);

        $this->useCase($customers)->execute($token);
    }

    public static function rejectedProvider(): array
    {
        return [
            'sem token' => [null, [7 => CustomerStatus::Active]],
            'token vazio' => ['', [7 => CustomerStatus::Active]],
            'cliente inexistente' => ['token-valido', []],
            'cliente inativo' => ['token-valido', [7 => CustomerStatus::Inactive]],
        ];
    }

    public function test_verifier_rejection_is_propagated(): void
    {
        $this->expectException(InvalidCustomerToken::class);

        $this->useCase([7 => CustomerStatus::Active])->execute('token-invalido');
    }

    private function useCase(array $customers): AuthenticateCustomer
    {
        $verifier = new class implements CustomerTokenVerifier
        {
            public function verify(string $token): int
            {
                if ($token !== 'token-valido') {
                    throw new InvalidCustomerToken;
                }

                return 7;
            }
        };

        $repository = new class($customers) implements CustomerRepository
        {
            public function __construct(private readonly array $customers) {}

            public function paginate(int $perPage): PaginatedResult
            {
                return new PaginatedResult([], 1, $perPage, 0, 1);
            }

            public function findOrFail(int $id): Customer
            {
                if (! isset($this->customers[$id])) {
                    throw new ResourceNotFound;
                }

                return new Customer($id, 'Cliente', new Document('529.982.247-25'), status: $this->customers[$id]);
            }

            public function findByDocumentOrFail(string $document): Customer
            {
                throw new ResourceNotFound;
            }

            public function documentExists(string $document, ?int $exceptId = null): bool
            {
                return false;
            }

            public function save(Customer $customer): Customer
            {
                return $customer;
            }

            public function delete(int $id): void {}
        };

        return new AuthenticateCustomer($verifier, $repository);
    }
}
