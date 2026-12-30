<?php

declare(strict_types=1);

namespace App\Modules\Masters\Support;

use App\Support\Exceptions\ApiException;
use Illuminate\Database\Eloquent\Model;

final class MastersQuerySupport
{
    public static function escapeLike(string $search): string
    {
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($search));

        return '%'.$escaped.'%';
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  list<string>  $allowed
     * @return array{0: string, 1: 'asc'|'desc'}
     */
    public static function resolveSort(array $params, array $allowed, string $default): array
    {
        $raw = isset($params['sort']) && is_string($params['sort']) ? trim($params['sort']) : $default;
        $direction = str_starts_with($raw, '-') ? 'desc' : 'asc';
        $column = ltrim($raw, '+-');

        if (! in_array($column, $allowed, true)) {
            return [ltrim($default, '+-'), str_starts_with($default, '-') ? 'desc' : 'asc'];
        }

        return [$column, $direction];
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public static function perPage(array $params, int $default = 50): int
    {
        $value = isset($params['per_page']) ? (int) $params['per_page'] : $default;

        return max(1, min(200, $value));
    }

    public static function assertVersion(Model $locked, int $expectedVersion, string $label): void
    {
        $current = (int) $locked->getAttribute('version');
        if ($current !== $expectedVersion) {
            throw ApiException::conflict(
                "{$label} was updated by another user. Reload the latest version and try again.",
                'VERSION_CONFLICT',
            );
        }
    }

    public static function assertDecimalString(mixed $value, int $scale, string $field, ?string $min = '0', ?string $max = null): string
    {
        if (! is_string($value)) {
            throw ApiException::unprocessable(
                "Field '{$field}' must be provided as a decimal string.",
                'VALIDATION_ERROR',
                [$field => ["Field '{$field}' must be a decimal string (no floats)."]],
            );
        }

        $trimmed = trim($value);
        if (preg_match('/^-?\d+(?:\.\d+)?$/', $trimmed) !== 1) {
            throw ApiException::unprocessable(
                "Field '{$field}' must be a valid decimal string.",
                'VALIDATION_ERROR',
                [$field => ["Field '{$field}' must contain digits and an optional decimal point."]],
            );
        }

        $fraction = str_contains($trimmed, '.') ? explode('.', $trimmed, 2)[1] : '';
        if (strlen($fraction) > $scale) {
            throw ApiException::unprocessable(
                "Field '{$field}' supports at most {$scale} decimal places.",
                'VALIDATION_ERROR',
                [$field => ["Field '{$field}' supports at most {$scale} decimal places."]],
            );
        }

        $normalized = bcadd($trimmed, '0', $scale);
        if ($min !== null && bccomp($normalized, bcadd($min, '0', $scale), $scale) < 0) {
            throw ApiException::unprocessable(
                "Field '{$field}' must be at least {$min}.",
                'VALIDATION_ERROR',
                [$field => ["Field '{$field}' must be greater than or equal to {$min}."]],
            );
        }
        if ($max !== null && bccomp($normalized, bcadd($max, '0', $scale), $scale) > 0) {
            throw ApiException::unprocessable(
                "Field '{$field}' must be at most {$max}.",
                'VALIDATION_ERROR',
                [$field => ["Field '{$field}' must be less than or equal to {$max}."]],
            );
        }

        return $normalized;
    }
}
