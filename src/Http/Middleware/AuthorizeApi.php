<?php

namespace Luinuxscl\LnxOAuth\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\ResourceServer;
use Luinuxscl\LnxOAuth\Auth\ApiIdentity;
use Luinuxscl\LnxOAuth\Contracts\PersonalTokenResolver;
use Luinuxscl\LnxOAuth\Scopes\ScopeRegistry;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Authenticate API requests via Passport OAuth 2 JWTs or host personal tokens.
 */
class AuthorizeApi
{
    private const JWT_PATTERN = '/^[\w-]+\.[\w-]+\.[\w-]+\z/';

    public function __construct(
        private readonly ResourceServer $server,
        private readonly ClientRepository $clients,
        private readonly PersonalTokenResolver $personalTokens,
        private readonly ScopeRegistry $scopes,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string ...$scopes): Response
    {
        $bearer = $request->bearerToken();

        if ($bearer === null || $bearer === '') {
            return $this->unauthenticated();
        }

        $requiredScopes = array_values($scopes);

        $result = preg_match(self::JWT_PATTERN, $bearer) === 1
            ? $this->authenticateClient($request, $bearer, $requiredScopes)
            : $this->authenticateUser($bearer, $requiredScopes);

        if ($result instanceof Response) {
            return $result;
        }

        /** @var int $limit */
        $limit = config('lnx-oauth.rate_limit_per_minute', 60);
        $rateKey = "lnx-api:{$result->type}:{$result->id}";

        if (RateLimiter::tooManyAttempts($rateKey, $limit)) {
            return $this->tooManyRequests(RateLimiter::availableIn($rateKey));
        }

        RateLimiter::hit($rateKey, 60);

        $request->attributes->set(ApiIdentity::class, $result);

        if ($result->user !== null) {
            $user = $result->user;
            Auth::setUser($user);
            $request->setUserResolver(fn (): Authenticatable => $user);
        }

        return $next($request);
    }

    /**
     * @param  list<string>  $requiredScopes
     */
    private function authenticateClient(Request $request, string $bearer, array $requiredScopes): ApiIdentity|Response
    {
        $psrRequest = (new PsrHttpFactory)->createRequest($request);

        try {
            $psrRequest = $this->server->validateAuthenticatedRequest($psrRequest);
        } catch (OAuthServerException $exception) {
            if ($exception->getHint() === 'Access token has been revoked' && $this->isRevokedClientToken($bearer)) {
                return $this->forbidden();
            }

            return $this->unauthenticated();
        } catch (Throwable) {
            return $this->unauthenticated();
        }

        $clientId = $psrRequest->getAttribute('oauth_client_id');
        $client = is_string($clientId) || is_int($clientId)
            ? $this->clients->find($clientId)
            : null;

        if (! $client instanceof Client || (bool) $client->getAttribute('revoked')) {
            return $this->forbidden();
        }

        $rawTokenScopes = $psrRequest->getAttribute('oauth_scopes');
        $tokenScopes = is_array($rawTokenScopes)
            ? array_values(array_filter($rawTokenScopes, 'is_string'))
            : [];

        foreach ($requiredScopes as $scope) {
            if (! in_array($scope, $tokenScopes, true)) {
                return $this->forbidden();
            }
        }

        $clientName = $client->getAttribute('name');

        return new ApiIdentity(
            type: 'client',
            id: $this->normalizeId($client->getKey()),
            name: is_string($clientName) ? $clientName : '',
            scopes: $tokenScopes,
        );
    }

    /**
     * @param  list<string>  $requiredScopes
     */
    private function authenticateUser(string $bearer, array $requiredScopes): ApiIdentity|Response
    {
        $user = $this->personalTokens->resolve($bearer);

        if ($user === null) {
            return $this->unauthenticated();
        }

        foreach ($requiredScopes as $scope) {
            $permission = $this->scopes->permissionFor($scope);

            if ($permission === null || ! $user instanceof Authorizable || ! $user->can($permission)) {
                return $this->forbidden();
            }
        }

        $id = $this->normalizeId($user->getAuthIdentifier());
        $name = isset($user->name) && is_string($user->name) && $user->name !== ''
            ? $user->name
            : (string) $id;

        return new ApiIdentity(
            type: 'user',
            id: $id,
            name: $name,
            scopes: $requiredScopes,
            user: $user,
        );
    }

    private function isRevokedClientToken(string $jwt): bool
    {
        $jti = $this->extractJwtId($jwt);

        if ($jti === null) {
            return false;
        }

        $accessToken = Passport::token()->newQuery()->find($jti);

        if ($accessToken === null) {
            return false;
        }

        $clientId = $accessToken->getAttribute('client_id');
        $client = is_string($clientId) || is_int($clientId)
            ? $this->clients->find($clientId)
            : null;

        return ! $client instanceof Client || (bool) $client->getAttribute('revoked');
    }

    private function extractJwtId(string $jwt): ?string
    {
        $parts = explode('.', $jwt);

        if (count($parts) !== 3) {
            return null;
        }

        $padded = strtr($parts[1], '-_', '+/');
        $remainder = strlen($padded) % 4;

        if ($remainder !== 0) {
            $padded .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode($padded, true);

        if ($decoded === false) {
            return null;
        }

        $payload = json_decode($decoded, true);

        if (! is_array($payload) || ! isset($payload['jti']) || ! is_string($payload['jti'])) {
            return null;
        }

        return $payload['jti'];
    }

    private function normalizeId(mixed $id): string|int
    {
        if (is_int($id) || is_string($id)) {
            return $id;
        }

        return is_scalar($id) ? (string) $id : '';
    }

    private function unauthenticated(): Response
    {
        return response()->json(['message' => 'Unauthenticated.'], 401);
    }

    private function forbidden(): Response
    {
        return response()->json(['message' => 'Forbidden.'], 403);
    }

    private function tooManyRequests(int $retryAfter): Response
    {
        return response()
            ->json(['message' => 'Too Many Requests.'], 429)
            ->header('Retry-After', (string) $retryAfter);
    }
}
