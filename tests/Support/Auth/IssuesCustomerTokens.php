<?php

namespace Tests\Support\Auth;

use App\Infrastructure\Auth\Jwks\HttpJwksKeySet;
use DateTimeImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Lcobucci\JWT\Encoding\ChainedFormatter;
use Lcobucci\JWT\Encoding\JoseEncoder;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\Token\Builder;

trait IssuesCustomerTokens
{
    private static array $customerKeyPairs = [];

    private array $publishedCustomerKids = ['test-key'];

    private int $customerJwksStatus = 200;

    private array $extraCustomerJwksEntries = [];

    protected function fakeCustomerJwks(array $kids = ['test-key']): void
    {
        $this->publishCustomerJwks($kids);
        Cache::forget(HttpJwksKeySet::cacheKeyFor(config('services.customer_jwt.jwks_url')));
        Http::fake([
            config('services.customer_jwt.jwks_url') => function () {
                if ($this->customerJwksStatus === 0) {
                    throw new ConnectionException('Conexao recusada.');
                }

                return $this->customerJwksStatus === 200
                    ? Http::response(['keys' => [
                        ...$this->extraCustomerJwksEntries,
                        ...array_map(fn (string $kid): array => $this->customerJwk($kid), $this->publishedCustomerKids),
                    ]])
                    : Http::response('indisponivel', $this->customerJwksStatus);
            },
        ]);
    }

    protected function publishCustomerJwks(array $kids, int $status = 200, array $extraEntries = []): void
    {
        $this->publishedCustomerKids = $kids;
        $this->customerJwksStatus = $status;
        $this->extraCustomerJwksEntries = $extraEntries;
    }

    protected function customerJwk(string $kid = 'test-key', string $pair = 'issuer'): array
    {
        $details = openssl_pkey_get_details(openssl_pkey_get_private($this->customerPrivateKey($pair)));

        return [
            'kty' => 'RSA',
            'use' => 'sig',
            'alg' => 'RS256',
            'kid' => $kid,
            'n' => $this->base64Url($details['rsa']['n']),
            'e' => $this->base64Url($details['rsa']['e']),
        ];
    }

    protected function customerToken(int $customerId, array $options = []): string
    {
        $now = new DateTimeImmutable($options['now'] ?? 'now');
        $builder = (new Builder(new JoseEncoder, ChainedFormatter::default()))
            ->issuedBy($options['iss'] ?? config('services.customer_jwt.issuer'))
            ->permittedFor($options['aud'] ?? config('services.customer_jwt.audience'))
            ->relatedTo($options['sub'] ?? (string) $customerId)
            ->identifiedBy(bin2hex(random_bytes(8)))
            ->issuedAt($now)
            ->expiresAt($now->modify($options['expires'] ?? '+15 minutes'))
            ->withHeader('kid', $options['kid'] ?? 'test-key');

        if (isset($options['nbf'])) {
            $builder = $builder->canOnlyBeUsedAfter($now->modify($options['nbf']));
        }

        return $builder
            ->getToken(new Sha256, InMemory::plainText($this->customerPrivateKey($options['pair'] ?? 'issuer')))
            ->toString();
    }

    protected function unsignedCustomerToken(array $header, array $claims, string $signature = ''): string
    {
        return $this->base64Url(json_encode($header)).'.'.$this->base64Url(json_encode($claims)).'.'.$signature;
    }

    protected function defaultCustomerClaims(int $customerId): array
    {
        return [
            'iss' => config('services.customer_jwt.issuer'),
            'aud' => config('services.customer_jwt.audience'),
            'sub' => (string) $customerId,
            'iat' => time(),
            'exp' => time() + 900,
        ];
    }

    protected function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function customerPrivateKey(string $pair): string
    {
        if (! isset(self::$customerKeyPairs[$pair])) {
            openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $pem);
            self::$customerKeyPairs[$pair] = $pem;
        }

        return self::$customerKeyPairs[$pair];
    }
}
