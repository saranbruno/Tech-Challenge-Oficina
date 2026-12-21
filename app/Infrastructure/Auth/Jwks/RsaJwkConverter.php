<?php

namespace App\Infrastructure\Auth\Jwks;

final class RsaJwkConverter
{
    private const MINIMUM_MODULUS_BYTES = 256;

    private const RSA_ENCRYPTION_OID = "\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01";

    public function toPem(array $jwk): ?string
    {
        if (($jwk['kty'] ?? null) !== 'RSA') {
            return null;
        }

        if (array_key_exists('use', $jwk) && $jwk['use'] !== 'sig') {
            return null;
        }

        if (array_key_exists('alg', $jwk) && $jwk['alg'] !== 'RS256') {
            return null;
        }

        $modulus = $this->decode($jwk['n'] ?? null);
        $exponent = $this->decode($jwk['e'] ?? null);

        if ($modulus === null || $exponent === null || strlen($modulus) < self::MINIMUM_MODULUS_BYTES) {
            return null;
        }

        $publicKey = $this->sequence($this->integer($modulus).$this->integer($exponent));
        $algorithm = $this->sequence("\x06".$this->length(strlen(self::RSA_ENCRYPTION_OID)).self::RSA_ENCRYPTION_OID."\x05\x00");
        $subjectPublicKeyInfo = $this->sequence($algorithm."\x03".$this->length(strlen($publicKey) + 1)."\x00".$publicKey);

        $pem = "-----BEGIN PUBLIC KEY-----\n"
            .chunk_split(base64_encode($subjectPublicKeyInfo), 64, "\n")
            ."-----END PUBLIC KEY-----\n";

        return openssl_pkey_get_public($pem) === false ? null : $pem;
    }

    private function decode(mixed $value): ?string
    {
        if (! is_string($value) || $value === '' || preg_match('/^[A-Za-z0-9_-]+$/', $value) !== 1) {
            return null;
        }

        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        if ($decoded === false) {
            return null;
        }

        $decoded = ltrim($decoded, "\x00");

        return $decoded === '' ? null : $decoded;
    }

    private function integer(string $bytes): string
    {
        if (ord($bytes[0]) > 0x7F) {
            $bytes = "\x00".$bytes;
        }

        return "\x02".$this->length(strlen($bytes)).$bytes;
    }

    private function sequence(string $content): string
    {
        return "\x30".$this->length(strlen($content)).$content;
    }

    private function length(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }

        $bytes = ltrim(pack('N', $length), "\x00");

        return chr(0x80 | strlen($bytes)).$bytes;
    }
}
