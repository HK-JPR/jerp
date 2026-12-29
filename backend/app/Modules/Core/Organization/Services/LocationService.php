<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Services;

use App\Models\User;
use App\Modules\Core\Organization\Exceptions\OrganizationException;
use App\Modules\Core\Organization\Models\Location;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class LocationService
{
    /**
     * @var list<string>
     */
    private const SORTABLE_COLUMNS = ['code', 'name', 'state_code', 'is_active', 'updated_at'];

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Location>
     */
    public function list(array $filters): LengthAwarePaginator
    {
        $query = Location::query();

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(static function ($builder) use ($like): void {
                $builder
                    ->where('code', 'like', $like)
                    ->orWhere('name', 'like', $like)
                    ->orWhere('city', 'like', $like)
                    ->orWhere('gstin', 'like', $like);
            });
        }

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $isActive = filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isActive !== null) {
                $query->where('is_active', $isActive);
            }
        }

        if (isset($filters['state_code']) && is_string($filters['state_code']) && trim($filters['state_code']) !== '') {
            $query->where('state_code', trim($filters['state_code']));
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
    public function create(array $data, User $actor): Location
    {
        return DB::transaction(static function () use ($data, $actor): Location {
            return Location::query()->create([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'address' => $data['address'] ?? null,
                'city' => $data['city'] ?? null,
                'pincode' => $data['pincode'] ?? null,
                'state_code' => (string) $data['state_code'],
                'gstin' => isset($data['gstin']) && $data['gstin'] !== '' ? strtoupper((string) $data['gstin']) : null,
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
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
    public function update(Location $location, array $data, int $version, User $actor): Location
    {
        return DB::transaction(static function () use ($location, $data, $version, $actor): Location {
            /** @var Location $locked */
            $locked = Location::query()->whereKey($location->id)->lockForUpdate()->firstOrFail();

            if ($locked->version !== $version) {
                throw new OrganizationException(
                    'This location was updated by someone else. Please reload and try again.',
                    Response::HTTP_CONFLICT,
                    'VERSION_CONFLICT',
                );
            }

            $locked->forceFill([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'address' => $data['address'] ?? null,
                'city' => $data['city'] ?? null,
                'pincode' => $data['pincode'] ?? null,
                'state_code' => (string) $data['state_code'],
                'gstin' => isset($data['gstin']) && $data['gstin'] !== '' ? strtoupper((string) $data['gstin']) : null,
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $locked->is_active,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            return $locked->refresh();
        });
    }
}
