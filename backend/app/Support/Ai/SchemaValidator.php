<?php

namespace App\Support\Ai;

/**
 * Checks model-supplied arguments against a Tool's JSON Schema subset (tracker-2-phase4-ai, requirement 6.4):
 * object, string, integer, number, boolean, array, enum, required, additionalProperties false, length and
 * range limits, and the `date` format. Returns the first problem, or null when the input is valid.
 */
final class SchemaValidator
{
    /** @param  array<string, mixed>  $schema */
    public static function error(mixed $value, array $schema, string $path = 'input'): ?string
    {
        $types = (array) ($schema['type'] ?? []);
        if ($types !== [] && ! self::matchesType($value, $types)) {
            return "{$path} must be ".implode(' or ', $types).'.';
        }
        if (isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            return "{$path} must be one of: ".implode(', ', $schema['enum']).'.';
        }
        if (is_string($value)) {
            $length = mb_strlen($value);
            if (isset($schema['minLength']) && $length < $schema['minLength']) {
                return "{$path} is too short.";
            }
            if (isset($schema['maxLength']) && $length > $schema['maxLength']) {
                return "{$path} is too long.";
            }
            if (($schema['format'] ?? null) === 'date' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                return "{$path} must be a date as YYYY-MM-DD.";
            }
        }
        if (is_int($value) || is_float($value)) {
            if (isset($schema['minimum']) && $value < $schema['minimum']) {
                return "{$path} is below {$schema['minimum']}.";
            }
            if (isset($schema['maximum']) && $value > $schema['maximum']) {
                return "{$path} is above {$schema['maximum']}.";
            }
        }
        if (is_array($value) && array_is_list($value) && isset($schema['items'])) {
            if (isset($schema['maxItems']) && count($value) > $schema['maxItems']) {
                return "{$path} has too many items.";
            }
            foreach ($value as $i => $item) {
                if ($error = self::error($item, $schema['items'], "{$path}[{$i}]")) {
                    return $error;
                }
            }
        }
        if (in_array('object', $types, true) && is_array($value)) {
            $properties = (array) ($schema['properties'] ?? []);
            foreach ((array) ($schema['required'] ?? []) as $key) {
                if (! array_key_exists($key, $value)) {
                    return "{$path}.{$key} is required.";
                }
            }
            foreach ($value as $key => $item) {
                if (! array_key_exists($key, $properties)) {
                    if (($schema['additionalProperties'] ?? true) === false) {
                        return "{$path}.{$key} is not allowed.";
                    }

                    continue;
                }
                if ($error = self::error($item, (array) $properties[$key], "{$path}.{$key}")) {
                    return $error;
                }
            }
        }

        return null;
    }

    /** @param  list<string>  $types */
    private static function matchesType(mixed $value, array $types): bool
    {
        foreach ($types as $type) {
            $ok = match ($type) {
                'object' => is_array($value) && ($value === [] || ! array_is_list($value)),
                'array' => is_array($value) && array_is_list($value),
                'string' => is_string($value),
                'integer' => is_int($value),
                'number' => is_int($value) || is_float($value),
                'boolean' => is_bool($value),
                'null' => $value === null,
                default => false,
            };
            if ($ok) {
                return true;
            }
        }

        return false;
    }
}
