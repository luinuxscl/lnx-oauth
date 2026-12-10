<?php

namespace Luinuxscl\LnxOAuth\Console;

use Illuminate\Console\Command;
use InvalidArgumentException;
use Luinuxscl\LnxOAuth\Clients\ApiClients;

/**
 * Crea un cliente OAuth 2 (client credentials) desde la línea de comandos.
 */
class CreateApiClient extends Command
{
    protected $signature = 'oauth:client {name} {--scope=*}';

    protected $description = 'Create an OAuth 2 client credentials client with registered scopes';

    public function handle(ApiClients $clients): int
    {
        $name = $this->argument('name');

        $scopes = array_values(array_filter(
            $this->option('scope'),
            static fn (?string $scope): bool => $scope !== null && $scope !== '',
        ));

        try {
            $result = $clients->create($name, $scopes);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->line("Client ID: {$result['client']->getKey()}");
        $this->line("Client secret: {$result['secret']}");
        $this->warn('Store this secret now; it will not be shown again.');

        return self::SUCCESS;
    }
}
