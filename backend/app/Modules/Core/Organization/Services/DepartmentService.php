<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Services;

use App\Models\User;
use App\Modules\Core\Audit\Services\AuditService;
use App\Modules\Core\Organization\Models\Department;
use App\Support\Exceptions\ApiException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class DepartmentService
{
    /**
     * @var list<string>
     */
    private const ALLOWED_SORTS = ['code', 'name', 'is_general', 'is_active', 'created_at', 'updated_at'];

    public function __construct(
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $params
     * @return LengthAwarePaginator<int, Department>
     */
    public function list(array $params): LengthAwarePaginator
    {
        $query = Department::query();

        $search = isset($params['search']) && is_string($params['search']) ? trim($params['search']) : '';
        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $like = '%'.$escaped.'%';
            $query->where(static function (Builder $builder) use ($like): void {
                $builder->where('code', 'like', $like)
                    ->orWhere('name', 'like', $like);
            });
        }

        $filters = isset($params['filter']) && is_array($params['filter']) ? $params['filter'] : [];

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $isActive = filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isActive !== null) {
                $query->where('is_active', $isActive);
            }
        }

        if (array_key_exists('is_general', $filters) && $filters['is_general'] !== null && $filters['is_general'] !== '') {
            $isGeneral = filter_var($filters['is_general'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isGeneral !== null) {
                $query->where('is_general', $isGeneral);
            }
        }

        $sortRaw = isset($params['sort']) && is_string($params['sort']) ? trim($params['sort']) : 'code';
        $direction = str_starts_with($sortRaw, '-') ? 'desc' : 'asc';
        $column = ltrim($sortRaw, '-');
        if (! in_array($column, self::ALLOWED_SORTS, true)) {
            $column = 'code';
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
    public function create(array $data, User $actor): Department
    {
        $audit = $this->auditService;

        return DB::transaction(static function () use ($data, $actor, $audit): Department {
            $makeGeneral = (bool) ($data['is_general'] ?? false);

            if ($makeGeneral) {
                self::clearExistingGeneral(null, $actor);
            }

            $created = Department::query()->create([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'is_general' => $makeGeneral,
                'is_active' => true,
                'version' => 1,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $audit->record(
                action: 'department.created',
                entity: 'department',
                entityId: $created->id,
                new: [
                    'code' => $created->code,
                    'name' => $created->name,
                    'is_general' => $created->is_general,
                    'is_active' => $created->is_active,
                ],
                actor: $actor,
            );

            return $created;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Department $department, array $data, User $actor): Department
    {
        $expectedVersion = (int) $data['version'];
        $audit = $this->auditService;

        return DB::transaction(static function () use ($department, $data, $actor, $expectedVersion, $audit): Department {
            $locked = Department::query()->whereKey($department->id)->lockForUpdate()->firstOrFail();

            if ($locked->version !== $expectedVersion) {
                throw ApiException::conflict(
                    'Department was updated by another user. Reload the latest version and try again.',
                    'VERSION_CONFLICT',
                );
            }

            $makeGeneral = array_key_exists('is_general', $data)
                ? (bool) $data['is_general']
                : $locked->is_general;

            if ($locked->is_general && ! $makeGeneral) {
                throw ApiException::conflict(
                    'Assign another department as General before removing the General flag from this department.',
                    'GENERAL_DEPARTMENT_PROTECTED',
                );
            }

            if ($makeGeneral && ! $locked->is_active) {
                throw ApiException::conflict(
                    'Activate this department before marking it as General.',
                    'GENERAL_DEPARTMENT_PROTECTED',
                );
            }

            if ($makeGeneral && ! $locked->is_general) {
                self::clearExistingGeneral($locked->id, $actor);
            }

            $before = [
                'code' => $locked->code,
                'name' => $locked->name,
                'is_general' => $locked->is_general,
            ];

            $locked->code = strtoupper(trim((string) $data['code']));
            $locked->name = trim((string) $data['name']);
            $locked->is_general = $makeGeneral;
            $locked->version = $locked->version + 1;
            $locked->updated_by = $actor->id;
            $locked->save();

            $audit->record(
                action: 'department.updated',
                entity: 'department',
                entityId: $locked->id,
                old: $before,
                new: [
                    'code' => $locked->code,
                    'name' => $locked->name,
                    'is_general' => $locked->is_general,
                ],
                actor: $actor,
            );

            return $locked->refresh();
        });
    }

    public function setActive(Department $department, bool $isActive, int $expectedVersion, User $actor): Department
    {
        $audit = $this->auditService;

        return DB::transaction(static function () use ($department, $isActive, $expectedVersion, $actor, $audit): Department {
            $locked = Department::query()->whereKey($department->id)->lockForUpdate()->firstOrFail();

            if ($locked->version !== $expectedVersion) {
                throw ApiException::conflict(
                    'Department was updated by another user. Reload the latest version and try again.',
                    'VERSION_CONFLICT',
                );
            }

            if (! $isActive && $locked->is_general) {
                throw ApiException::conflict(
                    'The default General department cannot be deactivated. Assign another General department first.',
                    'GENERAL_DEPARTMENT_PROTECTED',
                );
            }

            if ($locked->is_active === $isActive) {
                return $locked;
            }

            $before = $locked->is_active;
            $locked->is_active = $isActive;
            $locked->version = $locked->version + 1;
            $locked->updated_by = $actor->id;
            $locked->save();

            $audit->record(
                action: $isActive ? 'department.activated' : 'department.deactivated',
                entity: 'department',
                entityId: $locked->id,
                old: ['is_active' => $before],
                new: ['is_active' => $isActive],
                actor: $actor,
            );

            return $locked->refresh();
        });
    }

    private static function clearExistingGeneral(?int $excludeId, User $actor): void
    {
        $query = Department::query()->where('is_general', true)->lockForUpdate();
        if ($excludeId !== null) {
            $query->where('id', '!=', $excludeId);
        }

        $previousGenerals = $query->get();
        foreach ($previousGenerals as $previous) {
            $previous->is_general = false;
            $previous->version = $previous->version + 1;
            $previous->updated_by = $actor->id;
            $previous->save();
        }
    }
}
