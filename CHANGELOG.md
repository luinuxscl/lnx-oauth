# Changelog

Todos los cambios relevantes de este proyecto se documentan aquí.

## 0.1.0 — 2026-12-10

- Servidor OAuth 2 `client_credentials` sobre Laravel Passport 13 con `POST /oauth/token`, tokens de 1 hora, migración `oauth_clients.scopes` y llaves vía `passport:keys` o `PASSPORT_PRIVATE_KEY`/`PASSPORT_PUBLIC_KEY`.
- Registro de scopes por módulo (`ScopeRegistry`) con prefijo de paquete, etiqueta y permiso equivalente, sincronizado con Passport tras el arranque.
- Gestión de clientes (`ApiClients`: creación con scopes, actualización de scopes, revocación en cascada de tokens, último uso) y comando `php artisan oauth:client`.
- Middleware `lnx.api`, identidad uniforme `ApiIdentity` y contrato `PersonalTokenResolver` (con `NullPersonalTokenResolver` por defecto) y límite de tasa por identidad.
- Pantalla Livewire `/api-clients` exclusiva para el rol `root`.
- Cliente HTTP saliente `OAuthHttp` con caché de tokens, renovación previa al vencimiento y reintento único ante `401`.
