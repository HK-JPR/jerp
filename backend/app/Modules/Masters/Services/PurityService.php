<?php

declare(strict_types=1);

namespace App\Modules\Masters\Services;

use App\Models\User;
use App\Modules\Core\Audit\Services\AuditService;
use App\Modules\Masters\Models\Purity;
use App\Modules\Masters\Support\MastersQuerySupport;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class PurityService
{
    private const ALLOWED_SORTS = ['name', 'percent', 'metal_id', 'is_active', 'updated_at'];

    public function __construct(
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $params
     * @return LengthAwarePaginator<int, Purity>
     */
    public function list(array $params): LengthAwarePaginator
    {
        $query = Purity::query()->with('metal:id,code,name');

        $search = isset($params['search']) && is_string($params['search']) ? trim($params['search']) : '';
        if ($search !== '') {
            $like = MastersQuerySupport::escapeLike($search);
            $query->where(static function (Builder $builder) use ($like): void {
                $builder->where('name', 'like', $like)
                    ->orWhereHas('metal', static fn (Builder $m) => $m->where('name', 'like', $like)->orWhere('code', 'like', $like));
            });
        }

        $filters = isset($params['filter']) && is_array($params['filter']) ? $params['filter'] : [];
        if (isset($filters['metal_id']) && is_numeric($filters['metal_id'])) {
            $query->where('metal_id', (int) $filters['metal_id']);
        }
        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        [$col, $dir] = MastersQuerySupport::resolveSort($params, self::ALLOWED_SORTS, '-percent');

        return $query->orderBy($col, $dir)->orderBy('id')->paginate(MastersQuerySupport::perPage($params));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Purity
    {
        $metalId = (int) $data['metal_id'];
        $name = trim((string) $data['name']);
        $percent = MastersQuerySupport::assertDecimalString($data['percent'], 3, 'percent', '0.001', '100.000');
        $audit = $this->auditService;

        return DB::transaction(static function () use ($metalId, $name, $percent, $actor, $audit): Purity {
            $purity = Purity::query()->create([
                'metal_id' => $metalId,
                'name' => $name,
                'percent' => $percent,
                'is_active' => true,
                'version' => 1,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $audit->record(
                action: 'master.purity.created',
                entity: 'purity',
                entityId: $purity->id,
                new: ['metal_id' => $metalId, 'name' => $name, 'percent' => $percent, 'is_active' => true],
                actor: $actor,
            );

            return $purity->load('metal:id,code,name');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Purity $purity, array $data, User $actor): Purity
    {
        $expectedVersion = (int) $data['version'];
        $metalId = (int) $data['metal_id'];
        $name = trim((string) $data['name']);
        $percent = MastersQuerySupport::assertDecimalString($data['percent'], 3, 'percent', '0.001', '100.000');
        $audit = $this->auditService;

        return DB::transaction(static function () use ($purity, $expectedVersion, $metalId, $name, $percent, $actor, $audit): Purity {
            $locked = Purity::query()->whereKey($purity->id)->lockForUpdate()->firstOrFail();
            MastersQuerySupport::assertVersion($locked, $expectedVersion, 'Purity');

            $old = ['metal_id' => $locked->metal_id, 'name' => $locked->name, 'percent' => $locked->percent];
            $locked->forceFill([
                'metal_id' => $metalId,
                'name' => $name,
                'percent' => $percent,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            $audit->record(
                action: 'master.purity.updated',
                entity: 'purity',
                entityId: $locked->id,
                old: $old,
                new: ['metal_id' => $locked->metal_id, 'name' => $locked->name, 'percent' => $locked->percent],
                actor: $actor,
            );

            return $locked->load('metal:id,code,name');
        });
    }

    public function setActive(Purity $purity, bool $active, int $expectedVersion, User $actor): Purity
    {
        $audit = $this->auditService;

        return DB::transaction(static function () use ($purity, $active, $expectedVersion, $actor, $audit): Purity {
            $locked = Purity::query()->whereKey($purity->id)->lockForUpdate()->firstOrFail();
            MastersQuerySupport::assertVersion($locked, $expectedVersion, 'Purity');

            $oldActive = $locked->is_active;
            $locked->forceFill([
                'is_active' => $active,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            $audit->record(
                action: $active ? 'master.purity.activated' : 'master.purity.deactivated',
                entity: 'purity',
                entityId: $locked->id,
                old: ['is_active' => $oldActive],
                new: ['is_active' => $active],
                actor: $actor,
            );

            return $locked->load('metal:id,code,name');
        });
    }
}
