<?php

namespace App\Services\Connections;

use App\Enums\Connections\AuthenticationType;
use App\Enums\Connections\ConnectionType;
use InvalidArgumentException;

/**
 * The settings and credential fields the "Add connection" form asks for,
 * per app and per authentication type, and their server-side checks. The
 * form renders exactly these fields, so what a person can enter is what the
 * connector reads.
 *
 * Field: key, label, type (text|url|number|password|select|headers),
 * required, placeholder, help, default, options.
 */
class ConnectionFormSchema
{
    public function __construct(
        private readonly CustomApiSafetyService $apiSafety,
        private readonly DatabaseSafetyService $databaseSafety,
    ) {}

    /**
     * The connection type an app's connector needs, whatever the form sent.
     */
    public function connectionType(?string $integrationKey): ?ConnectionType
    {
        return match ($integrationKey) {
            'custom-rest' => ConnectionType::Api,
            'mcp-server' => ConnectionType::McpServer,
            'postgresql' => ConnectionType::Database,
            default => null,
        };
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function configurationFields(?string $integrationKey): array
    {
        return match ($integrationKey) {
            'custom-rest' => [
                ['key' => 'base_url', 'label' => 'Base URL', 'type' => 'url', 'required' => true, 'placeholder' => 'https://api.example.com/v1', 'help' => 'Every endpoint and action is relative to this HTTPS address.'],
                ['key' => 'health_path', 'label' => 'Test path', 'type' => 'text', 'required' => false, 'placeholder' => '/', 'help' => 'A GET path that answers when the API is reachable and the credentials work.'],
            ],
            'mcp-server' => [
                ['key' => 'server_url', 'label' => 'Server URL', 'type' => 'url', 'required' => true, 'placeholder' => 'https://mcp.example.com/mcp', 'help' => 'The server\'s Streamable HTTP endpoint over HTTPS. Servers that only offer the older SSE transport are not supported.'],
            ],
            'postgresql' => [
                ['key' => 'host', 'label' => 'Host', 'type' => 'text', 'required' => true, 'placeholder' => 'db.example.com', 'help' => 'Use a read replica where you can. Private network addresses are blocked.'],
                ['key' => 'port', 'label' => 'Port', 'type' => 'number', 'required' => true, 'default' => 5432],
                ['key' => 'database', 'label' => 'Database', 'type' => 'text', 'required' => true],
                ['key' => 'schema', 'label' => 'Schema', 'type' => 'text', 'required' => true, 'default' => 'public'],
                ['key' => 'sslmode', 'label' => 'SSL', 'type' => 'select', 'required' => true, 'default' => 'require', 'options' => [
                    ['value' => 'require', 'label' => 'Required'],
                    ['value' => 'verify-full', 'label' => 'Required, verify certificate'],
                    ['value' => 'prefer', 'label' => 'Preferred'],
                ]],
            ],
            default => [],
        };
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function credentialFields(?string $authType): array
    {
        return match ($authType) {
            AuthenticationType::ApiKey->value => [
                ['key' => 'api_key', 'label' => 'API key', 'type' => 'password', 'required' => true],
                ['key' => 'api_key_header', 'label' => 'Header name', 'type' => 'text', 'required' => false, 'placeholder' => 'X-API-Key', 'store' => 'configuration'],
            ],
            AuthenticationType::BearerToken->value => [
                ['key' => 'bearer_token', 'label' => 'Bearer token', 'type' => 'password', 'required' => true],
            ],
            AuthenticationType::Basic->value, AuthenticationType::UsernamePassword->value, AuthenticationType::DatabaseCredentials->value => [
                ['key' => 'username', 'label' => 'Username', 'type' => 'text', 'required' => true],
                ['key' => 'password', 'label' => 'Password', 'type' => 'password', 'required' => true],
            ],
            AuthenticationType::CustomHeaders->value => [
                ['key' => 'headers', 'label' => 'Headers', 'type' => 'headers', 'required' => true, 'help' => 'One per line, as Name: value. Stored encrypted.'],
            ],
            default => [],
        };
    }

    /**
     * Everything the form needs, keyed by integration key and auth type.
     *
     * @param  iterable<\App\Models\Connections\ConnectionIntegration>  $integrations
     * @return array{configuration: array<string, array>, credentials: array<string, array>, connectionTypes: array<string, string>}
     */
    public function forForm(iterable $integrations): array
    {
        $configuration = [];
        $connectionTypes = [];

        foreach ($integrations as $integration) {
            $configuration[$integration->key] = $this->configurationFields($integration->key);
            $connectionTypes[$integration->key] = $this->connectionType($integration->key)?->value;
        }

        $credentials = [];

        foreach (AuthenticationType::cases() as $type) {
            $credentials[$type->value] = $this->credentialFields($type->value);
        }

        return ['configuration' => $configuration, 'credentials' => $credentials, 'connectionTypes' => array_filter($connectionTypes)];
    }

    /**
     * Checks and normalises the submitted values. Returns the configuration
     * and credential to store; throws with a field => message map.
     *
     * @return array{configuration: array<string, mixed>, credential: array<string, mixed>}
     *
     * @throws FormSchemaException
     */
    public function validate(?string $integrationKey, string $authType, array $configuration, array $credential): array
    {
        $errors = [];
        $cleanConfiguration = $configuration;
        $cleanCredential = [];

        foreach ($this->configurationFields($integrationKey) as $field) {
            $value = $configuration[$field['key']] ?? $field['default'] ?? null;
            $value = is_string($value) ? trim($value) : $value;

            if (($field['required'] ?? false) && blank($value)) {
                $errors["configuration.{$field['key']}"] = "{$field['label']} is required.";

                continue;
            }

            if (blank($value)) {
                unset($cleanConfiguration[$field['key']]);

                continue;
            }

            if (isset($field['options']) && ! in_array($value, array_column($field['options'], 'value'), true)) {
                $errors["configuration.{$field['key']}"] = "Choose a valid {$field['label']}.";

                continue;
            }

            $cleanConfiguration[$field['key']] = $field['type'] === 'number' ? (int) $value : $value;
        }

        if ($errors === []) {
            $errors = $this->checkDestinations($integrationKey, $cleanConfiguration);
        }

        foreach ($this->credentialFields($authType) as $field) {
            $value = $credential[$field['key']] ?? null;

            if ($field['type'] === 'headers') {
                try {
                    $value = $this->parseHeaders($value);
                } catch (InvalidArgumentException $exception) {
                    $errors["credential.{$field['key']}"] = $exception->getMessage();

                    continue;
                }
            } elseif (is_string($value)) {
                $value = $field['type'] === 'password' ? $value : trim($value);
            }

            if (($field['required'] ?? false) && blank($value)) {
                $errors["credential.{$field['key']}"] = "{$field['label']} is required.";

                continue;
            }

            if (blank($value)) {
                continue;
            }

            if (($field['store'] ?? 'credential') === 'configuration') {
                $cleanConfiguration[$field['key']] = $value;
            } else {
                $cleanCredential[$field['key']] = $value;
            }
        }

        if (isset($cleanConfiguration['api_key_header']) && ! preg_match('/^[A-Za-z0-9-]{1,100}$/', (string) $cleanConfiguration['api_key_header'])) {
            $errors['credential.api_key_header'] = 'Header names may only contain letters, numbers and dashes.';
        }

        if ($errors !== []) {
            throw new FormSchemaException($errors);
        }

        return ['configuration' => $cleanConfiguration, 'credential' => $cleanCredential];
    }

    /**
     * @return array<string, string>
     */
    private function checkDestinations(?string $integrationKey, array $configuration): array
    {
        try {
            match ($integrationKey) {
                'custom-rest' => $this->checkCustomRest($configuration),
                'mcp-server' => $this->apiSafety->validateRequestUrl((string) $configuration['server_url']),
                'postgresql' => $this->databaseSafety->validateDestination((string) $configuration['host']),
                default => null,
            };
        } catch (InvalidArgumentException $exception) {
            $field = match ($integrationKey) {
                'mcp-server' => 'server_url',
                'postgresql' => 'host',
                default => str_contains(strtolower($exception->getMessage()), 'path') ? 'health_path' : 'base_url',
            };

            return ["configuration.{$field}" => $exception->getMessage()];
        }

        return [];
    }

    private function checkCustomRest(array $configuration): void
    {
        $this->apiSafety->validateBaseUrl((string) $configuration['base_url']);

        if (isset($configuration['health_path'])) {
            $this->apiSafety->validateOperation('GET', (string) $configuration['health_path']);
        }
    }

    /**
     * "Name: value" lines (or an already-parsed map) to a header map.
     *
     * @return array<string, string>
     */
    private function parseHeaders(mixed $value): array
    {
        if (is_array($value)) {
            $headers = $value;
        } else {
            $headers = [];

            foreach (preg_split('/\r\n|\r|\n/', (string) $value) as $line) {
                if (trim($line) === '') {
                    continue;
                }

                if (! str_contains($line, ':')) {
                    throw new InvalidArgumentException('Write each header as Name: value.');
                }

                [$name, $headerValue] = explode(':', $line, 2);
                $headers[trim($name)] = trim($headerValue);
            }
        }

        if (count($headers) > 20) {
            throw new InvalidArgumentException('Use at most 20 headers.');
        }

        $this->apiSafety->validateHeaders($headers);

        return array_map('strval', $headers);
    }
}
