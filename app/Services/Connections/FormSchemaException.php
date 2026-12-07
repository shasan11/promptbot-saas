<?php

namespace App\Services\Connections;

use RuntimeException;

/**
 * Connection form values that failed ConnectionFormSchema's checks, as a
 * field => message map ready for a validation response.
 */
class FormSchemaException extends RuntimeException
{
    /**
     * @param  array<string, string>  $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(reset($errors) ?: 'The connection settings are not valid.');
    }
}
