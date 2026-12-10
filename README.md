# lnx-oauth

Módulo Composer (`luinuxscl/lnx-oauth`) para autenticación **OAuth 2 Client Credentials** entre aplicaciones del kit `lnx` sobre **Laravel Passport 13**, con scopes declarados por los módulos, middleware `lnx.api` compatible con tokens personales del anfitrión, pantalla de gestión para `root` y cliente HTTP saliente (`OAuthHttp`).

> **Alcance de la versión 0.1.0:** solo soporta el flujo `client_credentials` entre servicios y la resolución opcional de tokens personales del anfitrión. Quedan fuera por ahora el **SSO para personas** (rutas de autorización, `password` grant o tokens de Passport ligados a usuarios) y **MCP remoto**.

---

## Instalación

Agrega el repositorio VCS privado en el `composer.json` de la app anfitriona:

```json
{
    "repositories": [
        {
            "type": "vcs",
            "url": "https://github.com/luinuxscl/lnx-oauth.git"
        }
    ]
}
```

Instala el paquete y ejecuta las migraciones (el `LnxOAuthServiceProvider` carga automáticamente las migraciones de Passport 13 y la columna `oauth_clients.scopes`, sin `vendor:publish`):

```bash
composer require luinuxscl/lnx-oauth
php artisan migrate
```

### Llaves de Passport

- **En local:** genera el par de llaves en `storage/`:

  ```bash
  php artisan passport:keys
  ```

  Nunca subas `storage/oauth-private.key` ni `storage/oauth-public.key` a git.

- **En producción (Coolify):** configura las variables de entorno `PASSPORT_PRIVATE_KEY` y `PASSPORT_PUBLIC_KEY` como secretos (soporte nativo de Laravel Passport).

### Variables de entorno y rutas

| Variable | Por defecto | Descripción |
| :--- | :--- | :--- |
| `LNX_API_RATE_LIMIT` | `60` | Peticiones por minuto permitidas por identidad en el middleware `lnx.api`. |

Rutas que registra el paquete:

- `POST /oauth/token` (nombre `lnx-oauth.token`, `throttle:30,1`): emisión de tokens vía `AccessTokenController::issueToken` de Passport. Las rutas de autorización de Passport permanecen desactivadas (`Passport::ignoreRoutes()`).
- `GET /api-clients` (nombre `lnx-oauth.clients`, middleware `['web', 'auth']`): pantalla Livewire de clientes OAuth, accesible únicamente para el rol `root`.

---

## Para módulos

### 1. Declarar scopes

Registra los scopes de tu módulo en el método `boot()` de su `ServiceProvider` usando `Luinuxscl\LnxOAuth\Scopes\ScopeRegistry`:

```php
use Luinuxscl\LnxOAuth\Scopes\ScopeRegistry;

public function boot(): void
{
    $this->app->make(ScopeRegistry::class)->register('crm', [
        'crm.contacts.read' => [
            'label' => 'Leer contactos',
            'permission' => 'crm.contacts.view',
        ],
        'crm.contacts.write' => [
            'label' => 'Escribir contactos',
            'permission' => 'crm.contacts.edit',
        ],
    ]);
}
```

Reglas de `ScopeRegistry::register(string $package, array $scopes)`:

- Cada scope debe iniciar con el prefijo del paquete (`<package>.`) y cumplir el formato `^[a-z0-9_]+(\.[a-z0-9_]+)+$`.
- Cada entrada requiere `label` (texto o clave de traducción) y `permission` (permiso equivalente para personas).
- Un mismo scope no puede ser registrado por dos paquetes distintos.
- Los scopes se sincronizan con Passport (`Passport::tokensCan(...)`) en `booted`, por lo que funcionan incluso en módulos que arrancan después de `lnx-oauth`.

### 2. Proteger rutas

Usa el alias de middleware `lnx.api` pasando uno o más scopes requeridos separados por coma:

```php
Route::get('/api/crm/contacts', ContactIndexController::class)
    ->middleware('lnx.api:crm.contacts.read');
```

### 3. Leer la identidad y aplicar la regla de acceso

Recupera la identidad resuelta desde el `Request` con `Luinuxscl\LnxOAuth\Auth\ApiIdentity::fromRequest($request)`:

```php
use Illuminate\Http\Request;
use Luinuxscl\LnxOAuth\Auth\ApiIdentity;

public function __invoke(Request $request)
{
    $identity = ApiIdentity::fromRequest($request);

    if ($identity->isClient()) {
        // Cliente OAuth con el scope requerido: ve los datos de toda la instancia.
    }

    // Persona autenticada por token personal: ya pasó `$user->can($permission)`.
}
```

`ApiIdentity` expone:

- `type`: `'client'` o `'user'`
- `id`: `string|int` (ID del cliente OAuth o del usuario)
- `name`: `string`
- `scopes`: `list<string>`
- `user`: `?Illuminate\Contracts\Auth\Authenticatable` (`null` para clientes)
- `isClient()`: `bool`

**Regla de acceso:** un cliente OAuth con el scope requerido ve los datos de toda la instancia; una persona autenticada mediante token personal necesita tener el permiso equivalente (`permission`) declarado en ese scope.

---

## Para la app anfitriona (tokens personales)

