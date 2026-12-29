<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Services;

use App\Models\User;
use App\Modules\Core\Organization\Exceptions\OrganizationException;
use App\Modules\Core\Organization\Models\Department;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class DepartmentService
{
    /**
     * @var list<string>
     */
    private const SORTABLE_COLUMNS = ['code', 'name', 'is_general', 'is_active', 'updated_at'];

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Department>
     */
    public function list(array $filters): LengthAwarePaginator
    {
        $query = Department::query();

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(static function ($builder) use ($like): void {
                $builder
                    ->where('code', 'like', $like)
                    ->orWhere('name', 'like', $like);
            });
        }

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $isActive = filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isActive !== null) {
                $query->where('is_active', $isActive);
            }
        }

        $sortRaw = (string) ($filters['sort'] ?? 'name');
        $direction = str_starts_with($sortRaw, '-') ? 'desc' : 'asc';
        $sortColumn = ltrim($sortRaw, '-');
        if (! in_array($sortColumn, self::SORTABLE_COLUMNS, true)) {
            $sortColumn = 'name';
            $direction = 'asc';
        }

        $query->orderBy($sortColumn, $direction)->orderBy('id', 'asc');

        $perPage = (int) ($filters['per_page'] ?? 25);
        $perPage = max(1, min(200, $perPage));

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Department
    {
        return DB::transaction(static function () use ($data, $actor): Department {
            return Department::query()->create([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'is_general' => false,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                'version' => 1,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Department $department, array $data, int $version, User $actor): Department
    {
        return DB::transaction(static function () use ($department, $data, $version, $actor): Department {
            /** @var Department $locked */
            $locked = Department::query()->whereKey($department->id)->lockForUpdate()->firstOrFail();

            if ($locked->version !== $version) {
                throw new OrganizationException(
                    'This department was updated by someone else. Please reload and try again.',
                    Response::HTTP_CONFLICT,
                    'VERSION_CONFLICT',
                );
            }

            $nextIsActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $locked->is_active;

            if ($locked->is_general && ! $nextIsActive) {
                throw new OrganizationException(
                    'The General department cannot be deactivated.',
                    Response::HTTP_CONFLICT,
                    'PROTECTED_RECORD',
                    ['is_active' => ['The General department must remain active.']],
                );
            }

            $locked->forceFill([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'is_active' => $nextIsActive,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            return $locked->refresh();
        });
    }
}
