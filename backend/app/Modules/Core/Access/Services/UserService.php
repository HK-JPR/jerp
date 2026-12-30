<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Services;

use App\Models\User;
use App\Modules\Core\Access\Models\Role;
use App\Modules\Core\Audit\Services\AuditService;
use App\Support\Exceptions\ApiException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

final class UserService
{
    /**
     * @var list<string>
     */
    private const ALLOWED_SORTS = ['name', 'email', 'is_active', 'last_login_at', 'created_at', 'updated_at'];

    public function __construct(
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $params
     * @return LengthAwarePaginator<int, User>
     */
    public function list(array $params): LengthAwarePaginator
    {
        $query = User::query()->with(['roles.permissions']);

        $search = isset($params['search']) && is_string($params['search']) ? trim($params['search']) : '';
        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $like = '%'.$escaped.'%';
            $query->where(static function (Builder $builder) use ($like): void {
                $builder->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('mobile', 'like', $like);
            });
        }

        $filters = isset($params['filter']) && is_array($params['filter']) ? $params['filter'] : [];

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $isActive = filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isActive !== null) {
                $query->where('is_active', $isActive);
            }
        }

        if (isset($filters['role_id']) && $filters['role_id'] !== '') {
            $roleId = (int) $filters['role_id'];
            $query->whereHas('roles', static function (Builder $roleQuery) use ($roleId): void {
                $roleQuery->where('roles.id', $roleId);
            });
        }

        $sortRaw = isset($params['sort']) && is_string($params['sort']) ? trim($params['sort']) : 'name';
        $direction = str_starts_with($sortRaw, '-') ? 'desc' : 'asc';
        $column = ltrim($sortRaw, '-');
        if (! in_array($column, self::ALLOWED_SORTS, true)) {
            $column = 'name';
            $direction = 'asc';
        }
        $query->orderBy($column, $direction)->orderBy('id');

        $perPage = isset($params['per_page']) ? (int) $params['per_page'] : 25;
        $perPage = max(1, min(200, $perPage));

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): User
    {
        $audit = $this->auditService;

        return DB::transaction(static function () use ($data, $actor, $audit): User {
            $user = new User();
            $user->fill([
                'name' => trim((string) $data['name']),
                'email' => strtolower(trim((string) $data['email'])),
                'mobile' => self::nullableTrim($data['mobile'] ?? null),
                'password' => (string) $data['password'],
                'is_active' => (bool) ($data['is_active'] ?? true),
                'version' => 1,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
            $user->password_changed_at = now();
            $user->save();

            /** @var list<int> $roleIds */
            $roleIds = isset($data['role_ids']) && is_array($data['role_ids'])
                ? array_values(array_unique(array_map('intval', $data['role_ids'])))
                : [];
            $roles = Role::query()->whereIn('id', $roleIds)->get();
            $user->syncRoles($roles);

            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $roleNames = $roles->pluck('name')->map(static fn (mixed $n): string => (string) $n)->sort()->values()->all();
            $audit->record(
                action: 'user.created',
                entity: 'user',
                entityId: $user->id,
                new: [
                    'name' => $user->name,
                    'email' => $user->email,
                    'mobile' => $user->mobile,
                    'is_active' => $user->is_active,
                    'roles' => $roleNames,
                ],
                actor: $actor,
            );

            return $user->load(['roles.permissions']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $target, array $data, User $actor): User
    {
        $expectedVersion = (int) $data['version'];
        $audit = $this->auditService;

        return DB::transaction(static function () use ($target, $data, $actor, $expectedVersion, $audit): User {
            /** @var User $locked */
            $locked = User::query()->whereKey($target->id)->with('roles')->lockForUpdate()->firstOrFail();

            if ($locked->version !== $expectedVersion) {
                throw ApiException::conflict(
                    'User was updated by another user. Reload the latest version and try again.',
                    'VERSION_CONFLICT',
                );
            }

            /** @var list<int> $roleIds */
            $roleIds = isset($data['role_ids']) && is_array($data['role_ids'])
                ? array_values(array_unique(array_map('intval', $data['role_ids'])))
                : [];
            $newRoles = Role::query()->whereIn('id', $roleIds)->get();

            $wasOwner = $locked->hasRole('Owner');
            $remainsOwner = $newRoles->contains('name', 'Owner');

            if ($wasOwner && ! $remainsOwner && $locked->is_active && self::countActiveOwners() <= 1) {
                throw ApiException::conflict(
                    'The last active Owner cannot have the Owner role removed.',
                    'LAST_OWNER_PROTECTED',
                );
            }

            $oldRoleNames = $locked->roles->pluck('name')->map(static fn (mixed $n): string => (string) $n)->sort()->values()->all();
            $before = [
                'name' => $locked->name,
                'email' => $locked->email,
                'mobile' => $locked->mobile,
                'roles' => $oldRoleNames,
            ];

            $locked->name = trim((string) $data['name']);
            $locked->email = strtolower(trim((string) $data['email']));
            $locked->mobile = self::nullableTrim($data['mobile'] ?? null);

            $passwordReset = isset($data['password']) && is_string($data['password']) && $data['password'] !== '';
            if ($passwordReset) {
                $locked->password = $data['password'];
                $locked->password_changed_at = now();
            }

            $locked->version = $locked->version + 1;
            $locked->updated_by = $actor->id;
            $locked->save();

            $locked->syncRoles($newRoles);
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            if ($passwordReset) {
                self::revokeAllDatabaseSessions($locked);
            }

            $newRoleNames = $newRoles->pluck('name')->map(static fn (mixed $n): string => (string) $n)->sort()->values()->all();
            $after = [
                'name' => $locked->name,
                'email' => $locked->email,
                'mobile' => $locked->mobile,
                'roles' => $newRoleNames,
            ];
            if ($passwordReset) {
                $after['password_reset'] = true;
            }

            $audit->record(
                action: 'user.updated',
                entity: 'user',
                entityId: $locked->id,
                old: $before,
                new: $after,
                actor: $actor,
            );

            return $locked->load(['roles.permissions']);
        });
    }

    public function setActive(User $target, bool $isActive, int $expectedVersion, User $actor): User
    {
        $audit = $this->auditService;

        return DB::transaction(static function () use ($target, $isActive, $expectedVersion, $actor, $audit): User {
            /** @var User $locked */
            $locked = User::query()->whereKey($target->id)->with('roles')->lockForUpdate()->firstOrFail();

            if ($locked->version !== $expectedVersion) {
                throw ApiException::conflict(
                    'User was updated by another user. Reload the latest version and try again.',
                    'VERSION_CONFLICT',
                );
            }

            if (! $isActive) {
                if ($locked->id === $actor->id) {
                    throw ApiException::conflict(
                        'You cannot deactivate your own account.',
                        'SELF_DEACTIVATION_BLOCKED',
                    );
                }

                if ($locked->is_active && $locked->hasRole('Owner') && self::countActiveOwners() <= 1) {
                    throw ApiException::conflict(
                        'The last active Owner account cannot be deactivated.',
                        'LAST_OWNER_PROTECTED',
                    );
                }
            }

            if ($locked->is_active === $isActive) {
                return $locked->load(['roles.permissions']);
            }

            $before = $locked->is_active;
            $locked->is_active = $isActive;
            $locked->version = $locked->version + 1;
            $locked->updated_by = $actor->id;
            $locked->save();

            if (! $isActive) {
                self::revokeAllDatabaseSessions($locked);
            }

            $audit->record(
                action: $isActive ? 'user.activated' : 'user.deactivated',
                entity: 'user',
                entityId: $locked->id,
                old: ['is_active' => $before],
                new: ['is_active' => $isActive],
                actor: $actor,
            );

            return $locked->load(['roles.permissions']);
        });
    }

    private static function countActiveOwners(): int
    {
        return User::query()
            ->where('is_active', true)
            ->whereHas('roles', static function (Builder $query): void {
                $query->where('name', 'Owner');
            })
            ->lockForUpdate()
            ->count();
    }

    private static function revokeAllDatabaseSessions(User $user): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        $table = (string) config('session.table', 'sessions');
        DB::table($table)->where('user_id', $user->id)->delete();
    }

    private static function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
