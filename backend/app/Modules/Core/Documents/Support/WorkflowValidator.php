<?php

declare(strict_types=1);

namespace App\Modules\Core\Documents\Support;

use App\Modules\Core\Access\Support\PermissionRegistry;
use App\Support\Exceptions\ApiException;

/**
 * Pure structural and publish-time validator for workflow definitions (docs/06-configuration.md).
 * Rejects floating-point condition values to preserve exact decimal comparisons.
 */
final class WorkflowValidator
{
    private const STATUS_PATTERN = '/^[a-z][a-z0-9_]*$/';

    private const ACTION_PATTERN = '/^[a-z][a-z0-9_]*$/';

    /**
     * Validate a draft workflow definition and return the normalized definition array.
     *
     * @param  array<string, mixed>  $definition
     * @return array{
     *     doc_type: string,
     *     statuses: list<string>,
     *     transitions: list<array<string, mixed>>
     * }
     */
    public static function validate(string $expectedDocType, array $definition): array
    {
        $errors = [];
        $spec = WorkflowDocTypeRegistry::find($expectedDocType);
        if ($spec === null) {
            throw ApiException::unprocessable(
                "Unknown workflow document type: {$expectedDocType}.",
                'WORKFLOW_UNKNOWN_DOC_TYPE',
                ['doc_type' => ["Document type '{$expectedDocType}' is not supported for workflows."]],
            );
        }

        $payloadDocType = $definition['doc_type'] ?? null;
        if (! is_string($payloadDocType) || $payloadDocType !== $expectedDocType) {
            $errors['definition.doc_type'][] = "definition.doc_type must match '{$expectedDocType}'.";
        }

        $statuses = self::validateStatuses($definition['statuses'] ?? null, $errors);
        $transitions = self::validateTransitions(
            $expectedDocType,
            $statuses,
            $definition['transitions'] ?? null,
            $errors,
        );

        if ($errors !== []) {
            throw ApiException::unprocessable(
                'Workflow definition validation failed.',
                'WORKFLOW_INVALID_DEFINITION',
                $errors,
            );
        }

        return [
            'doc_type' => $expectedDocType,
            'statuses' => $statuses,
            'transitions' => $transitions,
        ];
    }

    /**
     * Enforce strict invariants required before publishing a workflow version.
     *
     * @param  array<string, mixed>  $definition
     * @param  list<string>  $existingRoleNames
     * @return array{
     *     doc_type: string,
     *     statuses: list<string>,
     *     transitions: list<array<string, mixed>>
     * }
     */
    public static function validateForPublish(
        string $expectedDocType,
        array $definition,
        array $existingRoleNames,
    ): array {
        $normalized = self::validate($expectedDocType, $definition);
        $errors = [];
        $statuses = $normalized['statuses'];
        $transitions = $normalized['transitions'];

        foreach (['draft', 'posted', 'cancelled'] as $requiredStatus) {
            if (! in_array($requiredStatus, $statuses, true)) {
                $errors['definition.statuses'][] = "Published workflow must include status '{$requiredStatus}'.";
            }
        }

        $hasApprovalRule = false;
        $postTransitions = [];
        $cancelTransitions = [];

        foreach ($transitions as $index => $transition) {
            $from = (string) $transition['from'];
            $to = (string) $transition['to'];
            $action = (string) $transition['action'];

            if ($from === 'posted' && $to === 'draft') {
                $errors["definition.transitions.{$index}.to"][] = 'Posted documents cannot transition back to draft.';
            }

            if ($from === 'cancelled') {
                $errors["definition.transitions.{$index}.from"][] = 'Cancelled is a terminal status and cannot have outgoing transitions.';
            }

            if ($to === 'posted') {
                $postTransitions[] = $transition;
            }

            if ($from === 'posted' && $to === 'cancelled' && $action === 'cancel') {
                $cancelTransitions[] = $transition;
            }

            $approval = $transition['approval'] ?? null;
            if (is_array($approval)) {
                $hasApprovalRule = true;
                $role = (string) ($approval['role'] ?? '');
                if (! in_array($role, $existingRoleNames, true)) {
                    $errors["definition.transitions.{$index}.approval.role"][] = "Approval role '{$role}' does not exist.";
                }
            }
        }

        if ($hasApprovalRule && ! in_array('pending_approval', $statuses, true)) {
            $errors['definition.statuses'][] = "Workflows with approval rules must include status 'pending_approval'.";
        }

        $requiredEffects = WorkflowDocTypeRegistry::requiredPostEffects($expectedDocType);
        if ($postTransitions === []) {
            $errors['definition.transitions'][] = "Published workflow must define at least one transition to 'posted'.";
        } else {
            foreach ($postTransitions as $transition) {
                $effects = is_array($transition['effects'] ?? null) ? $transition['effects'] : [];
                $missing = array_values(array_diff($requiredEffects, $effects));
                if ($missing !== []) {
                    $list = implode(', ', $missing);
                    $errors['definition.transitions'][] = "Transition '{$transition['action']}' to 'posted' must include required effects: {$list}.";
                }
            }
        }

        if ($cancelTransitions === []) {
            $errors['definition.transitions'][] = "Published workflow must define a 'cancel' transition from 'posted' to 'cancelled'.";
        } else {
            foreach ($cancelTransitions as $transition) {
                $effects = is_array($transition['effects'] ?? null) ? $transition['effects'] : [];
                $missing = array_values(array_diff($requiredEffects, $effects));
                if ($missing !== []) {
                    $list = implode(', ', $missing);
                    $errors['definition.transitions'][] = "Cancel transition from 'posted' to 'cancelled' must include required reversal effects: {$list}.";
                }
            }
        }

        if ($errors !== []) {
            throw ApiException::unprocessable(
                'Workflow definition cannot be published until all required invariants are met.',
                'WORKFLOW_PUBLISH_VALIDATION_FAILED',
                $errors,
            );
        }

        return $normalized;
    }

