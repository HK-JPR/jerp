<?php

declare(strict_types=1);

namespace App\Modules\Masters\Services;

use App\Models\User;
use App\Modules\Core\Audit\Services\AuditService;
use App\Modules\Masters\Models\Item;
use App\Modules\Masters\Support\MastersQuerySupport;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class ItemService
{
    private const ALLOWED_SORTS = ['name', 'code', 'unit', 'stock_type', 'huid_exempt', 'is_active', 'updated_at'];

    public function __construct(
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $params
     * @return LengthAwarePaginator<int, Item>
     */
    public function list(array $params): LengthAwarePaginator
    {
        $query = Item::query()->with(['category:id,name,hsn_code', 'defaultMakingChart:id,name']);

        $search = isset($params['search']) && is_string($params['search']) ? trim($params['search']) : '';
        if ($search !== '') {
            $like = MastersQuerySupport::escapeLike($search);
            $query->where(static function (Builder $builder) use ($like): void {
                $builder->where('name', 'like', $like)->orWhere('code', 'like', $like);
            });
        }

        $filters = isset($params['filter']) && is_array($params['filter']) ? $params['filter'] : [];
        if (isset($filters['category_id']) && is_numeric($filters['category_id'])) {
            $query->where('category_id', (int) $filters['category_id']);
        }
        if (isset($filters['stock_type']) && is_string($filters['stock_type']) && trim($filters['stock_type']) !== '') {
            $query->where('stock_type', trim($filters['stock_type']));
        }
        if (array_key_exists('huid_exempt', $filters) && $filters['huid_exempt'] !== null && $filters['huid_exempt'] !== '') {
            $query->where('huid_exempt', filter_var($filters['huid_exempt'], FILTER_VALIDATE_BOOLEAN));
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
    public function create(array $data, User $actor): Item
    {
        $categoryId = (int) $data['category_id'];
        $code = isset($data['code']) && is_string($data['code']) && trim($data['code']) !== ''
            ? strtoupper(trim($data['code']))
            : null;
        $name = trim((string) $data['name']);
        $unit = (string) $data['unit'];
        $stockType = (string) $data['stock_type'];
        $chartId = isset($data['default_making_chart_id'])
            ? (int) $data['default_making_chart_id']
            : null;
        $huidExempt = (bool) ($data['huid_exempt'] ?? false);
        $audit = $this->auditService;

        return DB::transaction(static function () use ($categoryId, $code, $name, $unit, $stockType, $chartId, $huidExempt, $actor, $audit): Item {
            $item = Item::query()->create([
                'category_id' => $categoryId,
                'code' => $code,
                'name' => $name,
                'unit' => $unit,
                'stock_type' => $stockType,
                'default_making_chart_id' => $chartId,
                'huid_exempt' => $huidExempt,
                'is_active' => true,
                'version' => 1,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $audit->record(
                action: 'master.item.created',
                entity: 'item',
                entityId: $item->id,
                new: ['category_id' => $categoryId, 'code' => $code, 'name' => $name, 'unit' => $unit, 'stock_type' => $stockType, 'huid_exempt' => $huidExempt],
                actor: $actor,
            );

            return $item->load(['category:id,name,hsn_code', 'defaultMakingChart:id,name']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Item $item, array $data, User $actor): Item
    {
        $expectedVersion = (int) $data['version'];
        $categoryId = (int) $data['category_id'];
        $code = isset($data['code']) && is_string($data['code']) && trim($data['code']) !== ''
            ? strtoupper(trim($data['code']))
            : null;
        $name = trim((string) $data['name']);
        $unit = (string) $data['unit'];
        $stockType = (string) $data['stock_type'];
        $chartId = isset($data['default_making_chart_id'])
            ? (int) $data['default_making_chart_id']
            : null;
        $huidExempt = (bool) ($data['huid_exempt'] ?? false);
        $audit = $this->auditService;

        return DB::transaction(static function () use ($item, $expectedVersion, $categoryId, $code, $name, $unit, $stockType, $chartId, $huidExempt, $actor, $audit): Item {
            $locked = Item::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            MastersQuerySupport::assertVersion($locked, $expectedVersion, 'Item');

            $old = [
                'category_id' => $locked->category_id,
                'code' => $locked->code,
                'name' => $locked->name,
                'unit' => $locked->unit,
                'stock_type' => $locked->stock_type,
                'default_making_chart_id' => $locked->default_making_chart_id,
                'huid_exempt' => $locked->huid_exempt,
            ];

            $locked->forceFill([
                'category_id' => $categoryId,
                'code' => $code,
                'name' => $name,
                'unit' => $unit,
                'stock_type' => $stockType,
                'default_making_chart_id' => $chartId,
                'huid_exempt' => $huidExempt,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            $audit->record(
                action: 'master.item.updated',
                entity: 'item',
                entityId: $locked->id,
                old: $old,
                new: [
                    'category_id' => $locked->category_id,
                    'code' => $locked->code,
                    'name' => $locked->name,
                    'unit' => $locked->unit,
                    'stock_type' => $locked->stock_type,
                    'default_making_chart_id' => $locked->default_making_chart_id,
                    'huid_exempt' => $locked->huid_exempt,
                ],
                actor: $actor,
            );

            return $locked->load(['category:id,name,hsn_code', 'defaultMakingChart:id,name']);
        });
    }

    public function setActive(Item $item, bool $active, int $expectedVersion, User $actor): Item
    {
        $audit = $this->auditService;

        return DB::transaction(static function () use ($item, $active, $expectedVersion, $actor, $audit): Item {
            $locked = Item::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            MastersQuerySupport::assertVersion($locked, $expectedVersion, 'Item');

            $oldActive = $locked->is_active;
            $locked->forceFill([
                'is_active' => $active,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            $audit->record(
                action: $active ? 'master.item.activated' : 'master.item.deactivated',
                entity: 'item',
                entityId: $locked->id,
                old: ['is_active' => $oldActive],
                new: ['is_active' => $active],
                actor: $actor,
            );

            return $locked->load(['category:id,name,hsn_code', 'defaultMakingChart:id,name']);
        });
    }
}
