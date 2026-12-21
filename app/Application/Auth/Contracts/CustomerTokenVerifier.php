<?php

namespace App\Application\Auth\Contracts;

interface CustomerTokenVerifier
{
    public function verify(string $token): int;
}