    /**
     * Collect all distinct role names referenced in a workflow definition's approval rules.
     *
     * @param  array<string, mixed>  $definition
     * @return list<string>
     */
    public static function referencedRoles(array $definition): array
    {
        $roles = [];
        $transitions = $definition['transitions'] ?? [];
        if (! is_array($transitions)) {
            return [];
        }

        foreach ($transitions as $transition) {
            if (! is_array($transition)) {
                continue;
            }
            $approval = $transition['approval'] ?? null;
            if (is_array($approval) && isset($approval['role']) && is_string($approval['role'])) {
                $trimmed = trim($approval['role']);
                if ($trimmed !== '') {
                    $roles[] = $trimmed;
                }
            }
        }

        return array_values(array_unique($roles));
    }

    /**
     * @param  array<string, list<string>>  $errors
     * @return list<string>
     */
    private static function validateStatuses(mixed $rawStatuses, array &$errors): array
    {
        if (! is_array($rawStatuses) || $rawStatuses === [] || ! array_is_list($rawStatuses)) {
            $errors['definition.statuses'][] = 'Statuses must be a non-empty list of strings.';

            return [];
        }

        $statuses = [];
        foreach ($rawStatuses as $index => $status) {
            if (! is_string($status) || preg_match(self::STATUS_PATTERN, $status) !== 1) {
                $errors["definition.statuses.{$index}"][] = 'Status must be lowercase snake_case.';

                continue;
            }
            if (in_array($status, $statuses, true)) {
                $errors["definition.statuses.{$index}"][] = "Duplicate status '{$status}'.";

                continue;
            }
            $statuses[] = $status;
        }

        return $statuses;
    }

