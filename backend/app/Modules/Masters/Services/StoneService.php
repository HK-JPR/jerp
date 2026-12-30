<?php

declare(strict_types=1);

namespace App\Modules\Masters\Services;

use App\Models\User;
use App\Modules\Core\Audit\Services\AuditService;
use App\Modules\Masters\Models\Stone;
use App\Modules\Masters\Support\MastersQuerySupport;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class StoneService
{
    private const ALLOWED_SORTS = ['name', 'type', 'unit', 'rate', 'is_active', 'updated_at'];

    public function __construct(
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $params
     * @return LengthAwarePaginator<int, Stone>
     */
    public function list(array $params): LengthAwarePaginator
    {
        $query = Stone::query();

        $search = isset($params['search']) && is_string($params['search']) ? trim($params['search']) : '';
        if ($search !== '') {
            $query->where('name', 'like', MastersQuerySupport::escapeLike($search));
        }

        $filters = isset($params['filter']) && is_array($params['filter']) ? $params['filter'] : [];
        if (isset($filters['type']) && is_string($filters['type']) && trim($filters['type']) !== '') {
            $query->where('type', trim($filters['type']));
        }
        if (isset($filters['unit']) && is_string($filters['unit']) && trim($filters['unit']) !== '') {
            $query->where('unit', trim($filters['unit']));
        }
        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        [$col, $dir] = MastersQuerySupport::resolveSort($params, self::ALLOWED_SORTS, 'name');

        return $query->orderBy($col, $dir)->orderBy('id')->paginate(MastersQuerySupport::perPage($params));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Stone
    {
        $name = trim((string) $data['name']);
        $type = (string) $data['type'];
        $unit = (string) $data['unit'];
        $rate = MastersQuerySupport::assertDecimalString($data['rate'], 2, 'rate', '0.00');
        $audit = $this->auditService;

        return DB::transaction(static function () use ($name, $type, $unit, $rate, $actor, $audit): Stone {
            $stone = Stone::query()->create([
                'name' => $name,
                'type' => $type,
                'unit' => $unit,
                'rate' => $rate,
                'is_active' => true,
                'version' => 1,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $audit->record(
                action: 'master.stone.created',
                entity: 'stone',
                entityId: $stone->id,
                new: ['name' => $name, 'type' => $type, 'unit' => $unit, 'rate' => $rate],
                actor: $actor,
            );

            return $stone;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Stone $stone, array $data, User $actor): Stone
    {
        $expectedVersion = (int) $data['version'];
        $name = trim((string) $data['name']);
        $type = (string) $data['type'];
        $unit = (string) $data['unit'];
        $rate = MastersQuerySupport::assertDecimalString($data['rate'], 2, 'rate', '0.00');
        $audit = $this->auditService;

        return DB::transaction(static function () use ($stone, $expectedVersion, $name, $type, $unit, $rate, $actor, $audit): Stone {
            $locked = Stone::query()->whereKey($stone->id)->lockForUpdate()->firstOrFail();
            MastersQuerySupport::assertVersion($locked, $expectedVersion, 'Stone');

            $old = ['name' => $locked->name, 'type' => $locked->type, 'unit' => $locked->unit, 'rate' => $locked->rate];
            $locked->forceFill([
                'name' => $name,
                'type' => $type,
                'unit' => $unit,
                'rate' => $rate,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            $audit->record(
                action: 'master.stone.updated',
                entity: 'stone',
                entityId: $locked->id,
                old: $old,
                new: ['name' => $locked->name, 'type' => $locked->type, 'unit' => $locked->unit, 'rate' => $locked->rate],
                actor: $actor,
            );

            return $locked;
        });
    }

    public function setActive(Stone $stone, bool $active, int $expectedVersion, User $actor): Stone
    {
        $audit = $this->auditService;

        return DB::transaction(static function () use ($stone, $active, $expectedVersion, $actor, $audit): Stone {
            $locked = Stone::query()->whereKey($stone->id)->lockForUpdate()->firstOrFail();
            MastersQuerySupport::assertVersion($locked, $expectedVersion, 'Stone');

            $oldActive = $locked->is_active;
            $locked->forceFill([
                'is_active' => $active,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            $audit->record(
                action: $active ? 'master.stone.activated' : 'master.stone.deactivated',
                entity: 'stone',
                entityId: $locked->id,
                old: ['is_active' => $oldActive],
                new: ['is_active' => $active],
                actor: $actor,
            );

            return $locked;
        });
    }
}
