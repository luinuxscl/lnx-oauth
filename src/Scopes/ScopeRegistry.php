<?php

namespace Luinuxscl\LnxOAuth\Scopes;

use InvalidArgumentException;
use Laravel\Passport\Passport;

/**
 * In-memory catalog of OAuth API scopes declared by installed modules.
 */
class ScopeRegistry
{
    private const SCOPE_PATTERN = '/^[a-z0-9_]+(\.[a-z0-9_]+)+\z/';

    /**
     * @var array<string, array{package: string, label: string, permission: string}>
     */
    private array $scopes = [];

    /**
     * Register OAuth scopes declared by a package.
     *
     * @param  array<string, array{label: string, permission: string}>  $scopes
     *
     * @throws InvalidArgumentException when the package, scope name, label, or permission is invalid, or when another package already owns the scope
     */
    public function register(string $package, array $scopes): void
    {
        if (trim($package) === '') {
            throw new InvalidArgumentException('The package key must be a non-empty string.');
        }

        $validated = [];

        foreach ($scopes as $scope => $definition) {
            if (preg_match(self::SCOPE_PATTERN, $scope) !== 1) {
                throw new InvalidArgumentException(
                    "Scope [{$scope}] must match ^[a-z0-9_]+(\.[a-z0-9_]+)+$."
                );
            }

            if (! str_starts_with($scope, "{$package}.")) {
                throw new InvalidArgumentException(
                    "Scope [{$scope}] must start with [{$package}.]."
                );
            }

            $label = $definition['label'];

            if (trim($label) === '') {
                throw new InvalidArgumentException(
                    "Scope [{$scope}] must declare a non-empty label."
                );
            }

            $permission = $definition['permission'];

            if (trim($permission) === '') {
                throw new InvalidArgumentException(
                    "Scope [{$scope}] must declare a non-empty permission."
                );
            }

            if (isset($this->scopes[$scope]) && $this->scopes[$scope]['package'] !== $package) {
                throw new InvalidArgumentException(
                    "Scope [{$scope}] is already registered by package [{$this->scopes[$scope]['package']}]."
                );
            }

            $validated[$scope] = [
                'package' => $package,
                'label' => $label,
                'permission' => $permission,
            ];
        }

        foreach ($validated as $scope => $entry) {
            $this->scopes[$scope] = $entry;
        }

        // Providers that boot after lnx-oauth are covered by the `booted`
        // sync; a registration after boot updates Passport right away.
        if (app()->isBooted()) {
            $this->syncPassportScopes();
        }
    }

    public function has(string $scope): bool
    {
        return isset($this->scopes[$scope]);
    }

    public function permissionFor(string $scope): ?string
    {
        return $this->scopes[$scope]['permission'] ?? null;
    }

    /**
     * Every registered OAuth scope, sorted by scope name.
     *
     * @return array<string, array{package: string, label: string, permission: string}>
     */
    public function all(): array
    {
        $scopes = $this->scopes;
        ksort($scopes);

        return $scopes;
    }

    /**
     * Sync all registered scopes into Laravel Passport's scope catalog.
     */
    public function syncPassportScopes(): void
    {
        $tokens = [];

        foreach ($this->all() as $scope => $definition) {
            $translated = __($definition['label']);
            $tokens[$scope] = is_string($translated) ? $translated : $definition['label'];
        }

        Passport::tokensCan($tokens);
    }
}
