<?php

declare(strict_types=1);

namespace App\Modules\Masters\Services;

use App\Models\User;
use App\Modules\Core\Audit\Services\AuditService;
use App\Modules\Masters\Models\Metal;
use App\Modules\Masters\Support\MastersQuerySupport;
use App\Support\Exceptions\ApiException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class MetalService
{
    private const ALLOWED_SORTS = ['code', 'name', 'is_active', 'updated_at'];

    public function __construct(
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $params
     * @return LengthAwarePaginator<int, Metal>
     */
    public function list(array $params): LengthAwarePaginator
    {
        $query = Metal::query()->withCount('purities');

        $search = isset($params['search']) && is_string($params['search']) ? trim($params['search']) : '';
        if ($search !== '') {
            $like = MastersQuerySupport::escapeLike($search);
            $query->where(static function (Builder $builder) use ($like): void {
                $builder->where('code', 'like', $like)->orWhere('name', 'like', $like);
            });
        }

        $filters = isset($params['filter']) && is_array($params['filter']) ? $params['filter'] : [];
        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        [$col, $dir] = MastersQuerySupport::resolveSort($params, self::ALLOWED_SORTS, 'name');

        return $query->orderBy($col, $dir)->orderBy('id')->paginate(MastersQuerySupport::perPage($params));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Metal
    {
        $code = strtoupper(trim((string) $data['code']));
        $name = trim((string) $data['name']);
        $audit = $this->auditService;

        return DB::transaction(static function () use ($code, $name, $actor, $audit): Metal {
            $metal = Metal::query()->create([
                'code' => $code,
                'name' => $name,
                'is_active' => true,
                'version' => 1,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $audit->record(
                action: 'master.metal.created',
                entity: 'metal',
                entityId: $metal->id,
                new: ['code' => $metal->code, 'name' => $metal->name, 'is_active' => true],
                actor: $actor,
            );

            return $metal->loadCount('purities');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Metal $metal, array $data, User $actor): Metal
    {
        $expectedVersion = (int) $data['version'];
        $code = strtoupper(trim((string) $data['code']));
        $name = trim((string) $data['name']);
        $audit = $this->auditService;

        return DB::transaction(static function () use ($metal, $expectedVersion, $code, $name, $actor, $audit): Metal {
            $locked = Metal::query()->whereKey($metal->id)->lockForUpdate()->firstOrFail();
            MastersQuerySupport::assertVersion($locked, $expectedVersion, 'Metal');

            $old = ['code' => $locked->code, 'name' => $locked->name];
            $locked->forceFill([
                'code' => $code,
                'name' => $name,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            $audit->record(
                action: 'master.metal.updated',
                entity: 'metal',
                entityId: $locked->id,
                old: $old,
                new: ['code' => $locked->code, 'name' => $locked->name],
                actor: $actor,
            );

            return $locked->loadCount('purities');
        });
    }

    public function setActive(Metal $metal, bool $active, int $expectedVersion, User $actor): Metal
    {
        $audit = $this->auditService;

        return DB::transaction(static function () use ($metal, $active, $expectedVersion, $actor, $audit): Metal {
            $locked = Metal::query()->whereKey($metal->id)->lockForUpdate()->firstOrFail();
            MastersQuerySupport::assertVersion($locked, $expectedVersion, 'Metal');

            if (! $active && $locked->purities()->where('is_active', true)->exists()) {
                throw ApiException::conflict(
                    'Deactivate all active purities for this metal first.',
                    'METAL_HAS_ACTIVE_PURITIES',
                );
            }

            $oldActive = $locked->is_active;
            $locked->forceFill([
                'is_active' => $active,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            $audit->record(
                action: $active ? 'master.metal.activated' : 'master.metal.deactivated',
                entity: 'metal',
                entityId: $locked->id,
                old: ['is_active' => $oldActive],
                new: ['is_active' => $active],
                actor: $actor,
            );

            return $locked->loadCount('purities');
        });
    }
}
