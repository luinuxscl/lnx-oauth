<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Luinuxscl\LnxOAuth\Http\OAuthConnectionMissing;
use Luinuxscl\LnxOAuth\Http\OAuthHttp;

beforeEach(function () {
    Cache::flush();
    Http::preventStrayRequests();

    config()->set('lnx-oauth.connections.admin', [
        'base_url' => 'https://admin.example.test',
        'token_url' => 'https://auth.example.test/oauth/token',
        'client_id' => 'client-123',
        'client_secret' => 'secret-456',
        'scopes' => ['crm.contacts.read', 'crm.companies.read'],
    ]);
});

it('fetches a token once and reuses it', function () {
    Http::fake([
        'https://auth.example.test/oauth/token' => Http::sequence()
            ->push(['access_token' => 'tok-1', 'token_type' => 'Bearer', 'expires_in' => 3600]),
        'https://admin.example.test/api/x' => Http::response(['ok' => true], 200),
    ]);

    $http = app(OAuthHttp::class);

    $first = $http->connection('admin')->get('/api/x');
    $second = $http->connection('admin')->get('/api/x');

    expect($first->status())->toBe(200)
        ->and($second->status())->toBe(200);

    Http::assertSentCount(3);

    $tokenRequests = Http::recorded(fn (Request $r) => $r->url() === 'https://auth.example.test/oauth/token');
    expect($tokenRequests)->toHaveCount(1);
});

it('refreshes the token and retries once on 401', function () {
    Http::fake([
        'https://auth.example.test/oauth/token' => Http::sequence()
            ->push(['access_token' => 'tok-old', 'token_type' => 'Bearer', 'expires_in' => 3600])
            ->push(['access_token' => 'tok-new', 'token_type' => 'Bearer', 'expires_in' => 3600]),
        'https://admin.example.test/api/x' => Http::sequence()
            ->push(['message' => 'Unauthenticated.'], 401)
            ->push(['ok' => true], 200),
    ]);

    $response = app(OAuthHttp::class)->connection('admin')->get('/api/x');

    expect($response->status())->toBe(200)
        ->and($response->json('ok'))->toBeTrue();

    $tokenRequests = Http::recorded(fn (Request $r) => $r->url() === 'https://auth.example.test/oauth/token');
    expect($tokenRequests)->toHaveCount(2);

    $apiRequests = Http::recorded(fn (Request $r) => $r->url() === 'https://admin.example.test/api/x')->values();
    expect($apiRequests)->toHaveCount(2)
        ->and($apiRequests[0][0]->header('Authorization')[0])->toBe('Bearer tok-old')
        ->and($apiRequests[1][0]->header('Authorization')[0])->toBe('Bearer tok-new');
});

it('returns the second 401 without looping', function () {
    Http::fake([
        'https://auth.example.test/oauth/token' => Http::sequence()
            ->push(['access_token' => 'tok-1', 'token_type' => 'Bearer', 'expires_in' => 3600])
            ->push(['access_token' => 'tok-2', 'token_type' => 'Bearer', 'expires_in' => 3600]),
        'https://admin.example.test/api/x' => Http::sequence()
            ->push(['message' => 'Unauthenticated.'], 401)
            ->push(['message' => 'Unauthenticated.'], 401),
    ]);

    $response = app(OAuthHttp::class)->connection('admin')->get('/api/x');

    expect($response->status())->toBe(401);

    $apiRequests = Http::recorded(fn (Request $r) => $r->url() === 'https://admin.example.test/api/x');
    expect($apiRequests)->toHaveCount(2);
});

it('sends the configured scopes', function () {
    Http::fake([
        'https://auth.example.test/oauth/token' => Http::response([
            'access_token' => 'tok-1',
            'token_type' => 'Bearer',
            'expires_in' => 3600,
        ]),
    ]);

    $token = app(OAuthHttp::class)->token('admin');

    expect($token)->toBe('tok-1');

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://auth.example.test/oauth/token'
            && $request['grant_type'] === 'client_credentials'
            && $request['client_id'] === 'client-123'
            && $request['client_secret'] === 'secret-456'
            && $request['scope'] === 'crm.contacts.read crm.companies.read';
    });
});

it('uses the default token url', function () {
    config()->set('lnx-oauth.connections.crm', [
        'base_url' => 'https://crm.example.test/',
        'token_url' => null,
        'client_id' => 'crm-client',
        'client_secret' => 'crm-secret',
        'scopes' => [],
    ]);

    Http::fake([
        'https://crm.example.test/oauth/token' => Http::response([
            'access_token' => 'crm-tok',
            'token_type' => 'Bearer',
            'expires_in' => 3600,
        ]),
    ]);

    $token = app(OAuthHttp::class)->token('crm');

    expect($token)->toBe('crm-tok');

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://crm.example.test/oauth/token'
            && ! array_key_exists('scope', $request->data());
    });
});

it('throws for an unknown connection', function () {
    app(OAuthHttp::class)->connection('unknown');
})->throws(OAuthConnectionMissing::class);
