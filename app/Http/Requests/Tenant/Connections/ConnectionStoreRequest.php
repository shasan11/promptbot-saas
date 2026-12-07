<?php

namespace App\Http\Requests\Tenant\Connections;

use App\Enums\Connections\AuthenticationType;
use App\Enums\Connections\ConnectionType;
use App\Enums\Connections\Environment;
use App\Models\Connections\ConnectionIntegration;
use App\Rules\Connections\AvailableIntegration;
use App\Services\Connections\ConnectionFormSchema;
use App\Services\Connections\ConnectionVisibilityService;
use App\Services\Connections\FormSchemaException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;

class ConnectionStoreRequest extends FormRequest
{
    /**
     * The configuration and credential after ConnectionFormSchema's checks.
     *
     * @var array{configuration: array<string, mixed>, credential: array<string, mixed>, connection_type?: string}|null
     */
    private ?array $schemaValues = null;

    public function authorize(): bool
    {
        return (bool) $this->user('tenant')?->can('connections.create');
    }

    public function rules(): array
    {
        return [
            'connection_integration_id' => ['required', 'exists:connection_integrations,id', new AvailableIntegration],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'connection_type' => ['required', new Enum(ConnectionType::class)],
            'auth_type' => ['required', new Enum(AuthenticationType::class)],
            'environment' => ['required', new Enum(Environment::class)],
            'provider_account_name' => ['nullable', 'string', 'max:255'],
            'usage' => ['nullable', 'array'],
            'usage.*' => ['string', 'max:80'],
            'configuration' => ['nullable', 'array'],
            'credential' => ['nullable', 'array'],
            // Omitted means the workspace default from Connection settings.
            'visibility' => ['nullable', Rule::in(ConnectionVisibilityService::OPTIONS)],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $integration = ConnectionIntegration::query()->find($this->input('connection_integration_id'));
            $authType = (string) $this->input('auth_type');
            $methods = (array) ($integration?->auth_methods ?? []);

            if ($methods !== [] && ! in_array($authType, $methods, true)) {
                $validator->errors()->add('auth_type', "{$integration->name} does not support this sign-in method.");

                return;
            }

            try {
                $schema = app(ConnectionFormSchema::class);
                $this->schemaValues = $schema->validate(
                    $integration?->key,
                    $authType,
                    (array) $this->input('configuration', []),
                    (array) $this->input('credential', []),
                );

                if ($type = $schema->connectionType($integration?->key)) {
                    $this->schemaValues['connection_type'] = $type->value;
                }
            } catch (FormSchemaException $exception) {
                foreach ($exception->errors as $field => $message) {
                    $validator->errors()->add($field, $message);
                }
            }
        }];
    }

    /**
     * @return array{configuration: array<string, mixed>, credential: array<string, mixed>, connection_type?: string}
     */
    public function schemaValues(): array
    {
        return $this->schemaValues ?? [
            'configuration' => (array) $this->validated('configuration', []),
            'credential' => (array) $this->validated('credential', []),
        ];
    }
}
