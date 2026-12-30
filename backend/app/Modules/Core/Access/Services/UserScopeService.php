<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Services;

use App\Models\User;
use App\Modules\Core\Access\Http\Middleware\BuildScopeContext;
use App\Modules\Core\Access\Models\UserScope;
use App\Modules\Core\Audit\Services\AuditService;
use App\Modules\Core\Organization\Models\Department;
use App\Modules\Core\Organization\Models\Location;
use App\Support\Exceptions\ApiException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class UserScopeService
{
    public function __construct(
        private readonly AuditService $auditService,
    ) {
    }
    /**
     * Full scope matrix payload for admin management UI.
     *
     * @return array{
     *     user_id: int,
     *     version: int,
     *     locations: list<array{id: int, code: string, name: string, city: string|null, state_code: string, is_active: bool}>,
     *     departments: list<array{id: int, code: string, name: string, is_general: bool, is_active: bool}>,
     *     scopes: list<array{location_id: int, department_id: int, is_active: bool}>
     * }
     */
    public function matrixForUser(User $target): array
    {
        $locations = Location::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'city', 'state_code', 'is_active']);

        $departments = Department::query()
            ->where('is_active', true)
            ->orderByDesc('is_general')
            ->orderBy('name')
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'is_general', 'is_active']);

        $assigned = UserScope::query()
            ->with([
                'location:id,is_active',
                'department:id,is_active',
            ])
            ->where('user_id', $target->id)
            ->orderBy('location_id')
            ->orderBy('department_id')
            ->get(['location_id', 'department_id']);

        return [
            'user_id' => (int) $target->id,
            'version' => (int) $target->version,
            'locations' => $locations->map(static fn (Location $location): array => [
                'id' => (int) $location->id,
                'code' => (string) $location->code,
                'name' => (string) $location->name,
                'city' => $location->city,
                'state_code' => (string) $location->state_code,
                'is_active' => (bool) $location->is_active,
            ])->values()->all(),
            'departments' => $departments->map(static fn (Department $department): array => [
                'id' => (int) $department->id,
                'code' => (string) $department->code,
                'name' => (string) $department->name,
                'is_general' => (bool) $department->is_general,
                'is_active' => (bool) $department->is_active,
            ])->values()->all(),
            'scopes' => $assigned->map(static function (UserScope $scope): array {
                $loc = $scope->location;
                $dept = $scope->department;

                return [
                    'location_id' => (int) $scope->location_id,
                    'department_id' => (int) $scope->department_id,
                    'is_active' => ($loc !== null && $loc->is_active) && ($dept !== null && $dept->is_active),
                ];
            })->values()->all(),
        ];
    }

    /**
     * Atomically replace a user's assigned location-department pairs with optimistic version locking.
     *
     * @param  list<array{location_id: int|string, department_id: int|string}>  $rawPairs
     * @return array{
     *     user_id: int,
     *     version: int,
     *     locations: list<array{id: int, code: string, name: string, city: string|null, state_code: string, is_active: bool}>,
     *     departments: list<array{id: int, code: string, name: string, is_general: bool, is_active: bool}>,
     *     scopes: list<array{location_id: int, department_id: int, is_active: bool}>
     * }
     */
    public function syncScopes(User $target, array $rawPairs, int $expectedVersion, User $actor): array
    {
        $desiredMap = [];
        foreach ($rawPairs as $pair) {
            $locId = (int) $pair['location_id'];
            $deptId = (int) $pair['department_id'];
            $desiredMap[$locId.':'.$deptId] = [
                'location_id' => $locId,
                'department_id' => $deptId,
            ];
        }

        $audit = $this->auditService;

        /** @var User $updatedTarget */
        $updatedTarget = DB::transaction(static function () use ($target, $desiredMap, $expectedVersion, $actor, $audit): User {
            /** @var User $locked */
            $locked = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            if ($locked->version !== $expectedVersion) {
                throw ApiException::conflict(
                    'User scopes were updated by another user. Reload the latest version and try again.',
                    'VERSION_CONFLICT',
                );
            }

            $existingRows = UserScope::query()
                ->where('user_id', $locked->id)
                ->get(['id', 'location_id', 'department_id']);

            $existingMap = [];
            foreach ($existingRows as $row) {
                $existingMap[$row->location_id.':'.$row->department_id] = $row;
            }

            $toAdd = array_diff_key($desiredMap, $existingMap);
            $toRemove = array_diff_key($existingMap, $desiredMap);

            if ($toAdd !== []) {
                $newLocIds = array_values(array_unique(array_column($toAdd, 'location_id')));
                $newDeptIds = array_values(array_unique(array_column($toAdd, 'department_id')));

                $activeLocIds = Location::query()
                    ->whereIn('id', $newLocIds)
                    ->where('is_active', true)
                    ->pluck('id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->all();

                $activeDeptIds = Department::query()
                    ->whereIn('id', $newDeptIds)
                    ->where('is_active', true)
                    ->pluck('id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->all();

                foreach ($toAdd as $pair) {
                    if (! in_array($pair['location_id'], $activeLocIds, true)) {
                        throw ApiException::unprocessable(
                            'Cannot assign an inactive location.',
                            'INACTIVE_LOCATION',
                            ['scopes' => ['One or more newly assigned locations are inactive.']],
                        );
                    }

                    if (! in_array($pair['department_id'], $activeDeptIds, true)) {
                        throw ApiException::unprocessable(
                            'Cannot assign an inactive department.',
                            'INACTIVE_DEPARTMENT',
                            ['scopes' => ['One or more newly assigned departments are inactive.']],
                        );
                    }
                }
            }

            if ($toRemove !== []) {
                $removeIds = array_map(static fn (UserScope $row): int => (int) $row->id, array_values($toRemove));
                UserScope::query()->whereIn('id', $removeIds)->delete();
            }

            if ($toAdd !== []) {
                $now = now();
                $inserts = [];
                foreach ($toAdd as $pair) {
                    $inserts[] = [
                        'user_id' => (int) $locked->id,
                        'location_id' => $pair['location_id'],
                        'department_id' => $pair['department_id'],
                        'created_by' => (int) $actor->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                UserScope::query()->insert($inserts);
            }

            $locked->version = $locked->version + 1;
            $locked->updated_by = $actor->id;
            $locked->save();

            $oldKeys = array_keys($existingMap);
            sort($oldKeys);
            $newKeys = array_keys($desiredMap);
            sort($newKeys);

            $audit->record(
                action: 'user.scopes_updated',
                entity: 'user',
                entityId: $locked->id,
                old: ['scopes' => $oldKeys],
                new: ['scopes' => $newKeys],
                actor: $actor,
            );

            return $locked;
        });

        return $this->matrixForUser($updatedTarget);
    }

    /**
     * Active scope switcher payload for the authenticated user.
     *
     * @return array{
     *     scopes: list<array{
     *         location_id: int,
     *         location_code: string,
     *         location_name: string,
     *         state_code: string,
     *         department_id: int,
     *         department_code: string,
     *         department_name: string,
     *         is_general: bool,
     *         label: string
     *     }>,
     *     active_scope: array{
     *         location_id: int,
     *         location_code: string,
     *         location_name: string,
     *         state_code: string,
     *         department_id: int,
     *         department_code: string,
     *         department_name: string,
     *         is_general: bool,
     *         label: string
     *     }|null
     * }
     */
    public function switcherPayload(Request $request, User $user): array
    {
        $options = $this->activeOptionsForUser($user);

        $selectedLoc = null;
        $selectedDept = null;
        if ($request->hasSession()) {
            $rawLoc = $request->session()->get(BuildScopeContext::SESSION_LOCATION_KEY);
            $rawDept = $request->session()->get(BuildScopeContext::SESSION_DEPARTMENT_KEY);
            if (is_numeric($rawLoc) && is_numeric($rawDept)) {
                $selectedLoc = (int) $rawLoc;
                $selectedDept = (int) $rawDept;
            }
        }

        $activeScope = null;
        if ($selectedLoc !== null) {
            foreach ($options as $option) {
                if ($option['location_id'] === $selectedLoc && $option['department_id'] === $selectedDept) {
                    $activeScope = $option;
                    break;
                }
            }
        }

        if ($activeScope === null && count($options) === 1) {
            $activeScope = $options[0];
        }

        return [
            'scopes' => $options,
            'active_scope' => $activeScope,
        ];
    }

    /**
     * Switch the authenticated user's active session scope, verifying it is assigned and active.
     *
     * @return array{
     *     scopes: list<array{
     *         location_id: int,
     *         location_code: string,
     *         location_name: string,
     *         state_code: string,
     *         department_id: int,
     *         department_code: string,
     *         department_name: string,
     *         is_general: bool,
     *         label: string
     *     }>,
     *     active_scope: array{
     *         location_id: int,
     *         location_code: string,
     *         location_name: string,
     *         state_code: string,
     *         department_id: int,
     *         department_code: string,
     *         department_name: string,
     *         is_general: bool,
     *         label: string
     *     }|null
     * }
     */
    public function switchActiveScope(Request $request, User $user, ?int $locationId, ?int $departmentId): array
    {
        $options = $this->activeOptionsForUser($user);

        if ($locationId === null || $departmentId === null) {
            if ($request->hasSession()) {
                $request->session()->forget([
                    BuildScopeContext::SESSION_LOCATION_KEY,
                    BuildScopeContext::SESSION_DEPARTMENT_KEY,
                ]);
            }

            return [
                'scopes' => $options,
                'active_scope' => count($options) === 1 ? $options[0] : null,
            ];
        }

        $matched = null;
        foreach ($options as $option) {
            if ($option['location_id'] === $locationId && $option['department_id'] === $departmentId) {
                $matched = $option;
                break;
            }
        }

        if ($matched === null) {
            throw ApiException::forbidden(
                'Selected location and department are not assigned to your account.',
                'SCOPE_NOT_ALLOWED',
            );
        }

        if ($request->hasSession()) {
            $request->session()->put([
                BuildScopeContext::SESSION_LOCATION_KEY => $matched['location_id'],
                BuildScopeContext::SESSION_DEPARTMENT_KEY => $matched['department_id'],
            ]);
        }

        return [
            'scopes' => $options,
            'active_scope' => $matched,
        ];
    }

    /**
     * @return list<array{
     *     location_id: int,
     *     location_code: string,
     *     location_name: string,
     *     state_code: string,
     *     department_id: int,
     *     department_code: string,
     *     department_name: string,
     *     is_general: bool,
     *     label: string
     * }>
     */
    public function activeOptionsForUser(User $user): array
    {
        $rows = UserScope::query()
            ->with([
                'location:id,code,name,state_code,is_active',
                'department:id,code,name,is_general,is_active',
            ])
            ->where('user_id', $user->id)
            ->get();

        $options = [];
        foreach ($rows as $row) {
            $location = $row->location;
            $department = $row->department;

            if ($location === null || ! $location->is_active) {
                continue;
            }

            if ($department === null || ! $department->is_active) {
                continue;
            }

            $options[] = [
                'location_id' => (int) $location->id,
                'location_code' => (string) $location->code,
                'location_name' => (string) $location->name,
                'state_code' => (string) $location->state_code,
                'department_id' => (int) $department->id,
                'department_code' => (string) $department->code,
                'department_name' => (string) $department->name,
                'is_general' => (bool) $department->is_general,
                'label' => $location->name.' · '.$department->name,
            ];
        }

        usort($options, static function (array $a, array $b): int {
            $locCmp = strcmp($a['location_name'], $b['location_name']);
            if ($locCmp !== 0) {
                return $locCmp;
            }

            if ($a['is_general'] !== $b['is_general']) {
                return $a['is_general'] ? -1 : 1;
            }

            return strcmp($a['department_name'], $b['department_name']);
        });

        return $options;
    }
}