Para que las rutas protegidas con `lnx.api` también acepten tokens personales emitidos por la app anfitriona, implementa `Luinuxscl\LnxOAuth\Contracts\PersonalTokenResolver` y enlázalo en el `AppServiceProvider`:

```php
use App\Actions\ResolveMcpToken;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Luinuxscl\LnxOAuth\Contracts\PersonalTokenResolver;

// En AppServiceProvider::register():
$this->app->bind(PersonalTokenResolver::class, function ($app): PersonalTokenResolver {
    return new class($app->make(ResolveMcpToken::class)) implements PersonalTokenResolver
    {
        public function __construct(private readonly ResolveMcpToken $resolver) {}

        public function resolve(string $plainTextToken): ?Authenticatable
        {
            $token = $this->resolver->handle($plainTextToken);

            if ($token === null || ! $token->isActive()) {
                return null;
            }

            $user = $token->user;

            if (! $user instanceof User || $user->isSuspended()) {
                return null;
            }

            return $user;
        }
    };
});
```

Si la app anfitriona no enlaza ninguna implementación, `lnx-oauth` usa `NullPersonalTokenResolver` (`bindIf`) y los tokens personales quedan desactivados (cualquier bearer que no tenga forma de JWT recibe `401`).

---

## Crear clientes

### Desde la pantalla web

Los usuarios con rol `root` pueden administrar los clientes en `/api-clients`: listar clientes, crearlos seleccionando scopes agrupados por paquete, editar sus scopes y revocarlos (revocar un cliente revoca también sus access tokens activos).

### Desde la línea de comandos

```bash
php artisan oauth:client "Portal" --scope=catalog.read
```

Puedes pasar `--scope` varias veces para asignar múltiples scopes.

Notas importantes:

- El secreto del cliente se muestra **una sola vez** al crearlo (Passport 13 lo almacena con hash).
- Al emitir un token en `POST /oauth/token`, Passport descarta en silencio cualquier scope solicitado que no esté asignado al cliente.

---

## Llamar a otra app (`OAuthHttp`)

Define las conexiones salientes en `config/lnx-oauth.php` de la app anfitriona leyendo las credenciales desde `env()`:

```php
return [
    'rate_limit_per_minute' => (int) env('LNX_API_RATE_LIMIT', 60),
    'token_ttl_minutes' => 60,

    'connections' => [
        'admin' => [
            'base_url' => env('ADMIN_BASE_URL'),
            'token_url' => env('ADMIN_TOKEN_URL'), // opcional; por defecto base_url.'/oauth/token'
            'client_id' => env('ADMIN_CLIENT_ID'),
            'client_secret' => env('ADMIN_CLIENT_SECRET'),
            'scopes' => ['crm.contacts.read'],
        ],
    ],
];
```

Realiza peticiones con `Luinuxscl\LnxOAuth\Http\OAuthHttp`:

```php
use Luinuxscl\LnxOAuth\Http\OAuthHttp;

$response = app(OAuthHttp::class)
    ->connection('admin')
    ->get('/api/crm/contacts');
```

Comportamiento de `OAuthHttp`:

- Cachea el token en `Cache` (`lnx-oauth:token:{name}:{sha1(client_id.'|'.scopes)}`) con TTL `expires_in - 60` segundos (los tokens duran 1 hora por defecto, por lo que se renuevan 60 s antes de vencer).
- Ante una respuesta `401`, olvida el token cacheado, solicita uno nuevo y reintenta la petición **una sola vez**; si el segundo intento también devuelve `401`, retorna esa respuesta sin entrar en bucle.
- Si la conexión solicitada no está configurada, lanza `Luinuxscl\LnxOAuth\Http\OAuthConnectionMissing`.

---

## Pedir un token con curl y usarlo

```bash
TOKEN=$(curl -s -X POST https://app.example.com/oauth/token \
  -H "Accept: application/json" \
  -d "grant_type=client_credentials" \
  -d "client_id=TU_CLIENT_ID" \
  -d "client_secret=TU_CLIENT_SECRET" \
  -d "scope=crm.contacts.read" \
  | jq -r '.access_token')

curl -s https://app.example.com/api/crm/contacts \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

---

## Respuestas del middleware `lnx.api`

| Código | Cuerpo exacto | Cuándo ocurre |
| :--- | :--- | :--- |
| `401` | `{"message":"Unauthenticated."}` | Sin bearer, JWT inválido/malformado o token personal desconocido/inactivo. |
| `403` | `{"message":"Forbidden."}` | Cliente revocado o inexistente, token de cliente revocado, scope faltante o usuario sin permiso equivalente. |
| `429` | `{"message":"Too Many Requests."}` | Límite por identidad superado (`LNX_API_RATE_LIMIT`); incluye cabecera `Retry-After`. |

---

## Desarrollo

Las pruebas se ejecutan instalando el paquete sobre un checkout del kit `lnx` mediante `bin/test-host.sh` (Pint, PHPStan/Larastan nivel 7 y Pest):

```bash
composer test
```

Variables opcionales para el entorno de pruebas:

- `OAUTH_HOST_DIR`: directorio del checkout de pruebas (por defecto `$HOME/.cache/lnx-oauth-host`).
- `LNX_REF`: rama o tag de `luinuxscl/lnx` a clonar (por defecto `v2.1.1`).
