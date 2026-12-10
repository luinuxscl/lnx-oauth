<?php

namespace Luinuxscl\LnxOAuth;

use App\Support\Packages\PackageRegistry;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;
use Laravel\Passport\PassportServiceProvider;
use Livewire\Livewire;
use Luinuxscl\LnxOAuth\Auth\NullPersonalTokenResolver;
use Luinuxscl\LnxOAuth\Clients\ApiClients;
use Luinuxscl\LnxOAuth\Console\CreateApiClient;
use Luinuxscl\LnxOAuth\Contracts\PersonalTokenResolver;
use Luinuxscl\LnxOAuth\Http\Middleware\AuthorizeApi;
use Luinuxscl\LnxOAuth\Http\OAuthHttp;
use Luinuxscl\LnxOAuth\Livewire\Clients\Index as ClientsIndex;
use Luinuxscl\LnxOAuth\Scopes\ScopeRegistry;
use ReflectionClass;

/**
 * Proveedor del módulo OAuth 2 (client credentials) sobre Laravel Passport 13.
 */
class LnxOAuthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/lnx-oauth.php', 'lnx-oauth');

        $this->app->singleton(ScopeRegistry::class);
        $this->app->singleton(ApiClients::class);

        Passport::ignoreRoutes();

        $this->app->bindIf(PersonalTokenResolver::class, NullPersonalTokenResolver::class);
        $this->app->singleton(OAuthHttp::class);
    }

    public function boot(): void
    {
        $this->app->make(Router::class)->aliasMiddleware('lnx.api', AuthorizeApi::class);

        /** @var int $ttl */
        $ttl = config('lnx-oauth.token_ttl_minutes', 60);
        Passport::tokensExpireIn(now()->addMinutes($ttl));

        $this->app->make(PackageRegistry::class)->register('lnx-oauth', [
            'name' => 'luinuxscl/lnx-oauth',
            'label' => 'lnx-oauth::oauth.package.label',
            'description' => 'lnx-oauth::oauth.package.description',
            'repository' => 'luinuxscl/lnx-oauth',
            'url' => 'https://github.com/luinuxscl/lnx-oauth',
        ]);

        $this->loadTranslationsFrom(__DIR__.'/../lang', 'lnx-oauth');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'lnx-oauth');

        // Passport 13 only publishes its migrations and does not load them automatically.
        $passportMigrations = dirname((string) (new ReflectionClass(PassportServiceProvider::class))->getFileName()).'/../database/migrations';

        $this->loadMigrationsFrom([
            $passportMigrations,
            __DIR__.'/../database/migrations',
        ]);

        $this->loadRoutesFrom(__DIR__.'/../routes/oauth.php');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        // Livewire no reconstruye la clase `Index` desde el nombre colapsado.
        Livewire::component('luinuxscl.lnx-oauth.livewire.clients', ClientsIndex::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                CreateApiClient::class,
            ]);
        }

        $this->app->booted(function (): void {
            $this->app->make(ScopeRegistry::class)->syncPassportScopes();
        });
    }
}
