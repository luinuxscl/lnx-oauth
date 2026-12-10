<?php

namespace Luinuxscl\LnxOAuth\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

interface PersonalTokenResolver
{
    public function resolve(string $plainTextToken): ?Authenticatable;
}
