<?php

namespace Tests\Unit\Infrastructure\Auth;

use App\Infrastructure\Auth\Jwks\RsaJwkConverter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RsaJwkConverterTest extends TestCase
{
    private static array $keys = [];

    public function test_converted_key_verifies_signatures_of_the_private_key(): void
    {
        $private = $this->privateKey(2048);
        $pem = (new RsaJwkConverter)->toPem($this->jwk($private));
        openssl_sign('conteudo assinado', $signature, $private, OPENSSL_ALGO_SHA256);

        self::assertNotNull($pem);
        self::assertSame(openssl_pkey_get_details($private)['key'], $pem);
        self::assertSame(1, openssl_verify('conteudo assinado', $signature, $pem, OPENSSL_ALGO_SHA256));
    }

    public function test_larger_keys_are_supported(): void
    {
        $private = $this->privateKey(4096);

        self::assertSame(openssl_pkey_get_details($private)['key'], (new RsaJwkConverter)->toPem($this->jwk($private)));
    }

    public function test_optional_use_and_alg_may_be_absent(): void
    {
        $jwk = $this->jwk($this->privateKey(2048));
        unset($jwk['use'], $jwk['alg']);

        self::assertNotNull((new RsaJwkConverter)->toPem($jwk));
    }

    #[DataProvider('rejectedProvider')]
    public function test_unsupported_or_weak_keys_are_rejected(array $changes, int $bits = 2048): void
    {
        $jwk = array_merge($this->jwk($this->privateKey($bits)), $changes);

        self::assertNull((new RsaJwkConverter)->toPem($jwk));
    }

    public static function rejectedProvider(): array
    {
        return [
            'tipo EC' => [['kty' => 'EC']],
            'uso de cifragem' => [['use' => 'enc']],
            'algoritmo diferente' => [['alg' => 'RS512']],
            'modulo ausente' => [['n' => null]],
            'expoente vazio' => [['e' => '']],
            'base64 invalido' => [['n' => 'abc+/=']],
            'modulo zerado' => [['n' => 'AAAA']],
            'chave de 1024 bits' => [[], 1024],
        ];
    }

    private function jwk(\OpenSSLAsymmetricKey $private): array
    {
        $details = openssl_pkey_get_details($private);

        return [
            'kty' => 'RSA',
            'use' => 'sig',
            'alg' => 'RS256',
            'kid' => 'chave',
            'n' => rtrim(strtr(base64_encode($details['rsa']['n']), '+/', '-_'), '='),
            'e' => rtrim(strtr(base64_encode($details['rsa']['e']), '+/', '-_'), '='),
        ];
    }

    private function privateKey(int $bits): \OpenSSLAsymmetricKey
    {
        return self::$keys[$bits] ??= openssl_pkey_new(['private_key_bits' => $bits, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    }
}
