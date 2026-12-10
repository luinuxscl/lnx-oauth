<?php

use Laravel\Passport\ClientRepository;

it('issues a one-hour client credentials token', function () {
    $client = app(ClientRepository::class)->createClientCredentialsGrantClient('Portal');

    $response = $this->postJson(route('lnx-oauth.token'), [
        'grant_type' => 'client_credentials',
        'client_id' => $client->getKey(),
        'client_secret' => $client->plainSecret,
    ]);

    $response->assertOk()
        ->assertJson([
            'token_type' => 'Bearer',
            'expires_in' => 3600,
        ])
        ->assertJsonStructure(['token_type', 'expires_in', 'access_token']);
});

it('rejects other grants', function () {
    $client = app(ClientRepository::class)->createClientCredentialsGrantClient('Portal');

    $response = $this->postJson(route('lnx-oauth.token'), [
        'grant_type' => 'password',
        'client_id' => $client->getKey(),
        'client_secret' => $client->plainSecret,
        'username' => 'user@example.com',
        'password' => 'secret',
    ]);

    $response->assertStatus(400);
});

it('exposes no authorization routes', function () {
    $this->get('/oauth/authorize')->assertNotFound();
});
