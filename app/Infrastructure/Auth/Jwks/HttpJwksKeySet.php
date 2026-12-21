<?php

namespace App\Infrastructure\Auth\Jwks;

use App\Application\Auth\Exceptions\CustomerTokenVerificationUnavailable;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\Facades\Date;
use Psr\Log\LoggerInterface;

final readonly class HttpJwksKeySet
{
    public function __construct(
        private Cache $cache,
        private Http $http,
        private RsaJwkConverter $converter,
        private LoggerInterface $logger,
        private string $url,
        private int $cacheTtlSeconds,
        private int $refreshIntervalSeconds,
        private int $timeoutSeconds,
    ) {}

    public function publicKey(string $kid): ?string
    {
        $entry = $this->cache->get($this->cacheKey());

        if (! is_array($entry)) {
            $entry = $this->refresh(null);
        }

        if (! isset($entry['keys'][$kid]) && Date::now()->getTimestamp() - $entry['fetched_at'] >= $this->refreshIntervalSeconds) {
            $entry = $this->refresh($entry);
        }

        return $entry['keys'][$kid] ?? null;
    }

    private function refresh(?array $previous): array
    {
        $keys = $this->fetch();

        if ($keys === null && $previous === null) {
            throw new CustomerTokenVerificationUnavailable;
        }

        $entry = [
            'fetched_at' => Date::now()->getTimestamp(),
            'keys' => $keys ?? $previous['keys'],
        ];

        $this->cache->put($this->cacheKey(), $entry, $keys === null ? $this->refreshIntervalSeconds : $this->cacheTtlSeconds);

        return $entry;
    }

    private function fetch(): ?array
    {
        try {
            $response = $this->http->acceptJson()->timeout($this->timeoutSeconds)->get($this->url);
        } catch (ConnectionException) {
            $this->logger->warning('JWKS do cliente indisponivel.', ['reason' => 'connection']);

            return null;
        }

        $jwks = $response->json('keys');

        if (! $response->successful() || ! is_array($jwks)) {
            $this->logger->warning('JWKS do cliente indisponivel.', ['reason' => 'response', 'status' => $response->status()]);

            return null;
        }

        $keys = [];

        foreach ($jwks as $jwk) {
            if (! is_array($jwk) || ! is_string($jwk['kid'] ?? null) || $jwk['kid'] === '') {
                continue;
            }

            $pem = $this->converter->toPem($jwk);

            if ($pem !== null) {
                $keys[$jwk['kid']] = $pem;
            }
        }

        return $keys;
    }

    public static function cacheKeyFor(string $url): string
    {
        return 'customer_jwt.jwks.'.hash('sha256', $url);
    }

    private function cacheKey(): string
    {
        return self::cacheKeyFor($this->url);
    }
}
