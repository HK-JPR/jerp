<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Services;

use App\Models\User;
use App\Modules\Core\Access\Models\Role;
use App\Modules\Core\Access\Support\PermissionRegistry;
use App\Modules\Core\Audit\Services\AuditService;
use App\Support\Exceptions\ApiException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

final class RoleService
{
    /**
     * @var list<string>
     */
    private const ALLOWED_SORTS = ['name', 'is_system', 'created_at', 'updated_at'];

    public function __construct(
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $params
     * @return LengthAwarePaginator<int, Role>
     */
    public function list(array $params): LengthAwarePaginator
    {
        $query = Role::query()
            ->where('guard_name', PermissionRegistry::GUARD)
            ->with('permissions')
            ->withCount(['permissions', 'users']);

        $search = isset($params['search']) && is_string($params['search']) ? trim($params['search']) : '';
        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $query->where('name', 'like', '%'.$escaped.'%');
        }

        $sortRaw = isset($params['sort']) && is_string($params['sort']) ? trim($params['sort']) : 'name';
        $direction = str_starts_with($sortRaw, '-') ? 'desc' : 'asc';
        $column = ltrim($sortRaw, '-');
        if (! in_array($column, self::ALLOWED_SORTS, true)) {
            $column = 'name';
            $direction = 'asc';
        }
        $query->orderByDesc('is_system')->orderBy($column, $direction)->orderBy('id');

        $perPage = isset($params['per_page']) ? (int) $params['per_page'] : 50;
        $perPage = max(1, min(200, $perPage));

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Role
    {
        $audit = $this->auditService;

        return DB::transaction(static function () use ($data, $actor, $audit): Role {
            /** @var list<string> $permissions */
            $permissions = isset($data['permissions']) && is_array($data['permissions'])
                ? array_values(array_unique(array_map('strval', $data['permissions'])))
                : [];
            sort($permissions);

            $maxDiscount = self::resolveMaxDiscount($permissions, $data['max_discount_percent'] ?? null);

            /** @var Role $role */
            $role = Role::query()->create([
                'name' => trim((string) $data['name']),
                'guard_name' => PermissionRegistry::GUARD,
                'max_discount_percent' => $maxDiscount,
                'is_system' => false,
                'version' => 1,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $role->syncPermissions($permissions);
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $audit->record(
                action: 'role.created',
                entity: 'role',
                entityId: $role->id,
                new: [
                    'name' => $role->name,
                    'max_discount_percent' => $maxDiscount,
                    'permissions' => $permissions,
                ],
                actor: $actor,
            );

            return $role->load('permissions')->loadCount(['permissions', 'users']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Role $role, array $data, User $actor): Role
    {
        $expectedVersion = (int) $data['version'];
        $audit = $this->auditService;

        return DB::transaction(static function () use ($role, $data, $actor, $expectedVersion, $audit): Role {
            /** @var Role $locked */
            $locked = Role::query()->whereKey($role->id)->with('permissions')->lockForUpdate()->firstOrFail();

            if ($locked->version !== $expectedVersion) {
                throw ApiException::conflict(
                    'Role was updated by another user. Reload the latest version and try again.',
                    'VERSION_CONFLICT',
                );
            }

            $requestedName = trim((string) $data['name']);
            /** @var list<string> $permissions */
            $permissions = isset($data['permissions']) && is_array($data['permissions'])
                ? array_values(array_unique(array_map('strval', $data['permissions'])))
                : [];

            if ($locked->is_system) {
                if ($requestedName !== $locked->name) {
                    throw ApiException::conflict(
                        'The system Owner role cannot be renamed.',
                        'SYSTEM_ROLE_PROTECTED',
                    );
                }

                $missing = array_diff(PermissionRegistry::allPermissionNames(), $permissions);
                if ($missing !== []) {
                    throw ApiException::conflict(
                        'Permissions cannot be removed from the system Owner role.',
                        'SYSTEM_ROLE_PROTECTED',
                    );
                }

                $permissions = PermissionRegistry::allPermissionNames();
            }
            sort($permissions);

            $oldPermissions = $locked->permissions
                ->pluck('name')
                ->map(static fn (mixed $name): string => (string) $name)
                ->sort()
                ->values()
                ->all();
            $before = [
                'name' => $locked->name,
                'max_discount_percent' => $locked->max_discount_percent !== null ? (string) $locked->max_discount_percent : null,
                'permissions' => $oldPermissions,
            ];

            $maxDiscount = self::resolveMaxDiscount($permissions, $data['max_discount_percent'] ?? null);

            $locked->name = $requestedName;
            $locked->max_discount_percent = $maxDiscount;
            $locked->version = $locked->version + 1;
            $locked->updated_by = $actor->id;
            $locked->save();

            $locked->syncPermissions($permissions);
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $audit->record(
                action: 'role.updated',
                entity: 'role',
                entityId: $locked->id,
                old: $before,
                new: [
                    'name' => $locked->name,
                    'max_discount_percent' => $maxDiscount,
                    'permissions' => $permissions,
                ],
                actor: $actor,
            );

            return $locked->load('permissions')->loadCount(['permissions', 'users']);
        });
    }

    public function delete(Role $role, int $expectedVersion): void
    {
        $audit = $this->auditService;

        DB::transaction(static function () use ($role, $expectedVersion, $audit): void {
            /** @var Role $locked */
            $locked = Role::query()->whereKey($role->id)->with('permissions')->lockForUpdate()->firstOrFail();

            if ($locked->version !== $expectedVersion) {
                throw ApiException::conflict(
                    'Role was updated by another user. Reload the latest version and try again.',
                    'VERSION_CONFLICT',
                );
            }

            if ($locked->is_system) {
                throw ApiException::conflict(
                    'The system Owner role cannot be deleted.',
                    'SYSTEM_ROLE_PROTECTED',
                );
            }

            $assignedCount = $locked->users()->count();
            if ($assignedCount > 0) {
                throw ApiException::conflict(
                    'Remove this role from all assigned users before deleting it.',
                    'ROLE_IN_USE',
                );
            }

            $snapshot = [
                'name' => $locked->name,
                'max_discount_percent' => $locked->max_discount_percent !== null ? (string) $locked->max_discount_percent : null,
                'permissions' => $locked->permissions
                    ->pluck('name')
                    ->map(static fn (mixed $name): string => (string) $name)
                    ->sort()
                    ->values()
                    ->all(),
            ];
            $roleId = $locked->id;

            $locked->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $audit->record(
                action: 'role.deleted',
                entity: 'role',
                entityId: $roleId,
                old: $snapshot,
            );
        });
    }

    /**
     * @param  list<string>  $permissions
     */
    private static function resolveMaxDiscount(array $permissions, mixed $rawPercent): ?string
    {
        if (! in_array('discount.limit', $permissions, true)) {
            return null;
        }

        if ($rawPercent === null || $rawPercent === '') {
            return '0.00';
        }

        return bcadd(trim((string) $rawPercent), '0', 2);
    }
}
