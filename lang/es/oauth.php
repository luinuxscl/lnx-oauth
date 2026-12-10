<?php

return [
    'package' => [
        'label' => 'Clientes de API',
        'description' => 'Acceso OAuth entre aplicaciones.',
    ],
    'menu' => [
        'clients' => 'Clientes de API',
    ],
    'clients' => [
        'title' => 'Clientes OAuth',
        'subtitle' => 'Administra clientes de aplicaciones externas (client credentials) y sus scopes de API.',
        'token_url_label' => 'URL del endpoint de token',
        'create' => 'Crear cliente',
        'create_title' => 'Crear cliente OAuth',
        'edit_title' => 'Editar scopes del cliente',
        'fields' => [
            'name' => 'Nombre',
            'name_placeholder' => 'p. ej. Portal de clientes, n8n',
            'scopes' => 'Scopes',
            'client_id' => 'Client ID',
            'client_secret' => 'Client secret',
            'token_url' => 'URL del token',
        ],
        'status' => [
            'active' => 'Activo',
            'revoked' => 'Revocado',
        ],
        'last_used' => 'Último uso: :date',
        'never_used' => 'Nunca',
        'scopes_label' => 'Scopes: :scopes',
        'copy' => 'Copiar',
        'copied' => '¡Copiado!',
        'secret_modal' => [
            'title' => 'Cliente OAuth creado',
            'warning' => 'Guarda este secreto ahora. No se volverá a mostrar una vez cierres esta ventana.',
        ],
        'revoke' => 'Revocar',
        'revoke_title' => 'Revocar cliente OAuth',
        'revoke_description' => 'El cliente dejará de poder solicitar tokens y todos sus tokens activos serán revocados de inmediato. Esta acción no se puede deshacer.',
        'revoke_confirm' => 'Revocar cliente',
        'empty' => 'Aún no hay clientes OAuth.',
        'empty_help' => 'Crea un cliente para que otra aplicación se autentique mediante client credentials.',
        'actions' => [
            'edit_scopes' => 'Editar scopes',
            'cancel' => 'Cancelar',
            'save' => 'Guardar',
            'close' => 'Cerrar',
        ],
        'toast' => [
            'created' => 'Cliente OAuth creado.',
            'updated' => 'Scopes actualizados.',
            'revoked' => 'Cliente OAuth revocado.',
        ],
        'errors' => [
            'name_required' => 'Escribe un nombre de hasta 255 caracteres.',
            'scopes_required' => 'Selecciona al menos un scope.',
            'scopes_invalid' => 'Uno o más scopes seleccionados no están registrados.',
        ],
    ],
];
