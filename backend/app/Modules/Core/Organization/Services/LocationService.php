<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Services;

use App\Models\User;
use App\Modules\Core\Audit\Services\AuditService;
use App\Modules\Core\Organization\Models\Location;
use App\Support\Exceptions\ApiException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class LocationService
{
    /**
     * @var list<string>
     */
    private const ALLOWED_SORTS = ['code', 'name', 'city', 'state_code', 'is_active', 'created_at', 'updated_at'];

    public function __construct(
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $params
     * @return LengthAwarePaginator<int, Location>
     */
    public function list(array $params): LengthAwarePaginator
    {
        $query = Location::query();

        $search = isset($params['search']) && is_string($params['search']) ? trim($params['search']) : '';
        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $like = '%'.$escaped.'%';
            $query->where(static function (Builder $builder) use ($like): void {
                $builder->where('code', 'like', $like)
                    ->orWhere('name', 'like', $like)
                    ->orWhere('city', 'like', $like)
                    ->orWhere('gstin', 'like', $like);
            });
        }

        $filters = isset($params['filter']) && is_array($params['filter']) ? $params['filter'] : [];

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $isActive = filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isActive !== null) {
                $query->where('is_active', $isActive);
            }
        }

        if (isset($filters['state_code']) && is_string($filters['state_code']) && trim($filters['state_code']) !== '') {
            $query->where('state_code', trim($filters['state_code']));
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
    public function create(array $data, User $actor): Location
    {
        $audit = $this->auditService;

        return DB::transaction(static function () use ($data, $actor, $audit): Location {
            $payload = self::normalizePayload($data);
            $created = Location::query()->create([
                ...$payload,
                'is_active' => true,
                'version' => 1,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $audit->record(
                action: 'location.created',
                entity: 'location',
                entityId: $created->id,
                new: [...$payload, 'is_active' => true],
                actor: $actor,
            );

            return $created;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Location $location, array $data, User $actor): Location
    {
        $expectedVersion = (int) $data['version'];
        $audit = $this->auditService;

        return DB::transaction(static function () use ($location, $data, $actor, $expectedVersion, $audit): Location {
            $locked = Location::query()->whereKey($location->id)->lockForUpdate()->firstOrFail();

            if ($locked->version !== $expectedVersion) {
                throw ApiException::conflict(
                    'Location was updated by another user. Reload the latest version and try again.',
                    'VERSION_CONFLICT',
                );
            }

            $payload = self::normalizePayload($data);
            $before = $locked->only(array_keys($payload));

            $locked->fill([
                ...$payload,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ]);
            $locked->save();

            $audit->record(
                action: 'location.updated',
                entity: 'location',
                entityId: $locked->id,
                old: $before,
                new: $locked->only(array_keys($payload)),
                actor: $actor,
            );

            return $locked->refresh();
        });
    }

    public function setActive(Location $location, bool $isActive, int $expectedVersion, User $actor): Location
    {
        $audit = $this->auditService;

        return DB::transaction(static function () use ($location, $isActive, $expectedVersion, $actor, $audit): Location {
            $locked = Location::query()->whereKey($location->id)->lockForUpdate()->firstOrFail();

            if ($locked->version !== $expectedVersion) {
                throw ApiException::conflict(
                    'Location was updated by another user. Reload the latest version and try again.',
                    'VERSION_CONFLICT',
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
                action: $isActive ? 'location.activated' : 'location.deactivated',
                entity: 'location',
                entityId: $locked->id,
                old: ['is_active' => $before],
                new: ['is_active' => $isActive],
                actor: $actor,
            );

            return $locked->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function normalizePayload(array $data): array
    {
        $nullableTrim = static function (mixed $value): ?string {
            if (! is_string($value)) {
                return null;
            }
            $trimmed = trim($value);

            return $trimmed === '' ? null : $trimmed;
        };

        $gstin = $nullableTrim($data['gstin'] ?? null);

        return [
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'address' => $nullableTrim($data['address'] ?? null),
            'city' => $nullableTrim($data['city'] ?? null),
            'state_code' => trim((string) $data['state_code']),
            'pincode' => $nullableTrim($data['pincode'] ?? null),
            'gstin' => $gstin !== null ? strtoupper($gstin) : null,
            'phone' => $nullableTrim($data['phone'] ?? null),
            'email' => $nullableTrim($data['email'] ?? null),
        ];
    }
}
