<?php

namespace Luinuxscl\LnxOAuth\Clients;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use InvalidArgumentException;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Luinuxscl\LnxOAuth\Scopes\ScopeRegistry;

/**
 * Gestión de clientes OAuth 2 (client credentials) con scopes y revocación.
 */
class ApiClients
{
    public function __construct(
        private readonly ScopeRegistry $scopes,
        private readonly ClientRepository $clients,
    ) {}

    /**
     * @param  list<string>  $scopes
     * @return array{client: Client, secret: string}
     *
     * @throws InvalidArgumentException
     */
    public function create(string $name, array $scopes): array
    {
        $normalizedScopes = $this->validateScopes($scopes);

        $client = $this->clients->createClientCredentialsGrantClient($name);
        $client->forceFill(['scopes' => $normalizedScopes])->save();

        return [
            'client' => $client,
            'secret' => (string) $client->plainSecret,
        ];
    }

    /**
     * @param  list<string>  $scopes
     *
     * @throws InvalidArgumentException
     */
    public function updateScopes(Client $client, array $scopes): void
    {
        $normalizedScopes = $this->validateScopes($scopes);

        $client->forceFill(['scopes' => $normalizedScopes])->save();

        Once::flush();
    }

    public function revoke(Client $client): void
    {
        DB::transaction(function () use ($client): void {
            $client->forceFill(['revoked' => true])->save();
            $client->tokens()->update(['revoked' => true]);
        });

        Once::flush();
    }

    public function lastUsedAt(Client $client): ?CarbonInterface
    {
        $token = $client->tokens()
            ->latest('created_at')
            ->first();

        $createdAt = $token?->getAttribute('created_at');

        return $createdAt instanceof CarbonInterface ? $createdAt : null;
    }

    /**
     * @param  list<string>  $scopes
     * @return list<string>
     */
    private function validateScopes(array $scopes): array
    {
        $unique = array_values(array_unique($scopes));

        if ($unique === []) {
            throw new InvalidArgumentException('At least one OAuth scope must be provided.');
        }

        foreach ($unique as $scope) {
            if (! $this->scopes->has($scope)) {
                throw new InvalidArgumentException("OAuth scope [{$scope}] is not registered.");
            }
        }

        return $unique;
    }
}
