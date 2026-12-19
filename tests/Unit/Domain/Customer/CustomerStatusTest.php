<?php

namespace Tests\Unit\Domain\Customer;

use App\Domain\Customer\Customer;
use App\Domain\Customer\Enums\CustomerStatus;
use App\Domain\Customer\Exceptions\InvalidCustomerStatus;
use App\Domain\Customer\ValueObjects\Document;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CustomerStatusTest extends TestCase
{
    public function test_new_customer_is_active_by_default(): void
    {
        $customer = new Customer(null, 'Maria da Silva', new Document('529.982.247-25'));

        self::assertSame(CustomerStatus::Active, $customer->status);
        self::assertTrue($customer->isActive());
    }

    public function test_inactive_customer_is_not_active(): void
    {
        $customer = new Customer(1, 'Maria da Silva', new Document('529.982.247-25'), status: CustomerStatus::Inactive);

        self::assertFalse($customer->isActive());
    }

    #[DataProvider('validStatusProvider')]
    public function test_valid_status_input_is_normalized(string $input, CustomerStatus $expected): void
    {
        self::assertSame($expected, CustomerStatus::fromInput($input));
    }

    public static function validStatusProvider(): array
    {
        return [
            'ativo' => ['active', CustomerStatus::Active],
            'inativo' => ['inactive', CustomerStatus::Inactive],
            'com espacos e maiusculas' => ['  Inactive ', CustomerStatus::Inactive],
        ];
    }

    #[DataProvider('invalidStatusProvider')]
    public function test_unknown_status_is_rejected(string $input): void
    {
        $this->expectException(InvalidCustomerStatus::class);

        CustomerStatus::fromInput($input);
    }

    public static function invalidStatusProvider(): array
    {
        return [
            'vazio' => [''],
            'bloqueado' => ['blocked'],
            'em portugues' => ['ativo'],
        ];
    }
}
