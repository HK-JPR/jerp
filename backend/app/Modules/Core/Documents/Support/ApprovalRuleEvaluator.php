<?php

declare(strict_types=1);

namespace App\Modules\Core\Documents\Support;

/**
 * Pure decimal-safe evaluator for workflow approval rules (docs/06-configuration.md).
 * Uses bccomp() exclusively for decimal comparisons; never casts to float.
 */
final class ApprovalRuleEvaluator
{
    private const DECIMAL_COMPARE_SCALE = 6;

    /**
     * Evaluate a transition's approval configuration against a document context snapshot.
     *
     * @param  array{when?: list<array{field: string, op: string, value: string|bool}>, role?: string}|null  $approvalRule
     * @param  array<string, string|bool|null>  $context
     * @return array{
     *     required: bool,
     *     role: string|null,
     *     matched_conditions: list<array{field: string, op: string, value: string|bool, actual: string|bool|null}>,
     *     evaluated_values: array<string, string|bool|null>
     * }
     */
    public static function evaluate(string $docType, ?array $approvalRule, array $context): array
    {
        if ($approvalRule === null) {
            return [
                'required' => false,
                'role' => null,
                'matched_conditions' => [],
                'evaluated_values' => [],
            ];
        }

        $conditions = $approvalRule['when'] ?? [];
        $role = isset($approvalRule['role']) && $approvalRule['role'] !== ''
            ? $approvalRule['role']
            : null;

        if ($conditions === [] || $role === null) {
            return [
                'required' => false,
                'role' => null,
                'matched_conditions' => [],
                'evaluated_values' => [],
            ];
        }

        $fieldMap = WorkflowDocTypeRegistry::conditionFieldMap($docType);
        $matched = [];
        $evaluatedValues = [];
        $allMatched = true;

        foreach ($conditions as $condition) {
            $field = $condition['field'];
            $op = $condition['op'];
            $expected = $condition['value'];
            $actual = $context[$field] ?? null;
            $evaluatedValues[$field] = $actual;

            $fieldType = $fieldMap[$field]['type'] ?? 'string';
            $isMatch = self::compare($fieldType, $actual, $op, $expected);

            if ($isMatch) {
                $matched[] = [
                    'field' => $field,
                    'op' => $op,
                    'value' => $expected,
                    'actual' => $actual,
                ];
            } else {
                $allMatched = false;
            }
        }

        return [
            'required' => $allMatched,
            'role' => $allMatched ? $role : null,
            'matched_conditions' => $allMatched ? $matched : [],
            'evaluated_values' => $evaluatedValues,
        ];
    }

    private static function compare(string $type, string|bool|null $actual, string $op, string|bool $expected): bool
    {
        if ($actual === null) {
            return false;
        }

        if ($type === 'decimal') {
            if (! is_string($actual) || ! is_string($expected)) {
                return false;
            }
            if (
                preg_match('/^-?\d+(?:\.\d+)?$/', trim($actual)) !== 1
                || preg_match('/^-?\d+(?:\.\d+)?$/', trim($expected)) !== 1
            ) {
                return false;
            }

            $cmp = bccomp(trim($actual), trim($expected), self::DECIMAL_COMPARE_SCALE);

            return match ($op) {
                '>' => $cmp > 0,
                '>=' => $cmp >= 0,
                '=' => $cmp === 0,
                '!=' => $cmp !== 0,
                '<' => $cmp < 0,
                '<=' => $cmp <= 0,
                default => false,
            };
        }

        if ($type === 'boolean') {
            if (! is_bool($actual) || ! is_bool($expected)) {
                return false;
            }

            return match ($op) {
                '=' => $actual === $expected,
                '!=' => $actual !== $expected,
                default => false,
            };
        }

        if (! is_string($actual) || ! is_string($expected)) {
            return false;
        }

        return match ($op) {
            '=' => $actual === $expected,
            '!=' => $actual !== $expected,
            default => false,
        };
    }
}
