<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Connectors
    |--------------------------------------------------------------------------
    |
    | The connector class for each catalog integration, by integration key.
    | Kept in code rather than only in the tenant `connection_integrations`
    | table, so every workspace picks up a new connector without reseeding.
    | A `connector_class` stored on the integration row takes precedence.
    |
    | An integration with no connector here is shown as "Coming soon" and
    | cannot be connected.
    |
    */

    'connectors' => [
        'custom-rest' => App\Services\Connections\Connectors\CustomRestConnector::class,
        'mcp-server' => App\Services\Connections\Connectors\McpServerConnector::class,
        // Needs the pdo_pgsql PHP extension.
        'postgresql' => App\Services\Connections\Connectors\PostgresConnector::class,
        // OAuth providers: need an OAuth app (platform or workspace).
        'google-drive' => App\Services\Connections\Connectors\GoogleDriveConnector::class,
        'notion' => App\Services\Connections\Connectors\NotionConnector::class,
        'hubspot' => App\Services\Connections\Connectors\HubSpotConnector::class,
        'slack' => App\Services\Connections\Connectors\SlackConnector::class,
        'github' => App\Services\Connections\Connectors\GitHubConnector::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Simulated connector
    |--------------------------------------------------------------------------
    |
    | FakeConnector returns canned results and never calls a provider.
    |
    | off      - never used (production default)
    | fallback - used only for integrations that have no real connector, so a
    |            demo site can show every app; real connectors still run
    | always   - used for every integration (automated tests)
    |
    */

    'fake_connector' => env('CONNECTIONS_FAKE_CONNECTOR', 'off'),

    /*
    |--------------------------------------------------------------------------
    | Sample connections
    |--------------------------------------------------------------------------
    |
    | Seeds example connections ("Google Drive · Acme Workspace" and others)
    | with invented sync history into each new workspace. Only for demo sites
    | and tests: a real workspace starts with no connections.
    |
    */

    'seed_samples' => (bool) env('CONNECTIONS_SEED_SAMPLES', env('DEMO_MODE', false)),

    /*
    |--------------------------------------------------------------------------
    | OAuth providers
    |--------------------------------------------------------------------------
    |
    | How to run the OAuth 2 authorization-code flow for each integration.
    | Client IDs and secrets are not here: the platform admin enters them in
    | Admin > Settings > Connection OAuth apps, and a workspace may enter its
    | own in Connection settings, which takes precedence.
    |
    | Every workspace uses one redirect URI on the platform's own domain
    | (APP_URL + /connections/oauth/callback), because providers accept only
    | exact redirect URIs and each workspace has its own domain.
    |
    | token_auth: "body" sends the client credentials as form fields, "basic"
    | as an HTTP Basic header.
    |
    */

    'oauth_providers' => [
        'google-drive' => [
            'authorize_url' => 'https://accounts.google.com/o/oauth2/v2/auth',
            'token_url' => 'https://oauth2.googleapis.com/token',
            'scope_separator' => ' ',
            'pkce' => true,
            'token_auth' => 'body',
            // Google only returns a refresh token for offline access with consent.
            'authorize_params' => ['access_type' => 'offline', 'prompt' => 'consent', 'include_granted_scopes' => 'true'],
        ],
        'notion' => [
            'authorize_url' => 'https://api.notion.com/v1/oauth/authorize',
            'token_url' => 'https://api.notion.com/v1/oauth/token',
            'scope_separator' => ' ',
            'pkce' => false,
            'token_auth' => 'basic',
            'token_format' => 'json',
            'authorize_params' => ['owner' => 'user'],
        ],
        'hubspot' => [
            'authorize_url' => 'https://app.hubspot.com/oauth/authorize',
            'token_url' => 'https://api.hubapi.com/oauth/v1/token',
            'scope_separator' => ' ',
            'pkce' => false,
            'token_auth' => 'body',
        ],
        'slack' => [
            'authorize_url' => 'https://slack.com/oauth/v2/authorize',
            'token_url' => 'https://slack.com/api/oauth.v2.access',
            'scope_separator' => ',',
            'pkce' => false,
            'token_auth' => 'body',
        ],
        'github' => [
            'authorize_url' => 'https://github.com/login/oauth/authorize',
            'token_url' => 'https://github.com/login/oauth/access_token',
            'scope_separator' => ' ',
            'pkce' => false,
            'token_auth' => 'body',
        ],
    ],

];
