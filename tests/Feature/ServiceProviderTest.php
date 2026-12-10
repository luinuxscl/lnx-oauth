<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\Passport;

it('registers the package', function () {
    expect(config('lnx-oauth.rate_limit_per_minute'))->toBe(60)
        ->and(config('lnx-oauth.token_ttl_minutes'))->toBe(60)
        ->and(config('lnx-oauth.connections'))->toBe([])
        ->and(Passport::$registersRoutes)->toBeFalse()
        ->and(Schema::hasColumn('oauth_clients', 'scopes'))->toBeTrue()
        ->and(Route::has('lnx-oauth.token'))->toBeTrue();
});
