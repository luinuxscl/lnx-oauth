<?php

use Carbon\CarbonInterface;
use Luinuxscl\LnxOAuth\Clients\ApiClients;
use Luinuxscl\LnxOAuth\Scopes\ScopeRegistry;

beforeEach(function () {
    app(ScopeRegistry::class)->register('test', [
        'test.items.read' => [
            'label' => 'Read test items',
            'permission' => 'test.items.view',
        ],
        'test.items.write' => [
            'label' => 'Write test items',
            'permission' => 'test.items.edit',
        ],
    ]);
});

it('creates a client limited to its scopes', function () {
    $created = app(ApiClients::class)->create('Portal', ['test.items.read']);
    $client = $created['client'];

    expect($client->scopes)->toBe(['test.items.read'])
        ->and($created['secret'])->not->toBeEmpty();

    $response = $this->postJson(route('lnx-oauth.token'), [
        'grant_type' => 'client_credentials',
        'client_id' => $client->getKey(),
        'client_secret' => $created['secret'],
        'scope' => 'test.items.read',
    ]);

    $response->assertOk();

    $parts = explode('.', (string) $response->json('access_token'));
    expect($parts)->toHaveCount(3);

    $payload = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/')), true);

    expect($payload['scopes'])->toBe(['test.items.read']);
});

it('does not grant scopes outside the client list', function () {
    $created = app(ApiClients::class)->create('Portal', ['test.items.read']);
    $client = $created['client'];

    $response = $this->postJson(route('lnx-oauth.token'), [
        'grant_type' => 'client_credentials',
        'client_id' => $client->getKey(),
        'client_secret' => $created['secret'],
        'scope' => 'test.items.write',
    ]);

    $response->assertOk();

    $parts = explode('.', (string) $response->json('access_token'));
    expect($parts)->toHaveCount(3);

    $payload = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/')), true);

    expect($payload['scopes'])->toBe([])
        ->and($payload['scopes'])->not->toContain('test.items.write');
});

it('rejects unknown or empty scopes on create', function () {
    $clients = app(ApiClients::class);

    expect(fn () => $clients->create('Portal', []))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $clients->create('Portal', ['test.items.unknown']))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $clients->create('Portal', ['test.items.read', 'unknown.scope']))->toThrow(InvalidArgumentException::class);
});

it('updates the scopes of a client', function () {
    $clients = app(ApiClients::class);
    $created = $clients->create('Portal', ['test.items.read']);
    $client = $created['client'];

    $clients->updateScopes($client, ['test.items.read', 'test.items.write', 'test.items.read']);

    expect($client->fresh()?->scopes)->toBe(['test.items.read', 'test.items.write'])
        ->and(fn () => $clients->updateScopes($client, []))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $clients->updateScopes($client, ['test.items.unknown']))->toThrow(InvalidArgumentException::class);
});

it('revokes the client and its tokens', function () {
    $clients = app(ApiClients::class);
    $created = $clients->create('Portal', ['test.items.read']);
    $client = $created['client'];

    $this->postJson(route('lnx-oauth.token'), [
        'grant_type' => 'client_credentials',
        'client_id' => $client->getKey(),
        'client_secret' => $created['secret'],
        'scope' => 'test.items.read',
    ])->assertOk();

    expect($client->tokens()->where('revoked', false)->count())->toBe(1);

    $clients->revoke($client);

    expect($client->fresh()?->revoked)->toBeTrue()
        ->and($client->tokens()->where('revoked', false)->count())->toBe(0);

    $this->postJson(route('lnx-oauth.token'), [
        'grant_type' => 'client_credentials',
        'client_id' => $client->getKey(),
        'client_secret' => $created['secret'],
        'scope' => 'test.items.read',
    ])->assertStatus(401)
        ->assertJson([
            'error' => 'invalid_client',
        ]);
});

it('reports the last use', function () {
    $clients = app(ApiClients::class);
    $created = $clients->create('Portal', ['test.items.read']);
    $client = $created['client'];

    expect($clients->lastUsedAt($client))->toBeNull();

    $this->postJson(route('lnx-oauth.token'), [
        'grant_type' => 'client_credentials',
        'client_id' => $client->getKey(),
        'client_secret' => $created['secret'],
        'scope' => 'test.items.read',
    ])->assertOk();

    expect($clients->lastUsedAt($client))->toBeInstanceOf(CarbonInterface::class);
});

it('prints the secret once from the command', function () {
    $this->artisan('oauth:client', [
        'name' => 'Portal',
        '--scope' => ['test.items.read'],
    ])
        ->expectsOutputToContain('Client ID:')
        ->expectsOutputToContain('Client secret:')
        ->assertExitCode(0);

    $this->artisan('oauth:client', [
        'name' => 'Portal',
        '--scope' => ['test.items.unknown'],
    ])->assertExitCode(1);
});
