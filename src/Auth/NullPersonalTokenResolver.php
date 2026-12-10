<?php

namespace Luinuxscl\LnxOAuth\Auth;

use Illuminate\Contracts\Auth\Authenticatable;
use Luinuxscl\LnxOAuth\Contracts\PersonalTokenResolver;

class NullPersonalTokenResolver implements PersonalTokenResolver
{
    public function resolve(string $plainTextToken): ?Authenticatable
    {
        return null;
    }
}
