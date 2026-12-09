<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

trait HasUuid
{
    /**
     * The key is a UUID string, not an auto-incrementing integer. Set here
     * rather than by redeclaring Model's $incrementing and $keyType: a trait
     * property whose default differs from the parent's is a fatal
     * "incompatible definition" error on PHP 8.4.
     */
    public function initializeHasUuid(): void
    {
        $this->incrementing = false;
        $this->keyType = 'string';
    }

    protected static function bootHasUuid(): void
    {
        static::creating(function ($model): void {
            $keyName = $model->getKeyName();

            if (empty($model->{$keyName})) {
                $model->{$keyName} = (string) Str::uuid();
            }
        });

        static::updating(function ($model): void {
            $keyName = $model->getKeyName();

            if ($model->isDirty($keyName)) {
                $model->{$keyName} = $model->getOriginal($keyName);
            }
        });
    }
}
