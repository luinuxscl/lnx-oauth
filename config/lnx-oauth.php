<?php

return [

    /*
    |--------------------------------------------------------------------------
    | OAuth 2 Client Credentials (Laravel Passport)
    |--------------------------------------------------------------------------
    |
    | `rate_limit_per_minute` limits requests per API identity (`lnx.api`).
    | `token_ttl_minutes` sets the access token lifetime issued by Passport.
    |
    | `connections` defines outbound OAuth 2 client credentials targets keyed
    | by connection name. Expected shape per entry:
    |
    |   'crm' => [
    |       'base_url' => env('CRM_BASE_URL'),
    |       'token_url' => env('CRM_TOKEN_URL'), // optional, defaults to base_url.'/oauth/token'
    |       'client_id' => env('CRM_CLIENT_ID'),
    |       'client_secret' => env('CRM_CLIENT_SECRET'),
    |       'scopes' => ['crm.contacts.read'],
    |   ],
    |
    */

    'rate_limit_per_minute' => (int) env('LNX_API_RATE_LIMIT', 60),

    'token_ttl_minutes' => 60,

    'connections' => [],

];
