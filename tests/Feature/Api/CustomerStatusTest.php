<?php

namespace Tests\Feature\Api;

use App\Application\Customer\CustomerDataFactory;
use App\Domain\Customer\Exceptions\InvalidCustomerStatus;
use App\Infrastructure\Persistence\Eloquent\Models\CustomerModel;
use App\Infrastructure\Persistence\Eloquent\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CustomerStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_customer_is_created_active(): void
    {
        $response = $this->withToken($this->adminToken())->postJson('/api/admin/customers', [
            'name' => 'Maria da Silva',
            'document' => '529.982.247-25',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('customers', [
            'id' => $response->json('data.id'),
            'status' => 'active',
        ]);
    }

    public function test_status_is_ignored_on_creation(): void
    {
        $this->withToken($this->adminToken())->postJson('/api/admin/customers', [
            'name' => 'Maria da Silva',
            'document' => '529.982.247-25',
            'status' => 'inactive',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'active');
    }

    public function test_admin_can_deactivate_and_reactivate_a_customer(): void
    {
        $token = $this->adminToken();
        $customerId = $this->createCustomer($token);

        $this->withToken($token)->putJson("/api/admin/customers/{$customerId}", [
            'name' => 'Maria da Silva',
            'document' => '529.982.247-25',
            'status' => 'inactive',
        ])->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $this->assertDatabaseHas('customers', ['id' => $customerId, 'status' => 'inactive']);

        $this->withToken($token)->getJson("/api/admin/customers/{$customerId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $this->withToken($token)->getJson('/api/admin/customers')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'inactive');

        $this->withToken($token)->putJson("/api/admin/customers/{$customerId}", [
            'name' => 'Maria da Silva',
            'document' => '529.982.247-25',
            'status' => 'active',
        ])->assertOk()
            ->assertJsonPath('data.status', 'active');
    }

    public function test_update_without_status_keeps_the_current_status(): void
    {
        $token = $this->adminToken();
        $customerId = $this->createCustomer($token);
        CustomerModel::query()->whereKey($customerId)->update(['status' => 'inactive']);

        $this->withToken($token)->putJson("/api/admin/customers/{$customerId}", [
            'name' => 'Maria Souza',
            'document' => '529.982.247-25',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Maria Souza')
            ->assertJsonPath('data.status', 'inactive');
    }

    public function test_unknown_status_is_rejected_on_update(): void
    {
        $token = $this->adminToken();
        $customerId = $this->createCustomer($token);

        foreach (['blocked', '', null, 1] as $status) {
            $this->withToken($token)->putJson("/api/admin/customers/{$customerId}", [
                'name' => 'Maria da Silva',
                'document' => '529.982.247-25',
                'status' => $status,
            ])->assertUnprocessable()
                ->assertJsonPath('error.code', 'validation_error');
        }

        $this->assertDatabaseHas('customers', ['id' => $customerId, 'status' => 'active']);
    }

    public function test_application_rejects_unknown_status_with_a_domain_error(): void
    {
        $this->expectException(InvalidCustomerStatus::class);

        app(CustomerDataFactory::class)->make(null, 'Maria da Silva', '529.982.247-25', status: 'blocked');
    }

    public function test_postgresql_defaults_status_to_active(): void
    {
        DB::table('customers')->insert([
            'name' => 'Cliente legado',
            'document' => '52998224725',
            'document_type' => 'cpf',
        ]);

        self::assertSame('active', DB::table('customers')->value('status'));
    }

    public function test_postgresql_rejects_unknown_status(): void
    {
        $this->expectException(QueryException::class);

        CustomerModel::query()->create([
            'name' => 'Cliente',
            'document' => '52998224725',
            'document_type' => 'cpf',
            'status' => 'blocked',
        ]);
    }

    private function createCustomer(string $token): int
    {
        return $this->withToken($token)->postJson('/api/admin/customers', [
            'name' => 'Maria da Silva',
            'document' => '529.982.247-25',
        ])->assertCreated()->json('data.id');
    }

    private function adminToken(): string
    {
        User::factory()->create([
            'email' => 'admin@example.com',
            'password' => 'secure-password',
        ]);

        return $this->postJson('/api/admin/auth/login', [
            'email' => 'admin@example.com',
            'password' => 'secure-password',
        ])->json('access_token');
    }
}
