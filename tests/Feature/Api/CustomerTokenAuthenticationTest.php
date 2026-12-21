<?php

namespace Tests\Feature\Api;

use App\Infrastructure\Persistence\Eloquent\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Auth\IssuesCustomerTokens;
use Tests\TestCase;

class CustomerTokenAuthenticationTest extends TestCase
{
    use IssuesCustomerTokens;
    use RefreshDatabase;

    private int $customerId;

    private int $serviceOrderId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeCustomerJwks();
        [$this->customerId, $this->serviceOrderId] = $this->createCustomerWithOrder('52998224725', 'ABC1D23');
    }

    public function test_valid_token_of_active_customer_reaches_own_service_order(): void
    {
        $this->withToken($this->customerToken($this->customerId))
            ->getJson("/api/client/service-orders/{$this->serviceOrderId}")
            ->assertOk()
            ->assertJsonPath('data.service_order_id', $this->serviceOrderId);
    }

    public function test_missing_token_is_rejected(): void
    {
        $this->getJson("/api/client/service-orders/{$this->serviceOrderId}")
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer')
            ->assertExactJson(['error' => ['code' => 'invalid_token', 'message' => 'Token do cliente ausente ou invalido.']]);
    }

    #[DataProvider('invalidTokenProvider')]
    public function test_invalid_tokens_receive_the_same_generic_response(string $case): void
    {
        $token = match ($case) {
            'malformed' => 'nao-e-um-jwt',
            'expired' => $this->customerToken($this->customerId, ['now' => '-2 hours', 'expires' => '+15 minutes']),
            'not_yet_valid' => $this->customerToken($this->customerId, ['nbf' => '+10 minutes']),
            'wrong_issuer' => $this->customerToken($this->customerId, ['iss' => 'https://outro-emissor.test']),
            'wrong_audience' => $this->customerToken($this->customerId, ['aud' => 'outra-api']),
            'foreign_signature' => $this->customerToken($this->customerId, ['pair' => 'attacker']),
            'unknown_kid' => $this->customerToken($this->customerId, ['kid' => 'chave-desconhecida']),
            'non_numeric_subject' => $this->customerToken($this->customerId, ['sub' => 'cliente-1']),
            'alg_none' => $this->unsignedCustomerToken(['alg' => 'none', 'typ' => 'JWT', 'kid' => 'test-key'], $this->defaultCustomerClaims($this->customerId)),
            'hs256_with_public_key' => $this->hs256TokenSignedWithPublicKey(),
            'missing_kid' => $this->tokenWithoutKid(),
            'missing_expiration' => $this->tokenWithoutExpiration(),
            'tampered_payload' => $this->tamperedToken(),
            'admin_token' => $this->adminToken(),
        };

        $this->withToken($token)
            ->getJson("/api/client/service-orders/{$this->serviceOrderId}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'invalid_token');
    }

    public static function invalidTokenProvider(): array
    {
        return array_combine(
            $cases = ['malformed', 'expired', 'not_yet_valid', 'wrong_issuer', 'wrong_audience', 'foreign_signature', 'unknown_kid', 'non_numeric_subject', 'alg_none', 'hs256_with_public_key', 'missing_kid', 'missing_expiration', 'tampered_payload', 'admin_token'],
            array_map(fn (string $case): array => [$case], $cases),
        );
    }

    public function test_inactive_and_unknown_customers_receive_the_same_generic_response(): void
    {
        DB::table('customers')->where('id', $this->customerId)->update(['status' => 'inactive']);

        $inactive = $this->withToken($this->customerToken($this->customerId))
            ->getJson("/api/client/service-orders/{$this->serviceOrderId}")
            ->assertUnauthorized();
        $unknown = $this->withToken($this->customerToken(999999))
            ->getJson("/api/client/service-orders/{$this->serviceOrderId}")
            ->assertUnauthorized();

        $this->assertSame($unknown->json(), $inactive->json());
        $this->assertSame('invalid_token', $inactive->json('error.code'));
    }

    public function test_reactivated_customer_regains_access(): void
    {
        DB::table('customers')->where('id', $this->customerId)->update(['status' => 'inactive']);
        $this->withToken($this->customerToken($this->customerId))
            ->getJson("/api/client/service-orders/{$this->serviceOrderId}/status")
            ->assertUnauthorized();

        DB::table('customers')->where('id', $this->customerId)->update(['status' => 'active']);
        $this->withToken($this->customerToken($this->customerId))
            ->getJson("/api/client/service-orders/{$this->serviceOrderId}/status")
            ->assertOk();
    }

    public function test_service_order_of_another_customer_is_indistinguishable_from_missing_one(): void
    {
        [$otherCustomerId, $otherServiceOrderId] = $this->createCustomerWithOrder('04252011000110', 'BRA2E19');
        $token = $this->customerToken($this->customerId);

        foreach (['', '/status'] as $suffix) {
            $foreign = $this->withToken($token)->getJson("/api/client/service-orders/{$otherServiceOrderId}{$suffix}")->assertNotFound();
            $missing = $this->withToken($token)->getJson("/api/client/service-orders/999999{$suffix}")->assertNotFound();
            $this->assertSame($missing->json(), $foreign->json());
        }

        DB::table('service_orders')->where('id', $otherServiceOrderId)->update(['status' => 'awaiting_approval', 'diagnosis_started_at' => now(), 'awaiting_approval_at' => now()]);
        $this->withToken($token)->postJson("/api/client/service-orders/{$otherServiceOrderId}/approve")->assertNotFound();
        $this->assertDatabaseHas('service_orders', ['id' => $otherServiceOrderId, 'status' => 'awaiting_approval']);

        $this->withToken($this->customerToken($otherCustomerId))
            ->getJson("/api/client/service-orders/{$otherServiceOrderId}")
            ->assertOk();
    }

    public function test_customer_token_is_not_accepted_by_admin_routes(): void
    {
        $this->withToken($this->customerToken($this->customerId))
            ->getJson('/api/admin/service-orders')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');
    }

    public function test_jwks_is_cached_between_requests(): void
    {
        $token = $this->customerToken($this->customerId);

        $this->withToken($token)->getJson("/api/client/service-orders/{$this->serviceOrderId}")->assertOk();
        $this->withToken($token)->getJson("/api/client/service-orders/{$this->serviceOrderId}/status")->assertOk();

        Http::assertSentCount(1);
    }

    public function test_unknown_kid_refreshes_jwks_only_after_the_refresh_interval(): void
    {
        $this->withToken($this->customerToken($this->customerId))->getJson("/api/client/service-orders/{$this->serviceOrderId}")->assertOk();

        $rotated = $this->customerToken($this->customerId, ['kid' => 'rotated-key']);
        $this->withToken($rotated)->getJson("/api/client/service-orders/{$this->serviceOrderId}")->assertUnauthorized();
        Http::assertSentCount(1);

        $this->publishCustomerJwks(['test-key', 'rotated-key']);
        $this->withToken($rotated)->getJson("/api/client/service-orders/{$this->serviceOrderId}")->assertUnauthorized();
        Http::assertSentCount(1);

        $this->travel(61)->seconds();
        $rotated = $this->customerToken($this->customerId, ['kid' => 'rotated-key']);

        $this->withToken($rotated)->getJson("/api/client/service-orders/{$this->serviceOrderId}")->assertOk();
        Http::assertSentCount(2);
    }

    public function test_unavailable_jwks_returns_service_unavailable_without_logging_the_token(): void
    {
        $this->publishCustomerJwks(['test-key'], 500);
        Log::spy();
        $token = $this->customerToken($this->customerId);

        $this->withToken($token)
            ->getJson("/api/client/service-orders/{$this->serviceOrderId}")
            ->assertStatus(503)
            ->assertJsonPath('error.code', 'authentication_unavailable');

        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context) use ($token): bool {
            return ! str_contains($message.json_encode($context), $token)
                && ! str_contains($message.json_encode($context), '52998224725');
        });
    }

    public function test_unreachable_jwks_returns_service_unavailable(): void
    {
        $this->publishCustomerJwks(['test-key'], 0);

        $this->withToken($this->customerToken($this->customerId))
            ->getJson("/api/client/service-orders/{$this->serviceOrderId}")
            ->assertStatus(503)
            ->assertJsonPath('error.code', 'authentication_unavailable');
    }

    public function test_unusable_jwks_entries_are_ignored(): void
    {
        $withoutKid = $this->customerJwk('ignorada');
        unset($withoutKid['kid']);

        $this->publishCustomerJwks(['test-key'], 200, [
            'texto',
            $withoutKid,
            ['kty' => 'EC', 'kid' => 'ec-key', 'crv' => 'P-256', 'x' => 'AA', 'y' => 'AA'],
            [...$this->customerJwk('enc-key'), 'use' => 'enc'],
        ]);

        $this->withToken($this->customerToken($this->customerId))
            ->getJson("/api/client/service-orders/{$this->serviceOrderId}")
            ->assertOk();
        $this->withToken($this->customerToken($this->customerId, ['kid' => 'enc-key']))
            ->getJson("/api/client/service-orders/{$this->serviceOrderId}")
            ->assertUnauthorized();
    }

    public function test_failed_refresh_keeps_known_keys_and_rejects_unknown_kid(): void
    {
        $this->withToken($this->customerToken($this->customerId))->getJson("/api/client/service-orders/{$this->serviceOrderId}")->assertOk();

        $this->publishCustomerJwks(['test-key', 'rotated-key'], 500);
        $this->travel(61)->seconds();

        $this->withToken($this->customerToken($this->customerId, ['kid' => 'rotated-key']))
            ->getJson("/api/client/service-orders/{$this->serviceOrderId}")
            ->assertUnauthorized();
        $this->withToken($this->customerToken($this->customerId))
            ->getJson("/api/client/service-orders/{$this->serviceOrderId}")
            ->assertOk();
        Http::assertSentCount(2);
    }

    public function test_missing_configuration_fails_closed(): void
    {
        config(['services.customer_jwt.issuer' => '']);
        Log::spy();

        $this->withToken($this->customerToken($this->customerId))
            ->getJson("/api/client/service-orders/{$this->serviceOrderId}")
            ->assertStatus(503);

        Log::shouldHaveReceived('warning')->once();
        Log::shouldNotHaveReceived('error');
    }

    public function test_rejected_tokens_are_not_reported_to_the_log(): void
    {
        Log::spy();

        $this->withToken($this->customerToken($this->customerId, ['pair' => 'attacker']))
            ->getJson("/api/client/service-orders/{$this->serviceOrderId}")
            ->assertUnauthorized();
        $this->withToken('nao-e-um-jwt')
            ->getJson("/api/client/service-orders/{$this->serviceOrderId}")
            ->assertUnauthorized();

        Log::shouldNotHaveReceived('error');
        Log::shouldNotHaveReceived('warning');
    }

    public function test_jwks_request_targets_configured_url(): void
    {
        $this->withToken($this->customerToken($this->customerId))->getJson("/api/client/service-orders/{$this->serviceOrderId}")->assertOk();

        Http::assertSent(fn (Request $request): bool => $request->url() === config('services.customer_jwt.jwks_url') && $request->method() === 'GET');
    }

    private function hs256TokenSignedWithPublicKey(): string
    {
        $details = openssl_pkey_get_details(openssl_pkey_get_public($this->publicKeyPem()));
        $unsigned = $this->unsignedCustomerToken(['alg' => 'HS256', 'typ' => 'JWT', 'kid' => 'test-key'], $this->defaultCustomerClaims($this->customerId));
        $signingInput = substr($unsigned, 0, -1);

        return $signingInput.'.'.$this->base64Url(hash_hmac('sha256', $signingInput, $details['key'], true));
    }

    private function tokenWithoutKid(): string
    {
        [$header, $payload, $signature] = explode('.', $this->customerToken($this->customerId));
        $decoded = json_decode(base64_decode(strtr($header, '-_', '+/')), true);
        unset($decoded['kid']);

        return $this->base64Url(json_encode($decoded)).'.'.$payload.'.'.$signature;
    }

    private function tokenWithoutExpiration(): string
    {
        $claims = $this->defaultCustomerClaims($this->customerId);
        unset($claims['exp']);
        $signingInput = substr($this->unsignedCustomerToken(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => 'test-key'], $claims), 0, -1);
        openssl_sign($signingInput, $signature, $this->privateKeyPem(), OPENSSL_ALGO_SHA256);

        return $signingInput.'.'.$this->base64Url($signature);
    }

    private function tamperedToken(): string
    {
        [$header, , $signature] = explode('.', $this->customerToken($this->customerId));
        $claims = $this->defaultCustomerClaims($this->customerId + 1);

        return $header.'.'.$this->base64Url(json_encode($claims)).'.'.$signature;
    }

    private function publicKeyPem(): string
    {
        return openssl_pkey_get_details(openssl_pkey_get_private($this->privateKeyPem()))['key'];
    }

    private function privateKeyPem(): string
    {
        return $this->customerPrivateKey('issuer');
    }

    private function adminToken(): string
    {
        User::factory()->create(['email' => 'admin@example.com', 'password' => 'secure-password']);

        return $this->postJson('/api/admin/auth/login', ['email' => 'admin@example.com', 'password' => 'secure-password'])->json('access_token');
    }

    private function createCustomerWithOrder(string $document, string $plate): array
    {
        $customerId = DB::table('customers')->insertGetId([
            'name' => 'Cliente '.$plate,
            'document' => $document,
            'document_type' => strlen($document) === 11 ? 'cpf' : 'cnpj',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $vehicleId = DB::table('vehicles')->insertGetId([
            'customer_id' => $customerId,
            'license_plate' => $plate,
            'brand' => 'Marca',
            'model' => 'Modelo',
            'year' => 2020,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $serviceOrderId = DB::table('service_orders')->insertGetId([
            'customer_id' => $customerId,
            'vehicle_id' => $vehicleId,
            'status' => 'received',
            'received_at' => now(),
            'total_amount' => 0,
            'tracking_token_hash' => hash('sha256', $plate),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$customerId, $serviceOrderId];
    }
}
