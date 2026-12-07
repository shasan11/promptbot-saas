<?php

namespace App\Services\Customer;

use App\Models\Customer\Contact;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SegmentEvaluator
{
    public const FIELDS = ['status', 'preferred_language', 'country', 'company_id', 'tag', 'custom_field'];

    public static function activeOptions(): \Illuminate\Support\Collection
    {
        return DB::table('contact_segments')->where('active', true)->orderBy('name')->get(['public_uuid', 'name']);
    }

    public function query(array $conditions): Builder
    {
        $query = Contact::query();
        $query->where(fn (Builder $nested) => $this->apply($nested, $conditions));

        return $query;
    }

    public function matches(string $segment, int $contactId, bool $negated = false): bool
    {
        if (! Str::isUuid($segment)) {
            return false;
        }
        $conditions = DB::table('contact_segments')->where('public_uuid', $segment)->where('active', true)->value('conditions');

        return $conditions !== null && ($this->query(json_decode($conditions, true) ?? [])->whereKey($contactId)->exists() !== $negated);
    }

    public function validate(array $conditions, string $path = 'conditions', int $depth = 0): array
    {
        if ($depth > 4) {
            throw ValidationException::withMessages([$path => 'Use at most five levels of rule groups.']);
        }
        $rules = $conditions;
        if (array_key_exists('rules', $rules)) {
            $data = validator($rules, ['operator' => ['required', 'in:and,or'], 'rules' => ['required', 'array', 'list', 'max:20'], 'rules.*' => ['required', 'array']]);
            if ($data->fails()) {
                throw ValidationException::withMessages([$path => $data->errors()->first()]);
            }

            return [
                'operator' => $rules['operator'],
                'rules' => array_map(fn ($rule, $index) => $this->validate($rule, "{$path}.rules.{$index}", $depth + 1), $rules['rules'], array_keys($rules['rules'])),
            ];
        }

        $validator = validator($rules, [
            'field' => ['required', 'in:'.implode(',', self::FIELDS)],
            'operator' => ['required', 'in:equals,not_equals,contains'],
            'value' => ['required', 'string', 'max:255'],
            'key' => ['required_if:field,custom_field', 'nullable', 'alpha_dash:ascii', 'max:100'],
        ]);
        if ($validator->fails()) {
            throw ValidationException::withMessages([$path => $validator->errors()->first()]);
        }

        return $validator->validated();
    }

    private function apply(Builder $query, array $conditions): void
    {
        if (isset($conditions['field'])) {
            $this->rule($query, $conditions);

            return;
        }
        $rules = $conditions['rules'] ?? (array_is_list($conditions) ? $conditions : []);
        $boolean = ($conditions['operator'] ?? 'and') === 'or' ? 'or' : 'and';
        if (! is_array($rules) || $rules === []) {
            $query->whereRaw('1 = 0');

            return;
        }
        foreach ($rules as $rule) {
            $query->where(function (Builder $nested) use ($rule): void {
                $this->apply($nested, is_array($rule) ? $rule : []);
            }, boolean: $boolean);
        }
    }

    private function rule(Builder $query, array $rule): void
    {
        $field = $rule['field'];
        $operator = $rule['operator'] ?? null;
        $value = $rule['value'] ?? null;
        if (! in_array($field, self::FIELDS, true) || ! in_array($operator, ['equals', 'not_equals', 'contains'], true) || ! is_scalar($value)) {
            $query->whereRaw('1 = 0');

            return;
        }
        $negative = $operator === 'not_equals';
        $contains = $operator === 'contains';
        $value = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;

        if ($field === 'tag' || ($field === 'company_id' && (Str::isUuid($value) || ($contains && ! ctype_digit($value))))) {
            $relation = $field === 'tag' ? 'tags' : 'company';
            $column = Str::isUuid($value) ? 'public_uuid' : 'name';
            $match = fn (Builder $related) => $this->compare($related, $related->qualifyColumn($column), $value, $contains && $column === 'name');
            $negative ? $query->whereDoesntHave($relation, $match) : $query->whereHas($relation, $match);

            return;
        }
        if ($field === 'custom_field') {
            $match = function (Builder $related) use ($rule, $contains, $value): void {
                $related->whereHas('field', fn (Builder $definition) => $definition->where('resource_type', 'contact')->where('key', $rule['key'] ?? ''));
                $sqlite = $related->getConnection()->getDriverName() === 'sqlite';
                $column = $sqlite
                    ? "CASE json_type(value) WHEN 'true' THEN 'true' WHEN 'false' THEN 'false' ELSE CAST(json_extract(value, '$') AS TEXT) END"
                    : "JSON_UNQUOTE(JSON_EXTRACT(value, '$'))";
                $type = $sqlite ? 'LOWER(json_type(value))' : 'LOWER(JSON_TYPE(value))';
                $related->where(function (Builder $values) use ($column, $type, $value, $contains): void {
                    $values->where(function (Builder $scalar) use ($column, $type, $value, $contains): void {
                        $scalar->whereRaw("{$type} NOT IN ('array', 'object', 'null')");
                        $this->compare($scalar, $column, $value, $contains);
                    })->orWhere(function (Builder $list) use ($type, $value): void {
                        $list->whereRaw("{$type} = 'array'")->whereJsonContains('value', $value);
                    });
                });
            };
            $negative ? $query->whereDoesntHave('customFieldValues', $match) : $query->whereHas('customFieldValues', $match);

            return;
        }

        if ($field === 'company_id' && ! $contains && ! ctype_digit($value)) {
            $query->whereRaw('1 = 0');

            return;
        }
        $column = $query->qualifyColumn($field);
        if ($negative) {
            $query->where($column, '<>', $value);
        } else {
            $this->compare($query, $column, $value, $contains);
        }
    }

    private function compare(Builder $query, string $expression, string $value, bool $contains): void
    {
        if ($contains) {
            $pattern = '%'.strtr(Str::lower($value), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->whereRaw("LOWER({$expression}) LIKE ? ESCAPE '!'", [$pattern]);
        } else {
            $query->whereRaw("{$expression} = ?", [$value]);
        }
    }
}
