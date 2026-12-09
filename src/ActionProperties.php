<?php

declare(strict_types=1);

namespace Gabrieldav1108\ServerAnalytics;

final class ActionProperties
{
    public const MAX_KEYS = 10;

    public const MAX_JSON_BYTES = 512;

    public const MAX_INTEGER = 1_000_000;

    public const KEY_PATTERN = '/^[a-z][a-z0-9_]{0,29}$/';

    public const SLUG_PATTERN = '/^[a-z][a-z0-9_.\-]{0,39}$/';

    public const FORBIDDEN_KEY_SEGMENTS = [
        'cpf', 'cnpj', 'email', 'nome', 'name', 'telefone', 'phone', 'url',
        'ip', 'senha', 'password', 'token', 'documento', 'endereco',
    ];

    /** @param  array<array-key, mixed>  $properties */
    public static function areValid(array $properties): bool
    {
        if (count($properties) > self::MAX_KEYS) {
            return false;
        }

        foreach ($properties as $key => $value) {
            if (! self::isValidKey($key) || ! self::isValidValue($value)) {
                return false;
            }
        }

        $json = json_encode($properties);

        return $json !== false && strlen($json) <= self::MAX_JSON_BYTES;
    }

    private static function isValidKey(int|string $key): bool
    {
        if (! is_string($key) || preg_match(self::KEY_PATTERN, $key) !== 1) {
            return false;
        }

        return array_intersect(explode('_', $key), self::FORBIDDEN_KEY_SEGMENTS) === [];
    }

    private static function isValidValue(mixed $value): bool
    {
        return match (true) {
            is_bool($value) => true,
            is_int($value) => abs($value) <= self::MAX_INTEGER,
            is_string($value) => preg_match(self::SLUG_PATTERN, $value) === 1,
            default => false,
        };
    }
}
