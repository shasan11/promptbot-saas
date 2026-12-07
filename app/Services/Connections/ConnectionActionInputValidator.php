<?php

namespace App\Services\Connections;

use App\Models\Connections\ConnectionAction;
use InvalidArgumentException;

class ConnectionActionInputValidator
{
    private const MAX_INPUT_BYTES = 65536;
    private const MAX_DEPTH = 12;

    public function validate(ConnectionAction $action, array $input): void
    {
        $this->assertSafePayload($input);

        $schema = $action->input_schema ?: [];

        if ($schema === []) {
            return;
        }

        if (($schema['type'] ?? 'object') !== 'object') {
            throw new InvalidArgumentException('Connection action input schema must describe an object.');
        }

        $this->validateObject($input, $schema, 'input');
    }

    private function assertSafePayload(array $input): void
    {
        $encoded = json_encode($input);

        if ($encoded === false) {
            throw new InvalidArgumentException('Connection action input must be valid JSON data.');
        }

        if (strlen($encoded) > self::MAX_INPUT_BYTES) {
            throw new InvalidArgumentException('Connection action input exceeds the maximum allowed size.');
        }

        $this->assertDepthAndKeys($input);
    }

    private function assertDepthAndKeys(array $value, int $depth = 1): void
    {
        if ($depth > self::MAX_DEPTH) {
            throw new InvalidArgumentException('Connection action input is nested too deeply.');
        }

        foreach ($value as $key => $nested) {
            if (strlen((string) $key) > 120 || str_contains((string) $key, "\0")) {
                throw new InvalidArgumentException('Connection action input contains an unsafe key.');
            }

            if (is_string($nested) && (strlen($nested) > 8192 || str_contains($nested, "\0"))) {
                throw new InvalidArgumentException('Connection action input contains an unsafe string value.');
            }

            if (is_array($nested)) {
                $this->assertDepthAndKeys($nested, $depth + 1);
            }
        }
    }

    private function validateObject(array $input, array $schema, string $path): void
    {
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        $required = is_array($schema['required'] ?? null) ? $schema['required'] : [];

        foreach ($required as $requiredKey) {
            if (! array_key_exists($requiredKey, $input)) {
                throw new InvalidArgumentException("Missing required action input field: {$path}.{$requiredKey}.");
            }
        }

        if (($schema['additionalProperties'] ?? true) === false) {
            $unknown = array_diff(array_keys($input), array_keys($properties));

            if ($unknown !== []) {
                throw new InvalidArgumentException("Unsupported action input field: {$path}.".array_values($unknown)[0].'.');
            }
        }

        foreach ($properties as $key => $propertySchema) {
            if (! array_key_exists($key, $input)) {
                continue;
            }

            $this->validateValue($input[$key], is_array($propertySchema) ? $propertySchema : [], "{$path}.{$key}");
        }
    }

    private function validateValue(mixed $value, array $schema, string $path): void
    {
        if (array_key_exists('enum', $schema) && is_array($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            throw new InvalidArgumentException("Action input field {$path} is not an allowed value.");
        }

        $type = $schema['type'] ?? null;

        if (is_array($type)) {
            foreach ($type as $candidate) {
                try {
                    $this->validateValue($value, array_merge($schema, ['type' => $candidate]), $path);

                    return;
                } catch (InvalidArgumentException) {
                    // Try the next declared type.
                }
            }

            throw new InvalidArgumentException("Action input field {$path} has an invalid type.");
        }

        match ($type) {
            'string' => $this->validateString($value, $schema, $path),
            'integer' => $this->validateInteger($value, $schema, $path),
            'number' => $this->validateNumber($value, $schema, $path),
            'boolean' => $this->validateBoolean($value, $path),
            'array' => $this->validateArray($value, $schema, $path),
            'object' => $this->validateNestedObject($value, $schema, $path),
            null => null,
            default => throw new InvalidArgumentException("Action input field {$path} declares an unsupported schema type."),
        };
    }

    private function validateString(mixed $value, array $schema, string $path): void
    {
        if (! is_string($value)) {
            throw new InvalidArgumentException("Action input field {$path} must be a string.");
        }

        if (isset($schema['maxLength']) && strlen($value) > (int) $schema['maxLength']) {
            throw new InvalidArgumentException("Action input field {$path} is too long.");
        }

        if (isset($schema['minLength']) && strlen($value) < (int) $schema['minLength']) {
            throw new InvalidArgumentException("Action input field {$path} is too short.");
        }

        // A pattern that is not a valid regular expression is ignored.
        if (isset($schema['pattern']) && is_string($schema['pattern'])) {
            $matched = @preg_match('/'.str_replace('/', '\/', $schema['pattern']).'/u', $value);

            if ($matched === 0) {
                throw new InvalidArgumentException("Action input field {$path} is not in the expected format.");
            }
        }
    }

    private function validateInteger(mixed $value, array $schema, string $path): void
    {
        if (! is_int($value)) {
            throw new InvalidArgumentException("Action input field {$path} must be an integer.");
        }

        $this->validateNumericBounds($value, $schema, $path);
    }

    private function validateNumber(mixed $value, array $schema, string $path): void
    {
        if (! is_int($value) && ! is_float($value)) {
            throw new InvalidArgumentException("Action input field {$path} must be a number.");
        }

        $this->validateNumericBounds((float) $value, $schema, $path);
    }

    private function validateNumericBounds(int|float $value, array $schema, string $path): void
    {
        if (isset($schema['minimum']) && $value < (float) $schema['minimum']) {
            throw new InvalidArgumentException("Action input field {$path} is below the minimum.");
        }

        if (isset($schema['maximum']) && $value > (float) $schema['maximum']) {
            throw new InvalidArgumentException("Action input field {$path} is above the maximum.");
        }
    }

    private function validateBoolean(mixed $value, string $path): void
    {
        if (! is_bool($value)) {
            throw new InvalidArgumentException("Action input field {$path} must be a boolean.");
        }
    }

    private function validateArray(mixed $value, array $schema, string $path): void
    {
        if (! is_array($value) || ! array_is_list($value)) {
            throw new InvalidArgumentException("Action input field {$path} must be an array.");
        }

        if (isset($schema['maxItems']) && count($value) > (int) $schema['maxItems']) {
            throw new InvalidArgumentException("Action input field {$path} has too many items.");
        }

        if (isset($schema['items']) && is_array($schema['items'])) {
            foreach ($value as $index => $item) {
                $this->validateValue($item, $schema['items'], "{$path}.{$index}");
            }
        }
    }

    private function validateNestedObject(mixed $value, array $schema, string $path): void
    {
        if (! is_array($value) || array_is_list($value)) {
            throw new InvalidArgumentException("Action input field {$path} must be an object.");
        }

        $this->validateObject($value, $schema, $path);
    }
}