    /**
     * @param  list<string>  $statuses
     * @param  array<string, list<string>>  $errors
     * @return list<array<string, mixed>>
     */
    private static function validateTransitions(
        string $docType,
        array $statuses,
        mixed $rawTransitions,
        array &$errors,
    ): array {
        if (! is_array($rawTransitions) || $rawTransitions === [] || ! array_is_list($rawTransitions)) {
            $errors['definition.transitions'][] = 'Transitions must be a non-empty list.';

            return [];
        }

        $allPermissions = PermissionRegistry::allPermissionNames();
        $fieldMap = WorkflowDocTypeRegistry::conditionFieldMap($docType);
        $seenFromAction = [];
        $normalized = [];

        foreach ($rawTransitions as $index => $raw) {
            if (! is_array($raw)) {
                $errors["definition.transitions.{$index}"][] = 'Transition must be an object.';

                continue;
            }

            $from = $raw['from'] ?? null;
            $to = $raw['to'] ?? null;
            $action = $raw['action'] ?? null;
            $permission = $raw['permission'] ?? null;

            if (! is_string($from) || ! in_array($from, $statuses, true)) {
                $errors["definition.transitions.{$index}.from"][] = 'Transition source status must be declared in statuses.';
            }
            if (! is_string($to) || ! in_array($to, $statuses, true)) {
                $errors["definition.transitions.{$index}.to"][] = 'Transition target status must be declared in statuses.';
            }
            if (is_string($from) && is_string($to) && $from === $to) {
                $errors["definition.transitions.{$index}.to"][] = 'Transition target status must differ from source status.';
            }

            if (! is_string($action) || preg_match(self::ACTION_PATTERN, $action) !== 1) {
                $errors["definition.transitions.{$index}.action"][] = 'Transition action must be lowercase snake_case.';
            } elseif (is_string($from)) {
                $pairKey = "{$from}|{$action}";
                if (isset($seenFromAction[$pairKey])) {
                    $errors["definition.transitions.{$index}.action"][] = "Duplicate transition for status '{$from}' and action '{$action}'.";
                }
                $seenFromAction[$pairKey] = true;
            }

            if (! is_string($permission) || ! in_array($permission, $allPermissions, true)) {
                $errors["definition.transitions.{$index}.permission"][] = 'Transition permission must exist in the permission registry.';
            }

            $effects = self::validateEffects($raw['effects'] ?? [], $index, $errors);
            $notify = self::validateNotify($raw['notify'] ?? [], $index, $errors);
            $approval = self::validateApproval($raw['approval'] ?? null, $fieldMap, $index, $errors);

            $entry = [
                'from' => is_string($from) ? $from : '',
                'to' => is_string($to) ? $to : '',
                'action' => is_string($action) ? $action : '',
                'permission' => is_string($permission) ? $permission : '',
                'effects' => $effects,
                'notify' => $notify,
            ];

            if ($approval !== null) {
                $entry['approval'] = $approval;
            }

            $normalized[] = $entry;
        }

        return $normalized;
    }

    /**
     * @param  array<string, list<string>>  $errors
     * @return list<string>
     */
    private static function validateEffects(mixed $rawEffects, int $transitionIndex, array &$errors): array
    {
        if (! is_array($rawEffects) || ! array_is_list($rawEffects)) {
            $errors["definition.transitions.{$transitionIndex}.effects"][] = 'Effects must be a list.';

            return [];
        }

        $effects = [];
        foreach ($rawEffects as $effectIndex => $effect) {
            if (! is_string($effect) || ! in_array($effect, WorkflowDocTypeRegistry::EFFECTS, true)) {
                $errors["definition.transitions.{$transitionIndex}.effects.{$effectIndex}"][] = 'Unknown workflow effect.';

                continue;
            }
            if (! in_array($effect, $effects, true)) {
                $effects[] = $effect;
            }
        }

        return $effects;
    }

    /**
     * @param  array<string, list<string>>  $errors
     * @return list<string>
     */
    private static function validateNotify(mixed $rawNotify, int $transitionIndex, array &$errors): array
    {
        if (! is_array($rawNotify) || ! array_is_list($rawNotify)) {
            $errors["definition.transitions.{$transitionIndex}.notify"][] = 'Notify must be a list of event keys.';

            return [];
        }

        $notify = [];
        foreach ($rawNotify as $notifyIndex => $item) {
            if (! is_string($item) || trim($item) === '' || strlen(trim($item)) > 80) {
                $errors["definition.transitions.{$transitionIndex}.notify.{$notifyIndex}"][] = 'Notify key must be a non-empty string (max 80 chars).';

                continue;
            }
            $trimmed = trim($item);
            if (! in_array($trimmed, $notify, true)) {
                $notify[] = $trimmed;
            }
        }

        return $notify;
    }

