<?php

return [
    'package' => [
        'label' => 'API clients',
        'description' => 'OAuth access between applications.',
    ],
    'menu' => [
        'clients' => 'API clients',
    ],
    'clients' => [
        'title' => 'OAuth clients',
        'subtitle' => 'Manage external application clients (client credentials) and their API scopes.',
        'token_url_label' => 'Token endpoint URL',
        'create' => 'Create client',
        'create_title' => 'Create OAuth client',
        'edit_title' => 'Edit client scopes',
        'fields' => [
            'name' => 'Name',
            'name_placeholder' => 'e.g. Customer portal, n8n',
            'scopes' => 'Scopes',
            'client_id' => 'Client ID',
            'client_secret' => 'Client secret',
            'token_url' => 'Token URL',
        ],
        'status' => [
            'active' => 'Active',
            'revoked' => 'Revoked',
        ],
        'last_used' => 'Last used: :date',
        'never_used' => 'Never',
        'scopes_label' => 'Scopes: :scopes',
        'copy' => 'Copy',
        'copied' => 'Copied!',
        'secret_modal' => [
            'title' => 'OAuth client created',
            'warning' => 'Save this secret now. It will not be shown again once you close this window.',
        ],
        'revoke' => 'Revoke',
        'revoke_title' => 'Revoke OAuth client',
        'revoke_description' => 'The client will no longer be able to request tokens and all of its active tokens will be revoked immediately. This action cannot be undone.',
        'revoke_confirm' => 'Revoke client',
        'empty' => 'No OAuth clients yet.',
        'empty_help' => 'Create a client so another application can authenticate with client credentials.',
        'actions' => [
            'edit_scopes' => 'Edit scopes',
            'cancel' => 'Cancel',
            'save' => 'Save',
            'close' => 'Close',
        ],
        'toast' => [
            'created' => 'OAuth client created.',
            'updated' => 'Scopes updated.',
            'revoked' => 'OAuth client revoked.',
        ],
        'errors' => [
            'name_required' => 'Enter a name up to 255 characters.',
            'scopes_required' => 'Select at least one scope.',
            'scopes_invalid' => 'One or more selected scopes are not registered.',
        ],
    ],
];
