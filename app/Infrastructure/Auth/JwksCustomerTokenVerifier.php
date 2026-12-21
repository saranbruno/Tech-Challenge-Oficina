<?php

namespace App\Infrastructure\Auth;

use App\Application\Auth\Contracts\CustomerTokenVerifier;
use App\Application\Auth\Exceptions\CustomerTokenVerificationUnavailable;
use App\Application\Auth\Exceptions\InvalidCustomerToken;
use App\Infrastructure\Auth\Jwks\HttpJwksKeySet;
use DateInterval;
use Lcobucci\JWT\Encoding\JoseEncoder;
use Lcobucci\JWT\Exception as JwtException;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\Token\Parser;
use Lcobucci\JWT\Token\RegisteredClaims;
use Lcobucci\JWT\UnencryptedToken;
use Lcobucci\JWT\Validation\Constraint\IssuedBy;
use Lcobucci\JWT\Validation\Constraint\LooseValidAt;
use Lcobucci\JWT\Validation\Constraint\PermittedFor;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Lcobucci\JWT\Validation\Validator;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

final readonly class JwksCustomerTokenVerifier implements CustomerTokenVerifier
{
    private const ALGORITHM = 'RS256';

    public function __construct(
        private HttpJwksKeySet $keys,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private string $issuer,
        private string $audience,
        private int $leewaySeconds,
    ) {}

    public function verify(string $token): int
    {
        if ($this->issuer === '' || $this->audience === '') {
            $this->logger->warning('Validacao do JWT do cliente sem emissor ou audiencia configurados.');

            throw new CustomerTokenVerificationUnavailable;
        }

        try {
            $parsed = (new Parser(new JoseEncoder))->parse($token);
        } catch (JwtException) {
            throw new InvalidCustomerToken;
        }

        if (! $parsed instanceof UnencryptedToken || $parsed->headers()->get('alg') !== self::ALGORITHM) {
            throw new InvalidCustomerToken;
        }

        $kid = $parsed->headers()->get('kid');

        if (! is_string($kid) || $kid === '') {
            throw new InvalidCustomerToken;
        }

        $publicKey = $this->keys->publicKey($kid);

        if ($publicKey === null || ! $parsed->claims()->has(RegisteredClaims::EXPIRATION_TIME)) {
            throw new InvalidCustomerToken;
        }

        try {
            (new Validator)->assert(
                $parsed,
                new SignedWith(new Sha256, InMemory::plainText($publicKey)),
                new IssuedBy($this->issuer),
                new PermittedFor($this->audience),
                new LooseValidAt($this->clock, new DateInterval('PT'.max(0, $this->leewaySeconds).'S')),
            );
        } catch (JwtException) {
            throw new InvalidCustomerToken;
        }

        $subject = $parsed->claims()->get(RegisteredClaims::SUBJECT);

        if (! is_string($subject) || preg_match('/^[1-9][0-9]{0,17}$/', $subject) !== 1) {
            throw new InvalidCustomerToken;
        }

        return (int) $subject;
    }
}