    /**
     * @param  array<string, array{key: string, label: string, type: 'decimal'|'boolean'|'string', scale?: int}>  $fieldMap
     * @param  array<string, list<string>>  $errors
     * @return array{when: list<array{field: string, op: string, value: string|bool}>, role: string}|null
     */
    private static function validateApproval(
        mixed $rawApproval,
        array $fieldMap,
        int $transitionIndex,
        array &$errors,
    ): ?array {
        if ($rawApproval === null) {
            return null;
        }

        if (! is_array($rawApproval)) {
            $errors["definition.transitions.{$transitionIndex}.approval"][] = 'Approval rule must be an object or null.';

            return null;
        }

        $role = $rawApproval['role'] ?? null;
        if (! is_string($role) || trim($role) === '') {
            $errors["definition.transitions.{$transitionIndex}.approval.role"][] = 'Approval role is required.';
            $normalizedRole = '';
        } else {
            $normalizedRole = trim($role);
        }

        $rawWhen = $rawApproval['when'] ?? null;
        if (! is_array($rawWhen) || $rawWhen === [] || ! array_is_list($rawWhen)) {
            $errors["definition.transitions.{$transitionIndex}.approval.when"][] = 'Approval conditions must be a non-empty list.';

            return null;
        }

        $when = [];
        foreach ($rawWhen as $condIndex => $cond) {
            if (! is_array($cond)) {
                $errors["definition.transitions.{$transitionIndex}.approval.when.{$condIndex}"][] = 'Condition must be an object.';

                continue;
            }

            $field = $cond['field'] ?? null;
            $op = $cond['op'] ?? null;
            $value = $cond['value'] ?? null;

            if (! is_string($field) || ! isset($fieldMap[$field])) {
                $errors["definition.transitions.{$transitionIndex}.approval.when.{$condIndex}.field"][] = 'Condition field is not allowed for this document type.';

                continue;
            }

            $fieldSpec = $fieldMap[$field];
            $allowedOps = $fieldSpec['type'] === 'decimal'
                ? WorkflowDocTypeRegistry::OPERATORS
                : WorkflowDocTypeRegistry::EQUALITY_OPERATORS;

            if (! is_string($op) || ! in_array($op, $allowedOps, true)) {
                $errors["definition.transitions.{$transitionIndex}.approval.when.{$condIndex}.op"][] = 'Operator is not allowed for this field type.';

                continue;
            }

            $normalizedValue = self::normalizeConditionValue(
                $fieldSpec['type'],
                $value,
                $fieldSpec['scale'] ?? 2,
                "definition.transitions.{$transitionIndex}.approval.when.{$condIndex}.value",
                $errors,
            );

            if ($normalizedValue !== null) {
                $when[] = [
                    'field' => $field,
                    'op' => $op,
                    'value' => $normalizedValue,
                ];
            }
        }

        return [
            'when' => $when,
            'role' => $normalizedRole,
        ];
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    private static function normalizeConditionValue(
        string $type,
        mixed $value,
        int $scale,
        string $errorPath,
        array &$errors,
    ): string|bool|null {
        if ($type === 'decimal') {
            if (! is_string($value)) {
                $errors[$errorPath][] = 'Decimal condition value must be a string (no floating-point numbers).';

                return null;
            }

            $trimmed = trim($value);
            if (preg_match('/^-?\d+(?:\.\d+)?$/', $trimmed) !== 1) {
                $errors[$errorPath][] = 'Decimal condition value must contain digits and an optional decimal point.';

                return null;
            }

            $fraction = str_contains($trimmed, '.') ? explode('.', $trimmed, 2)[1] : '';
            if (strlen($fraction) > $scale) {
                $errors[$errorPath][] = "Decimal condition value supports at most {$scale} decimal places.";

                return null;
            }

            return bcadd($trimmed, '0', $scale);
        }

        if ($type === 'boolean') {
            if (! is_bool($value)) {
                $errors[$errorPath][] = 'Boolean condition value must be true or false.';

                return null;
            }

            return $value;
        }

        if (! is_string($value) || trim($value) === '') {
            $errors[$errorPath][] = 'Condition value must be a non-empty string.';

            return null;
        }

        return trim($value);
    }
}
