<?php

namespace Luinuxscl\LnxOAuth\Http;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Cliente HTTP saliente con obtención, caché y renovación automática de tokens OAuth 2.
 */
class OAuthHttp
{
    public function connection(string $name): PendingRequest
    {
        $config = $this->resolveConnection($name);
        $retried = false;

        return Http::baseUrl($config['base_url'])
            ->acceptJson()
            ->withToken($this->token($name))
            ->retry(2, 0, function (Throwable $e, PendingRequest $request) use ($name, &$retried): bool {
                if ($retried || ! $e instanceof RequestException || $e->response->status() !== 401) {
                    return false;
                }

                $retried = true;
                $this->forget($name);
                $request->withToken($this->token($name));

                return true;
            }, throw: false);
    }

    public function token(string $name): string
    {
        $config = $this->resolveConnection($name);
        $cacheKey = $this->cacheKey($name, $config['client_id'], $config['scopes']);

        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $payload = [
            'grant_type' => 'client_credentials',
            'client_id' => $config['client_id'],
            'client_secret' => $config['client_secret'],
        ];

        if ($config['scopes'] !== []) {
            $payload['scope'] = implode(' ', $config['scopes']);
        }

        $response = Http::asForm()
            ->acceptJson()
            ->post($config['token_url'], $payload)
            ->throw();

        /** @var array<string, mixed> $data */
        $data = $response->json();
        $accessToken = is_string($data['access_token'] ?? null) ? $data['access_token'] : '';
        $expiresIn = is_numeric($data['expires_in'] ?? null) ? (int) $data['expires_in'] : 3600;
        $ttl = max(1, $expiresIn - 60);

        Cache::put($cacheKey, $accessToken, $ttl);

        return $accessToken;
    }

    public function forget(string $name): void
    {
        $config = $this->resolveConnection($name);
        $cacheKey = $this->cacheKey($name, $config['client_id'], $config['scopes']);

        Cache::forget($cacheKey);
    }

    /**
     * @return array{base_url: string, token_url: string, client_id: string, client_secret: string, scopes: list<string>}
     */
    private function resolveConnection(string $name): array
    {
        $connections = config('lnx-oauth.connections');

        if (! is_array($connections) || ! isset($connections[$name]) || ! is_array($connections[$name])) {
            throw new OAuthConnectionMissing("OAuth connection [{$name}] is not configured.");
        }

        $raw = $connections[$name];
        $baseUrl = is_string($raw['base_url'] ?? null) ? $raw['base_url'] : '';
        $tokenUrl = is_string($raw['token_url'] ?? null) && $raw['token_url'] !== ''
            ? $raw['token_url']
            : rtrim($baseUrl, '/').'/oauth/token';
        $clientId = is_string($raw['client_id'] ?? null) ? $raw['client_id'] : '';
        $clientSecret = is_string($raw['client_secret'] ?? null) ? $raw['client_secret'] : '';

        $scopes = [];
        if (is_array($raw['scopes'] ?? null)) {
            foreach ($raw['scopes'] as $scope) {
                if (is_string($scope) && $scope !== '') {
                    $scopes[] = $scope;
                }
            }
        }

        return [
            'base_url' => $baseUrl,
            'token_url' => $tokenUrl,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'scopes' => $scopes,
        ];
    }

    /**
     * @param  list<string>  $scopes
     */
    private function cacheKey(string $name, string $clientId, array $scopes): string
    {
        return 'lnx-oauth:token:'.$name.':'.sha1($clientId.'|'.implode(' ', $scopes));
    }
}
