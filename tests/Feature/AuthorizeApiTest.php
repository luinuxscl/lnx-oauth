<?php

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Client;
use Luinuxscl\LnxOAuth\Auth\ApiIdentity;
use Luinuxscl\LnxOAuth\Auth\NullPersonalTokenResolver;
use Luinuxscl\LnxOAuth\Clients\ApiClients;
use Luinuxscl\LnxOAuth\Contracts\PersonalTokenResolver;
use Luinuxscl\LnxOAuth\Scopes\ScopeRegistry;
use Spatie\Permission\Models\Permission;

function issueClientToken(Client $client, string $secret, string $scope = ''): string
{
    $payload = [
        'grant_type' => 'client_credentials',
        'client_id' => $client->getKey(),
        'client_secret' => $secret,
    ];

    if ($scope !== '') {
        $payload['scope'] = $scope;
    }

    $response = test()->postJson(route('lnx-oauth.token'), $payload);
    $response->assertOk();

    return (string) $response->json('access_token');
}

function makeFakeResolver(array $tokens = []): PersonalTokenResolver
{
    return new class($tokens) implements PersonalTokenResolver
    {
        /** @var list<string> */
        public array $calls = [];

        /**
         * @param  array<string, Authenticatable>  $tokens
         */
        public function __construct(private array $tokens) {}

        public function resolve(string $plainTextToken): ?Authenticatable
        {
            $this->calls[] = $plainTextToken;

            return $this->tokens[$plainTextToken] ?? null;
        }
    };
}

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

    Route::get('/_test/items', fn (Request $request) => ApiIdentity::fromRequest($request))
        ->middleware('lnx.api:test.items.read');

    Route::get('/_test/open-auth', fn (Request $request) => ApiIdentity::fromRequest($request))
        ->middleware('lnx.api');
});

it('disables personal tokens when the host binds none', function () {
    expect(app(PersonalTokenResolver::class))->toBeInstanceOf(NullPersonalTokenResolver::class);

    $this->withToken('personal-plain-token')
        ->getJson('/_test/items')
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Unauthenticated.']);
});

it('accepts a client token with the scope', function () {
    $created = app(ApiClients::class)->create('Portal', ['test.items.read']);
    $token = issueClientToken($created['client'], $created['secret'], 'test.items.read');

    $this->withToken($token)
        ->getJson('/_test/items')
        ->assertOk()
        ->assertExactJson([
            'type' => 'client',
            'id' => $created['client']->getKey(),
            'name' => 'Portal',
            'scopes' => ['test.items.read'],
        ]);
});

it('rejects a client token without the scope', function () {
    $created = app(ApiClients::class)->create('Portal', ['test.items.write']);
    $token = issueClientToken($created['client'], $created['secret'], 'test.items.write');

    $this->withToken($token)
        ->getJson('/_test/items')
        ->assertForbidden()
        ->assertExactJson(['message' => 'Forbidden.']);
});

it('rejects tokens of a revoked client', function () {
    $clients = app(ApiClients::class);
    $created = $clients->create('Portal', ['test.items.read']);
    $token = issueClientToken($created['client'], $created['secret'], 'test.items.read');

    $clients->revoke($created['client']);

    $this->withToken($token)
        ->getJson('/_test/items')
        ->assertForbidden()
        ->assertExactJson(['message' => 'Forbidden.']);
});

it('rejects a revoked access token of an active client', function () {
    $created = app(ApiClients::class)->create('Portal', ['test.items.read']);
    $token = issueClientToken($created['client'], $created['secret'], 'test.items.read');

    $created['client']->tokens()->update(['revoked' => true]);

    $this->withToken($token)
        ->getJson('/_test/items')
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Unauthenticated.']);
});

it('rejects a malformed jwt with 401', function () {
    $resolver = makeFakeResolver();
    app()->instance(PersonalTokenResolver::class, $resolver);

    $this->withToken('a.b.c')
        ->getJson('/_test/items')
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Unauthenticated.']);

    expect($resolver->calls)->toBe([]);
});

it('accepts a personal token whose user has the mapped permission', function () {
    Permission::findOrCreate('test.items.view', 'web');
    $user = User::factory()->create(['name' => 'Ada Lovelace']);
    $user->givePermissionTo('test.items.view');

    $resolver = makeFakeResolver(['tok_valid' => $user]);
    app()->instance(PersonalTokenResolver::class, $resolver);

    $this->withToken('tok_valid')
        ->getJson('/_test/items')
        ->assertOk()
        ->assertExactJson([
            'type' => 'user',
            'id' => $user->getKey(),
            'name' => 'Ada Lovelace',
            'scopes' => ['test.items.read'],
        ]);

    expect(Auth::id())->toBe($user->getKey())
        ->and($resolver->calls)->toBe(['tok_valid']);
});

it('rejects a personal token without the permission', function () {
    $user = User::factory()->create();

    $resolver = makeFakeResolver(['tok_noperm' => $user]);
    app()->instance(PersonalTokenResolver::class, $resolver);

    $this->withToken('tok_noperm')
        ->getJson('/_test/items')
        ->assertForbidden()
        ->assertExactJson(['message' => 'Forbidden.']);
});

it('rejects an unknown personal token', function () {
    $resolver = makeFakeResolver();
    app()->instance(PersonalTokenResolver::class, $resolver);

    $this->withToken('tok_unknown')
        ->getJson('/_test/items')
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Unauthenticated.']);

    expect($resolver->calls)->toBe(['tok_unknown']);
});

it('never sends personal tokens to the oauth validator', function () {
    Permission::findOrCreate('test.items.view', 'web');
    $user = User::factory()->create();
    $user->givePermissionTo('test.items.view');

    $resolver = makeFakeResolver([
        'plain-token-without-dots' => $user,
        'mcp_tok.with_one_dot' => $user,
    ]);
    app()->instance(PersonalTokenResolver::class, $resolver);

    $this->withToken('plain-token-without-dots')
        ->getJson('/_test/items')
        ->assertOk();

    $this->withToken('mcp_tok.with_one_dot')
        ->getJson('/_test/items')
        ->assertOk();

    expect($resolver->calls)->toBe([
        'plain-token-without-dots',
        'mcp_tok.with_one_dot',
    ]);
});

it('rejects requests without a bearer', function () {
    $this->getJson('/_test/items')
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Unauthenticated.']);
});

it('rate limits per identity', function () {
    config()->set('lnx-oauth.rate_limit_per_minute', 2);

    $created = app(ApiClients::class)->create('Portal', ['test.items.read']);
    $token = issueClientToken($created['client'], $created['secret'], 'test.items.read');

    RateLimiter::clear("lnx-api:client:{$created['client']->getKey()}");

    $this->withToken($token)->getJson('/_test/items')->assertOk();
    $this->withToken($token)->getJson('/_test/items')->assertOk();

    $response = $this->withToken($token)->getJson('/_test/items');

    $response->assertStatus(429)
        ->assertExactJson(['message' => 'Too Many Requests.'])
        ->assertHeader('Retry-After');
});

it('authenticates without scopes when none are required', function () {
    $created = app(ApiClients::class)->create('Portal', ['test.items.write']);
    $token = issueClientToken($created['client'], $created['secret'], 'test.items.write');

    $this->withToken($token)
        ->getJson('/_test/open-auth')
        ->assertOk()
        ->assertExactJson([
            'type' => 'client',
            'id' => $created['client']->getKey(),
            'name' => 'Portal',
            'scopes' => ['test.items.write'],
        ]);
});
