<?php

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Livewire\Livewire;
use Luinuxscl\LnxOAuth\Clients\ApiClients;
use Luinuxscl\LnxOAuth\Livewire\Clients\Index;
use Luinuxscl\LnxOAuth\Scopes\ScopeRegistry;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    app(ScopeRegistry::class)->register('crm', [
        'crm.contacts.read' => [
            'label' => 'Leer contactos',
            'permission' => 'crm.contacts.view',
        ],
        'crm.contacts.write' => [
            'label' => 'Escribir contactos',
            'permission' => 'crm.contacts.edit',
        ],
    ]);

    app(ScopeRegistry::class)->register('billing', [
        'billing.invoices.read' => [
            'label' => 'Leer facturas',
            'permission' => 'billing.invoices.view',
        ],
    ]);

    $this->root = User::factory()->create();
    $this->root->assignRole(Role::Root->value);

    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);

    $this->actingAs($this->root);
});

it('forbids admin users without root on route, mount, and actions', function (): void {
    $created = app(ApiClients::class)->create('Portal', ['crm.contacts.read']);
    $clientId = (string) $created['client']->getKey();

    $this->actingAs($this->admin);

    $this->get(route('lnx-oauth.clients'))->assertForbidden();
    Livewire::test(Index::class)->assertForbidden();

    $actions = [
        fn ($component) => $component->call('openCreate'),
        fn ($component) => $component->call('openEdit', $clientId),
        fn ($component) => $component->call('save'),
        fn ($component) => $component->call('confirmRevoke', $clientId),
        fn ($component) => $component->call('revoke'),
        fn ($component) => $component->call('closeSecretModal'),
    ];

    foreach ($actions as $invoke) {
        $this->actingAs($this->root);
        $component = Livewire::test(Index::class);

        $this->actingAs($this->admin);
        $invoke($component)->assertForbidden();
    }
});

it('lists client credentials clients with name, id, scope labels, last use, and status', function (): void {
    $unused = app(ApiClients::class)->create('Portal CRM', ['crm.contacts.read', 'billing.invoices.read']);
    $used = app(ApiClients::class)->create('Integracion n8n', ['crm.contacts.write']);

    $this->postJson(route('lnx-oauth.token'), [
        'grant_type' => 'client_credentials',
        'client_id' => $used['client']->getKey(),
        'client_secret' => $used['secret'],
        'scope' => 'crm.contacts.write',
    ])->assertOk();

    app(ApiClients::class)->revoke($used['client']);

    app(ClientRepository::class)->createAuthorizationCodeGrantClient(
        name: 'Auth Code App',
        redirectUris: ['https://example.com/callback'],
    );

    $this->get(route('lnx-oauth.clients'))
        ->assertOk()
        ->assertSee(route('lnx-oauth.token'))
        ->assertSee('Portal CRM')
        ->assertSee((string) $unused['client']->getKey())
        ->assertSee('Leer contactos')
        ->assertSee('Leer facturas')
        ->assertSee(__('lnx-oauth::oauth.clients.never_used'))
        ->assertSee(__('lnx-oauth::oauth.clients.status.active'))
        ->assertSee('Integracion n8n')
        ->assertSee((string) $used['client']->getKey())
        ->assertSee('Escribir contactos')
        ->assertSee(__('lnx-oauth::oauth.clients.status.revoked'))
        ->assertDontSee('Auth Code App');
});

it('creates a client, shows the secret once with token URL, and clears it on close', function (): void {
    $component = Livewire::test(Index::class)
        ->call('openCreate')
        ->assertSee('Crm')
        ->assertSee('Billing')
        ->assertSee('Leer contactos')
        ->assertSee('Leer facturas')
        ->set('name', 'Portal Externo')
        ->set('selectedScopes', ['crm.contacts.read', 'billing.invoices.read'])
        ->call('save')
        ->assertHasNoErrors();

    $client = Client::query()->where('name', 'Portal Externo')->sole();
    $secret = $component->get('createdSecret');

    expect($secret)->toBeString()->not->toBeEmpty()
        ->and($component->get('createdClientId'))->toBe((string) $client->getKey())
        ->and($client->scopes)->toBe(['crm.contacts.read', 'billing.invoices.read']);

    $component
        ->assertSee((string) $client->getKey())
        ->assertSee($secret)
        ->assertSee(route('lnx-oauth.token'))
        ->assertSee(__('lnx-oauth::oauth.clients.secret_modal.warning'));

    $component->call('closeSecretModal')
        ->assertSet('createdSecret', null)
        ->assertSet('createdClientId', null)
        ->assertDontSee($secret);
});

it('validates name, required scopes, and rejects unregistered scopes', function (): void {
    Livewire::test(Index::class)
        ->set('name', '')
        ->set('selectedScopes', ['crm.contacts.read'])
        ->call('save')
        ->assertHasErrors('name');

    Livewire::test(Index::class)
        ->set('name', str_repeat('a', 256))
        ->set('selectedScopes', ['crm.contacts.read'])
        ->call('save')
        ->assertHasErrors('name');

    Livewire::test(Index::class)
        ->set('name', 'Portal')
        ->set('selectedScopes', [])
        ->call('save')
        ->assertHasErrors('selectedScopes');

    Livewire::test(Index::class)
        ->set('name', 'Portal')
        ->set('selectedScopes', ['crm.contacts.read', 'unknown.scope'])
        ->call('save')
        ->assertHasErrors('selectedScopes');

    expect(Client::query()->count())->toBe(0);
});

it('edits scopes of an active client', function (): void {
    $created = app(ApiClients::class)->create('Portal', ['crm.contacts.read']);
    $client = $created['client'];

    Livewire::test(Index::class)
        ->call('openEdit', (string) $client->getKey())
        ->set('selectedScopes', ['crm.contacts.read', 'crm.contacts.write'])
        ->call('save')
        ->assertHasNoErrors();

    expect($client->fresh()?->scopes)->toBe(['crm.contacts.read', 'crm.contacts.write']);
});

it('revokes a client only after confirmation', function (): void {
    $created = app(ApiClients::class)->create('Portal', ['crm.contacts.read']);
    $client = $created['client'];

    $component = Livewire::test(Index::class)
        ->call('confirmRevoke', (string) $client->getKey());

    expect($client->fresh()?->revoked)->toBeFalse();

    $component->call('revoke')->assertHasNoErrors();

    expect($client->fresh()?->revoked)->toBeTrue();
});
