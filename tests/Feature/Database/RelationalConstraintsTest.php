<?php

namespace Tests\Feature\Database;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RelationalConstraintsTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('invalidDocumentProvider')]
    public function test_postgresql_rejects_documents_inconsistent_with_their_type(string $document, string $type): void
    {
        $this->expectException(QueryException::class);

        DB::table('customers')->insert([
            'name' => 'Cliente',
            'document' => $document,
            'document_type' => $type,
        ]);
    }

    public static function invalidDocumentProvider(): array
    {
        return [
            'cpf com 14 digitos' => ['04252011000110', 'cpf'],
            'cnpj com 11 digitos' => ['52998224725', 'cnpj'],
            'documento com pontuacao' => ['529.982.247', 'cpf'],
            'documento com letras' => ['5299822472A', 'cpf'],
        ];
    }

    public function test_postgresql_accepts_documents_consistent_with_their_type(): void
    {
        DB::table('customers')->insert([
            ['name' => 'Pessoa', 'document' => '52998224725', 'document_type' => 'cpf'],
            ['name' => 'Empresa', 'document' => '04252011000110', 'document_type' => 'cnpj'],
        ]);

        self::assertSame(2, DB::table('customers')->count());
    }

    #[DataProvider('inconsistentServiceOrderProvider')]
    public function test_postgresql_rejects_service_order_status_without_its_timestamps(string $status, array $timestamps): void
    {
        [$customerId, $vehicleId] = $this->createCustomerAndVehicle();

        $this->expectException(QueryException::class);

        DB::table('service_orders')->insert([
            'customer_id' => $customerId,
            'vehicle_id' => $vehicleId,
            'status' => $status,
            'received_at' => '2026-12-01 08:00:00',
            ...$timestamps,
        ]);
    }

    public static function inconsistentServiceOrderProvider(): array
    {
        return [
            'diagnostico sem inicio' => ['in_diagnosis', []],
            'aguardando aprovacao sem data' => ['awaiting_approval', ['diagnosis_started_at' => '2026-12-01 09:00:00']],
            'execucao sem inicio' => ['in_execution', []],
            'finalizada sem data' => ['finalized', []],
            'entregue sem finalizacao' => ['delivered', ['delivered_at' => '2026-12-03 08:00:00']],
            'entregue sem data de entrega' => ['delivered', ['finalized_at' => '2026-12-02 08:00:00']],
            'cancelada sem data' => ['cancelled', []],
            'recebida com data de cancelamento' => ['received', ['cancelled_at' => '2026-12-01 09:00:00']],
            'finalizada com data de entrega' => ['finalized', ['finalized_at' => '2026-12-02 08:00:00', 'delivered_at' => '2026-12-03 08:00:00']],
        ];
    }

    public function test_postgresql_accepts_service_orders_with_consistent_timestamps(): void
    {
        [$customerId, $vehicleId] = $this->createCustomerAndVehicle();
        $base = ['customer_id' => $customerId, 'vehicle_id' => $vehicleId, 'received_at' => '2026-12-01 08:00:00'];

        DB::table('service_orders')->insert([
            [...$base, 'status' => 'received', 'diagnosis_started_at' => null, 'finalized_at' => null, 'delivered_at' => null, 'cancelled_at' => null],
            [...$base, 'status' => 'delivered', 'diagnosis_started_at' => '2026-12-01 09:00:00', 'finalized_at' => '2026-12-02 08:00:00', 'delivered_at' => '2026-12-03 08:00:00', 'cancelled_at' => null],
            [...$base, 'status' => 'cancelled', 'diagnosis_started_at' => '2026-12-01 09:00:00', 'finalized_at' => null, 'delivered_at' => null, 'cancelled_at' => '2026-12-01 10:00:00'],
        ]);

        self::assertSame(3, DB::table('service_orders')->count());
    }

    public function test_postgresql_rejects_negative_stock_before_a_movement(): void
    {
        $itemId = DB::table('inventory_items')->insertGetId([
            'name' => 'Filtro',
            'type' => 'part',
            'unit_price' => 1000,
            'quantity_available' => 0,
        ]);
        $userId = DB::table('users')->insertGetId([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'secret',
        ]);

        $this->expectException(QueryException::class);

        DB::table('stock_movements')->insert([
            'inventory_item_id' => $itemId,
            'admin_user_id' => $userId,
            'type' => 'manual_adjustment',
            'quantity_change' => 2,
            'quantity_before' => -1,
            'quantity_after' => 1,
        ]);
    }

    public function test_query_indexes_exist(): void
    {
        $indexes = DB::table('pg_indexes')
            ->where('schemaname', DB::raw('current_schema()'))
            ->pluck('indexdef', 'indexname');

        foreach ([
            'vehicles_customer_id_index',
            'service_orders_customer_id_index',
            'service_orders_vehicle_id_index',
            'stock_movements_inventory_item_id_id_index',
            'service_order_services_service_id_index',
            'service_order_inventory_items_inventory_item_id_index',
        ] as $index) {
            self::assertArrayHasKey($index, $indexes->all());
        }

        self::assertStringContainsString('WHERE ((status)::text = ANY', $indexes['service_orders_operational_queue_index']);
        self::assertStringContainsString("WHERE ((status)::text = 'delivered'::text)", $indexes['service_orders_delivered_at_index']);
    }

    private function createCustomerAndVehicle(): array
    {
        $customerId = DB::table('customers')->insertGetId([
            'name' => 'Cliente',
            'document' => '52998224725',
            'document_type' => 'cpf',
        ]);
        $vehicleId = DB::table('vehicles')->insertGetId([
            'customer_id' => $customerId,
            'license_plate' => 'ABC1D23',
            'brand' => 'Marca',
            'model' => 'Modelo',
            'year' => 2020,
        ]);

        return [$customerId, $vehicleId];
    }
}
