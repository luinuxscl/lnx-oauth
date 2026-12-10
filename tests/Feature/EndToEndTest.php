<?php

use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Luinuxscl\LnxOAuth\Auth\ApiIdentity;
use Luinuxscl\LnxOAuth\Clients\ApiClients;
use Luinuxscl\LnxOAuth\Http\OAuthHttp;
use Luinuxscl\LnxOAuth\Scopes\ScopeRegistry;

beforeEach(function (): void {
    Cache::flush();
    Http::preventStrayRequests();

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

    Route::get('/api/test/items', fn (Request $request) => response()->json(ApiIdentity::fromRequest($request)?->toArray()))
        ->middleware('lnx.api:test.items.read');

    Http::fake([
        'https://self.test/*' => function (HttpClientRequest $request) {
            $path = parse_url($request->url(), PHP_URL_PATH) ?: '/';
            $query = parse_url($request->url(), PHP_URL_QUERY);
            $uri = is_string($query) && $query !== '' ? "{$path}?{$query}" : $path;

            $server = [];

            foreach ($request->headers() as $name => $values) {
                $key = strtoupper(str_replace('-', '_', $name));
                $value = implode(', ', $values);

                if ($key === 'CONTENT_TYPE') {
                    $server['CONTENT_TYPE'] = $value;
                } else {
                    $server['HTTP_'.$key] = $value;
                }
            }

            $parameters = [];

            if ($request->isForm()) {
                parse_str($request->body(), $parameters);
            }

            $response = $this->call($request->method(), $uri, $parameters, [], [], $server, $request->body());

            return Http::response(
                (string) $response->getContent(),
                $response->getStatusCode(),
                $response->headers->all(),
            );
        },
    ]);
});

it('calls a protected route of the same app through OAuthHttp', function (): void {
    $created = app(ApiClients::class)->create('Self', ['test.items.read']);

    config([
        'lnx-oauth.connections.self' => [
            'base_url' => 'https://self.test',
            'client_id' => (string) $created['client']->getKey(),
            'client_secret' => $created['secret'],
            'scopes' => ['test.items.read'],
        ],
    ]);

    $response = app(OAuthHttp::class)->connection('self')->get('/api/test/items');

    expect($response->status())->toBe(200)
        ->and($response->json('type'))->toBe('client')
        ->and($response->json('id'))->toBe($created['client']->getKey())
        ->and($response->json('name'))->toBe('Self')
        ->and($response->json('scopes'))->toBe(['test.items.read']);
});

it('is forbidden when the client lacks the scope', function (): void {
    $created = app(ApiClients::class)->create('Self', ['test.items.write']);

    config([
        'lnx-oauth.connections.self' => [
            'base_url' => 'https://self.test',
            'client_id' => (string) $created['client']->getKey(),
            'client_secret' => $created['secret'],
            'scopes' => ['test.items.write'],
        ],
    ]);

    $response = app(OAuthHttp::class)->connection('self')->get('/api/test/items');

    expect($response->status())->toBe(403)
        ->and($response->json())->toBe(['message' => 'Forbidden.']);
});
