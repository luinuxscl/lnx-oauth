<?php

use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;
use Luinuxscl\LnxOAuth\Scopes\ScopeRegistry;

it('registers scopes with the package prefix', function () {
    $registry = new ScopeRegistry;

    $registry->register('crm', [
        'crm.deals.write' => [
            'label' => 'Editar negocios',
            'permission' => 'crm.deals.edit',
        ],
        'crm.contacts.read' => [
            'label' => 'Leer contactos',
            'permission' => 'crm.contacts.view',
        ],
    ]);

    expect($registry->has('crm.contacts.read'))->toBeTrue()
        ->and($registry->has('crm.contacts.delete'))->toBeFalse()
        ->and(array_keys($registry->all()))->toBe([
            'crm.contacts.read',
            'crm.deals.write',
        ])
        ->and($registry->all()['crm.contacts.read'])->toBe([
            'package' => 'crm',
            'label' => 'Leer contactos',
            'permission' => 'crm.contacts.view',
        ]);
});

it('rejects scopes without the package prefix', function () {
    $registry = new ScopeRegistry;

    expect(fn () => $registry->register('crm', [
        'catalog.read' => [
            'label' => 'Leer catálogo',
            'permission' => 'catalog.view',
        ],
    ]))->toThrow(InvalidArgumentException::class);
});

it('rejects malformed names, empty labels or missing permissions', function (string $package, array $scopes) {
    $registry = new ScopeRegistry;

    expect(fn () => $registry->register($package, $scopes))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'empty package' => ['', ['crm.contacts.read' => ['label' => 'Leer', 'permission' => 'crm.view']]],
    'spaces and uppercase' => ['crm', ['crm.Contacts Read' => ['label' => 'Leer', 'permission' => 'crm.view']]],
    'empty scope' => ['crm', ['' => ['label' => 'Leer', 'permission' => 'crm.view']]],
    'single segment' => ['crm', ['crm' => ['label' => 'Leer', 'permission' => 'crm.view']]],
    'empty label' => ['crm', ['crm.contacts.read' => ['label' => ' ', 'permission' => 'crm.view']]],
    'empty permission' => ['crm', ['crm.contacts.read' => ['label' => 'Leer', 'permission' => '']]],
    'whitespace permission' => ['crm', ['crm.contacts.read' => ['label' => 'Leer', 'permission' => '   ']]],
]);

it('rejects the same scope from two packages', function () {
    $registry = new ScopeRegistry;

    $registry->register('crm', [
        'crm.contacts.read' => [
            'label' => 'Leer contactos',
            'permission' => 'crm.contacts.view',
        ],
    ]);

    expect(fn () => $registry->register('otro', [
        'crm.contacts.read' => [
            'label' => 'Otro leer',
            'permission' => 'otro.view',
        ],
    ]))->toThrow(InvalidArgumentException::class);

    $registry->register('crm', [
        'crm.contacts.read' => [
            'label' => 'Leer contactos actualizado',
            'permission' => 'crm.contacts.view_all',
        ],
    ]);

    expect($registry->all()['crm.contacts.read'])->toBe([
        'package' => 'crm',
        'label' => 'Leer contactos actualizado',
        'permission' => 'crm.contacts.view_all',
    ]);
});

it('returns the permission for a scope', function () {
    $registry = new ScopeRegistry;

    $registry->register('crm', [
        'crm.contacts.read' => [
            'label' => 'Leer contactos',
            'permission' => 'crm.contacts.view',
        ],
    ]);

    expect($registry->permissionFor('crm.contacts.read'))->toBe('crm.contacts.view')
        ->and($registry->permissionFor('crm.unknown.scope'))->toBeNull();
});

it('makes scopes registered by later providers known to Passport', function () {
    $provider = new class($this->app) extends ServiceProvider
    {
        public function boot(): void
        {
            $this->app->make(ScopeRegistry::class)->register('test', [
                'test.items.read' => [
                    'label' => 'Leer elementos de prueba',
                    'permission' => 'test.items.view',
                ],
            ]);
        }
    };

    $this->app->register($provider);

    expect(Passport::hasScope('test.items.read'))->toBeTrue();
});

it('syncs Passport when a scope is registered after boot', function () {
    app(ScopeRegistry::class)->register('late', [
        'late.items.read' => ['label' => 'Leer tarde', 'permission' => 'late.items.view'],
    ]);

    expect(Passport::hasScope('late.items.read'))->toBeTrue();
});
